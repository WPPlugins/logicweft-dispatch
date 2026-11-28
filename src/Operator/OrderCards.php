<?php
/**
 * Orders as the Operator App shows them.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Fulfilment\Cash;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Fulfilment\Transitions;
use WC_Order;
use WC_Order_Item_Product;

/**
 * The `OrderCard` and `SlotCard` shapes of docs/rest.md, and the order screen's detail. Built only from `WC_Order`
 * getters and the OrderMeta keys. Customer phone and address go only to staff routes (capability checked).
 */
final class OrderCards {

	/**
	 * A slot as a `SlotCard`.
	 *
	 * @param Slot $slot Slot.
	 * @return array<string, mixed>
	 */
	public static function slot( Slot $slot ): array {
		$zone = Days::timezone();
		return array(
			'ref'          => $slot->ref->to_string(),
			'method'       => $slot->ref->method->value,
			'starts_at'    => $slot->ref->start->setTimezone( $zone )->format( DATE_ATOM ),
			'ends_at'      => $slot->end->setTimezone( $zone )->format( DATE_ATOM ),
			'date'         => $slot->local_date,
			'label'        => $slot->label,
			'capacity'     => $slot->capacity,
			'booked'       => $slot->booked,
			'left'         => $slot->left(),
			'availability' => $slot->availability(),
		);
	}

	/**
	 * The order's slot from its meta (capacity unknown: 0), or null when it has none.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_slot( WC_Order $order ): ?Slot {
		$method = Orders::method( $order );
		$start  = (string) $order->get_meta( OrderMeta::SLOT_START );
		$end    = (string) $order->get_meta( OrderMeta::SLOT_END );
		if ( null === $method || '' === $start ) {
			return null;
		}
		$utc = new DateTimeZone( 'UTC' );
		try {
			$from = new DateTimeImmutable( $start, $utc );
			$to   = '' === $end ? $from->modify( '+1 hour' ) : new DateTimeImmutable( $end, $utc );
		} catch ( \Exception ) {
			return null;
		}
		$label = (string) $order->get_meta( OrderMeta::SLOT_LABEL );
		return new Slot( SlotRef::of( $method, $from ), $to, (string) $order->get_meta( OrderMeta::SLOT_DATE ), '' === $label ? LoadTableSlots::label( $from, $to ) : $label, 0 );
	}

	/**
	 * An order as an `OrderCard`.
	 *
	 * @param WC_Order  $order Order.
	 * @param Slot|null $slot  Its slot with load, when known.
	 * @return array<string, mixed>
	 */
	public static function card( WC_Order $order, ?Slot $slot = null ): array {
		$method   = Orders::method( $order ) ?? Method::DELIVERY;
		$status   = Orders::status( $order );
		$slot   ??= self::order_slot( $order );
		$currency = $order->get_currency();
		$items    = 0;
		foreach ( $order->get_items() as $item ) {
			$items += $item instanceof WC_Order_Item_Product ? (int) $item->get_quantity() : 0;
		}
		$due = Cash::due( $order );
		return array(
			'id'        => $order->get_id(),
			'number'    => (string) $order->get_order_number(),
			'status'    => $status,
			'next'      => FulfilmentStatus::forward( $status, $method ),
			'method'    => $method->value,
			'slot'      => null === $slot ? null : self::slot( $slot ),
			'customer'  => array(
				'name'  => trim( $order->get_formatted_billing_full_name() ),
				'phone' => (string) $order->get_billing_phone(),
			),
			'address'   => Method::DELIVERY === $method ? self::address( $order ) : null,
			'items'     => $items,
			'total'     => Cash::money( Cash::decimal( (string) $order->get_total() ), $currency ),
			'payment'   => array(
				'method' => (string) $order->get_payment_method(),
				'title'  => (string) $order->get_payment_method_title(),
				'paid'   => null !== $order->get_date_paid(),
				'cod'    => Cash::is_cod( $order ),
				'due'    => Cash::money( $due, $currency ),
			),
			'cash'      => null === Cash::collected( $order ) ? null : Cash::money( (string) Cash::collected( $order ), $currency ),
			'printed'   => array( 'slip' => '' !== (string) $order->get_meta( OrderMeta::PRINTED_SLIP ) ),
			'conflict'  => ! in_array( (string) $order->get_meta( OrderMeta::SLOT_CONFLICT ), array( '', '0' ), true ),
			'wc_status' => $order->get_status(),
			'note'      => '' !== trim( (string) $order->get_customer_note() ),
			'version'   => Orders::version( $order ),
		);
	}

