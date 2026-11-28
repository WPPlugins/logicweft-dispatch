<?php
/**
 * Which slips and pick lists were printed.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Printing;

use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Operator\Events;

/**
 * A browser cannot tell a page whether the printer printed (D-012), so staff confirm and the app marks it: a packing
 * slip on its order (`_lwdispatch_printed_slip`), a pick list per date and slot in one small option that keeps the
 * last KEEP_DAYS days. Unprinted slips show "Print again" on the Today board.
 */
final class PrintMarks {

	public const OPTION = 'lwdispatch_printed_picklists';

	public const KEEP_DAYS = 14;

	/**
	 * Marks orders' slips printed now and returns the ids marked.
	 *
	 * @param int[] $ids Order ids.
	 * @return int[]
	 */
	public static function slips( array $ids ): array {
		$done = array();
		$now  = gmdate( 'Y-m-d H:i:s' );
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$order = Orders::get( $id );
			if ( null === $order || null === Orders::method( $order ) ) {
				continue;
			}
			$order->update_meta_data( OrderMeta::PRINTED_SLIP, $now );
			$order->save();
			$done[] = $id;
			Events::record( 'order.printed', 'order', $id, array( 'kind' => 'slip' ) );
		}
		return $done;
	}

	/**
	 * The key of a pick list.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot Slot reference, or "" for the whole day.
	 */
	public static function key( string $date, string $slot ): string {
		return $date . '|' . ( '' === $slot ? 'all' : $slot );
	}

	/**
	 * Marks a pick list printed now.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot Slot reference or "".
	 */
	public static function picklist( string $date, string $slot ): string {
		$marks = self::all();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$keep  = Days::shift( Days::today(), -self::KEEP_DAYS );
		$marks = array_filter( $marks, static fn( string $key ): bool => substr( $key, 0, 10 ) >= $keep, ARRAY_FILTER_USE_KEY );

		$marks[ self::key( $date, $slot ) ] = $now;
		update_option( self::OPTION, $marks, false );
		Events::record( 'picklist.printed', 'picklist', null, array( 'date' => $date ) );
		return $now;
	}

	/**
	 * When a pick list was last marked printed (UTC), or null.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot Slot reference or "".
	 */
	public static function picklist_printed( string $date, string $slot ): ?string {
		return self::all()[ self::key( $date, $slot ) ] ?? null;
	}

	/**
	 * Every mark.
	 *
	 * @return array<string, string>
	 */
	private static function all(): array {
		$marks = get_option( self::OPTION, array() );
		return is_array( $marks ) ? array_filter( $marks, 'is_string' ) : array();
	}
}
