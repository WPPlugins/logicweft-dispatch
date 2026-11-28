<?php
/**
 * The store's own readiness checks and the shipping zones the methods live in.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Slots\SlotRuleRepository;
use LogicWeft\Dispatch\Woo\Methods;
use WC_Shipping_Zone;
use WC_Shipping_Zones;

/**
 * After the core's site checks: whether customers can choose a slot yet — weekly hours (active slot rules) for each
 * method that is on, and each such method added to a WooCommerce shipping zone (checkout offers only methods in the
 * customer's zone). Plus, for information, whether WooCommerce's own Local Pickup is on beside Dispatch pickup:
 * orders picked up through it get no slot (D-006).
 */
final class Checks {

	/**
	 * The checks, in the core's Readiness shape.
	 *
	 * @return array<int, array{id: string, ok: bool|null, data: array<string, mixed>}>
	 */
	public static function store(): array {
		$checks = array();
		$rules  = new SlotRuleRepository();
		foreach ( self::enabled() as $method ) {
			$count    = count( $rules->active( $method ) );
			$checks[] = array(
				'id'   => 'hours_' . $method->value,
				'ok'   => $count > 0,
				'data' => array( 'count' => $count ),
			);
			$zones    = self::zones_with( $method );
			$checks[] = array(
				'id'   => 'zone_' . $method->value,
				'ok'   => array() !== $zones,
				'data' => array( 'zones' => implode( ', ', $zones ) ),
			);
		}
		if ( array() === self::enabled() ) {
			$checks[] = array(
				'id'   => 'methods',
				'ok'   => false,
				'data' => array(),
			);
		}
		$checks[] = array(
			'id'   => 'wc_pickup',
			'ok'   => null,
			'data' => array( 'state' => self::woocommerce_pickup_on() ? 'on' : 'off' ),
		);
		return $checks;
	}

	/**
	 * The methods switched on in the settings.
	 *
	 * @return Method[]
	 */
	public static function enabled(): array {
		$out = array();
		if ( true === Settings::get( Settings::DELIVERY_ENABLED ) ) {
			$out[] = Method::DELIVERY;
		}
		if ( true === Settings::get( Settings::PICKUP_ENABLED ) ) {
			$out[] = Method::PICKUP;
		}
		return $out;
	}

	/**
	 * WooCommerce's shipping zones: id => name, "Locations not covered by your other zones" (0) last.
	 *
	 * @return array<int, string>
	 */
	public static function zones(): array {
		if ( ! class_exists( WC_Shipping_Zones::class ) ) {
			return array();
		}
		$out = array();
		foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $zone ) {
			$out[ (int) $zone['id'] ] = (string) $zone['zone_name'];
		}
		$out[0] = __( 'Locations not covered by your other zones', 'logicweft-dispatch' );
		return $out;
	}

	/**
	 * Names of the zones holding an enabled instance of a Dispatch method.
	 *
	 * @param Method $method Method.
	 * @return string[]
	 */
	public static function zones_with( Method $method ): array {
		$names = array();
		foreach ( self::zones() as $id => $name ) {
			if ( null !== self::instance_in( $id, $method ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Adds a method to a zone unless the zone has it already. Returns the instance id, or null when WooCommerce's
	 * shipping is not loaded.
	 *
	 * @param int    $zone_id Zone id (0 = locations not covered by other zones).
	 * @param Method $method  Method.
	 */
	public static function add_to_zone( int $zone_id, Method $method ): ?int {
		if ( ! class_exists( WC_Shipping_Zone::class ) ) {
			return null;
		}
		$existing = self::instance_in( $zone_id, $method );
		if ( null !== $existing ) {
			return $existing;
		}
		$instance = ( new WC_Shipping_Zone( $zone_id ) )->add_shipping_method( self::method_id( $method ) );
		return $instance > 0 ? (int) $instance : null;
	}

	/**
	 * The enabled instance of a method in a zone, or null.
	 *
	 * @param int    $zone_id Zone id.
	 * @param Method $method  Method.
	 */
	private static function instance_in( int $zone_id, Method $method ): ?int {
		if ( ! class_exists( WC_Shipping_Zone::class ) ) {
			return null;
		}
		foreach ( ( new WC_Shipping_Zone( $zone_id ) )->get_shipping_methods( true ) as $instance ) {
			if ( self::method_id( $method ) === $instance->id ) {
				return (int) $instance->instance_id;
			}
		}
		return null;
	}

	/**
	 * The shipping method id of a Dispatch method.
	 *
	 * @param Method $method Method.
	 */
	private static function method_id( Method $method ): string {
		return Method::DELIVERY === $method ? Methods::DELIVERY : Methods::PICKUP;
	}

	/**
	 * Whether WooCommerce's own Local Pickup is on with at least one place enabled (read from WooCommerce 11.3's
	 * Blocks\Shipping\ShippingController: options `woocommerce_pickup_location_settings` and
	 * `pickup_location_pickup_locations`).
	 */
	public static function woocommerce_pickup_on(): bool {
		$settings = get_option( 'woocommerce_pickup_location_settings', array() );
		if ( ! is_array( $settings ) || 'yes' !== ( $settings['enabled'] ?? 'no' ) ) {
			return false;
		}
		foreach ( (array) get_option( 'pickup_location_pickup_locations', array() ) as $location ) {
			if ( is_array( $location ) && function_exists( 'wc_string_to_bool' ) && wc_string_to_bool( $location['enabled'] ?? false ) ) {
				return true;
			}
		}
		return false;
	}
}
