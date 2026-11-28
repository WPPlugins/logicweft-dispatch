<?php
/**
 * Counter reconcile.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Fulfilment\Orders;
use WC_Order;

/**
 * Recomputes `booked` and `held` of slot-load rows from the orders and holds behind them, and repairs drift:
 * booked = orders whose slot is a booking on that row (`_lwdispatch_slot_booked` = yes), held = hold rows on it.
 * Orders are found with wc_get_orders() meta queries on the slot date (HPOS and the posts storage alike).
 *
 * A row that changed in the last few minutes, or while it was being counted, is left for the next run: an order
 * is saved just after the guard's commit, so a fresh row may count one booking more than its orders show yet.
 * Repairs are logged to the WooCommerce log and the audit log.
 */
final class Reconcile {

	/**
	 * Rows untouched for this long are reconciled.
	 */
	public const QUIET_SECONDS = 300;

	/**
	 * Reconciles the rows of store-local dates [$from, $to]. Returns the repairs: load id => {booked: [stored,
	 * real], held: [stored, real]}.
	 *
	 * @param string $from First local date, `Y-m-d`.
	 * @param string $to   Last local date, `Y-m-d`.
	 * @return array<int, array{booked: array{int, int}, held: array{int, int}}>
	 */
	public static function dates( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE slot_date_local >= %s AND slot_date_local <= %s', Tables::name( 'slot_load' ), $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
		if ( ! is_array( $rows ) || array() === $rows ) {
			return array();
		}
		$booked = self::booked_by_row( $from, $to );
		$held   = self::held_by_row( array_map( static fn( array $r ): int => (int) $r['id'], $rows ) );
		$quiet  = Clock::sql( Clock::now()->modify( '-' . self::QUIET_SECONDS . ' seconds' ) );
		$drift  = array();
		foreach ( $rows as $row ) {
			$id   = (int) $row['id'];
			$real = array( $booked[ $id ] ?? 0, $held[ $id ] ?? 0 );
			if ( array( (int) $row['booked'], (int) $row['held'] ) === $real || (string) $row['updated_at'] > $quiet ) {
				continue;
			}
			$version  = (int) $row['version'];
			$repaired = Transaction::run(
				static function () use ( $wpdb, $id, $version, $real, $row ): bool {
					$rows = Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET booked = %d, held = %d, version = version + 1, updated_at = %s WHERE id = %d AND version = %d', Tables::name( 'slot_load' ), $real[0], $real[1], Clock::sql( Clock::now() ), $id, $version ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; repair.
					if ( 1 !== $rows ) {
						return false; // Changed while counting: next run.
					}
					Audit::record(
						'slot.reconciled',
						'slot_load',
						$id,
						array(
							'booked' => (int) $row['booked'],
							'held'   => (int) $row['held'],
						),
						array(
							'booked' => $real[0],
							'held'   => $real[1],
						),
						'drift'
					);
					EventLog::record( 'slot.load', 'slot_load', $id );
					return true;
				}
			);
			if ( $repaired ) {
				$drift[ $id ] = array(
					'booked' => array( (int) $row['booked'], $real[0] ),
					'held'   => array( (int) $row['held'], $real[1] ),
				);
			}
		}
		if ( array() !== $drift && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'LogicWeft Dispatch repaired slot counters (slot-load id: stored and real): ' . (string) wp_json_encode( $drift ), array( 'source' => 'logicweft-dispatch' ) );
		}
		return $drift;
	}

	/**
	 * Booked orders per slot-load row for local dates [$from, $to].
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @return array<int, int>
	 */
	private static function booked_by_row( string $from, string $to ): array {
		$out  = array();
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'   => 'shop_order',
					'status' => 'any',
					'limit'  => 200,
					'paged'  => $page,
					'return' => 'objects',
				) + Orders::meta_args(
					array(
						'relation' => 'AND',
						array(
							'key'     => OrderMeta::SLOT_DATE,
							'value'   => array( $from, $to ),
							'compare' => 'BETWEEN',
							'type'    => 'DATE',
						),
						array(
							'key'   => OrderMeta::SLOT_BOOKED,
							'value' => 'yes',
						),
					)
				)
			);
			$orders = is_array( $orders ) ? $orders : array();
			$found  = count( $orders );
			foreach ( $orders as $order ) {
				if ( $order instanceof WC_Order ) {
					$load = (int) $order->get_meta( OrderMeta::LOAD_ID );
					if ( $load > 0 ) {
						$out[ $load ] = ( $out[ $load ] ?? 0 ) + 1;
					}
				}
			}
			++$page;
		} while ( 200 === $found );
		return $out;
	}

	/**
	 * Hold rows per slot-load row.
	 *
	 * @param int[] $ids Rows.
	 * @return array<int, int>
	 */
	private static function held_by_row( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
				$wpdb->prepare(
					'SELECT load_id, COUNT(*) AS n FROM %i WHERE load_id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') GROUP BY load_id', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One %d per id.
					array_merge( array( Tables::name( 'holds' ) ), $chunk )
				),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$out[ (int) $row['load_id'] ] = (int) $row['n'];
			}
		}
		return $out;
	}
}
