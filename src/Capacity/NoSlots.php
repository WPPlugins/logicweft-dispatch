<?php
/**
 * A slot source with no slots.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use WC_Cart;

/**
 * Offers nothing: the source in use until one is set with Slots::use(), so checkout never offers a slot that no
 * rule makes.
 */
final class NoSlots implements SlotSource {

	/**
	 * No slots.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $now    Now.
	 * @param int               $days   Days.
	 * @param WC_Cart|null      $cart   Cart.
	 * @return array<string, Slot[]>
	 */
	public function slots( Method $method, DateTimeImmutable $now, int $days, ?WC_Cart $cart = null ): array {
		unset( $method, $now, $days, $cart );
		return array();
	}

	/**
	 * No slot.
	 *
	 * @param SlotRef           $ref  Reference.
	 * @param DateTimeImmutable $now  Now.
	 * @param WC_Cart|null      $cart Cart.
	 */
	public function find( SlotRef $ref, DateTimeImmutable $now, ?WC_Cart $cart = null ): ?Slot {
		unset( $ref, $now, $cart );
		return null;
	}
}
