<?php
/**
 * Slot service for add-ons.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Extend;

use DateTimeImmutable;
use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Checkout\Availability;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Order;

/**
 * Puts an order into a slot, or takes it out, through the same capacity guard as checkout (orders created by
 * code, imports). Every place is taken with the guard's conditional update; `$force` overbooks on purpose and is audited.
 * Also lists the slots the store offers, with their load.
 */
final class Slots {

	/**
	 * The slots the store offers for a method, with their load, as the checkout's picker shows them without a cart
	 * (slot rules, closures, pauses, lead time, cut-off and days ahead, then `lwdispatch_available_slots`). Keys are
	 * the store-local dates from $from's date for $days days (`Y-m-d`), dates before today left out; a date with
	 * nothing offered, or past days ahead, has no slots.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $from   First date (its date in the store's time zone counts).
	 * @param int               $days   Dates to list, at most 366.
	 * @return array<string, Slot[]>
	 */
	public static function available( Method $method, DateTimeImmutable $from, int $days ): array {
		$zone  = wp_timezone();
		$today = Clock::now()->setTimezone( $zone )->setTime( 0, 0 );
		$first = $from->setTimezone( $zone )->setTime( 0, 0 );
		$out   = array();
		$count = min( 366, $days );
		for ( $i = 0; $i < $count; $i++ ) {
			$date = $first->modify( "+{$i} days" );
			if ( $date >= $today ) {
				$out[ $date->format( 'Y-m-d' ) ] = array();
			}
		}
		if ( array() === $out ) {
			return array();
		}
		$last = new DateTimeImmutable( (string) array_key_last( $out ), $zone );
		foreach ( ( new Availability() )->slots( $method, (int) $today->diff( $last )->days + 1 ) as $date => $slots ) {
			if ( isset( $out[ $date ] ) ) {
				$out[ $date ] = $slots;
			}
		}
		return $out;
	}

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
