<?php
/**
 * `GET ops/orders/{id}`, `POST ops/orders/{id}/status`, `/delivered` and `/failed`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Fulfilment\Deliveries;
use LogicWeft\Dispatch\Fulfilment\FulfilmentError;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Fulfilment\Outcome;
use LogicWeft\Dispatch\Fulfilment\StatusChange;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Operator\App;
use LogicWeft\Dispatch\Operator\OrderCards;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The order screen and the fulfilment writes (docs/rest.md). Every write carries the `version` the app saw (a stale
 * one answers 409 with the order as it is now) and an `op_id`; a replayed offline write that the server already has
 * answers 200 with `changed` false. The capability for each status change is checked by the service
 * (Fulfilment\Transitions), on top of the route's.
 */
final class OpsOrdersController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$id   = array(
			'id' => array(
				'type' => 'int',
				'min'  => 1,
			),
		);
		$base = array(
			'version' => array(
				'type' => 'int',
				'min'  => 0,
			),
			'op_id'   => array(
				'type' => 'key',
				'max'  => 64,
			),
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => Permissions::any( array( Roles::CAP_VIEW_ORDERS, Roles::CAP_DELIVER, Roles::CAP_HANDOVER ) ),
				'args'                => Input::rest_args( $id ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)/status',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => Permissions::any( array( Roles::CAP_PACK, Roles::CAP_HANDOVER, Roles::CAP_DELIVER, Roles::CAP_CLOSE_DAY ) ),
				'args'                => Input::rest_args(
					$id + $base + array(
						'to' => array(
							'type'     => 'key',
							'enum'     => FulfilmentStatus::all(),
							'required' => true,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)/delivered',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'delivered' ),
				'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
				'args'                => Input::rest_args(
					$id + $base + array(
						'cash' => array( 'type' => 'decimal' ),
						'note' => array(
							'type' => 'textarea',
							'max'  => 500,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)/failed',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'failed' ),
				'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
				'args'                => Input::rest_args(
					$id + $base + array(
						'reason' => array(
							'type'     => 'text',
							'max'      => 190,
							'required' => true,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/orders/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = Orders::get( (int) $request->get_param( 'id' ) );
		if ( null === $order || null === Orders::method( $order ) ) {
			return OpsErrors::from( new FulfilmentError( FulfilmentError::NOT_FOUND ) );
		}
		return new WP_REST_Response( OrderCards::detail( $order, App::user_caps() ) );
	}

	/**
	 * `POST ops/orders/{id}/status { to, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::run(
			static fn(): Outcome => StatusChange::apply(
				(int) $request->get_param( 'id' ),
				(string) $request->get_param( 'to' ),
				self::version( $request ),
				array(
					'caps'  => App::user_caps(),
					'via'   => 'manual',
					'op_id' => (string) $request->get_param( 'op_id' ),
				)
			)
		);
	}

	/**
	 * `POST ops/orders/{id}/delivered { cash?, note?, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function delivered( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$cash = $request->get_param( 'cash' );
		$note = trim( (string) $request->get_param( 'note' ) );
		return self::run(
			static function () use ( $request, $cash, $note ): Outcome {
				$outcome = Deliveries::delivered(
					(int) $request->get_param( 'id' ),
					self::version( $request ),
					is_string( $cash ) && '' !== $cash ? $cash : null,
					App::user_caps(),
					array(
						'cash' => $cash,
						'note' => $note,
					),
					(string) $request->get_param( 'op_id' )
				);
				if ( $outcome->changed && '' !== $note ) {
					$outcome->order->add_order_note( $note, 0, true );
				}
				return $outcome;
			}
		);
	}

	/**
	 * `POST ops/orders/{id}/failed { reason, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function failed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::run(
			static fn(): Outcome => Deliveries::failed(
				(int) $request->get_param( 'id' ),
				self::version( $request ),
				(string) $request->get_param( 'reason' ),
				App::user_caps(),
				(string) $request->get_param( 'op_id' )
			)
		);
	}

	/**
	 * The version sent, or null.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function version( WP_REST_Request $request ): ?int {
		$version = $request->get_param( 'version' );
		return null === $version ? null : (int) $version;
	}

	/**
	 * Runs a change and answers `{ order: OrderCard, changed }` or the refusal.
	 *
	 * @param callable(): Outcome $change Change.
	 */
	public static function run( callable $change ): WP_REST_Response|WP_Error {
		try {
			$outcome = $change();
		} catch ( FulfilmentError $e ) {
			return OpsErrors::from( $e );
		}
		$order = Orders::get( $outcome->order->get_id() ) ?? $outcome->order;
		return new WP_REST_Response(
			array(
				'order'   => OrderCards::card( $order ),
				'changed' => $outcome->changed,
			)
		);
	}
}
