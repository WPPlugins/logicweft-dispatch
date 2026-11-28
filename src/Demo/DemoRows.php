<?php
/**
 * Raw rows the demo leaves in the plugin's own tables.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Demo;

use LogicWeft\Dispatch\Capacity\Tables;

/**
 * The demo's slot-load rows and the log rows its orders wrote (audit log and change feed), deleted with the demo.
 * Slot-load rows go only while nothing is booked or held in them, so a real order that took a place in a demo slot
 * keeps its place. One prepared statement per id: the demo has a few dozen rows.
 */
final class DemoRows {

	/**
	 * Deletes empty slot-load rows among ids.
	 *
	 * @param int[] $ids Slot-load ids.
	 * @return int Rows deleted.
	 */
	public static function delete_empty_loads( array $ids ): int {
		global $wpdb;
		$deleted = 0;
		foreach ( self::ids( $ids ) as $id ) {
			$deleted += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND booked = 0 AND held = 0', Tables::name( 'slot_load' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		}
		return $deleted;
	}

	/**
	 * Counts empty slot-load rows among ids.
	 *
	 * @param int[] $ids Slot-load ids.
	 */
	public static function count_empty_loads( array $ids ): int {
		global $wpdb;
		$count = 0;
		foreach ( self::ids( $ids ) as $id ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND booked = 0 AND held = 0', Tables::name( 'slot_load' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; checking the demo is gone.
		}
		return $count;
	}

	/**
	 * Deletes the audit-log and change-feed rows about some orders.
	 *
	 * @param int[] $order_ids Order ids.
	 */
	public static function forget_orders( array $order_ids ): void {
		global $wpdb;
		foreach ( self::ids( $order_ids ) as $id ) {
			foreach ( array( 'audit_log', 'events' ) as $table ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE entity = %s AND entity_id = %d', Tables::name( $table ), 'order', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
			}
		}
	}

	/**
	 * Positive unique ids.
	 *
	 * @param int[] $ids Ids.
	 * @return int[]
	 */
	private static function ids( array $ids ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
	}
}