	/**
	 * The order screen: the card plus lines, note, history, the statuses this user may move it to and add-on panels.
	 *
	 * @param WC_Order  $order Order.
	 * @param string[]  $caps  The user's Dispatch capabilities.
	 * @param Slot|null $slot  Its slot with load.
	 * @return array<string, mixed>
	 */
	public static function detail( WC_Order $order, array $caps, ?Slot $slot = null ): array {
		$card   = self::card( $order, $slot );
		$method = Orders::method( $order ) ?? Method::DELIVERY;
		$lines  = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$meta    = array();
			foreach ( $item->get_all_formatted_meta_data() as $entry ) {
				$meta[] = array(
					'key'   => wp_strip_all_tags( (string) $entry->display_key ),
					'value' => wp_strip_all_tags( (string) $entry->display_value ),
				);
			}
			$lines[] = array(
				'name' => $item->get_name(),
				'qty'  => (int) $item->get_quantity(),
				'sku'  => $product ? (string) $product->get_sku() : '',
				'meta' => $meta,
			);
		}
		$status = Orders::status( $order );
		$next   = array_values( array_filter( FulfilmentStatus::next( $status, $method ), static fn( string $to ): bool => Transitions::allowed( $status, $to, $caps ) ) );
		/**
		 * Extra panels on the Operator App order screen: each `{ id, title, data }`; a JS bundle registered with
		 * `LwdispatchOps.registerOrderPanel()` under the same id renders it.
		 *
		 * @since 0.1.0
		 * @param array<int, mixed>                                         $panels Panels, each { id, title, data }.
		 * @param WC_Order                                                    $order  Order.
		 */
		$panels = (array) apply_filters( 'lwdispatch_order_panels', array(), $order ); // Hooks::ORDER_PANELS.
		$valid  = array();
		foreach ( $panels as $panel ) {
			if ( is_array( $panel ) && isset( $panel['id'], $panel['title'] ) ) {
				$valid[] = $panel;
			}
		}
		return $card + array(
			'lines'         => $lines,
			'customer_note' => (string) $order->get_customer_note(),
			'email'         => (string) $order->get_billing_email(),
			'allowed'       => $next,
			'history'       => self::history( $order ),
			'panels'        => $valid,
			'edit_url'      => current_user_can( 'manage_woocommerce' ) ? $order->get_edit_order_url() : null,
		);
	}

	/**
	 * Delivery address lines.
	 *
	 * @param WC_Order $order Order.
	 * @return array{lines: string[], query: string}
	 */
	public static function address( WC_Order $order ): array {
		$has   = '' !== (string) $order->get_shipping_address_1();
		$parts = array_filter(
			array(
				$has ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
				$has ? $order->get_shipping_address_2() : $order->get_billing_address_2(),
				trim( ( $has ? $order->get_shipping_postcode() : $order->get_billing_postcode() ) . ' ' . ( $has ? $order->get_shipping_city() : $order->get_billing_city() ) ),
			),
			static fn( $p ): bool => '' !== trim( (string) $p )
		);
		$lines = array_values( array_map( 'strval', $parts ) );
		return array(
			'lines' => $lines,
			'query' => implode( ', ', $lines ),
		);
	}

	/**
	 * The order's fulfilment history from the audit log, newest first.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array{at: string, user: string, from: string, to: string, reason: string}>
	 */
	public static function history( WC_Order $order ): array {
		$out = array();
		foreach ( Days::audit_store()->for_entity( 'order', $order->get_id(), 50 ) as $row ) {
			if ( 'fulfilment_status' !== ( $row['action'] ?? '' ) ) {
				continue;
			}
			$before = json_decode( (string) ( $row['before_json'] ?? '' ), true );
			$after  = json_decode( (string) ( $row['after_json'] ?? '' ), true );
			$user   = isset( $row['actor_user_id'] ) ? get_userdata( (int) $row['actor_user_id'] ) : false;
			$out[]  = array(
				'at'     => ( new DateTimeImmutable( (string) $row['created_at'], new DateTimeZone( 'UTC' ) ) )->setTimezone( Days::timezone() )->format( DATE_ATOM ),
				'user'   => $user ? $user->display_name : '',
				'from'   => (string) ( is_array( $before ) ? ( $before['status'] ?? '' ) : '' ),
				'to'     => (string) ( is_array( $after ) ? ( $after['status'] ?? '' ) : '' ),
				'reason' => (string) ( $row['reason_text'] ?? '' ),
			);
		}
		return $out;
	}
}
