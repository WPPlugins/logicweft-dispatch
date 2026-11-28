<?php
/**
 * How full slots are.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Method;

/**
 * The slot-load rows of a method in a UTC window, keyed by slot reference (`SlotRef::to_string()`): the capacity
 * copied when the row was made, the orders booked and the checkout holds that have not expired at $now. A slot
 * without a row has no orders or holds yet. The capacity guard's reader implements it; EmptyLoadReader stands in
 * where none is wired.
 */
interface LoadReader {

	/**
	 * Load rows.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $from   First slot start (UTC), inclusive.
	 * @param DateTimeImmutable $to     Last slot start (UTC), exclusive.
	 * @param DateTimeImmutable $now    Now, for hold expiry.
	 * @return array<string, array{capacity: int, booked: int, held: int}>
	 */
	public function loads( Method $method, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $now ): array;
}
