<?php
/**
 * The Today board, the driver's list and the Slots screen.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Operator\Alerts\AlertList;
use WC_Order;

/**
 * Builds the `ops/today`, `ops/deliveries` and `ops/slots` responses (docs/rest.md): orders grouped under their slot
 * with its load, pauses and closures applied to the slots, alerts, the day's load and the next day's load.
 */
final class Board {

	/**
	 * The Today board for a store-local date.
	 *
	 * @param string $date Y-m-d.
	 * @return array<string, mixed>
	 */
	public static function today( string $date ): array {
		$slots  = self::with_pauses( Services::slots()->between( $date, $date ) );
		$groups = array();
		foreach ( $slots as $slot ) {
			$groups[ $slot->ref->to_string() ] = array(
				'slot'   => $slot,
				'orders' => array(),
			);
		}
		$counts = array_fill_keys( FulfilmentStatus::all(), 0 );
		foreach ( Orders::for_date( $date ) as $order ) {
			$own = OrderCards::order_slot( $order );
			if ( null === $own ) {
				continue;
			}
			$key = $own->ref->to_string();
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'slot'   => $own,
					'orders' => array(),
				);
			}
			$groups[ $key ]['orders'][] = $order;
			++$counts[ Orders::status( $order ) ];
		}
		uasort( $groups, static fn( array $a, array $b ): int => array( $a['slot']->ref->start, $a['slot']->ref->method->value ) <=> array( $b['slot']->ref->start, $b['slot']->ref->method->value ) );

		$out = array();
		foreach ( $groups as $group ) {
			$slot   = $group['slot'];
			$active = array_filter( $group['orders'], static fn( WC_Order $o ): bool => FulfilmentStatus::CANCELLED !== Orders::status( $o ) );
			$out[]  = array(
				'slot'   => OrderCards::slot( $slot ),
				'booked' => max( $slot->booked, count( $active ) ),
				'orders' => array_map( static fn( WC_Order $o ): array => OrderCards::card( $o, $slot ), $group['orders'] ),
			);
		}

		$tomorrow = Days::shift( $date, 1 );

		return array(
			'date'     => $date,
			'today'    => Days::today(),
			'timezone' => wp_timezone_string(),
			'slots'    => $out,
			'counts'   => $counts,
			'alerts'   => AlertList::for_user(),
			'load'     => self::load( $date ) + array( 'date' => $date ),
			'tomorrow' => self::load( $tomorrow ) + array( 'date' => $tomorrow ),
		);
	}

	/**
	 * Places booked and offered on one day, over every method.
	 *
	 * @param string $date Store-local date, Y-m-d.
	 * @return array{booked: int, capacity: int}
	 */
	private static function load( string $date ): array {
		$load = array(
			'booked'   => 0,
			'capacity' => 0,
		);
		foreach ( Services::slots()->between( $date, $date ) as $slot ) {
			$load['booked']   += $slot->booked;
			$load['capacity'] += $slot->capacity;
		}
		return $load;
	}

	/**
	 * A day's delivery orders in slot order, for the driver.
	 *
	 * @param string $date    Y-m-d.
	 * @param int    $user_id The user viewing the list (0 when none).
	 * @return array<string, mixed>
	 */
	public static function deliveries( string $date, int $user_id = 0 ): array {
		$orders = array_values( array_filter( Orders::for_date( $date, Method::DELIVERY ), static fn( WC_Order $o ): bool => FulfilmentStatus::CANCELLED !== Orders::status( $o ) ) );
		$cards  = array_map( static fn( WC_Order $o ): array => OrderCards::card( $o ), $orders );

		/**
		 * The delivery cards a user sees on the Deliveries screen, in slot order. Every delivery of the day by
		 * default; return fewer to show the user only some.
		 *
		 * @since 0.3.0
		 * @param array<int, array<string, mixed>> $cards   OrderCards (docs/rest.md).
		 * @param int                              $user_id The user viewing the list.
		 * @param string                           $date    The store-local date (Y-m-d).
		 */
		$cards = apply_filters( 'lwdispatch_deliveries', $cards, $user_id, $date ); // Hooks::DELIVERIES.
		return array(
			'date'     => $date,
			'today'    => Days::today(),
			'timezone' => wp_timezone_string(),
			'orders'   => array_values( array_filter( (array) $cards, 'is_array' ) ),
		);
	}

	/**
	 * Load per day and method from a date, with the pauses and closures that have not ended.
	 *
	 * @param string $from Y-m-d.
	 * @param int    $days Days.
	 * @return array<string, mixed>
	 */
	public static function slots( string $from, int $days ): array {
		$to    = Days::shift( $from, max( 0, $days - 1 ) );
		$slots = self::with_pauses( Services::slots()->between( $from, $to ) );
		$out   = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$date         = Days::shift( $from, $i );
			$out[ $date ] = array(
				'date'    => $date,
				'methods' => array(
					Method::DELIVERY->value => array(),
					Method::PICKUP->value   => array(),
				),
			);
		}
		foreach ( $slots as $slot ) {
			if ( isset( $out[ $slot->local_date ] ) ) {
				$out[ $slot->local_date ]['methods'][ $slot->ref->method->value ][] = OrderCards::slot( $slot );
			}
		}
		return array(
			'from'     => $from,
			'today'    => Days::today(),
			'timezone' => wp_timezone_string(),
			'days'     => array_values( $out ),
			'pauses'   => array_map( array( self::class, 'pause' ), Services::pauses()->current( gmdate( 'Y-m-d H:i:s' ) ) ),
		);
	}

	/**
	 * A pause row for REST, times in the store's offset.
	 *
	 * @param array{id: int, method: string, kind: string, starts_at: string, ends_at: string, reason: string, version: int} $row Row.
	 * @return array<string, mixed>
	 */
	public static function pause( array $row ): array {
		$utc  = new DateTimeZone( 'UTC' );
		$zone = Days::timezone();
		return array(
			'id'        => $row['id'],
			'method'    => $row['method'],
			'kind'      => $row['kind'],
			'starts_at' => ( new DateTimeImmutable( $row['starts_at'], $utc ) )->setTimezone( $zone )->format( DATE_ATOM ),
			'ends_at'   => ( new DateTimeImmutable( $row['ends_at'], $utc ) )->setTimezone( $zone )->format( DATE_ATOM ),
			'reason'    => $row['reason'],
			'version'   => $row['version'],
		);
	}

	/**
	 * Slots with the pauses and closures that cover their start applied.
	 *
	 * @param Slot[] $slots Slots.
	 * @return Slot[]
	 */
	public static function with_pauses( array $slots ): array {
		if ( array() === $slots ) {
			return $slots;
		}
		$rows = Services::pauses()->current( gmdate( 'Y-m-d H:i:s' ) );
		if ( array() === $rows ) {
			return $slots;
		}
		$utc = new DateTimeZone( 'UTC' );
		return array_map(
			static function ( Slot $slot ) use ( $rows, $utc ): Slot {
				$start = $slot->ref->start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
				foreach ( $rows as $row ) {
					if ( ( '' === $row['method'] || $row['method'] === $slot->ref->method->value ) && $row['starts_at'] <= $start && $start < $row['ends_at'] ) {
						return $slot->blocked_as( 'closed' === $row['kind'] ? Slot::CLOSED : Slot::PAUSED );
					}
				}
				return $slot;
			},
			$slots
		);
	}
}
