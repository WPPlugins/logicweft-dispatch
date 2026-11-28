<?php
/**
 * A closure or a timed pause.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A row of `wp_lwdispatch_closures`: no slots of `method` (or of either method when null) that overlap
 * [starts, ends). A `closed` row is a holiday or closure set in advance; a `paused` row is a pause from the
 * Operator App that resumes on its own at `ends`. Times are UTC.
 */
final class Closure {

	public const CLOSED = 'closed';
	public const PAUSED = 'paused';

	/**
	 * Creates the closure.
	 *
	 * @param int               $id      Row id (0 before it is saved).
	 * @param Method|null       $method  Method, or null for both.
	 * @param string            $kind    Closure::CLOSED or Closure::PAUSED.
	 * @param DateTimeImmutable $starts  UTC start, inclusive.
	 * @param DateTimeImmutable $ends    UTC end, exclusive.
	 * @param string            $reason  Staff note.
	 * @param int               $version Row version.
	 * @throws InvalidArgumentException When the kind is unknown or the window is empty.
	 */
	public function __construct(
		public readonly int $id,
		public readonly ?Method $method,
		public readonly string $kind,
		public readonly DateTimeImmutable $starts,
		public readonly DateTimeImmutable $ends,
		public readonly string $reason = '',
		public readonly int $version = 1,
	) {
		if ( ! in_array( $kind, array( self::CLOSED, self::PAUSED ), true ) ) {
			throw new InvalidArgumentException( 'Unknown closure kind.' );
		}
		if ( $ends <= $starts ) {
			throw new InvalidArgumentException( 'A closure must end after it starts.' );
		}
	}

	/**
	 * Whether it blocks a slot of a method running from $start to $end (UTC).
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $start  Slot start.
	 * @param DateTimeImmutable $end    Slot end.
	 */
	public function blocks( Method $method, DateTimeImmutable $start, DateTimeImmutable $end ): bool {
		if ( null !== $this->method && $this->method !== $method ) {
			return false;
		}
		return $start < $this->ends && $end > $this->starts;
	}
}
