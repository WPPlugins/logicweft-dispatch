<?php
/**
 * Starting values for each store type.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Settings\Settings;

/**
 * The setup wizard's presets (docs/spec.md "Settings", `store_type`): for a grocery, bakery, florist, butcher,
 * meal-prep kitchen or another store, the methods it usually offers, their lead times, same-day cut-offs and how
 * far ahead customers may book, and one weekly window per method (days, opening and closing time, slot length,
 * places per slot). They only fill the wizard's forms; the owner changes any of it there or later. Pure data.
 */
final class Presets {

	/**
	 * Settings keys a preset sets.
	 */
	public const SETTINGS = array(
		Settings::DELIVERY_ENABLED,
		Settings::PICKUP_ENABLED,
		Settings::DELIVERY_LEAD_MINUTES,
		Settings::PICKUP_LEAD_MINUTES,
		Settings::DELIVERY_CUTOFF,
		Settings::PICKUP_CUTOFF,
		Settings::DAYS_AHEAD,
		Settings::DEFAULT_SLOT_MINUTES,
		Settings::DEFAULT_CAPACITY,
	);

	/**
	 * Every preset: settings and a weekly window per method.
	 *
	 * @return array<string, array{settings: array<string, mixed>, hours: array<string, array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int}>}>
	 */
	public static function all(): array {
		return array(
			'grocery'   => self::preset(
				array( true, true, 180, 60, '16:00', '', 7 ),
				self::window( array( 1, 2, 3, 4, 5, 6 ), '10:00', '20:00', 60, 8 ),
				self::window( array( 1, 2, 3, 4, 5, 6, 7 ), '09:00', '20:00', 60, 10 )
			),
			'bakery'    => self::preset(
				array( true, true, 720, 720, '', '', 14 ),
				self::window( array( 2, 3, 4, 5, 6 ), '08:00', '12:00', 60, 6 ),
				self::window( array( 2, 3, 4, 5, 6, 7 ), '07:30', '13:30', 30, 8 )
			),
			'florist'   => self::preset(
				array( true, true, 180, 120, '13:00', '', 30 ),
				self::window( array( 1, 2, 3, 4, 5, 6 ), '09:00', '17:00', 120, 6 ),
				self::window( array( 1, 2, 3, 4, 5, 6 ), '09:00', '17:00', 60, 4 )
			),
			'butcher'   => self::preset(
				array( true, true, 240, 120, '12:00', '', 7 ),
				self::window( array( 2, 3, 4, 5, 6 ), '10:00', '18:00', 120, 6 ),
				self::window( array( 2, 3, 4, 5, 6 ), '08:00', '17:00', 60, 6 )
			),
			'meal_prep' => self::preset(
				array( true, true, 2880, 2880, '', '', 14 ),
				self::window( array( 3, 7 ), '16:00', '20:00', 120, 20 ),
				self::window( array( 7 ), '12:00', '16:00', 60, 15 )
			),
			'other'     => self::preset(
				array( true, true, 120, 60, '14:00', '', 7 ),
				self::window( array( 1, 2, 3, 4, 5, 6 ), '10:00', '18:00', 60, 10 ),
				self::window( array( 1, 2, 3, 4, 5, 6 ), '09:00', '17:00', 60, 10 )
			),
		);
	}

	/**
	 * One store type's preset; "other" for an unknown type.
	 *
	 * @param string $type Store type.
	 * @return array{settings: array<string, mixed>, hours: array<string, array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int}>}
	 */
	public static function for_type( string $type ): array {
		$all = self::all();
		return $all[ $type ] ?? $all['other'];
	}

	/**
	 * A preset's weekly window for one method.
	 *
	 * @param string $type   Store type.
	 * @param Method $method Method.
	 * @return array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int}
	 */
	public static function hours( string $type, Method $method ): array {
		return self::for_type( $type )['hours'][ $method->value ];
	}

	/**
	 * Builds a preset.
	 *
	 * @param array{0: bool, 1: bool, 2: int, 3: int, 4: string, 5: string, 6: int}               $s        Delivery on, pickup on, delivery lead, pickup lead, delivery cut-off, pickup cut-off, days ahead.
	 * @param array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int} $delivery Delivery window.
	 * @param array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int} $pickup   Pickup window.
	 * @return array{settings: array<string, mixed>, hours: array<string, array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int}>}
	 */
	private static function preset( array $s, array $delivery, array $pickup ): array {
		return array(
			'settings' => array(
				Settings::DELIVERY_ENABLED      => $s[0],
				Settings::PICKUP_ENABLED        => $s[1],
				Settings::DELIVERY_LEAD_MINUTES => $s[2],
				Settings::PICKUP_LEAD_MINUTES   => $s[3],
				Settings::DELIVERY_CUTOFF       => $s[4],
				Settings::PICKUP_CUTOFF         => $s[5],
				Settings::DAYS_AHEAD            => $s[6],
				Settings::DEFAULT_SLOT_MINUTES  => $delivery['slot_minutes'],
				Settings::DEFAULT_CAPACITY      => $delivery['capacity'],
			),
			'hours'    => array(
				Method::DELIVERY->value => $delivery,
				Method::PICKUP->value   => $pickup,
			),
		);
	}

	/**
	 * A weekly window.
	 *
	 * @param int[]  $days         ISO weekdays.
	 * @param string $opens        Opening time.
	 * @param string $closes       Closing time.
	 * @param int    $slot_minutes Slot length.
	 * @param int    $capacity     Places per slot.
	 * @return array{days: int[], opens: string, closes: string, slot_minutes: int, capacity: int}
	 */
	private static function window( array $days, string $opens, string $closes, int $slot_minutes, int $capacity ): array {
		return array(
			'days'         => $days,
			'opens'        => $opens,
			'closes'       => $closes,
			'slot_minutes' => $slot_minutes,
			'capacity'     => $capacity,
		);
	}
}
