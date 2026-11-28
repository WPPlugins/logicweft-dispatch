<?php
/**
 * The capacity guard.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Hold;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use WC_Order;

/**
 * The only code that takes or gives back a place in a slot (docs/spec.md "Capacity guard"). Block and classic
 * checkout, the admin order screen, the Operator App move, the demo and Extend\Slots all go through it:
 *
 * - a place is taken with one conditional `UPDATE … SET held = held + 1 WHERE id = %d AND booked + held <
 *   capacity`; one affected row means the place is ours, zero means the slot is full;
 * - the hold row is inserted, moved or deleted in the same transaction;
 * - a cart that changes slot takes the new place first and gives the old one back in the same transaction;
 * - a hold becomes a booking with `held = held - 1, booked = booked + 1` on the same row;
 * - giving a place back never goes below zero;
 * - slot rows are locked in id order before hold rows, so two commands never deadlock on each other (a deadlock
 *   still retries the whole command);
 * - expired holds on a slot are released before a place in it is taken, so a stale hold never refuses a customer;
 * - change-feed rows are written inside the transaction; `lwdispatch_slot_held` and `lwdispatch_slot_released`
 *   fire after the commit.
 *
 * Slot rows are created on first use (INSERT IGNORE on the unique method + UTC start) and copy the slot's capacity
 * then. Order meta is not written here: Woo\OrderSlots saves the order after the commit.
 */
final class SlotLoad {

	/**
	 * Constructor.
	 *
	 * @param Holds $holds Hold rows.
	 */
	public function __construct( private readonly Holds $holds = new Holds() ) {
	}

