<?php
/**
 * An order's slot.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use DateTimeImmutable;
use LogicWeft\Dispatch\Capacity\Audit;
use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Capacity\EventLog;
use LogicWeft\Dispatch\Capacity\LoadRow;
use LogicWeft\Dispatch\Capacity\SlotLabel;
use LogicWeft\Dispatch\Capacity\SlotLoad;
use LogicWeft\Dispatch\Capacity\Slots;
use LogicWeft\Dispatch\Capacity\Transaction;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Settings\Settings;
use WC_Order;
use WP_Error;

/**
 * Keeps an order's slot (order meta, through WC_Order CRUD only) in step with the capacity guard:
 *
 * - checkout secures the cart's hold (taking the place again when it expired) and hands it to the order;
 * - a booked status (setting `booked_statuses`, D-005) turns the hold into a booking; when the hold is gone
 *   (a late payment) the place is taken again, or the order is flagged with a slot conflict when the slot is full —
 *   never overbooked silently;
 * - failed, cancelled, refunded, trashed or deleted orders give their place back, and their fulfilment status
 *   becomes cancelled;
 * - staff moves take the new place first, then release the old one, and are audited.
 *
 * Orders are saved after the guard's transaction committed; hooks fire after the save.
 */
final class OrderSlots {

	public const SLOT_FULL_CODE = 'lwdispatch_slot_full';

	/**
	 * Constructor.
	 *
	 * @param SlotLoad $guard Capacity guard.
	 */
	public function __construct( private readonly SlotLoad $guard = new SlotLoad() ) {
	}

	/**
	 * The slot reference saved on an order, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function ref( WC_Order $order ): ?SlotRef {
		$method = Method::tryFrom( (string) $order->get_meta( OrderMeta::METHOD ) );
		$start  = (string) $order->get_meta( OrderMeta::SLOT_START );
		if ( null === $method || '' === $start ) {
			return null;
		}
		$at = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $start, new \DateTimeZone( 'UTC' ) );
		return false === $at ? null : SlotRef::of( $method, $at );
	}

	/**
	 * Whether the order's place is a booking.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function is_booked( WC_Order $order ): bool {
		return 'yes' === $order->get_meta( OrderMeta::SLOT_BOOKED );
	}

	/**
	 * The method saved on an order (or null when it has no Dispatch method).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function method( WC_Order $order ): ?Method {
		return Method::tryFrom( (string) $order->get_meta( OrderMeta::METHOD ) );
	}

	/**
	 * Writes the slot meta on the order object (the caller saves).
	 *
	 * @param WC_Order $order   Order.
	 * @param Slot     $slot    Slot.
	 * @param int|null $load_id Slot-load row.
	 */
	public static function write( WC_Order $order, Slot $slot, ?int $load_id ): void {
		$order->update_meta_data( OrderMeta::METHOD, $slot->ref->method->value );
		$order->update_meta_data( OrderMeta::SLOT_START, Clock::sql( $slot->ref->start ) );
		$order->update_meta_data( OrderMeta::SLOT_END, Clock::sql( $slot->end ) );
		$order->update_meta_data( OrderMeta::SLOT_DATE, $slot->local_date );
		$order->update_meta_data( OrderMeta::SLOT_LABEL, SlotLabel::full( $slot->ref->start, $slot->end ) );
		if ( null !== $load_id ) {
			$order->update_meta_data( OrderMeta::LOAD_ID, (string) $load_id );
		}
	}

