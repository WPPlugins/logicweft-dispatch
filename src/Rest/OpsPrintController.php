<?php
/**
 * `GET ops/picklist` and `POST ops/print-marks`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Operator\OrderCards;
use LogicWeft\Dispatch\Printing\PickList;
use LogicWeft\Dispatch\Printing\PrintMarks;
use LogicWeft\Dispatch\Printing\PrintPage;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The pick list screen's data (product totals for a slot or the whole day) and the printed marks staff confirm after
 * printing (D-012).
 */
final class OpsPrintController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$can = Permissions::capability( Roles::CAP_PACK );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/picklist',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'picklist' ),
				'permission_callback' => $can,
				'args'                => Input::rest_args(
					array(
						'date' => array(
							'type' => 'text',
							'max'  => 10,
						),
						'slot' => array(
							'type' => 'text',
							'max'  => 40,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/print-marks',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'mark' ),
				'permission_callback' => $can,
				'args'                => Input::rest_args(
					array(
						'kind' => array(
							'type'     => 'key',
							'enum'     => array( 'picklist', 'slip' ),
							'required' => true,
						),
						'ids'  => array(
							'type'  => 'list',
							'items' => array(
								'type' => 'int',
								'min'  => 1,
							),
						),
						'date' => array(
							'type' => 'text',
							'max'  => 10,
						),
						'slot' => array(
							'type' => 'text',
							'max'  => 40,
						),
					)
				),
			)
		);
	}

	/**
	 * The slot reference asked for ("" for the whole day), or an error.
	 *
	 * @param mixed $value Value.
	 * @return string|WP_Error
	 */
	private static function slot( mixed $value ): string|WP_Error {
		$slot = is_string( $value ) ? $value : '';
		if ( '' === $slot || 'all' === $slot ) {
			return '';
		}
		return null === SlotRef::try_parse( $slot ) ? new WP_Error( 'lwdispatch_bad_slot', __( 'That slot does not exist.', 'logicweft-dispatch' ), array( 'status' => 422 ) ) : $slot;
	}

	/**
	 * `GET ops/picklist?date&slot`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function picklist( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		$slot = self::slot( $request->get_param( 'slot' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		$orders  = PrintPage::slot_orders( $date, $slot );
		$printed = PrintMarks::picklist_printed( $date, $slot );
		$first   = array() === $orders || '' === $slot ? null : OrderCards::order_slot( $orders[0] );
		return new WP_REST_Response(
			array(
				'date'    => $date,
				'slot'    => null === $first ? null : OrderCards::slot( $first ),
				'lines'   => PickList::totals( PickList::rows( $orders ) ),
				'orders'  => array_map( static fn( WC_Order $o ): array => OrderCards::card( $o ), $orders ),
				'printed' => null === $printed ? null : ( new DateTimeImmutable( $printed, new DateTimeZone( 'UTC' ) ) )->setTimezone( Days::timezone() )->format( DATE_ATOM ),
			)
		);
	}

	/**
	 * `POST ops/print-marks { kind: slip, ids } | { kind: picklist, date, slot }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function mark( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( 'slip' === $request->get_param( 'kind' ) ) {
			$ids = $request->get_param( 'ids' );
			return new WP_REST_Response(
				array(
					'kind' => 'slip',
					'ids'  => PrintMarks::slips( is_array( $ids ) ? array_map( 'intval', $ids ) : array() ),
				)
			);
		}
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		$slot = self::slot( $request->get_param( 'slot' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		$at = PrintMarks::picklist( $date, $slot );
		return new WP_REST_Response(
			array(
				'kind'    => 'picklist',
				'date'    => $date,
				'slot'    => $slot,
				'printed' => ( new DateTimeImmutable( $at, new DateTimeZone( 'UTC' ) ) )->setTimezone( Days::timezone() )->format( DATE_ATOM ),
			)
		);
	}
}