	/**
	 * The slot-load row of a slot, created on first use. Runs outside the transaction (an INSERT IGNORE on the
	 * unique key is safe to repeat and keeps the duplicate-key lock out of the guard's transaction).
	 *
	 * @param Slot $slot Slot.
	 * @throws DatabaseError When the row cannot be created or read.
	 */
	public function ensure( Slot $slot ): LoadRow {
		global $wpdb;
		$existing = $this->find( $slot->ref );
		if ( null !== $existing ) {
			return $existing;
		}
		$now = Clock::sql( Clock::now() );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (method, slot_start_utc, slot_end_utc, slot_date_local, slot_start_local, capacity, booked, held, version, created_at, updated_at) VALUES (%s, %s, %s, %s, %s, %d, 0, 0, 1, %s, %s)',
				Tables::name( 'slot_load' ),
				$slot->ref->method->value,
				Clock::sql( $slot->ref->start ),
				Clock::sql( $slot->end ),
				$slot->local_date,
				$slot->ref->start->setTimezone( wp_timezone() )->format( 'H:i:s' ),
				max( 0, min( 65535, $slot->capacity ) ),
				$now,
				$now
			)
		);
		$row = $this->find( $slot->ref );
		if ( null === $row ) {
			throw DatabaseError::last();
		}
		return $row;
	}

	/**
	 * A slot-load row by reference.
	 *
	 * @param SlotRef $ref Reference.
	 */
	public function find( SlotRef $ref ): ?LoadRow {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE method = %s AND slot_start_utc = %s', Tables::name( 'slot_load' ), $ref->method->value, Clock::sql( $ref->start ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return is_array( $row ) ? LoadRow::from_row( $row ) : null;
	}

	/**
	 * A slot-load row by id.
	 *
	 * @param int $id Id.
	 */
	public function row( int $id ): ?LoadRow {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::name( 'slot_load' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return is_array( $row ) ? LoadRow::from_row( $row ) : null;
	}

	/**
	 * Takes or keeps a place for a cart and returns its hold, or null when the slot is full (nothing changed then).
	 *
	 * The same slot again extends the hold. Another slot takes the new place first and gives the old one back in
	 * the same transaction, so a change of slot never loses both. An order id (checkout placing the order) keys the
	 * hold to the order instead of the cart.
	 *
	 * @param string            $cart_key Cart key (Hold::cart_key()).
	 * @param Slot              $slot     Slot.
	 * @param DateTimeImmutable $expires  New expiry.
	 * @throws DatabaseError On a failed query.
	 */
	public function hold( string $cart_key, Slot $slot, DateTimeImmutable $expires ): ?Hold {
		$row      = $this->ensure( $slot );
		$existing = $this->holds->for_cart( $cart_key );
		$released = array();
		$hold     = Transaction::run(
			function () use ( $cart_key, $row, $existing, $expires, &$released ): ?Hold {
				$this->lock( array( $row->id, null === $existing ? 0 : $existing->load_id ) );
				$current = $this->holds->for_cart( $cart_key, true );
				if ( null !== $current && $current->load_id === $row->id ) {
					$this->holds->update( $current->id, $row->id, $cart_key, $current->order_id, $expires );
					return $this->holds->find( $current->id );
				}
				if ( null !== $current && null !== $existing && $current->load_id !== $existing->load_id && $current->load_id !== $row->id ) {
					throw new DatabaseError( 'Deadlock: the hold moved while it was locked; retry.' );
				}
				$released = $this->release_expired_on( $row->id, $cart_key );
				if ( ! $this->take_place( $row, 'held' ) ) {
					return null;
				}
				if ( null === $current ) {
					$id = $this->holds->insert( $row->id, $cart_key, null, $expires );
				} else {
					$id = $current->id;
					$this->holds->update( $id, $row->id, $cart_key, null, $expires );
					$this->give_back( $current->load_id, 'held' );
					$this->changed( $current->load_id );
					$released[] = array( $current, 'changed' );
				}
				$this->changed( $row->id );
				return $this->holds->find( $id );
			}
		);
		$this->fire_released( $released );
		if ( null !== $hold ) {
			$this->fire_held( $hold );
		}
		return $hold;
	}

	/**
	 * Gives back the place a cart holds. Returns whether there was one.
	 *
	 * @param string $cart_key Cart key.
	 * @param string $reason   `changed`, `expired`, `cancelled`.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_cart( string $cart_key, string $reason = 'changed' ): bool {
		$hold = $this->holds->for_cart( $cart_key );
		return null !== $hold && $this->release_hold( $hold, $reason );
	}

	/**
	 * Gives back the place an order holds (not yet a booking). Returns whether there was one.
	 *
	 * @param int    $order_id Order.
	 * @param string $reason   `cancelled`, `failed`, `refunded`, `expired`.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_order_hold( int $order_id, string $reason ): bool {
		$hold = $this->holds->for_order( $order_id );
		return null !== $hold && $this->release_hold( $hold, $reason );
	}

	/**
	 * Hands a cart's hold to the order checkout just created: the hold is re-keyed to the order (so the cart may hold
	 * again) and its expiry renewed. An older hold of the same order (an earlier attempt to pay) is given back.
	 * Returns the order's hold, or null when the cart holds nothing.
	 *
	 * @param string            $cart_key Cart key.
	 * @param int               $order_id Order.
	 * @param string            $salt     Key salt (wp_salt()).
	 * @param DateTimeImmutable $expires  New expiry.
	 * @throws DatabaseError On a failed query.
	 */
	public function attach( string $cart_key, int $order_id, string $salt, DateTimeImmutable $expires ): ?Hold {
		$hold = $this->holds->for_cart( $cart_key );
		if ( null === $hold ) {
			return null;
		}
		$older    = $this->holds->for_order( $order_id );
		$released = array();
		$result   = Transaction::run(
			function () use ( $hold, $older, $order_id, $salt, $expires, &$released ): ?Hold {
				$this->lock( array( $hold->load_id, null === $older ? 0 : $older->load_id ) );
				$current = $this->holds->find( $hold->id, true );
				if ( null === $current ) {
					return null;
				}
				if ( null !== $older && $older->id !== $current->id && null !== $this->holds->find( $older->id, true ) ) {
					$this->holds->delete( $older->id );
					$this->give_back( $older->load_id, 'held' );
					$this->changed( $older->load_id );
					$released[] = array( $older, 'changed' );
				}
				$this->holds->update( $current->id, $current->load_id, self::order_key( $order_id, $salt ), $order_id, $expires );
				return $this->holds->find( $current->id );
			}
		);
		$this->fire_released( $released );
		return $result;
	}

	/**
	 * Turns an order's hold into a booking (`held - 1, booked + 1`). Returns the slot row, or null when the order
	 * holds nothing (the hold expired and was released: take a place again with book()).
	 *
	 * @param int $order_id Order.
	 * @throws DatabaseError On a failed query.
	 */
	public function convert( int $order_id ): ?LoadRow {
		$hold = $this->holds->for_order( $order_id );
		if ( null === $hold ) {
			return null;
		}
		$done = Transaction::run(
			function () use ( $hold ): bool {
				$this->lock( array( $hold->load_id ) );
				if ( null === $this->holds->find( $hold->id, true ) ) {
					return false;
				}
				$this->holds->delete( $hold->id );
				$this->convert_place( $hold->load_id );
				$this->changed( $hold->load_id );
				return true;
			}
		);
		return $done ? $this->row( $hold->load_id ) : null;
	}

	/**
	 * Books a place directly (no hold): a late payment, staff adding an order, an order created by code. Returns
	 * the slot row, or null when the slot is full. `$force` books even when it is full (staff, on purpose; the
	 * caller audits it).
	 *
	 * @param Slot $slot  Slot.
	 * @param bool $force Overbook on purpose.
	 * @throws DatabaseError On a failed query.
	 */
	public function book( Slot $slot, bool $force = false ): ?LoadRow {
		$row      = $this->ensure( $slot );
		$released = array();
		$done     = Transaction::run(
			function () use ( $row, $force, &$released ): bool {
				$this->lock( array( $row->id ) );
				$released = $this->release_expired_on( $row->id, null );
				if ( $force ) {
					$this->force_place( $row->id );
				} elseif ( ! $this->take_place( $row, 'booked' ) ) {
					return false;
				}
				$this->changed( $row->id );
				return true;
			}
		);
		$this->fire_released( $released );
		return $done ? $this->row( $row->id ) : null;
	}

	/**
	 * Gives back a booked place (cancelled, failed, refunded, trashed or moved order).
	 *
	 * @param int           $load_id Slot row.
	 * @param string        $reason  `cancelled`, `failed`, `refunded`, `moved`.
	 * @param WC_Order|null $order   Order, for the hook.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_booking( int $load_id, string $reason, ?WC_Order $order = null ): void {
		Transaction::run(
			function () use ( $load_id ): void {
				$this->lock( array( $load_id ) );
				$this->give_back( $load_id, 'booked' );
				$this->changed( $load_id );
			}
		);
		Transaction::after_commit(
			function () use ( $load_id, $order, $reason ): void {
				$row = $this->row( $load_id );
				if ( null !== $row ) {
					$this->fire_released_slot( $row->slot(), $order, $reason );
				}
			}
		);
	}

	/**
	 * Moves a booking to another slot: the new place is taken first, then the old one given back, in one
	 * transaction. Returns the new row, or null when the new slot is full (nothing changed). `$force` overbooks.
	 *
	 * @param int  $from_load_id Current slot row.
	 * @param Slot $to           New slot.
	 * @param bool $force        Overbook on purpose.
	 * @throws DatabaseError On a failed query.
	 */
	public function move_booking( int $from_load_id, Slot $to, bool $force = false ): ?LoadRow {
		$row = $this->ensure( $to );
		if ( $row->id === $from_load_id ) {
			return $row;
		}
		$released = array();
		$done     = Transaction::run(
			function () use ( $row, $from_load_id, $force, &$released ): bool {
				$this->lock( array( $row->id, $from_load_id ) );
				$released = $this->release_expired_on( $row->id, null );
				if ( $force ) {
					$this->force_place( $row->id );
				} elseif ( ! $this->take_place( $row, 'booked' ) ) {
					return false;
				}
				$this->give_back( $from_load_id, 'booked' );
				$this->changed( $row->id );
				$this->changed( $from_load_id );
				return true;
			}
		);
		$this->fire_released( $released );
		return $done ? $this->row( $row->id ) : null;
	}

	/**
	 * Releases expired holds, slot by slot, in batches (the Action Scheduler job). Returns how many.
	 *
	 * @param int $limit Most slots per run.
	 * @throws DatabaseError On a failed query.
	 */
	public function release_expired( int $limit = 200 ): int {
		$count = 0;
		foreach ( $this->holds->loads_with_expired( Clock::now(), $limit ) as $load_id ) {
			$released = Transaction::run(
				function () use ( $load_id ): array {
					$this->lock( array( $load_id ) );
					return $this->release_expired_on( $load_id, null );
				}
			);
			$count   += count( $released );
			$this->fire_released( $released );
		}
		return $count;
	}

	/**
	 * The load of a method's slots starting in [$from, $to), keyed by slot reference. `held` counts only holds that
	 * have not expired, so a stale hold never makes a slot look full before the release job runs. One query for the
	 * rows and one for the holds.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $from   From (UTC), inclusive.
	 * @param DateTimeImmutable $to     To (UTC), exclusive.
	 * @return array<string, array{id: int, capacity: int, booked: int, held: int}>
	 */
	public function loads( Method $method, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE method = %s AND slot_start_utc >= %s AND slot_start_utc < %s', Tables::name( 'slot_load' ), $method->value, Clock::sql( $from ), Clock::sql( $to ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		$rows = array_map( array( LoadRow::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
		$live = $this->holds->live_counts( array_map( static fn( LoadRow $r ): int => $r->id, $rows ), Clock::now() );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ $row->ref->to_string() ] = array(
				'id'       => $row->id,
				'capacity' => $row->capacity + self::capacity_delta( $row ),
				'booked'   => $row->booked,
				'held'     => $live[ $row->id ] ?? 0,
			);
		}
		return $out;
	}

	/**
	 * The capacity after `lwdispatch_slot_capacity`, as a difference to the stored capacity (so a concurrent
	 * capacity edit still applies inside the UPDATE).
	 *
	 * @param LoadRow $row Slot row.
	 */
	public static function capacity_delta( LoadRow $row ): int {
		/**
		 * Places a slot takes.
		 *
		 * @since 0.1.0
		 * @param int     $capacity Capacity.
		 * @param SlotRef $slot     Slot.
		 */
		$capacity = (int) apply_filters( 'lwdispatch_slot_capacity', $row->capacity, $row->ref ); // Hooks::SLOT_CAPACITY.
		return max( 0, $capacity ) - $row->capacity;
	}

	/**
	 * The key a hold gets once an order owns it.
	 *
	 * @param int    $order_id Order.
	 * @param string $salt     Salt.
	 */
	public static function order_key( int $order_id, string $salt ): string {
		return Hold::cart_key( 'order:' . $order_id, $salt );
	}

	/**
	 * Gives back one hold.
	 *
	 * @param Hold   $hold   Hold as read.
	 * @param string $reason Reason.
	 * @throws DatabaseError On a failed query.
	 */
	private function release_hold( Hold $hold, string $reason ): bool {
		$done = Transaction::run(
			function () use ( $hold ): bool {
				$this->lock( array( $hold->load_id ) );
				if ( null === $this->holds->find( $hold->id, true ) ) {
					return false;
				}
				$this->holds->delete( $hold->id );
				$this->give_back( $hold->load_id, 'held' );
				$this->changed( $hold->load_id );
				return true;
			}
		);
		if ( $done ) {
			$this->fire_released( array( array( $hold, $reason ) ) );
		}
		return $done;
	}

	/**
	 * Locks slot rows in id order (inside the transaction). Zeros are skipped.
	 *
	 * @param int[] $ids Slot rows.
	 * @throws DatabaseError On a failed query.
	 */
	private function lock( array $ids ): void {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		sort( $ids );
		foreach ( $ids as $id ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', Tables::name( 'slot_load' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			if ( null === $found && '' !== (string) $wpdb->last_error ) {
				throw DatabaseError::last();
			}
		}
	}

	/**
	 * The conditional UPDATE: true when this command got a place.
	 *
	 * @param LoadRow $row    Slot row.
	 * @param string  $column `held` or `booked`.
	 * @throws DatabaseError On a failed query.
	 */
	private function take_place( LoadRow $row, string $column ): bool {
		global $wpdb;
		$column = 'booked' === $column ? 'booked' : 'held';
		return 1 === Transaction::rows(
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'UPDATE %i SET %i = %i + 1, version = version + 1, updated_at = %s WHERE id = %d AND booked + held < CAST( capacity AS SIGNED ) + %d',
					Tables::name( 'slot_load' ),
					$column,
					$column,
					Clock::sql( Clock::now() ),
					$row->id,
					self::capacity_delta( $row )
				)
			)
		);
	}

	/**
	 * Gives one place back, never below zero.
	 *
	 * @param int    $load_id Slot row.
	 * @param string $column  `held` or `booked`.
	 * @param int    $count   Places.
	 * @throws DatabaseError On a failed query.
	 */
	private function give_back( int $load_id, string $column, int $count = 1 ): void {
		global $wpdb;
		$column = 'booked' === $column ? 'booked' : 'held';
		Transaction::rows(
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'UPDATE %i SET %i = IF(%i >= %d, %i - %d, 0), version = version + 1, updated_at = %s WHERE id = %d',
					Tables::name( 'slot_load' ),
					$column,
					$column,
					$count,
					$column,
					$count,
					Clock::sql( Clock::now() ),
					$load_id
				)
			)
		);
	}

	/**
	 * Turns one held place into a booked one, never below zero.
	 *
	 * @param int $load_id Slot row.
	 * @throws DatabaseError On a failed query.
	 */
	private function convert_place( int $load_id ): void {
		global $wpdb;
		Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET held = IF(held > 0, held - 1, 0), booked = booked + 1, version = version + 1, updated_at = %s WHERE id = %d', Tables::name( 'slot_load' ), Clock::sql( Clock::now() ), $load_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
	}

	/**
	 * Books a place without the capacity condition (staff overbooking on purpose; audited by the caller).
	 *
	 * @param int $load_id Slot row.
	 * @throws DatabaseError On a failed query.
	 */
	private function force_place( int $load_id ): void {
		global $wpdb;
		Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET booked = booked + 1, version = version + 1, updated_at = %s WHERE id = %d', Tables::name( 'slot_load' ), Clock::sql( Clock::now() ), $load_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
	}

	/**
	 * Deletes the expired holds on a slot (the slot row is locked) and gives their places back.
	 *
	 * @param int         $load_id Slot row.
	 * @param string|null $keep    A cart key whose hold stays (it is being renewed).
	 * @return array<int, array{0: Hold, 1: string}> Released holds with the reason, for the hooks.
	 * @throws DatabaseError On a failed query.
	 */
	private function release_expired_on( int $load_id, ?string $keep ): array {
		$released = array();
		foreach ( $this->holds->expired_on( $load_id, Clock::now() ) as $hold ) {
			if ( null !== $keep && $hold->cart_key === $keep ) {
				continue;
			}
			$this->holds->delete( $hold->id );
			$released[] = array( $hold, 'expired' );
		}
		if ( array() !== $released ) {
			$this->give_back( $load_id, 'held', count( $released ) );
			$this->changed( $load_id );
		}
		return $released;
	}

	/**
	 * Writes the change-feed row for a slot.
	 *
	 * @param int $load_id Slot row.
	 * @throws DatabaseError On a failed insert.
	 */
	private function changed( int $load_id ): void {
		EventLog::record( 'slot.load', 'slot_load', $load_id );
	}

	/**
	 * Fires `lwdispatch_slot_held` (after the commit).
	 *
	 * @param Hold $hold Hold.
	 */
	private function fire_held( Hold $hold ): void {
		Transaction::after_commit( fn() => $this->fire_held_now( $hold ) );
	}

	/**
	 * Fires `lwdispatch_slot_held` now.
	 *
	 * @param Hold $hold Hold.
	 */
	private function fire_held_now( Hold $hold ): void {
		$row = $this->row( $hold->load_id );
		if ( null === $row ) {
			return;
		}
		/**
		 * A cart took a hold on a slot (after the commit).
		 *
		 * @since 0.1.0
		 * @param Hold $hold Hold.
		 * @param Slot $slot Slot with its load now.
		 */
		do_action( 'lwdispatch_slot_held', $hold, $row->slot() ); // Hooks::SLOT_HELD.
	}

	/**
	 * Fires `lwdispatch_slot_released` for released holds (after the commit).
	 *
	 * @param array<int, array{0: Hold, 1: string}> $released Holds and reasons.
	 */
	private function fire_released( array $released ): void {
		if ( array() !== $released ) {
			Transaction::after_commit( fn() => $this->fire_released_now( $released ) );
		}
	}

	/**
	 * Fires `lwdispatch_slot_released` for released holds now.
	 *
	 * @param array<int, array{0: Hold, 1: string}> $released Holds and reasons.
	 */
	private function fire_released_now( array $released ): void {
		foreach ( $released as [ $hold, $reason ] ) {
			$row = $this->row( $hold->load_id );
			if ( null === $row ) {
				continue;
			}
			$order = null === $hold->order_id ? null : wc_get_order( $hold->order_id );
			$this->fire_released_slot( $row->slot(), $order instanceof WC_Order ? $order : null, $reason );
		}
	}

	/**
	 * Fires `lwdispatch_slot_released`.
	 *
	 * @param Slot          $slot   Slot with its load now.
	 * @param WC_Order|null $order  Order, when one held or booked the place.
	 * @param string        $reason Reason.
	 */
	private function fire_released_slot( Slot $slot, ?WC_Order $order, string $reason ): void {
		/**
		 * A hold or booking gave its place back (after the commit).
		 *
		 * @since 0.1.0
		 * @param Slot          $slot   Slot with its load now.
		 * @param WC_Order|null $order  Order, when one held or booked the place.
		 * @param string        $reason `expired`, `changed`, `cancelled`, `refunded`, `failed` or `moved`.
		 */
		do_action( 'lwdispatch_slot_released', $slot, $order, $reason ); // Hooks::SLOT_RELEASED.
	}
}
