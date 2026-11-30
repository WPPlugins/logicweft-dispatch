<?php
/**
 * Slots from the slot rules.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Slots\Availability;
use WC_Cart;

/**
 * The slot source the checkout and the guard read: the slot rules, closures and pauses through Slots\Availability.
 * Each slot carries its rule's own capacity, before `lwdispatch_slot_capacity`, with nothing booked or held. The guard
 * stores that capacity on the slot's first hold and applies the filter as a difference whenever it reads or takes a
 * place, so the filter runs once and a change to it applies at once.
 */
final class AvailabilitySource implements SlotSource {

	/**
	 * Slots per local date.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $now    Now (UTC).
	 * @param int               $days   Days to cover, from today.
	 * @param WC_Cart|null      $cart   The customer's cart, or null.
	 * @return array<string, Slot[]>
	 */
	public function slots( Method $method, DateTimeImmutable $now, int $days, ?WC_Cart $cart = null ): array {
		return self::availability()->days( $method, $now, null, max( 1, $days ), $cart );
	}

	/**
	 * The slot a reference names, or null.
	 *
	 * @param SlotRef           $ref  Reference.
	 * @param DateTimeImmutable $now  Now (UTC).
	 * @param WC_Cart|null      $cart The customer's cart, or null.
	 */
	public function find( SlotRef $ref, DateTimeImmutable $now, ?WC_Cart $cart = null ): ?Slot {
		return self::availability()->slot( $ref, $now, $cart );
	}

	/**
	 * Availability with rule capacities (no load: the caller adds it from the guard).
	 */
	private static function availability(): Availability {
		return Availability::for_site( null, false );
	}
}
