<?php
/**
 * The plugin's tables.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Install;

use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\Schema as DayCloseSchema;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Schema as MessagingSchema;

/**
 * `CREATE TABLE` statements for dbDelta: every table the plugin owns. Pure PHP, so the statements are unit tested
 * without WordPress. States and methods are VARCHAR, never ENUM; times are UTC DATETIME with the store-local date
 * and time alongside where a slot is stored. Orders stay WooCommerce orders: the slot and fulfilment state are
 * order meta (Domain\OrderMeta), never a table here. Add-ons never alter these tables; they keep their own.
 *
 * Schema changes are numbered: bump VERSION, edit the statements (dbDelta adds new columns and keys on the next
 * upgrade) and add a Migrations step for any data change. Running the same version twice changes nothing.
 */
final class Schema {

	/**
	 * Schema version, stored in the `lwdispatch_db_version` option after a successful install.
	 */
	public const VERSION = 1;

	/**
	 * The fixed key the shared operations library requires on its business-day and audit rows (its `scope_id`
	 * column). It is the same on every site and is never shown or chosen.
	 */
	public const LIBRARY_KEY = 1;

	/**
	 * Short table names, without `$wpdb->prefix` and the plugin prefix.
	 */
	public const TABLES = array(
		'slot_rules',
		'slot_load',
		'holds',
		'closures',
		'events',
		'business_days',
		'audit_log',
		'message_log',
	);

	/**
	 * The plugin's table prefix, e.g. "wp_lwdispatch".
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`, e.g. "wp_".
	 */
	public static function prefix( string $wpdb_prefix ): string {
		return $wpdb_prefix . 'lwdispatch';
	}

	/**
	 * Full table names keyed by short name.
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`.
	 * @return array<string, string>
	 */
	public static function names( string $wpdb_prefix ): array {
		$names = array();
		foreach ( self::TABLES as $table ) {
			$names[ $table ] = self::prefix( $wpdb_prefix ) . '_' . $table;
		}
		return $names;
	}

	/**
	 * One full table name.
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`.
	 * @param string $table       Short name from TABLES.
	 */
	public static function table( string $wpdb_prefix, string $table ): string {
		return self::names( $wpdb_prefix )[ $table ];
	}

	/**
	 * Every statement, one table each, formatted for dbDelta (two spaces before PRIMARY KEY, one key per line).
	 *
	 * @param string $wpdb_prefix     `$wpdb->prefix`.
	 * @param string $charset_collate `$wpdb->get_charset_collate()`.
	 * @return string[]
	 */
	public static function statements( string $wpdb_prefix, string $charset_collate ): array {
		$t = self::names( $wpdb_prefix );
		$c = $charset_collate;

		return array_merge(
			array(
				// Opening windows: one or more rows per method and ISO weekday (1 = Monday .. 7 = Sunday). opens and
				// closes are store-local times; slots are generated in the store's time zone, so a DST change never
				// moves a slot. Lead time, same-day cut-off and days ahead are per-method settings.
				"CREATE TABLE {$t['slot_rules']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  method varchar(16) NOT NULL,
  weekday tinyint(1) unsigned NOT NULL,
  opens time NOT NULL,
  closes time NOT NULL,
  slot_minutes smallint(5) unsigned NOT NULL,
  capacity smallint(5) unsigned NOT NULL,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY method_weekday (method,weekday,active)
) {$c};",
				// booked and held change only inside the capacity transaction (one conditional UPDATE); an hourly
				// and nightly reconcile recomputes them from orders and holds. Rows are created when a slot is
				// first held and copy the rule's capacity then.
				"CREATE TABLE {$t['slot_load']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  method varchar(16) NOT NULL,
  slot_start_utc datetime NOT NULL,
  slot_end_utc datetime NOT NULL,
  slot_date_local date NOT NULL,
  slot_start_local time NOT NULL,
  capacity smallint(5) unsigned NOT NULL,
  booked smallint(5) unsigned NOT NULL DEFAULT 0,
  held smallint(5) unsigned NOT NULL DEFAULT 0,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY method_start (method,slot_start_utc),
  KEY date_method (slot_date_local,method)
) {$c};",
				// One hold per cart (cart_key is a hash of WooCommerce's session customer id). order_id is set when
				// checkout creates the order; the hold becomes a booking when the order reaches a booked status.
				"CREATE TABLE {$t['holds']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  load_id bigint(20) unsigned NOT NULL,
  cart_key char(64) NOT NULL,
  order_id bigint(20) unsigned NULL,
  expires_at datetime NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY cart_key (cart_key),
  KEY load_id (load_id),
  KEY order_id (order_id),
  KEY expires_at (expires_at)
) {$c};",
				// Whole or partial closures and timed pauses. An empty method closes both delivery and pickup.
				"CREATE TABLE {$t['closures']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  method varchar(16) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT 'closed',
  starts_at_utc datetime NOT NULL,
  ends_at_utc datetime NOT NULL,
  reason varchar(190) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY starts_ends (starts_at_utc,ends_at_utc),
  KEY kind_ends (kind,ends_at_utc)
) {$c};",
				// Change feed for the Operator App (wc-ops-core ADR-001 §5).
				"CREATE TABLE {$t['events']} (
  seq bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(48) NOT NULL,
  entity varchar(32) NOT NULL,
  entity_id bigint(20) unsigned NULL,
  payload_json longtext NULL,
  actor_user_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (seq),
  KEY created_at (created_at)
) {$c};",
				DayCloseSchema::business_days( $t['business_days'], $c ),
				DayCloseSchema::audit_log( $t['audit_log'], $c ),
			),
			// The message log only: order emails need no opt-out table (Woo\NoOptOuts).
			array_values(
				array_filter(
					MessagingSchema::tables( self::prefix( $wpdb_prefix ), $c ),
					static fn( string $statement ): bool => ! str_contains( $statement, MessagingSchema::names( self::prefix( $wpdb_prefix ) )['optouts'] )
				)
			)
		);
	}
}
