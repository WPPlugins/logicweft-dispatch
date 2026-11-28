<?php
/**
 * Hold rows.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\Hold;

/**
 * Reads and writes `wp_lwdispatch_holds`. Only SlotLoad changes hold rows, inside its transaction, so the `held`
 * counter always moves with them. A hold belongs to a cart (`cart_key`, a keyed hash of the WooCommerce session id)
 * until checkout creates the order; then it is re-keyed to the order, so the cart is free to hold again.
 */
final class Holds {

	/**
	 * The hold of a cart.
	 *
	 * @param string $cart_key Cart key.
	 * @param bool   $lock     Lock the row (inside a transaction).
	 */
	public function for_cart( string $cart_key, bool $lock = false ): ?Hold {
		global $wpdb;
		$table = Tables::name( 'holds' );
		$row   = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_key = %s FOR UPDATE', $table, $cart_key ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_key = %s', $table, $cart_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * The hold of an order.
	 *
	 * @param int  $order_id Order.
	 * @param bool $lock     Lock the row (inside a transaction).
	 */
	public function for_order( int $order_id, bool $lock = false ): ?Hold {
		global $wpdb;
		$table = Tables::name( 'holds' );
		$row   = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1 FOR UPDATE', $table, $order_id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1', $table, $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * A hold by id.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row (inside a transaction).
	 */
	public function find( int $id, bool $lock = false ): ?Hold {
		global $wpdb;
		$table = Tables::name( 'holds' );
		$row   = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Expired holds on one slot, locked (inside a transaction, after the slot row was locked).
	 *
	 * @param int               $load_id Slot-load row.
	 * @param DateTimeImmutable $now     Now.
	 * @return Hold[]
	 */
	public function expired_on( int $load_id, DateTimeImmutable $now ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE load_id = %d AND expires_at <= %s ORDER BY id FOR UPDATE', Tables::name( 'holds' ), $load_id, Clock::sql( $now ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return array_map( array( self::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Slot-load rows that have expired holds, oldest first.
	 *
	 * @param DateTimeImmutable $now   Now.
	 * @param int               $limit Most rows.
	 * @return int[]
	 */
	public function loads_with_expired( DateTimeImmutable $now, int $limit ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT load_id FROM %i WHERE expires_at <= %s GROUP BY load_id ORDER BY MIN(expires_at) LIMIT %d', Tables::name( 'holds' ), Clock::sql( $now ), $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Inserts a hold and returns its id.
	 *
	 * @param int               $load_id  Slot-load row.
	 * @param string            $cart_key Cart key.
	 * @param int|null          $order_id Order.
	 * @param DateTimeImmutable $expires  Expiry.
	 * @throws DatabaseError On a failed insert.
	 */
	public function insert( int $load_id, string $cart_key, ?int $order_id, DateTimeImmutable $expires ): int {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, inside the capacity transaction.
			Tables::name( 'holds' ),
			array(
				'load_id'    => $load_id,
				'cart_key'   => $cart_key,
				'order_id'   => $order_id,
				'expires_at' => Clock::sql( $expires ),
				'created_at' => Clock::sql( Clock::now() ),
			)
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Changes a hold's slot, key, order and expiry.
	 *
	 * @param int               $id       Hold.
	 * @param int               $load_id  Slot-load row.
	 * @param string            $cart_key Cart key.
	 * @param int|null          $order_id Order.
	 * @param DateTimeImmutable $expires  Expiry.
	 * @throws DatabaseError On a failed update.
	 */
	public function update( int $id, int $load_id, string $cart_key, ?int $order_id, DateTimeImmutable $expires ): void {
		global $wpdb;
		$ok = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, inside the capacity transaction.
			Tables::name( 'holds' ),
			array(
				'load_id'    => $load_id,
				'cart_key'   => $cart_key,
				'order_id'   => $order_id,
				'expires_at' => Clock::sql( $expires ),
			),
			array( 'id' => $id )
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
	}

	/**
	 * Deletes a hold; returns the rows deleted.
	 *
	 * @param int $id Hold.
	 * @throws DatabaseError On a failed delete.
	 */
	public function delete( int $id ): int {
		global $wpdb;
		$rows = $wpdb->delete( Tables::name( 'holds' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table, inside the capacity transaction.
		if ( false === $rows ) {
			throw DatabaseError::last();
		}
		return (int) $rows;
	}

	/**
	 * Unexpired holds per slot-load row.
	 *
	 * @param int[]             $load_ids Rows.
	 * @param DateTimeImmutable $now      Now.
	 * @return array<int, int> Load id => live holds.
	 */
	public function live_counts( array $load_ids, DateTimeImmutable $now ): array {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $load_ids ) ) ), 200 ) as $chunk ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'SELECT load_id, COUNT(*) AS n FROM %i WHERE expires_at > %s AND load_id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') GROUP BY load_id', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One %d per id.
					array_merge( array( Tables::name( 'holds' ), Clock::sql( $now ) ), $chunk )
				),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$out[ (int) $row['load_id'] ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * A row as a Hold.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_row( array $row ): Hold {
		return new Hold(
			(int) $row['id'],
			(int) $row['load_id'],
			(string) $row['cart_key'],
			null === $row['order_id'] ? null : (int) $row['order_id'],
			Clock::from_sql( (string) $row['expires_at'] )
		);
	}
}
