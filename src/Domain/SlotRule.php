<?php
/**
 * An opening window for one method on one weekday.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwdispatch_slot_rules`: on `weekday` (ISO, 1 = Monday) the method offers slots of `slot_minutes`
 * from `opens` to `closes` (store-local `H:i`), each taking `capacity` orders. A weekday may have several windows.
 * Immutable and validated: a rule that would make no slot cannot be built.
 */
final class SlotRule {

	public const MIN_SLOT_MINUTES = 15;
	public const MAX_SLOT_MINUTES = 480;
	public const MAX_CAPACITY     = 1000;

	/**
	 * Creates the rule.
	 *
	 * @param int    $id           Row id (0 before it is saved).
	 * @param Method $method       Method.
	 * @param int    $weekday      ISO weekday, 1 (Monday) to 7 (Sunday).
	 * @param string $opens        Local opening time, `H:i`.
	 * @param string $closes       Local closing time, `H:i`, after $opens (a window ends on its own day).
	 * @param int    $slot_minutes Slot length.
	 * @param int    $capacity     Orders per slot.
	 * @param bool   $active       Whether it makes slots.
	 * @param int    $version      Row version for "someone else changed this".
	 * @throws InvalidArgumentException When a value is out of range.
	 */
	public function __construct(
		public readonly int $id,
		public readonly Method $method,
		public readonly int $weekday,
		public readonly string $opens,
		public readonly string $closes,
		public readonly int $slot_minutes,
		public readonly int $capacity,
		public readonly bool $active = true,
		public readonly int $version = 1,
	) {
		if ( $weekday < 1 || $weekday > 7 ) {
			throw new InvalidArgumentException( 'Weekday must be 1 to 7.' );
		}
		if ( null === self::minutes( $opens ) || null === self::minutes( $closes ) || self::minutes( $closes ) <= self::minutes( $opens ) ) {
			throw new InvalidArgumentException( 'Closing time must be after opening time, both H:i.' );
		}
		if ( $slot_minutes < self::MIN_SLOT_MINUTES || $slot_minutes > self::MAX_SLOT_MINUTES ) {
			throw new InvalidArgumentException( 'Slot length is out of range.' );
		}
		if ( $capacity < 1 || $capacity > self::MAX_CAPACITY ) {
			throw new InvalidArgumentException( 'Capacity is out of range.' );
		}
	}

	/**
	 * Builds a rule from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['id'] ?? 0 ),
			Method::from( (string) ( $row['method'] ?? '' ) ),
			(int) ( $row['weekday'] ?? 0 ),
			substr( (string) ( $row['opens'] ?? '' ), 0, 5 ),
			substr( (string) ( $row['closes'] ?? '' ), 0, 5 ),
			(int) ( $row['slot_minutes'] ?? 0 ),
			(int) ( $row['capacity'] ?? 0 ),
			(bool) ( $row['active'] ?? true ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Minutes after midnight for `H:i`, or null.
	 *
	 * @param string $time Time.
	 */
	public static function minutes( string $time ): ?int {
		if ( 1 !== preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m ) ) {
			return null;
		}
		return (int) $m[1] * 60 + (int) $m[2];
	}

	/**
	 * Local slot starts in this window, as minutes after midnight (a slot must end by closing time).
	 *
	 * @return int[]
	 */
	public function starts(): array {
		$out   = array();
		$close = (int) self::minutes( $this->closes );
		for ( $m = (int) self::minutes( $this->opens ); $m + $this->slot_minutes <= $close; $m += $this->slot_minutes ) {
			$out[] = $m;
		}
		return $out;
	}
}
