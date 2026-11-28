<?php
/**
 * One database transaction for a fulfilment change, with work that waits for the commit.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use Closure;
use Throwable;

/**
 * Runs work in one transaction (CLAUDE.md: hooks fire after commit, never inside). Nested calls join the outer
 * transaction, so a day close that marks orders not collected and a single status change share one code path. Work
 * queued with after_commit() runs once the outermost transaction commits, in order, and is dropped on a rollback,
 * after which the object cache is flushed before anything reads back.
 */
final class Transaction {

	/**
	 * Open transactions (0 = none).
	 *
	 * @var int
	 */
	private static int $depth = 0;

	/**
	 * Work waiting for the commit.
	 *
	 * @var array<int, callable(): void>
	 */
	private static array $after = array();

	/**
	 * Whether a transaction is open.
	 */
	public static function active(): bool {
		return self::$depth > 0;
	}

	/**
	 * Runs $work in a transaction and returns what it returns.
	 *
	 * @param Closure $work Work.
	 * @return mixed
	 * @throws Throwable What the work throws, after the rollback.
	 */
	public static function run( Closure $work ): mixed {
		if ( self::$depth > 0 ) {
			++self::$depth;
			try {
				return $work();
			} finally {
				--self::$depth;
			}
		}
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		self::$depth = 1;
		try {
			$result = $work();
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
			self::$depth = 0;
			self::$after = array();
			wp_cache_flush();
			throw $e;
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		self::$depth = 0;
		$after       = self::$after;
		self::$after = array();
		foreach ( $after as $callback ) {
			$callback();
		}
		return $result;
	}

	/**
	 * Runs $callback after the commit (at once when no transaction is open).
	 *
	 * @param callable(): void $callback Callback.
	 */
	public static function after_commit( callable $callback ): void {
		if ( 0 === self::$depth ) {
			$callback();
			return;
		}
		self::$after[] = $callback;
	}
}
