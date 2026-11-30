<?php
/**
 * `GET ops/today` and `GET ops/deliveries`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Operator\Board;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The Today board (orders by slot with load, alerts, tomorrow's load) and the driver's list of the day's deliveries
 * in slot order (docs/rest.md).
 */
final class OpsTodayController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$args = Input::rest_args(
			array(
				'date' => array(
					'type' => 'text',
					'max'  => 10,
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/today',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'today' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_ORDERS ),
				'args'                => $args,
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/deliveries',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'deliveries' ),
				'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
				'args'                => $args,
			)
		);
	}

	/**
	 * `GET ops/today?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function today( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		return $date instanceof WP_Error ? $date : new WP_REST_Response( Board::today( $date ) );
	}

	/**
	 * `GET ops/deliveries?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function deliveries( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		return $date instanceof WP_Error ? $date : new WP_REST_Response( Board::deliveries( $date, get_current_user_id() ) );
	}
}
