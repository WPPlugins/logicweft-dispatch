<?php
/**
 * Moving an order to another slot.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Checkout\Availability;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `POST ops/orders/{id}/move` `{ ref, force?, version }` (capability `lwdispatch_move_orders`): the capacity guard's
 * take-then-release move. A full slot answers `409 lwdispatch_slot_full` unless `force` ("Add even though the slot
 * is full", audited); a stale `version` answers `409 lwdispatch_conflict` with the current state. Never queued
 * offline: capacity is checked live. Owned by the slot engine (docs/rest.md); the Operator App's other `ops/*` routes
 * live in their own controllers.
 */
final class OpsMoveController {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/orders/(?P<id>\d+)/move',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'move' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MOVE_ORDERS ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn( $value ): bool => is_numeric( $value ) && (int) $value > 0,
					),
				) + Input::rest_args(
					array(
						'ref'     => array(
							'type'     => 'text',
							'max'      => 40,
							'required' => true,
						),
						'force'   => 'bool',
						'version' => array(
							'type'     => 'int',
							'min'      => 0,
							'required' => true,
						),
					)
				),
			)
		);
	}

	/**
	 * Moves the order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function move( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'id' ) );
		if ( ! $order instanceof WC_Order || null === OrderSlots::method( $order ) ) {
			return new WP_Error( 'lwdispatch_not_found', __( 'Order not found.', 'logicweft-dispatch' ), array( 'status' => 404 ) );
		}
		if ( (int) $request->get_param( 'version' ) !== (int) $order->get_meta( OrderMeta::VERSION ) ) {
			return new WP_Error(
				'lwdispatch_conflict',
				__( 'Someone else changed this order. Check it and try again.', 'logicweft-dispatch' ),
				array(
					'status'  => 409,
					'current' => self::shape( $order ),
				)
			);
		}
		$ref = SlotRef::try_parse( (string) $request->get_param( 'ref' ) );
		if ( null === $ref ) {
			return new WP_Error( 'lwdispatch_bad_slot', __( 'That time is not valid.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
		}
		$moved = ( new OrderSlots() )->move( $order, $ref, (bool) $request->get_param( 'force' ) );
		if ( $moved instanceof WP_Error ) {
			return $moved;
		}
		$fresh    = wc_get_order( $order->get_id() );
		$response = new WP_REST_Response( self::shape( $fresh instanceof WC_Order ? $fresh : $order ) );
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}

	/**
	 * The order's slot state.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	private static function shape( WC_Order $order ): array {
		$ref  = OrderSlots::ref( $order );
		$slot = null === $ref ? null : ( new OrderSlots() )->slot( $ref );
		return array(
			'id'       => (int) $order->get_id(),
			'slot'     => null === $slot ? null : Availability::card( $slot ),
			'booked'   => OrderSlots::is_booked( $order ),
			'conflict' => 'yes' === $order->get_meta( OrderMeta::SLOT_CONFLICT ),
			'version'  => (int) $order->get_meta( OrderMeta::VERSION ),
			'at'       => Clock::now()->setTimezone( wp_timezone() )->format( DATE_ATOM ),
		);
	}
}