	/**
	 * Checkout: secures the cart's place (renewing the hold, or taking the place again when it expired) and hands
	 * the hold to the order. Writes the slot meta on the order object; the caller saves. Returns a 409 error with
	 * the "filled up" message when the slot is full.
	 *
	 * @param WC_Order $order    Order (saved, with an id).
	 * @param Slot     $slot     Chosen slot.
	 * @param string   $cart_key Cart key.
	 * @return true|WP_Error
	 */
	public function checkout( WC_Order $order, Slot $slot, string $cart_key ) {
		$expires = Clock::now()->modify( '+' . self::hold_minutes() . ' minutes' );
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$hold = $this->guard->hold( $cart_key, $slot, $expires );
			if ( null === $hold ) {
				return self::full_error();
			}
			$attached = $this->guard->attach( $cart_key, (int) $order->get_id(), wp_salt(), $expires );
			if ( null !== $attached ) {
				self::write( $order, $slot, $attached->load_id );
				$order->update_meta_data( OrderMeta::SLOT_BOOKED, 'no' );
				$order->delete_meta_data( OrderMeta::SLOT_CONFLICT );
				return true;
			}
		}
		return self::full_error();
	}

	/**
	 * Brings the order's place in line with its status: booked statuses book it, failed, cancelled, refunded and
	 * trash give it back, anything else (pending) keeps the hold until it expires.
	 *
	 * @param WC_Order $order Order.
	 */
	public function sync( WC_Order $order ): void {
		if ( null === self::ref( $order ) ) {
			return;
		}
		$status = $order->get_status();
		if ( in_array( $status, self::booked_statuses(), true ) ) {
			$this->booked( $order );
		} elseif ( in_array( $status, array( 'failed', 'cancelled', 'refunded', 'trash' ), true ) ) {
			$this->released( $order, 'refunded' === $status ? 'refunded' : ( 'failed' === $status ? 'failed' : 'cancelled' ) );
		}
	}

	/**
	 * The order reached a booked status: its hold becomes a booking, or a late payment takes the place again, or
	 * the order is flagged with a slot conflict when the slot is full. Idempotent.
	 *
	 * @param WC_Order $order Order.
	 */
	public function booked( WC_Order $order ): void {
		$ref = self::ref( $order );
		if ( null === $ref || self::is_booked( $order ) ) {
			return;
		}
		$row  = $this->guard->convert( (int) $order->get_id() );
		$note = '';
		if ( null === $row ) {
			$slot = $this->slot( $ref );
			$row  = null === $slot ? null : $this->guard->book( $slot );
			if ( null === $row ) {
				$order->update_meta_data( OrderMeta::SLOT_CONFLICT, 'yes' );
				$order->add_order_note( __( 'Payment arrived after the held delivery or pickup slot was released, and that slot is now full. Choose a new slot for this order.', 'logicweft-dispatch' ) );
				$order->save();
				return;
			}
			$note = __( 'Payment arrived after the slot hold ended; the slot was booked again.', 'logicweft-dispatch' );
		}
		$order->update_meta_data( OrderMeta::SLOT_BOOKED, 'yes' );
		$order->update_meta_data( OrderMeta::LOAD_ID, (string) $row->id );
		$order->delete_meta_data( OrderMeta::SLOT_CONFLICT );
		$from = self::set_status( $order, FulfilmentStatus::NEW );
		if ( '' !== $note ) {
			$order->add_order_note( $note );
		}
		$order->save();
		self::status_changed( $order, $from, FulfilmentStatus::NEW );
		/**
		 * An order's hold became a booking (a booked status was reached).
		 *
		 * @since 0.1.0
		 * @param WC_Order $order Order.
		 * @param Slot     $slot  Slot with its load now.
		 */
		do_action( 'lwdispatch_slot_booked', $order, $row->slot() ); // Hooks::SLOT_BOOKED.
	}

	/**
	 * The order failed, was cancelled, refunded, trashed or deleted: its place is given back and its fulfilment
	 * status becomes cancelled. Idempotent.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $reason `cancelled`, `failed` or `refunded`.
	 */
	public function released( WC_Order $order, string $reason ): void {
		if ( null === self::ref( $order ) ) {
			return;
		}
		if ( self::is_booked( $order ) ) {
			$load_id = (int) $order->get_meta( OrderMeta::LOAD_ID );
			$order->update_meta_data( OrderMeta::SLOT_BOOKED, 'no' );
			$from = self::set_status( $order, FulfilmentStatus::CANCELLED );
			$order->save();
			if ( $load_id > 0 ) {
				$this->guard->release_booking( $load_id, $reason, $order );
			}
			self::status_changed( $order, $from, FulfilmentStatus::CANCELLED );
			return;
		}
		$this->guard->release_order_hold( (int) $order->get_id(), $reason );
		if ( 'yes' === $order->get_meta( OrderMeta::SLOT_CONFLICT ) ) {
			$order->delete_meta_data( OrderMeta::SLOT_CONFLICT );
			$order->save();
		}
	}

	/**
	 * Staff move an order to another slot (take the new place, then give back the old one). A full slot refuses
	 * with `lwdispatch_slot_full` unless `$force` (audited). An order without a booking just gets the new slot
	 * saved; its place is taken when it is paid. A slot conflict is cleared by a successful move.
	 *
	 * @param WC_Order $order Order.
	 * @param SlotRef  $to    New slot.
	 * @param bool     $force Add even though the slot is full.
	 * @return true|WP_Error
	 */
	public function move( WC_Order $order, SlotRef $to, bool $force = false ) {
		$slot = $this->slot( $to, true );
		if ( null === $slot ) {
			return new WP_Error( 'lwdispatch_no_slot', __( 'That slot is not offered. Choose another time.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
		}
		$from     = self::ref( $order );
		$conflict = 'yes' === $order->get_meta( OrderMeta::SLOT_CONFLICT );
		if ( self::is_booked( $order ) ) {
			$row = $this->guard->move_booking( (int) $order->get_meta( OrderMeta::LOAD_ID ), $slot, $force );
		} elseif ( $conflict && in_array( $order->get_status(), self::booked_statuses(), true ) ) {
			$row = $this->guard->book( $slot, $force );
		} else {
			$this->guard->release_order_hold( (int) $order->get_id(), 'moved' );
			$row = $this->guard->ensure( $slot );
			self::write( $order, $slot, $row->id );
			$order->save();
			$this->moved( $order, $from, $slot->ref, false );
			return true;
		}
		if ( null === $row ) {
			return self::full_error( true );
		}
		$status_from = '';
		if ( $conflict ) {
			$order->update_meta_data( OrderMeta::SLOT_BOOKED, 'yes' );
			$order->delete_meta_data( OrderMeta::SLOT_CONFLICT );
			$status_from = self::set_status( $order, FulfilmentStatus::NEW );
		}
		self::write( $order, $row->slot(), $row->id );
		$order->save();
		if ( $conflict ) {
			self::status_changed( $order, $status_from, FulfilmentStatus::NEW );
		}
		$this->moved( $order, $from, $slot->ref, $force && $row->booked > $row->capacity );
		return true;
	}

	/**
	 * Puts an order without a slot into one (an order created by code, an import): books a place through the
	 * guard when the order is in a booked status, else saves the slot and lets payment book it. An order that
	 * already has a slot is moved. `$force` overbooks on purpose (audited).
	 *
	 * @param WC_Order $order Order.
	 * @param SlotRef  $ref   Slot.
	 * @param bool     $force Add even though the slot is full.
	 * @return true|WP_Error
	 */
	public function assign( WC_Order $order, SlotRef $ref, bool $force = false ) {
		if ( null !== self::ref( $order ) ) {
			return $this->move( $order, $ref, $force );
		}
		$slot = $this->slot( $ref );
		if ( null === $slot ) {
			return new WP_Error( 'lwdispatch_no_slot', __( 'That slot is not offered. Choose another time.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
		}
		if ( ! in_array( $order->get_status(), self::booked_statuses(), true ) ) {
			self::write( $order, $slot, $this->guard->ensure( $slot )->id );
			$order->update_meta_data( OrderMeta::SLOT_BOOKED, 'no' );
			$order->save();
			return true;
		}
		$row = $this->guard->book( $slot, $force );
		if ( null === $row ) {
			return self::full_error( true );
		}
		self::write( $order, $row->slot(), $row->id );
		$order->update_meta_data( OrderMeta::SLOT_BOOKED, 'yes' );
		$from = self::set_status( $order, FulfilmentStatus::NEW );
		$order->save();
		self::status_changed( $order, $from, FulfilmentStatus::NEW );
		if ( $force && $row->booked > $row->capacity ) {
			$order_id = (int) $order->get_id();
			Transaction::run(
				static function () use ( $order_id, $ref ): void {
					Audit::record( 'order.overbooked', 'order', $order_id, null, $ref->to_string(), 'forced' );
				}
			);
		}
		/**
		 * An order was booked into a slot (documented on booked() above).
		 *
		 * @since 0.1.0
		 * @param WC_Order $order Order.
		 * @param Slot     $slot  Slot with its load now.
		 */
		do_action( 'lwdispatch_slot_booked', $order, $row->slot() ); // Hooks::SLOT_BOOKED.
		return true;
	}

	/**
	 * The slot of a reference: its slot-load row when one exists, else what the slot source offers.
	 *
	 * @param SlotRef $ref     Reference.
	 * @param bool    $offered Only a slot the source offers now (staff moves).
	 */
	public function slot( SlotRef $ref, bool $offered = false ): ?Slot {
		$source = Slots::source()->find( $ref, Clock::now() );
		if ( null !== $source || $offered ) {
			return $source;
		}
		$row = $this->guard->find( $ref );
		return $row instanceof LoadRow ? $row->slot() : null;
	}

	/**
	 * Booked statuses (setting, D-005).
	 *
	 * @return string[]
	 */
	public static function booked_statuses(): array {
		return array_values( array_map( 'strval', (array) Settings::get( Settings::BOOKED_STATUSES ) ) );
	}

	/**
	 * Hold length in minutes.
	 */
	public static function hold_minutes(): int {
		return max( 5, (int) Settings::get( Settings::HOLD_MINUTES ) );
	}

	/**
	 * The "filled up" error.
	 *
	 * @param bool $staff Worded for staff.
	 */
	public static function full_error( bool $staff = false ): WP_Error {
		return new WP_Error(
			self::SLOT_FULL_CODE,
			$staff ? __( 'That slot is full. Choose another time, or add the order even though the slot is full.', 'logicweft-dispatch' ) : __( 'That slot has just filled up. Please choose another time.', 'logicweft-dispatch' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Audits and announces a move.
	 *
	 * @param WC_Order     $order  Order.
	 * @param SlotRef|null $from   Old slot.
	 * @param SlotRef      $to     New slot.
	 * @param bool         $forced Overbooked on purpose.
	 */
	private function moved( WC_Order $order, ?SlotRef $from, SlotRef $to, bool $forced ): void {
		$order_id = (int) $order->get_id();
		Transaction::run(
			static function () use ( $order_id, $from, $to, $forced ): void {
				Audit::record( $forced ? 'order.overbooked' : 'order.moved', 'order', $order_id, null === $from ? null : $from->to_string(), $to->to_string(), $forced ? 'forced' : null );
				EventLog::record( 'order.slot', 'order', $order_id, array( 'slot' => $to->to_string() ) );
			}
		);
		$order->add_order_note(
			sprintf(
				/* translators: %s: slot date and time */
				__( 'Slot changed to %s.', 'logicweft-dispatch' ),
				(string) $order->get_meta( OrderMeta::SLOT_LABEL )
			),
			0,
			true
		);
		if ( null !== $from && ! $from->equals( $to ) ) {
			/**
			 * Staff or an add-on moved an order to another slot.
			 *
			 * @since 0.1.0
			 * @param WC_Order $order  Order.
			 * @param SlotRef  $from   Old slot.
			 * @param SlotRef  $to     New slot.
			 * @param bool     $forced Added even though the new slot was full.
			 */
			do_action( 'lwdispatch_order_moved', $order, $from, $to, $forced ); // Hooks::ORDER_MOVED.
		}
	}

	/**
	 * Sets the fulfilment status on the order object when the state machine allows it (the caller saves). An
	 * order without a status starts at `new`. Returns the old status, or null when nothing changed.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $to    New status.
	 */
	private static function set_status( WC_Order $order, string $to ): ?string {
		$from   = (string) $order->get_meta( OrderMeta::STATUS );
		$method = self::method( $order );
		if ( null === $method || $from === $to ) {
			return null;
		}
		if ( '' !== $from && ! FulfilmentStatus::can( $from, $to, $method ) ) {
			return null;
		}
		if ( '' === $from && FulfilmentStatus::NEW !== $to ) {
			return null;
		}
		$order->update_meta_data( OrderMeta::STATUS, $to );
		$order->update_meta_data( OrderMeta::STATUS_AT, Clock::sql( Clock::now() ) );
		$order->update_meta_data( OrderMeta::VERSION, (string) ( (int) $order->get_meta( OrderMeta::VERSION ) + 1 ) );
		return $from;
	}

	/**
	 * Audits a fulfilment status change and fires `lwdispatch_status_changed` (after the order was saved).
	 *
	 * @param WC_Order    $order Order.
	 * @param string|null $from  Old status ("" for none), or null when nothing changed.
	 * @param string      $to    New status.
	 */
	private static function status_changed( WC_Order $order, ?string $from, string $to ): void {
		if ( null === $from ) {
			return;
		}
		$order_id = (int) $order->get_id();
		Transaction::run(
			static function () use ( $order_id, $from, $to ): void {
				Audit::record( 'order.status', 'order', $order_id, '' === $from ? null : $from, $to, 'order_status' );
				EventLog::record( 'order.status', 'order', $order_id, array( 'status' => $to ) );
			}
		);
		if ( '' === $from ) {
			return; // A new order starting at `new` is not a change.
		}
		/**
		 * Any fulfilment status change (after commit and audit).
		 *
		 * @since 0.1.0
		 * @param WC_Order $order Order.
		 * @param string   $from  Old status.
		 * @param string   $to    New status.
		 */
		do_action( 'lwdispatch_status_changed', $order, $from, $to ); // Hooks::STATUS_CHANGED.
	}
}
