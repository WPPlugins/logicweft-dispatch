<?php
/**
 * Where closures and pauses come from.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Closure;

/**
 * Closures and pauses overlapping a UTC window (ClosureRepository; a fixed list in tests).
 */
interface ClosureSource {

	/**
	 * Closures and pauses overlapping [from, to).
	 *
	 * @param DateTimeImmutable $from Start.
	 * @param DateTimeImmutable $to   End.
	 * @return Closure[]
	 */
	public function between( DateTimeImmutable $from, DateTimeImmutable $to ): array;
}
