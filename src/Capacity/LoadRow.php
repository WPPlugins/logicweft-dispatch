<?php
/**
 * A slot-load row.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;

/**
 * A row of `wp_lwdispatch_slot_load` as read: one slot's capacity and its booked and held places.
 */
final class LoadRow {

	/**
	 * Creates the row.
	 *
	 * @param int               $id          Row id.
	 * @param SlotRef           $ref         Slot reference.
	 * @param DateTimeImmutable $end         UTC end.
	 * @param string            $local_date  Store-local date, `Y-m-d`.
	 * @param string            $local_start Store-local start, `H:i`.
	 * @param int               $capacity    Capacity.
	 * @param int               $booked      Booked places.
	 * @param int               $held        Held places (hold rows, expired ones included until released).
	 * @param int               $version     Row version.
	 */
	public function __construct(
		public readonly int $id,
		public readonly SlotRef $ref,
		public readonly DateTimeImmutable $end,
		public readonly string $local_date,
		public readonly string $local_start,
		public readonly int $capacity,
		public readonly int $booked,
		public readonly int $held,
		public readonly int $version,
	) {
	}

	/**
	 * Builds a row from the database.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) $row['id'],
			SlotRef::of( Method::from( (string) $row['method'] ), Clock::from_sql( (string) $row['slot_start_utc'] ) ),
			Clock::from_sql( (string) $row['slot_end_utc'] ),
			(string) $row['slot_date_local'],
			substr( (string) $row['slot_start_local'], 0, 5 ),
			(int) $row['capacity'],
			(int) $row['booked'],
			(int) $row['held'],
			(int) $row['version'],
		);
	}

	/**
	 * The row as a domain Slot, labelled in the store's time zone.
	 */
	public function slot(): Slot {
		return new Slot( $this->ref, $this->end, $this->local_date, SlotLabel::of( $this->ref->start, $this->end ), $this->capacity, $this->booked, $this->held );
	}
}
