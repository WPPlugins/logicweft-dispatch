<?php
/**
 * Slot load from `wp_lwdispatch_slot_load`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Install\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A read of the plugin's own table; staff screens must show the load as it is now.

/**
 * Reads the slot-load rows the capacity guard keeps (read only: booked and held change only in the guard's
 * transaction). A row exists once a slot was first held, so this shows every slot that has orders.
 */
final class LoadTableSlots implements SlotSource {

	/**
	 * Slots between two dates.
	 *
	 * @param string $from First date.
	 * @param string $to   Last date.
	 * @return Slot[]
	 */
	public function between( string $from, string $to ): array {
		global $wpdb;
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT method, slot_start_utc, slot_end_utc, slot_date_local, capacity, booked, held FROM %i WHERE slot_date_local >= %s AND slot_date_local <= %s ORDER BY slot_start_utc ASC, method ASC',
				Schema::table( $wpdb->prefix, 'slot_load' ),
				$from,
				$to
			),
			ARRAY_A
		);
		$slots = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$method = Method::tryFrom( (string) $row['method'] );
			if ( null === $method ) {
				continue;
			}
			$utc     = new DateTimeZone( 'UTC' );
			$start   = new DateTimeImmutable( (string) $row['slot_start_utc'], $utc );
			$end     = new DateTimeImmutable( (string) $row['slot_end_utc'], $utc );
			$slots[] = new Slot( SlotRef::of( $method, $start ), $end, (string) $row['slot_date_local'], self::label( $start, $end ), (int) $row['capacity'], (int) $row['booked'], (int) $row['held'] );
		}
		return $slots;
	}

	/**
	 * Store-local "10:00–11:00" in the site's time format.
	 *
	 * @param DateTimeImmutable $start Start.
	 * @param DateTimeImmutable $end   End.
	 */
	public static function label( DateTimeImmutable $start, DateTimeImmutable $end ): string {
		$format = (string) get_option( 'time_format', 'H:i' );
		return wp_date( $format, $start->getTimestamp() ) . '–' . wp_date( $format, $end->getTimestamp() );
	}
}
