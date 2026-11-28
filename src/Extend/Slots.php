<?php
/**
 * Slot service for add-ons.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Extend;

use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Order;

/**
 * Puts an order into a slot, or takes it out, through the same capacity guard as checkout (orders created by
 * code, imports). Every place is taken with the guard's conditional update; `$force` overbooks on purpose and is audited.
 */
final class Slots {

	/**
	 * Books an order into a slot (moves it when it has one). Returns false when the slot is full or not offered.
	 *
	 * @param WC_Order $order Order.
	 * @param SlotRef  $slot  Slot.
	 * @param bool     $force Add even though the slot is full.
	 */
	public static function book( WC_Order $order, SlotRef $slot, bool $force = false ): bool {
		return true === ( new OrderSlots() )->assign( $order, $slot, $force );
	}

	/**
	 * Gives the order's place back (`cancelled`, `failed`, `refunded`).
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $reason Reason.
	 */
	public static function release( WC_Order $order, string $reason ): void {
		( new OrderSlots() )->released( $order, in_array( $reason, array( 'cancelled', 'failed', 'refunded' ), true ) ? $reason : 'cancelled' );
	}
}
