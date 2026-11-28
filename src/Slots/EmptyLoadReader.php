<?php
/**
 * No load.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Method;

/**
 * Every slot as empty: for screens that only need the slot pattern (and tests).
 */
final class EmptyLoadReader implements LoadReader {

	/**
	 * No rows.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $from   Start.
	 * @param DateTimeImmutable $to     End.
	 * @param DateTimeImmutable $now    Now.
	 * @return array<string, array{capacity: int, booked: int, held: int}>
	 */
	public function loads( Method $method, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $now ): array {
		return array();
	}
}
