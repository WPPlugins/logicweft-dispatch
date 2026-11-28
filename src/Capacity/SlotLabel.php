<?php
/**
 * Slot labels.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use DateTimeImmutable;
use DateTimeZone;

/**
 * "10:00–11:00" and "Tuesday 8 December, 10:00–11:00" in the store's time zone with WordPress's own date and time
 * formats (docs/decisions.md D-018).
 */
final class SlotLabel {

	/**
	 * The time range, e.g. "10:00–11:00".
	 *
	 * @param DateTimeImmutable $start Start.
	 * @param DateTimeImmutable $end   End.
	 */
	public static function of( DateTimeImmutable $start, DateTimeImmutable $end ): string {
		$format = (string) get_option( 'time_format', 'H:i' );
		return self::range( $start, $end, wp_timezone(), '' === $format ? 'H:i' : $format, static fn( string $f, int $ts, DateTimeZone $tz ): string => (string) wp_date( $f, $ts, $tz ) );
	}

	/**
	 * The date and time range, e.g. "Tuesday 8 December 2026, 10:00–11:00".
	 *
	 * @param DateTimeImmutable $start Start.
	 * @param DateTimeImmutable $end   End.
	 */
	public static function full( DateTimeImmutable $start, DateTimeImmutable $end ): string {
		$date = (string) wp_date( 'l ' . (string) get_option( 'date_format', 'j F Y' ), $start->getTimestamp(), wp_timezone() );
		/* translators: 1: date, 2: time range */
		return sprintf( __( '%1$s, %2$s', 'logicweft-dispatch' ), $date, self::of( $start, $end ) );
	}

	/**
	 * Pure formatter behind of().
	 *
	 * @param DateTimeImmutable                           $start  Start.
	 * @param DateTimeImmutable                           $end    End.
	 * @param DateTimeZone                                $zone   Store time zone.
	 * @param string                                      $format Time format.
	 * @param callable(string, int, DateTimeZone): string $date   Date formatter (wp_date).
	 */
	public static function range( DateTimeImmutable $start, DateTimeImmutable $end, DateTimeZone $zone, string $format, callable $date ): string {
		return $date( $format, $start->getTimestamp(), $zone ) . '–' . $date( $format, $end->getTimestamp(), $zone );
	}
}
