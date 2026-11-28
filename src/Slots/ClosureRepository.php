<?php
/**
 * Closures and pauses in the database.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\Closure;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Install\Schema;
use wpdb;

/**
 * Reads and writes `wp_lwdispatch_closures` (closed periods set in advance and timed pauses). Times are UTC
 * `Y-m-d H:i:s`; an empty method means both. Writes check the row version (a stale one throws VersionConflict);
 * every query is prepared.
 */
final class ClosureRepository implements ClosureSource {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Closures and pauses overlapping [from, to).
	 *
	 * @param DateTimeImmutable $from Start.
	 * @param DateTimeImmutable $to   End.
	 * @return Closure[]
	 */
	public function between( DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$db = self::db();
		return self::closures( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE starts_at_utc < %s AND ends_at_utc > %s ORDER BY starts_at_utc, id', self::table(), self::utc( $to ), self::utc( $from ) ), ARRAY_A ) );
	}

	/**
	 * Closures and pauses that have not ended at $now, earliest first; of one kind when given.
	 *
	 * @param DateTimeImmutable $now   Now.
	 * @param string|null       $kind  Closure::CLOSED or Closure::PAUSED, or null for both.
	 * @param int               $limit Most rows.
	 * @return Closure[]
	 */
	public function upcoming( DateTimeImmutable $now, ?string $kind = null, int $limit = 500 ): array {
		$db = self::db();
		if ( null === $kind ) {
			$sql = $db->prepare( 'SELECT * FROM %i WHERE ends_at_utc > %s ORDER BY starts_at_utc, id LIMIT %d', self::table(), self::utc( $now ), $limit );
		} else {
			$sql = $db->prepare( 'SELECT * FROM %i WHERE ends_at_utc > %s AND kind = %s ORDER BY starts_at_utc, id LIMIT %d', self::table(), self::utc( $now ), $kind, $limit );
		}
		return self::closures( (array) $db->get_results( $sql, ARRAY_A ) );
	}

	/**
	 * One row.
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?Closure {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return is_array( $row ) ? self::closures( array( $row ) )[0] ?? null : null;
	}

	/**
	 * Saves a new closure or pause.
	 *
	 * @param Closure $closure    Closure (id ignored).
	 * @param int     $created_by User who made it (0 for the system).
	 * @return Closure The saved row with its id and version 1.
	 */
	public function create( Closure $closure, int $created_by ): Closure {
		$db  = self::db();
		$now = current_time( 'mysql', true );
		$db->insert(
			self::table(),
			array(
				'method'        => null === $closure->method ? '' : $closure->method->value,
				'kind'          => $closure->kind,
				'starts_at_utc' => self::utc( $closure->starts ),
				'ends_at_utc'   => self::utc( $closure->ends ),
				'reason'        => mb_substr( $closure->reason, 0, 190 ),
				'created_by'    => $created_by > 0 ? $created_by : null,
				'version'       => 1,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		return $this->find( (int) $db->insert_id ) ?? $closure;
	}

	/**
	 * Saves a changed row when it is still at $version.
	 *
	 * @param Closure $closure Closure with the new values.
	 * @param int     $version Version the change was made from.
	 * @return Closure The saved row.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function update( Closure $closure, int $version ): Closure {
		$db      = self::db();
		$changed = $db->query(
			$db->prepare(
				'UPDATE %i SET method = %s, kind = %s, starts_at_utc = %s, ends_at_utc = %s, reason = %s, version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
				self::table(),
				null === $closure->method ? '' : $closure->method->value,
				$closure->kind,
				self::utc( $closure->starts ),
				self::utc( $closure->ends ),
				mb_substr( $closure->reason, 0, 190 ),
				current_time( 'mysql', true ),
				$closure->id,
				$version
			)
		);
		$current = $this->find( $closure->id );
		if ( 1 !== $changed || null === $current ) {
			$conflict = new VersionConflict( $current );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * Deletes a row when it is still at $version (any version when null).
	 *
	 * @param int      $id      Id.
	 * @param int|null $version Version the deletion was asked from.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function delete( int $id, ?int $version ): void {
		$db  = self::db();
		$sql = null === $version
			? $db->prepare( 'DELETE FROM %i WHERE id = %d', self::table(), $id )
			: $db->prepare( 'DELETE FROM %i WHERE id = %d AND version = %d', self::table(), $id, $version );
		if ( 1 !== $db->query( $sql ) ) {
			$conflict = new VersionConflict( $this->find( $id ) );
			throw $conflict;
		}
	}

	/**
	 * Closures from rows; a row that no longer makes a valid closure is skipped.
	 *
	 * @param array<int, mixed> $rows Rows.
	 * @return Closure[]
	 */
	private static function closures( array $rows ): array {
		$utc = new DateTimeZone( 'UTC' );
		$out = array();
		foreach ( $rows as $row ) {
			$row    = (array) $row;
			$starts = DateTimeImmutable::createFromFormat( self::FORMAT, (string) ( $row['starts_at_utc'] ?? '' ), $utc );
			$ends   = DateTimeImmutable::createFromFormat( self::FORMAT, (string) ( $row['ends_at_utc'] ?? '' ), $utc );
			$method = Method::tryFrom( (string) ( $row['method'] ?? '' ) );
			if ( false === $starts || false === $ends || ( null === $method && '' !== (string) ( $row['method'] ?? '' ) ) ) {
				continue;
			}
			try {
				$out[] = new Closure( (int) $row['id'], $method, (string) $row['kind'], $starts, $ends, (string) ( $row['reason'] ?? '' ), (int) ( $row['version'] ?? 1 ) );
			} catch ( \InvalidArgumentException ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * A UTC datetime column value.
	 *
	 * @param DateTimeImmutable $at Instant.
	 */
	private static function utc( DateTimeImmutable $at ): string {
		return $at->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::FORMAT );
	}

	/**
	 * The table name.
	 */
	private static function table(): string {
		return Schema::table( self::db()->prefix, 'closures' );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
