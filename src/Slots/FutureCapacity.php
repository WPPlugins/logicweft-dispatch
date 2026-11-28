<?php
/**
 * Carries a rule's new capacity to slots already in use.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own slot-load table; capacity changes must be read and written live.

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\SlotRule;
use LogicWeft\Dispatch\Install\Schema;

/**
 * A slot-load row copies its rule's capacity when its slot is first held. When an owner edits the rule's capacity,
 * the rows of that rule's future slots (same method, weekday and window, starting after now) take the new value.
 * Rows keep the rule's own capacity; the capacity guard applies `lwdispatch_slot_capacity` whenever it reads or
 * takes a place, so the filter runs once. Booked and held places are never touched: a capacity below the current load
 * leaves the orders in place and the slot shows as full.
 */
final class FutureCapacity {

	/**
	 * Updates the future rows of a rule; returns how many changed.
	 *
	 * @param SlotRule          $rule Rule with its new capacity.
	 * @param DateTimeImmutable $now  Now.
	 */
	public function apply( SlotRule $rule, DateTimeImmutable $now ): int {
		global $wpdb;
		$table   = Schema::table( $wpdb->prefix, 'slot_load' );
		$rows    = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, slot_start_utc, capacity FROM %i WHERE method = %s AND slot_start_utc > %s AND WEEKDAY(slot_date_local) = %d AND slot_start_local >= %s AND slot_start_local < %s',
				$table,
				$rule->method->value,
				$now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				$rule->weekday - 1,
				$rule->opens . ':00',
				$rule->closes . ':00'
			),
			ARRAY_A
		);
		$changed = 0;
		foreach ( $rows as $row ) {
			$start = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $row['slot_start_utc'], new DateTimeZone( 'UTC' ) );
			if ( false === $start ) {
				continue;
			}
			$capacity = max( 0, min( 65535, $rule->capacity ) );
			if ( (int) $row['capacity'] === $capacity ) {
				continue;
			}
			$changed += (int) $wpdb->query(
				$wpdb->prepare( 'UPDATE %i SET capacity = %d, version = version + 1, updated_at = %s WHERE id = %d', $table, $capacity, current_time( 'mysql', true ), (int) $row['id'] )
			);
		}
		return $changed;
	}
}
