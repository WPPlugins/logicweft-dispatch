<?php
/**
 * One slot as a customer or staff member sees it.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

use DateTimeImmutable;

/**
 * A generated slot with its load: reference, end, store-local date and label, capacity, booked and held places, and
 * whether it is paused or closed. Immutable; `with_load()` returns a copy with new numbers.
 */
final class Slot {

	public const OPEN   = 'open';
	public const FEW    = 'few';
	public const FULL   = 'full';
	public const PAUSED = 'paused';
	public const CLOSED = 'closed';

	/**
	 * Places left at or below which a slot shows as "few".
	 */
	public const FEW_LEFT = 2;

	/**
	 * Creates the slot.
	 *
	 * @param SlotRef           $ref        Reference (method and UTC start).
	 * @param DateTimeImmutable $end        UTC end.
	 * @param string            $local_date Store-local date, `Y-m-d`.
	 * @param string            $label      Store-local times for display, e.g. "10:00–11:00".
	 * @param int               $capacity   Orders the slot takes.
	 * @param int               $booked     Orders booked into it.
	 * @param int               $held       Unexpired checkout holds on it.
	 * @param string            $blocked    "" when open, else Slot::PAUSED or Slot::CLOSED.
	 */
	public function __construct(
		public readonly SlotRef $ref,
		public readonly DateTimeImmutable $end,
		public readonly string $local_date,
		public readonly string $label,
		public readonly int $capacity,
		public readonly int $booked = 0,
		public readonly int $held = 0,
		public readonly string $blocked = '',
	) {
	}

	/**
	 * Places left (never below zero, even when staff overbooked on purpose).
	 */
	public function left(): int {
		return max( 0, $this->capacity - $this->booked - $this->held );
	}

	/**
	 * `open`, `few`, `full`, `paused` or `closed`.
	 */
	public function availability(): string {
		if ( '' !== $this->blocked ) {
			return $this->blocked;
		}
		$left = $this->left();
		if ( 0 === $left ) {
			return self::FULL;
		}
		return $left <= self::FEW_LEFT ? self::FEW : self::OPEN;
	}

	/**
	 * Whether a customer can choose it now.
	 */
	public function bookable(): bool {
		return in_array( $this->availability(), array( self::OPEN, self::FEW ), true );
	}

	/**
	 * A copy with other load numbers.
	 *
	 * @param int $capacity Capacity.
	 * @param int $booked   Booked.
	 * @param int $held     Held.
	 */
	public function with_load( int $capacity, int $booked, int $held ): self {
		return new self( $this->ref, $this->end, $this->local_date, $this->label, $capacity, $booked, $held, $this->blocked );
	}

	/**
	 * A copy that is paused or closed.
	 *
	 * @param string $blocked Slot::PAUSED or Slot::CLOSED.
	 */
	public function blocked_as( string $blocked ): self {
		return new self( $this->ref, $this->end, $this->local_date, $this->label, $this->capacity, $this->booked, $this->held, in_array( $blocked, array( self::PAUSED, self::CLOSED ), true ) ? $blocked : '' );
	}
}
