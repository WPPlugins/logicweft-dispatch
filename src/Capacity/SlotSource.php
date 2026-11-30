<?php
/**
 * Where slots come from.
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
 * The slots the store offers, before their load: generated from the slot rules, closures and pauses in the store's
 * time zone, with lead time, cut-off and days ahead applied. The slot engine and checkout read slots only through
 * this interface; the slot rules module provides the implementation (Slots\Availability), wired in Plugin.
 *
 * `$cart` is the cart a customer is choosing or holding a slot for (the picker, `POST public/hold` and both
 * checkouts), and reaches `lwdispatch_available_slots`; staff, the demo and add-on calls pass null.
 */
interface SlotSource {

	/**
	 * The slots of a method from $now on, per store-local date (`Y-m-d` => Slot[] in start order). Slots that are
	 * paused or closed are included with Slot::$blocked set, so the picker can say why. Capacity is the rule's,
	 * after `lwdispatch_slot_capacity`; booked and held are 0 (the caller adds the load).
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $now    Now (UTC).
	 * @param int               $days   Days to cover, from today, at most the `days_ahead` setting.
	 * @param WC_Cart|null      $cart   The customer's cart, or null.
	 * @return array<string, Slot[]>
	 */
	public function slots( Method $method, DateTimeImmutable $now, int $days, ?WC_Cart $cart = null ): array;

	/**
	 * The slot a reference names, when it is one the store offers (null when no rule makes it or it is past the
	 * lead time, cut-off or days ahead). A paused or closed slot is returned with Slot::$blocked set.
	 *
	 * @param SlotRef           $ref  Reference.
	 * @param DateTimeImmutable $now  Now (UTC).
	 * @param WC_Cart|null      $cart The customer's cart, or null.
	 */
	public function find( SlotRef $ref, DateTimeImmutable $now, ?WC_Cart $cart = null ): ?Slot;
}
