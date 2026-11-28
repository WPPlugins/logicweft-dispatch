<?php
/**
 * Read-only lookups for add-ons.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Extend;

use LogicWeft\Dispatch\Capacity\SlotLoad;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Order;

/**
 * Domain objects by id: a slot with its load, and an order's slot.
 */
final class Lookup {

	/**
	 * A slot by its slot-load row id, with its load, or null.
	 *
	 * @param int $load_id Slot-load row.
	 */
	public static function slot( int $load_id ): ?Slot {
		$row = ( new SlotLoad() )->row( $load_id );
		return null === $row ? null : $row->slot();
	}

	/**
	 * The slot of an order, with its load, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_slot( WC_Order $order ): ?Slot {
		$ref = OrderSlots::ref( $order );
		return null === $ref ? null : ( new OrderSlots() )->slot( $ref );
	}
}
