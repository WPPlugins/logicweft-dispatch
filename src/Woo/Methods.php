<?php
/**
 * Dispatch's shipping methods.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Settings\Settings;
use WC_Cart;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * Registers `lwdispatch_delivery` and `lwdispatch_pickup` as WooCommerce shipping methods (owners add them to their
 * shipping zones) and decides which a cart may use: the method's setting is on, the cart is not a Plattivo food cart,
 * and `lwdispatch_methods_for_cart` keeps it.
 *
 * Pickup declares WooCommerce's `local-pickup` support (D-006): the block checkout lists it under its Pickup tab when
 * WooCommerce's own Local Pickup is on, as a normal rate otherwise; orders then hide the shipping address, and taxes
 * use the store's address.
 */
final class Methods {

	public const DELIVERY = 'lwdispatch_delivery';
	public const PICKUP   = 'lwdispatch_pickup';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_shipping_methods', array( self::class, 'shipping_methods' ) );
		add_filter( 'woocommerce_local_pickup_methods', array( self::class, 'local_pickup_methods' ) );
	}

	/**
	 * Adds the two methods.
	 *
	 * @param array<string, string> $methods Method id => class.
	 * @return array<string, string>
	 */
	public static function shipping_methods( $methods ): array {
		$methods                   = (array) $methods;
		$methods[ self::DELIVERY ] = DeliveryMethod::class;
		$methods[ self::PICKUP ]   = PickupMethod::class;
		return $methods;
	}

	/**
	 * Pickup taxes at the store's address, like WooCommerce's own pickup.
	 *
	 * @param string[] $methods Method ids.
	 * @return string[]
	 */
	public static function local_pickup_methods( $methods ): array {
		$methods   = (array) $methods;
		$methods[] = self::PICKUP;
		return array_values( array_unique( $methods ) );
	}

	/**
	 * The Dispatch method of a shipping rate's method id, or null.
	 *
	 * @param string $method_id Rate method id (e.g. "lwdispatch_pickup", or a rate id "lwdispatch_pickup:3").
	 */
	public static function of_rate( string $method_id ): ?Method {
		$base = strtok( $method_id, ':' );
		return match ( $base ) {
			self::DELIVERY => Method::DELIVERY,
			self::PICKUP   => Method::PICKUP,
			default        => null,
		};
	}

	/**
	 * The methods a cart may use (values of Method).
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return string[]
	 */
	public static function for_cart( ?WC_Cart $cart ): array {
		if ( Plattivo::cart( $cart ) ) {
			return array();
		}
		$methods = array();
		if ( Settings::get( Settings::DELIVERY_ENABLED ) ) {
			$methods[] = Method::DELIVERY->value;
		}
		if ( Settings::get( Settings::PICKUP_ENABLED ) ) {
			$methods[] = Method::PICKUP->value;
		}
		if ( null === $cart ) {
			return $methods;
		}
		/**
		 * The methods a cart may use.
		 *
		 * @since 0.1.0
		 * @param string[] $methods `delivery`, `pickup`.
		 * @param WC_Cart  $cart    Cart.
		 */
		$filtered = (array) apply_filters( 'lwdispatch_methods_for_cart', $methods, $cart ); // Hooks::METHODS_FOR_CART.
		return array_values( array_intersect( $methods, array_map( 'strval', $filtered ) ) );
	}

	/**
	 * Whether a package meets the minimum order for delivery.
	 *
	 * @param array<string, mixed> $package Package.
	 */
	public static function meets_minimum( array $package ): bool {
		$minimum = (string) Settings::get( Settings::MIN_ORDER );
		try {
			$min = Money::of( '' === $minimum ? '0' : $minimum );
			$has = Money::of( wc_format_decimal( (string) ( $package['contents_cost'] ?? '0' ), 4 ) );
		} catch ( \Throwable $e ) {
			return true;
		}
		return $has->compare( $min ) >= 0;
	}

	/**
	 * The store's address on one line.
	 */
	public static function store_address(): string {
		$countries = WC()->countries;
		$address   = $countries->get_formatted_address(
			array(
				'address_1' => $countries->get_base_address(),
				'address_2' => $countries->get_base_address_2(),
				'city'      => $countries->get_base_city(),
				'state'     => $countries->get_base_state(),
				'postcode'  => $countries->get_base_postcode(),
				'country'   => $countries->get_base_country(),
			),
			', '
		);
		return wp_strip_all_tags( $address );
	}
}
