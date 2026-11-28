<?php
/**
 * The delivery-area route.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Area\InvalidData;
use LogicWeft\Dispatch\Area\StoreArea;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/PUT admin/area` (capability lwdispatch_manage_settings): the store's one delivery area, stored as settings
 * (docs/decisions.md D-004): `{ type, postcodes, radius_km, store_point, fee, min_order, version, currency }`.
 * The version is a hash of the stored values. A write validates every field (StoreArea::from_array) and returns
 * `400 lwdispatch_invalid` with `data.errors` (`postcodes.3` for a list entry) or `409 lwdispatch_conflict`.
 */
final class AdminAreaController {

	/**
	 * Hooks the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		$perm = Permissions::capability( Roles::CAP_MANAGE_SETTINGS );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/area',
			array(
				AdminResponses::route( 'GET', array( self::class, 'get' ), $perm ),
				AdminResponses::route(
					'PUT',
					array( self::class, 'save' ),
					$perm,
					Input::rest_args(
						array(
							'type'        => array(
								'type'     => 'key',
								'enum'     => array( StoreArea::TYPE_POSTCODE, StoreArea::TYPE_RADIUS ),
								'required' => true,
							),
							'postcodes'   => array(
								'type'  => 'list',
								'max'   => 1000,
								'items' => array(
									'type' => 'text',
									'max'  => 60,
								),
							),
							'radius_km'   => array(
								'type' => 'text',
								'max'  => 12,
							),
							'store_point' => array(
								'type' => 'text',
								'max'  => 40,
							),
							'fee'         => array(
								'type' => 'text',
								'max'  => 20,
							),
							'min_order'   => array(
								'type' => 'text',
								'max'  => 20,
							),
							'version'     => array(
								'type'     => 'key',
								'max'      => 32,
								'required' => true,
							),
						)
					)
				),
			)
		);
	}

	/**
	 * GET admin/area.
	 */
	public static function get(): WP_REST_Response {
		return AdminResponses::ok( self::payload() );
	}

	/**
	 * PUT admin/area.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( WP_REST_Request $request ) {
		$before = self::payload();
		if ( (string) $request->get_param( 'version' ) !== $before['version'] ) {
			return AdminResponses::conflict( $before );
		}
		$input = array();
		foreach ( array( 'type', 'postcodes', 'radius_km', 'store_point', 'fee', 'min_order' ) as $key ) {
			$input[ $key ] = $request->get_param( $key ) ?? $before[ $key ];
		}
		try {
			$area = StoreArea::from_array( $input );
		} catch ( InvalidData $e ) {
			return AdminResponses::invalid( $e->errors );
		}
		Settings::update( $area->to_settings() );
		$after = self::payload();
		( new StoreAuditTrail() )->record( 'area.updated', 'settings', null, array_diff_key( $before, array( 'currency' => 1 ) ), array_diff_key( $after, array( 'currency' => 1 ) ) );
		return AdminResponses::ok( $after );
	}

	/**
	 * The area as the admin screen sees it.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$plain             = StoreArea::from_settings( Settings::all() )->to_array();
		$plain['version']  = self::version( $plain );
		$plain['currency'] = array(
			'code'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'symbol'   => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ) : '',
			'decimals' => function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2,
		);
		return $plain;
	}

	/**
	 * A version for the area values.
	 *
	 * @param array<string, mixed> $plain Values.
	 */
	private static function version( array $plain ): string {
		return substr( md5( (string) wp_json_encode( $plain ) ), 0, 12 );
	}
}
