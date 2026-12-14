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
use WC_Countries;
use WC_Shipping_Zone;
use WC_Shipping_Zones;

/**
 * After the core's site checks: whether customers can choose a slot yet — WooCommerce shipping switched on, weekly
 * hours (active slot rules) for each method that is on, and each such method added to a WooCommerce shipping zone
 * (checkout offers only methods in the customer's zone). Plus, for information, whether WooCommerce's own Local
 * Pickup is on beside Dispatch pickup: orders picked up through it get no slot (D-006). A method only enters a zone
 * the owner chose (D-063): the wizard and the "Add to this zone" form suggest the zone of the store's own address.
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
		if ( ! self::shipping_enabled() ) {
			$checks[] = array(
				'id'   => 'shipping',
				'ok'   => false,
				'data' => array(),
			);
		}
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
	 * Names of the zones holding an enabled instance of a Dispatch method, or of another shipping method that
	 * `lwdispatch_method_of_rate` maps to it.
	 *
	 * @param Method $method Method.
	 * @return string[]
	 */
	public static function zones_with( Method $method ): array {
		$names = array();
		foreach ( self::zones() as $id => $name ) {
			if ( null !== self::instance_in( $id, $method ) || self::mapped_in( $id, $method ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Whether WooCommerce offers shipping at all: with "Disable shipping & shipping calculations" chosen under
	 * WooCommerce → Settings → General, checkout shows no shipping method, so no delivery or pickup either.
	 */
	public static function shipping_enabled(): bool {
		return ! function_exists( 'wc_shipping_enabled' ) || wc_shipping_enabled();
	}

	/**
	 * The methods that are on but in no shipping zone.
	 *
	 * @return Method[]
	 */
	public static function without_zone(): array {
		return array_values( array_filter( self::enabled(), static fn( Method $method ): bool => array() === self::zones_with( $method ) ) );
	}

	/**
	 * The zone of the store's own address (0 when no zone covers it).
	 */
	public static function store_zone_id(): int {
		if ( ! class_exists( WC_Shipping_Zones::class ) || ! function_exists( 'WC' ) ) {
			return 0;
		}
		$countries = WC()->countries;
		if ( ! $countries instanceof WC_Countries ) {
			return 0; // Before WooCommerce has loaded its countries.
		}
		$zone = WC_Shipping_Zones::get_zone_matching_package(
			array(
				'destination' => array(
					'country'  => $countries->get_base_country(),
					'state'    => $countries->get_base_state(),
					'postcode' => $countries->get_base_postcode(),
				),
			)
		);
		return (int) $zone->get_id();
	}

	/**
	 * The zone to suggest for the methods: the one that covers the store's address. "Locations not covered by your
	 * other zones" (0) is suggested only when the store has no other zone, as it then covers every address; null
	 * when the owner has zones and none covers the store.
	 */
	public static function suggested_zone(): ?int {
		$zone = self::store_zone_id();
		if ( 0 !== $zone ) {
			return $zone;
		}
		return 1 === count( self::zones() ) ? 0 : null;
	}

	/**
	 * The link to a zone's methods under WooCommerce → Settings → Shipping.
	 *
	 * @param int $zone_id Zone id.
	 */
	public static function zone_url( int $zone_id ): string {
		return admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . $zone_id );
	}

	/**
	 * The other shipping methods switched on in each zone: orders that use them get no slot, and checkout shows the
	 * slot picker only once the customer chooses Delivery or Pickup. A method `lwdispatch_method_of_rate` maps to
	 * delivery or pickup gets slots, so it counts as Dispatch's here.
	 *
	 * @param bool $with_dispatch Only the zones that hold a Dispatch method.
	 * @return array<int, array{name: string, methods: string[], url: string}> By zone id.
	 */
	public static function other_methods( bool $with_dispatch ): array {
		if ( ! class_exists( WC_Shipping_Zone::class ) ) {
			return array();
		}
		$out = array();
		foreach ( self::zones() as $id => $name ) {
			$ours   = false;
			$others = array();
			foreach ( ( new WC_Shipping_Zone( $id ) )->get_shipping_methods( true ) as $instance ) {
				if ( null !== Methods::of_instance( $instance ) ) {
					$ours = true;
					continue;
				}
				$title    = trim( wp_strip_all_tags( (string) $instance->get_title() ) );
				$others[] = '' === $title ? (string) $instance->get_method_title() : $title;
			}
			if ( array() !== $others && ( $ours || ! $with_dispatch ) ) {
				$out[ $id ] = array(
					'name'    => $name,
					'methods' => $others,
					'url'     => self::zone_url( $id ),
				);
			}
		}
		return $out;
	}

	/**
	 * Adds every method that is on and in no zone yet to a zone the owner chose. Returns the methods added.
	 *
	 * @param int $zone_id Zone id.
	 * @return Method[]
	 */
	public static function add_missing_to_zone( int $zone_id ): array {
		$added = array();
		foreach ( self::without_zone() as $method ) {
			if ( null !== self::add_to_zone( $zone_id, $method ) ) {
				$added[] = $method;
			}
		}
		return $added;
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
	 * Whether a zone holds an enabled instance of another shipping method that `lwdispatch_method_of_rate` maps to
	 * this method.
	 *
	 * @param int    $zone_id Zone.
	 * @param Method $method  Method.
	 */
	private static function mapped_in( int $zone_id, Method $method ): bool {
		if ( ! class_exists( WC_Shipping_Zone::class ) ) {
			return false;
		}
		foreach ( ( new WC_Shipping_Zone( $zone_id ) )->get_shipping_methods( true ) as $instance ) {
			$rate = Methods::of_instance( $instance );
			if ( null !== $rate && ! $rate->own && $method === $rate->method ) {
				return true;
			}
		}
		return false;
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
