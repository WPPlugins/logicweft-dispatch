<?php
/**
 * Slot rules in the database.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRule;
use LogicWeft\Dispatch\Install\Schema;
use wpdb;

/**
 * Reads and writes `wp_lwdispatch_slot_rules`. Writes check the row version (a stale one throws VersionConflict
 * with the current row); every query is prepared. Times are store-local `H:i`, stored as TIME.
 */
final class SlotRuleRepository implements RuleSource {

	/**
	 * Every rule, by method, weekday and opening time.
	 *
	 * @return SlotRule[]
	 */
	public function all(): array {
		$db = self::db();
		return self::rules( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY method, weekday, opens, id', self::table() ), ARRAY_A ) );
	}

	/**
	 * Active rules of a method.
	 *
	 * @param Method $method Method.
	 * @return SlotRule[]
	 */
	public function active( Method $method ): array {
		$db = self::db();
		return self::rules( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE method = %s AND active = 1 ORDER BY weekday, opens, id', self::table(), $method->value ), ARRAY_A ) );
	}

	/**
	 * One rule.
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?SlotRule {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return is_array( $row ) ? self::rules( array( $row ) )[0] ?? null : null;
	}

	/**
	 * Another active window of the same method and weekday that overlaps the rule, if any.
	 *
	 * @param SlotRule $rule Rule (its own row is ignored).
	 */
	public function overlapping( SlotRule $rule ): ?SlotRule {
		if ( ! $rule->active ) {
			return null;
		}
		$db  = self::db();
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE method = %s AND weekday = %d AND active = 1 AND id <> %d AND opens < %s AND closes > %s ORDER BY opens LIMIT 1',
				self::table(),
				$rule->method->value,
				$rule->weekday,
				$rule->id,
				$rule->closes . ':00',
				$rule->opens . ':00'
			),
			ARRAY_A
		);
		return is_array( $row ) ? self::rules( array( $row ) )[0] ?? null : null;
	}

	/**
	 * Saves a new rule.
	 *
	 * @param SlotRule $rule Rule (id ignored).
	 * @return SlotRule The saved rule with its id and version 1.
	 */
	public function create( SlotRule $rule ): SlotRule {
		$db  = self::db();
		$now = current_time( 'mysql', true );
		$db->insert(
			self::table(),
			self::columns( $rule ) + array(
				'version'    => 1,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
		);
		return $this->find( (int) $db->insert_id ) ?? $rule;
	}

	/**
	 * Saves a changed rule when its row is still at $version.
	 *
	 * @param SlotRule $rule    Rule with the new values.
	 * @param int      $version Version the change was made from.
	 * @return SlotRule The saved rule.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function update( SlotRule $rule, int $version ): SlotRule {
		$db      = self::db();
		$columns = self::columns( $rule );
		$changed = $db->query(
			$db->prepare(
				'UPDATE %i SET method = %s, weekday = %d, opens = %s, closes = %s, slot_minutes = %d, capacity = %d, active = %d, version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
				self::table(),
				$columns['method'],
				$columns['weekday'],
				$columns['opens'],
				$columns['closes'],
				$columns['slot_minutes'],
				$columns['capacity'],
				$columns['active'],
				current_time( 'mysql', true ),
				$rule->id,
				$version
			)
		);
		$current = $this->find( $rule->id );
		if ( 1 !== $changed || null === $current ) {
			$conflict = new VersionConflict( $current );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * Deletes a rule when its row is still at $version.
	 *
	 * @param int $id      Id.
	 * @param int $version Version the deletion was asked from.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function delete( int $id, int $version ): void {
		$db = self::db();
		if ( 1 !== $db->query( $db->prepare( 'DELETE FROM %i WHERE id = %d AND version = %d', self::table(), $id, $version ) ) ) {
			$conflict = new VersionConflict( $this->find( $id ) );
			throw $conflict;
		}
	}

	/**
	 * Column values of a rule.
	 *
	 * @param SlotRule $rule Rule.
	 * @return array{method: string, weekday: int, opens: string, closes: string, slot_minutes: int, capacity: int, active: int}
	 */
	private static function columns( SlotRule $rule ): array {
		return array(
			'method'       => $rule->method->value,
			'weekday'      => $rule->weekday,
			'opens'        => $rule->opens . ':00',
			'closes'       => $rule->closes . ':00',
			'slot_minutes' => $rule->slot_minutes,
			'capacity'     => $rule->capacity,
			'active'       => $rule->active ? 1 : 0,
		);
	}

	/**
	 * Rules from rows; a row that no longer makes a valid rule is skipped.
	 *
	 * @param array<int, mixed> $rows Rows.
	 * @return SlotRule[]
	 */
	private static function rules( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			try {
				$out[] = SlotRule::from_row( (array) $row );
			} catch ( \InvalidArgumentException | \ValueError ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * The table name.
	 */
	private static function table(): string {
		return Schema::table( self::db()->prefix, 'slot_rules' );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
