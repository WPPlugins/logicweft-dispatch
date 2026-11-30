<?php
/**
 * Public slot routes.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Checkout\Availability;
use LogicWeft\Dispatch\Checkout\CartSession;
use LogicWeft\Dispatch\Checkout\Selection;
use LogicWeft\Dispatch\Domain\Hold;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Woo\CustomerPoint;
use LogicWeft\Dispatch\Woo\Methods;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET public/slots` (availability for the picker, read only) and `POST public/hold` (the classic checkout's slot
 * choice and "Use my location"; public nonce, rate limited). Both work on the visitor's WooCommerce cart session;
 * the block checkout uses the Store API update callback with the same Selection service. Responses are not cached.
 */
final class PublicSlotsController {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/slots',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'slots' ),
				'permission_callback' => '__return_true', // Public, read only: the slots a store offers.
				'args'                => Input::rest_args(
					array(
						'method' => array(
							'type'     => 'key',
							'enum'     => Method::values(),
							'required' => true,
						),
						'from'   => array(
							'type' => 'text',
							'max'  => 10,
						),
						'days'   => array(
							'type' => 'int',
							'min'  => 1,
							'max'  => 61,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/hold',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'hold' ),
				'permission_callback' => Permissions::public_nonce(),
				'args'                => Input::rest_args(
					array(
						'ref'   => array(
							'type' => 'text',
							'max'  => 40,
						),
						'point' => array(
							'type' => 'text',
							'max'  => 40,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET public/slots?method&from&days`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function slots( WP_REST_Request $request ): WP_REST_Response {
		self::load_cart();
		$method = Method::from( (string) $request->get_param( 'method' ) );
		$days   = (int) ( $request->get_param( 'days' ) ?? max( 1, (int) Settings::get( Settings::DAYS_AHEAD ) + 1 ) );
		$from   = (string) ( $request->get_param( 'from' ) ?? '' );
		$cart   = WC()->cart;
		$hold   = ( new Selection() )->hold();
		$out    = array();
		if ( in_array( $method->value, Methods::for_cart( $cart ), true ) ) {
			foreach ( ( new Availability() )->days( $method, $days, null === $hold ? null : $hold->load_id, $cart ) as $day ) {
				if ( '' === $from || $day['date'] >= $from ) {
					$out[] = $day;
				}
			}
		}
		return self::no_cache(
			new WP_REST_Response(
				array(
					'timezone' => wp_timezone_string(),
					'now'      => Clock::now()->setTimezone( wp_timezone() )->format( DATE_ATOM ),
					'method'   => $method->value,
					'days'     => $out,
					'hold'     => self::hold_shape( $hold ),
				)
			)
		);
	}

	/**
	 * `POST public/hold` with `{ ref }` (empty to clear) and/or `{ point }`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function hold( WP_REST_Request $request ) {
		$allowed = PublicRateLimit::hit( 'hold', PublicRateLimit::remote_address() );
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		self::load_cart();
		if ( null !== $request->get_param( 'point' ) ) {
			$point = (string) $request->get_param( 'point' );
			if ( ! CustomerPoint::set( '' === $point ? null : $point ) ) {
				return new WP_Error( 'lwdispatch_bad_point', __( 'Your location could not be read. Try again.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
			}
		}
		$selection = new Selection();
		$ref       = $request->get_param( 'ref' );
		if ( null !== $ref ) {
			if ( '' === (string) $ref ) {
				$selection->clear();
			} else {
				$hold = $selection->select( (string) $ref, WC()->cart );
				if ( $hold instanceof WP_Error ) {
					return $hold;
				}
			}
		}
		return self::no_cache( new WP_REST_Response( array( 'hold' => self::hold_shape( $selection->hold() ) ) ) );
	}

	/**
	 * `{ ref, expires_at }` of the cart's hold, or null.
	 *
	 * @param Hold|null $hold Hold.
	 * @return array{ref: string, expires_at: string}|null
	 */
	private static function hold_shape( ?Hold $hold ): ?array {
		$ref = CartSession::slot();
		if ( null === $hold || null === $ref ) {
			return null;
		}
		return array(
			'ref'        => $ref->to_string(),
			'expires_at' => $hold->expires_at->setTimezone( wp_timezone() )->format( DATE_ATOM ),
		);
	}

	/**
	 * Loads WooCommerce's session and cart for a REST request.
	 */
	private static function load_cart(): void {
		if ( function_exists( 'wc_load_cart' ) && ( null === WC()->session || null === WC()->cart ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Adds no-cache headers.
	 *
	 * @param WP_REST_Response $response Response.
	 */
	private static function no_cache( WP_REST_Response $response ): WP_REST_Response {
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}
}
