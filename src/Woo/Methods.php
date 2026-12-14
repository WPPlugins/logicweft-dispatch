<?php
/**
 * Dispatch's shipping methods.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\RateMethod;
use LogicWeft\Dispatch\Settings\Settings;
use WC_Cart;
use WC_Order;
use WC_Order_Item_Shipping;
use WC_Shipping_Method;
use WC_Shipping_Rate;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * Registers `lwdispatch_delivery` and `lwdispatch_pickup` as WooCommerce shipping methods (owners add them to their
 * shipping zones) and decides which a cart may use: the method's setting is on, the cart is not a Plattivo food cart,
 * and `lwdispatch_methods_for_cart` keeps it.
 *
 * Pickup declares WooCommerce's `local-pickup` support (D-006): the block checkout lists it under its Pickup tab when
 * WooCommerce's own Local Pickup is on, as a normal rate otherwise; orders then hide the shipping address, and taxes
 * use the store's address.
 *
 * Another shipping method's rate gets slots too when `lwdispatch_method_of_rate` maps it to delivery or pickup
 * (D-068); `rate()` and the other `of_*()` lookups say which, and whether the rate is one of this plugin's own.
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
	 * This plugin's own method of a method id ("lwdispatch_pickup") or rate id ("lwdispatch_pickup:3"), or null.
	 *
	 * @param string $id Method or rate id.
	 */
	public static function own( string $id ): ?Method {
		$base = strtok( $id, ':' );
		return match ( $base ) {
			self::DELIVERY => Method::DELIVERY,
			self::PICKUP   => Method::PICKUP,
			default        => null,
		};
	}

	/**
	 * The fulfilment method of a shipping rate id, or null (a rate without slots).
	 *
	 * @param string $rate_id Rate id (e.g. "lwdispatch_pickup:3", "flat_rate:5") or this plugin's method id.
	 */
	public static function of_rate( string $rate_id ): ?Method {
		return self::rate( $rate_id )?->method;
	}

	/**
	 * The fulfilment method of a shipping rate id, and whether the rate is one of this plugin's own; null for a rate
	 * without slots. Another method's rate is looked up in the cart's calculated packages for its method and instance
	 * ids (the rate id's parts otherwise) and passed to `lwdispatch_method_of_rate`.
	 *
	 * @param string $rate_id Rate id.
	 */
	public static function rate( string $rate_id ): ?RateMethod {
		$own = self::own( $rate_id );
		if ( null !== $own ) {
			return new RateMethod( $own, true );
		}
		if ( '' === $rate_id ) {
			return null;
		}
		$rate = self::calculated_rate( $rate_id );
		if ( null !== $rate ) {
			return self::of_shipping_rate( $rate );
		}
		$parts = explode( ':', $rate_id, 2 );
		return self::foreign( $parts[0], $parts[1] ?? '', $rate_id );
	}

	/**
	 * The fulfilment method of a calculated shipping rate, or null.
	 *
	 * @param WC_Shipping_Rate $rate Rate.
	 */
	public static function of_shipping_rate( WC_Shipping_Rate $rate ): ?RateMethod {
		$own = self::own( (string) $rate->get_method_id() );
		if ( null !== $own ) {
			return new RateMethod( $own, true );
		}
		return self::foreign( (string) $rate->get_method_id(), (string) $rate->get_instance_id(), (string) $rate->get_id() );
	}

	/**
	 * The fulfilment method of an order's shipping line, or null. WooCommerce keeps no rate id on the line, so the
	 * filter gets an empty one.
	 *
	 * @param WC_Order_Item_Shipping $line Shipping line.
	 */
	public static function of_shipping_line( WC_Order_Item_Shipping $line ): ?RateMethod {
		$own = self::own( (string) $line->get_method_id() );
		if ( null !== $own ) {
			return new RateMethod( $own, true );
		}
		return self::foreign( (string) $line->get_method_id(), (string) $line->get_instance_id(), '' );
	}

	/**
	 * The fulfilment method of an order: its first shipping line that has one, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function of_order( WC_Order $order ): ?RateMethod {
		foreach ( $order->get_shipping_methods() as $line ) {
			$rate = self::of_shipping_line( $line );
			if ( null !== $rate ) {
				return $rate;
			}
		}
		return null;
	}

	/**
	 * The fulfilment method of a shipping method instance in a zone, or null.
	 *
	 * @param WC_Shipping_Method $instance Method instance.
	 */
	public static function of_instance( WC_Shipping_Method $instance ): ?RateMethod {
		$own = self::own( (string) $instance->id );
		if ( null !== $own ) {
			return new RateMethod( $own, true );
		}
		$instance_id = (string) $instance->instance_id;
		return self::foreign( (string) $instance->id, $instance_id, (string) $instance->id . ( '0' === $instance_id ? '' : ':' . $instance_id ) );
	}

	/**
	 * The other methods' rates in the cart's calculated packages that have slots: rate id => method value. The
	 * checkout picker reads it to know when to show.
	 *
	 * @return array<string, string>
	 */
	public static function mapped_rates(): array {
		$out = array();
		foreach ( self::packages() as $package ) {
			foreach ( (array) ( $package['rates'] ?? array() ) as $rate ) {
				if ( ! $rate instanceof WC_Shipping_Rate ) {
					continue;
				}
				$mapped = self::of_shipping_rate( $rate );
				if ( null !== $mapped && ! $mapped->own ) {
					$out[ (string) $rate->get_id() ] = $mapped->method->value;
				}
			}
		}
		return $out;
	}

	/**
	 * A filtered value read as a method: a Method or its value; anything else is null.
	 *
	 * @param mixed $value Filtered value.
	 */
	public static function filtered_method( $value ): ?Method {
		if ( $value instanceof Method ) {
			return $value;
		}
		return is_string( $value ) ? Method::tryFrom( $value ) : null;
	}

	/**
	 * Asks `lwdispatch_method_of_rate` whether another method's rate has slots.
	 *
	 * @param string $method_id   Shipping method id.
	 * @param string $instance_id Method instance id ("" or "0" when the method has none).
	 * @param string $rate_id     Rate id, or "" on an order's shipping line.
	 */
	private static function foreign( string $method_id, string $instance_id, string $rate_id ): ?RateMethod {
		if ( '' === $method_id || null !== self::own( $method_id ) ) {
			return null;
		}
		/**
		 * Whether another shipping method's rate takes delivery or pickup slots, as this plugin's own methods do:
		 * return `delivery` or `pickup` (or a Method), or null for none. The rate then gets the slot picker, the
		 * hold, capacity and the order's slot like an own rate, but not the store's delivery area, fee or minimum
		 * order: the other method decides its own area and price. Asked only for methods other than this plugin's.
		 *
		 * @since 1.4.0
		 * @param string|Method|null $method      Null.
		 * @param string             $method_id   Shipping method id (e.g. "flat_rate").
		 * @param string             $instance_id Method instance id in its shipping zone ("" or "0" when none).
		 * @param string             $rate_id     Rate id (e.g. "flat_rate:5"); "" on an order's shipping line.
		 */
		$filtered = apply_filters( 'lwdispatch_method_of_rate', null, $method_id, $instance_id, $rate_id ); // Hooks::METHOD_OF_RATE.
		$method   = self::filtered_method( $filtered );
		return null === $method ? null : new RateMethod( $method, false );
	}

	/**
	 * A rate in the cart's calculated packages, or null.
	 *
	 * @param string $rate_id Rate id.
	 */
	private static function calculated_rate( string $rate_id ): ?WC_Shipping_Rate {
		foreach ( self::packages() as $package ) {
			$rate = ( (array) ( $package['rates'] ?? array() ) )[ $rate_id ] ?? null;
			if ( $rate instanceof WC_Shipping_Rate ) {
				return $rate;
			}
		}
		return null;
	}

	/**
	 * The cart's calculated shipping packages (none before WooCommerce has loaded).
	 *
	 * @return array<int|string, mixed>
	 */
	private static function packages(): array {
		if ( ! function_exists( 'WC' ) || ! did_action( 'woocommerce_init' ) ) {
			return array();
		}
		return (array) WC()->shipping()->get_packages();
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
