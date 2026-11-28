<?php
/**
 * Pauses and closures in `wp_lwdispatch_closures`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use LogicWeft\Dispatch\Install\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; pauses must be current.

/**
 * The default PauseStore. A pause ends by itself at its end time (availability ignores ended rows), so resuming
 * early only moves the end to now; nothing is deleted, which keeps the history.
 */
final class ClosureTablePauses implements PauseStore {

	/**
	 * Full table name.
	 */
	private static function table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'closures' );
	}

	/**
	 * Current and future rows.
	 *
	 * @param string $now UTC.
	 * @return array<int, array{id: int, method: string, kind: string, starts_at: string, ends_at: string, reason: string, version: int}>
	 */
	public function current( string $now ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, method, kind, starts_at_utc, ends_at_utc, reason, version FROM %i WHERE ends_at_utc > %s ORDER BY starts_at_utc ASC, id ASC LIMIT 200', self::table(), $now ),
			ARRAY_A
		);
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'        => (int) $row['id'],
				'method'    => (string) $row['method'],
				'kind'      => (string) $row['kind'],
				'starts_at' => (string) $row['starts_at_utc'],
				'ends_at'   => (string) $row['ends_at_utc'],
				'reason'    => (string) $row['reason'],
				'version'   => (int) $row['version'],
			);
		}
		return $out;
	}

	/**
	 * Adds a row.
	 *
	 * @param string $method  Method or "".
	 * @param string $kind    Kind.
	 * @param string $starts  UTC.
	 * @param string $ends    UTC.
	 * @param string $reason  Reason.
	 * @param int    $user_id Who.
	 */
	public function add( string $method, string $kind, string $starts, string $ends, string $reason, int $user_id ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert(
			self::table(),
			array(
				'method'        => $method,
				'kind'          => $kind,
				'starts_at_utc' => $starts,
				'ends_at_utc'   => $ends,
				'reason'        => mb_substr( $reason, 0, 190 ),
				'created_by'    => $user_id > 0 ? $user_id : null,
				'version'       => 1,
				'created_at'    => $now,
				'updated_at'    => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Ends a row now.
	 *
	 * @param int    $id  Id.
	 * @param string $now UTC.
	 */
	public function end( int $id, string $now ): bool {
		global $wpdb;
		$done = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET ends_at_utc = %s, version = version + 1, updated_at = %s WHERE id = %d AND ends_at_utc > %s', self::table(), $now, $now, $id, $now )
		);
		return 1 === (int) $done;
	}
}
