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
	 * Most delivery-step values passed on from one request.
	 */
	private const MAX_STEP_VALUES = 20;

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
					) + self::step_input( $request ),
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
	 * The values delivery steps added to a "delivered" request (the Operator App's `registerDeliveryStep` sends what
	 * a step passes to `setInput`): keys of lower-case letters, digits and underscores, scalars only, at most 20.
	 * Text goes through the core's Input as `text` (an over-long value is dropped); the route's own fields are not
	 * step values.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, string|int|float|bool>
	 */
	private static function step_input( WP_REST_Request $request ): array {
		$sent = (array) $request->get_json_params() + (array) $request->get_body_params();
		$out  = array();
		foreach ( $sent as $key => $value ) {
			if ( count( $out ) >= self::MAX_STEP_VALUES ) {
				break;
			}
			$key = (string) $key;
			if ( in_array( $key, array( 'id', 'version', 'op_id', 'cash', 'note' ), true ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,63}$/', $key ) ) {
				continue;
			}
			$type = match ( true ) {
				is_bool( $value )   => 'bool',
				is_int( $value )    => 'int',
				is_float( $value )  => 'float',
				is_string( $value ) => 'text',
				default             => null,
			};
			if ( null === $type ) {
				continue;
			}
			$clean = Input::sanitize( $value, $type );
			if ( $clean->ok() && is_scalar( $clean->value ) ) {
				$out[ $key ] = $clean->value;
			}
		}
		return $out;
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
