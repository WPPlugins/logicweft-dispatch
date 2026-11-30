<?php
/**
 * Read-only lookups for add-ons.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Extend;

use LogicWeft\Dispatch\Area\GeoPoint;
use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Capacity\SlotLoad;
use LogicWeft\Dispatch\Capacity\Slots as SlotSources;
use LogicWeft\Dispatch\Checkout\CartSession;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Slots\Availability;
use LogicWeft\Dispatch\Woo\CustomerPoint;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Order;

/**
 * Domain objects by id: a slot with its load, an order's slot, and the current customer's chosen slot and location.
 * A slot's load is the capacity guard's: capacity after `lwdispatch_slot_capacity`, places booked, and holds that
 * have not expired.
 */
final class Lookup {

	/**
	 * A slot by its slot-load row id, with its load, or null.
	 *
	 * @param int $load_id Slot-load row.
	 */
	public static function slot( int $load_id ): ?Slot {
		$row = ( new SlotLoad() )->row( $load_id );
		return null === $row ? null : self::with_load( $row->ref );
	}

	/**
	 * The slot of an order, with its load, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_slot( WC_Order $order ): ?Slot {
		$ref = OrderSlots::ref( $order );
		return null === $ref ? null : self::with_load( $ref );
	}

	/**
	 * The slot the current customer chose for their cart (kept in the WooCommerce session), or null.
	 */
	public static function cart_slot(): ?SlotRef {
		return CartSession::slot();
	}

	/**
	 * The location the current customer shared with "Use my location" (kept in the WooCommerce session only), or null.
	 */
	public static function customer_point(): ?GeoPoint {
		$point = CustomerPoint::get();
		return null === $point ? null : GeoPoint::parse( $point );
	}

	/**
	 * A slot with the guard's load: the slot as the store offers it (label, paused or closed) when it still does,
	 * else as its slot-load row records it.
	 *
	 * @param SlotRef $ref Slot.
	 */
	private static function with_load( SlotRef $ref ): ?Slot {
		$guard   = new SlotLoad();
		$offered = SlotSources::source()->find( $ref, Clock::now() );
		$row     = $guard->find( $ref );
		if ( null === $row ) {
			return null === $offered ? null : $offered->with_load( Availability::capacity( $offered->capacity, $offered->ref ), 0, 0 );
		}
		$loads = $guard->loads( $ref->method, $ref->start, $ref->start->modify( '+1 second' ) );
		$load  = $loads[ $ref->to_string() ] ?? null;
		$slot  = $offered ?? $row->slot();
		return null === $load ? $slot : $slot->with_load( $load['capacity'], $load['booked'], $load['held'] );
	}
}
