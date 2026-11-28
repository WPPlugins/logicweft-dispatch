<?php
/**
 * `POST ops/handover` and `GET ops/handover/search`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Fulfilment\FulfilmentError;
use LogicWeft\Dispatch\Fulfilment\Handover;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Fulfilment\Outcome;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Operator\App;
use LogicWeft\Dispatch\Operator\OrderCards;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Handover at the counter (docs/rest.md, D-017): a scanned QR text (`token`) or a typed 4-digit `code`, matched only
 * among open Ready pickup orders; wrong ones are rate limited per device (header `X-Lwdispatch-Device`). The search
 * is the name fallback: open pickup orders whose customer name or order number matches.
 */
final class OpsHandoverController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/handover',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'hand_over' ),
				'permission_callback' => Permissions::capability( Roles::CAP_HANDOVER ),
				'args'                => Input::rest_args(
					array(
						'token' => array(
							'type' => 'text',
							'max'  => 128,
						),
						'code'  => array(
							'type' => 'text',
							'max'  => 12,
						),
						'op_id' => array(
							'type' => 'key',
							'max'  => 64,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/handover/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'search' ),
				'permission_callback' => Permissions::capability( Roles::CAP_HANDOVER ),
				'args'                => Input::rest_args(
					array(
						'q' => array(
							'type' => 'text',
							'max'  => 80,
						),
					)
				),
			)
		);
	}

	/**
	 * `POST ops/handover { token } | { code }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function hand_over( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$token = trim( (string) $request->get_param( 'token' ) );
		$code  = trim( (string) $request->get_param( 'code' ) );
		if ( '' === $token && '' === $code ) {
			return new WP_Error( 'lwdispatch_no_code', __( 'Scan the QR code or type the 4-digit code.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
		}
		$device = substr( (string) preg_replace( '/[^A-Za-z0-9-]/', '', (string) $request->get_header( 'x_lwdispatch_device' ) ), 0, 64 );
		return OpsOrdersController::run( static fn(): Outcome => Handover::hand_over( $token, $code, $device, App::user_caps(), (string) $request->get_param( 'op_id' ) ) );
	}

	/**
	 * `GET ops/handover/search?q`: open pickup orders, all of them for an empty query.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function search( WP_REST_Request $request ): WP_REST_Response {
		$query  = mb_strtolower( trim( (string) $request->get_param( 'q' ) ) );
		$orders = array_values(
			array_filter(
				Orders::sorted( Orders::open_pickups() ),
				static function ( WC_Order $order ) use ( $query ): bool {
					if ( '' === $query ) {
						return true;
					}
					$hay = mb_strtolower( $order->get_formatted_billing_full_name() . ' ' . $order->get_order_number() . ' ' . $order->get_billing_phone() );
					return str_contains( $hay, $query );
				}
			)
		);
		return new WP_REST_Response( array( 'orders' => array_map( static fn( WC_Order $o ): array => OrderCards::card( $o ), array_slice( $orders, 0, 50 ) ) ) );
	}
}
