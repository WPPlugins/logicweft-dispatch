<?php
/**
 * Block checkout: Store API extension.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;
use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Woo\Areas;
use LogicWeft\Dispatch\Woo\CustomerPoint;
use LogicWeft\Dispatch\Woo\Methods;
use LogicWeft\Dispatch\Woo\Plattivo;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Order;
use WP_Error;
use WP_REST_Request;

/**
 * The block checkout's slot picker talks to WooCommerce's Store API (namespace `lwdispatch`), as Plattivo's
 * StoreApiExtension does:
 *
 * - cart data: the cart's methods, chosen method, chosen slot and hold, whether a location is needed, and the other
 *   methods' rates that have slots (rate id => method, from `lwdispatch_method_of_rate`);
 * - `POST cart/extensions` with `{ action: select|clear|point, ref?, point? }`: the same Selection service as the
 *   classic checkout and `POST public/hold` (a full slot answers 409 `lwdispatch_slot_full`);
 * - checkout data `{ slot }` (optional, the session's choice otherwise) and, on
 *   `woocommerce_store_api_checkout_update_order_from_request`, the shared validation and the hold handed to the
 *   order. A full slot stops checkout with "That slot has just filled up. Please choose another time."
 */
final class StoreApi {

	public const NAMESPACE = 'lwdispatch';

	/**
	 * Hooks, once the Store API has loaded.
	 */
	public static function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( self::class, 'register_data' ) );
		}
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'order' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'processed' ) );
	}

	/**
	 * Registers the endpoint data and the update callback.
	 */
	public static function register_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( self::class, 'cart_data' ),
				'schema_callback' => array( self::class, 'cart_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CheckoutSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'schema_callback' => array( self::class, 'checkout_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( self::class, 'update' ),
			)
		);
	}

	/**
	 * Cart data for the picker.
	 *
	 * @return array<string, mixed>
	 */
	public static function cart_data(): array {
		$cart   = WC()->cart;
		$hold   = ( new Selection() )->hold();
		$chosen = CartSession::chosen_method();
		$ref    = CartSession::slot();
		return array(
			'methods'     => Methods::for_cart( $cart ),
			'method'      => null === $chosen ? null : $chosen->value,
			'slot'        => null === $ref ? null : $ref->to_string(),
			'hold'        => null === $hold || null === $ref ? null : array(
				'ref'        => $ref->to_string(),
				'expires_at' => $hold->expires_at->setTimezone( wp_timezone() )->format( DATE_ATOM ),
			),
			'needs_point' => Areas::current()->needs_point(),
			'has_point'   => null !== CustomerPoint::get(),
			'skip'        => Plattivo::cart( $cart ),
			'rates'       => (object) Methods::mapped_rates(),
		);
	}

	/**
	 * Schema of the cart data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function cart_schema(): array {
		$readonly = static fn( array $type ): array => array(
			'type'     => $type,
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		return array(
			'methods'     => $readonly( array( 'array' ) ) + array( 'items' => array( 'type' => 'string' ) ),
			'method'      => $readonly( array( 'string', 'null' ) ),
			'slot'        => $readonly( array( 'string', 'null' ) ),
			'hold'        => $readonly( array( 'object', 'null' ) ),
			'needs_point' => $readonly( array( 'boolean' ) ),
			'has_point'   => $readonly( array( 'boolean' ) ),
			'skip'        => $readonly( array( 'boolean' ) ),
			'rates'       => $readonly( array( 'object' ) ) + array( 'additionalProperties' => array( 'type' => 'string' ) ),
		);
	}

	/**
	 * Schema of the checkout data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function checkout_schema(): array {
		return array(
			'slot' => array(
				'description' => __( 'Chosen slot reference, e.g. delivery:2026-12-08T10:00:00Z.', 'logicweft-dispatch' ),
				'type'        => array( 'string', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'pattern'     => '^(delivery|pickup):\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:00Z$',
			),
		);
	}

	/**
	 * `POST cart/extensions` (namespace lwdispatch).
	 *
	 * @param mixed $data `{ action, ref?, point? }`.
	 * @throws RouteException When the slot is full or a value is invalid.
	 */
	public static function update( $data ): void {
		$data   = is_array( $data ) ? $data : array();
		$action = sanitize_key( (string) ( $data['action'] ?? '' ) );
		if ( 'clear' === $action ) {
			( new Selection() )->clear();
			return;
		}
		if ( 'point' === $action ) {
			$point = sanitize_text_field( (string) ( $data['point'] ?? '' ) );
			if ( ! CustomerPoint::set( '' === $point ? null : $point ) ) {
				throw new RouteException( 'lwdispatch_bad_point', esc_html__( 'Your location could not be read. Try again.', 'logicweft-dispatch' ), 400 );
			}
			return;
		}
		if ( 'select' !== $action ) {
			throw new RouteException( 'lwdispatch_bad_action', esc_html__( 'Unknown action.', 'logicweft-dispatch' ), 400 );
		}
		$result = ( new Selection() )->select( sanitize_text_field( (string) ( $data['ref'] ?? '' ) ), WC()->cart );
		if ( $result instanceof WP_Error ) {
			self::fail( $result );
		}
	}

	/**
	 * Checkout: validates the slot and hands the hold to the order.
	 *
	 * @param WC_Order|mixed        $order   Order.
	 * @param WP_REST_Request|mixed $request Request.
	 * @throws RouteException When the slot is missing, invalid or full.
	 */
	public static function order( $order, $request ): void {
		if ( ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request || isset( $request->get_url_params()['id'] ) ) {
			return; // Paying again for a placed order keeps its slot.
		}
		$extensions = (array) $request->get_param( 'extensions' );
		$posted     = (array) ( $extensions[ self::NAMESPACE ] ?? array() );
		$ref        = isset( $posted['slot'] ) && is_string( $posted['slot'] ) ? sanitize_text_field( $posted['slot'] ) : null;
		$slot       = ( new Selection() )->validate(
			WC()->cart,
			$ref,
			Methods::of_order( $order ),
			array(
				'country'  => $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country(),
				'postcode' => $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
			)
		);
		if ( $slot instanceof WP_Error ) {
			self::fail( $slot );
		}
		if ( ! $slot instanceof Slot ) {
			return;
		}
		if ( 0 === (int) $order->get_id() ) {
			$order->save();
		}
		$placed = ( new Selection() )->place( $order, $slot );
		if ( $placed instanceof WP_Error ) {
			self::fail( $placed );
		}
		CartSession::set_slot( $slot->ref );
	}

	/**
	 * The order is placed: forget the cart's choice.
	 *
	 * @param WC_Order|mixed $order Order.
	 */
	public static function processed( $order ): void {
		if ( $order instanceof WC_Order && null !== OrderSlots::ref( $order ) ) {
			CartSession::set_slot( null );
		}
	}

	/**
	 * Throws a WP_Error as a Store API error.
	 *
	 * @param WP_Error $error Error.
	 * @throws RouteException Always.
	 */
	private static function fail( WP_Error $error ): void {
		$data = (array) $error->get_error_data();
		throw new RouteException( esc_html( (string) $error->get_error_code() ), esc_html( $error->get_error_message() ), (int) ( $data['status'] ?? 400 ) );
	}
}
