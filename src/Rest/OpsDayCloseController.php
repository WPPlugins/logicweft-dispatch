<?php
/**
 * `GET/POST ops/day-close` and `POST ops/day-close/reopen`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\DayClose\DayCloseView;
use LogicWeft\Dispatch\DayClose\DispatchDayClose;
use LogicWeft\Dispatch\DayClose\NotesSource;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\DayCloseConflict;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The close screen's data (GET), the close (POST) and reopening a closed day with a reason, for
 * `lwdispatch_close_day` (docs/rest.md).
 */
final class OpsDayCloseController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$date = array(
			'date' => array(
				'type' => 'text',
				'max'  => 10,
			),
		);
		$can  = Permissions::capability( Roles::CAP_CLOSE_DAY );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/day-close',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'show' ),
					'permission_callback' => $can,
					'args'                => Input::rest_args( $date ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'close' ),
					'permission_callback' => $can,
					'args'                => Input::rest_args(
						$date + array(
							'notes' => array(
								'type' => 'textarea',
								'max'  => NotesSource::MAX,
							),
						)
					),
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/day-close/reopen',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'reopen' ),
				'permission_callback' => $can,
				'args'                => Input::rest_args(
					$date + array(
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
	 * `GET ops/day-close?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			return new WP_REST_Response( DayCloseView::build( ( new DispatchDayClose() )->preview( $date ) ) );
		} catch ( DayCloseConflict $e ) {
			return self::conflict( $e );
		}
	}

	/**
	 * `POST ops/day-close { date?, notes? }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function close( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			$result = ( new DispatchDayClose() )->close( $date, (string) ( $request->get_param( 'notes' ) ?? '' ) );
		} catch ( DayCloseConflict $e ) {
			return self::conflict( $e );
		}
		return new WP_REST_Response( DayCloseView::build( $result ) );
	}

	/**
	 * `POST ops/day-close/reopen { date?, reason }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function reopen( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			$result = ( new DispatchDayClose() )->reopen( $date, (string) ( $request->get_param( 'reason' ) ?? '' ) );
		} catch ( DayCloseConflict $e ) {
			return self::conflict( $e );
		}
		return new WP_REST_Response( DayCloseView::build( $result ) );
	}

	/**
	 * The core's refusal, worded.
	 *
	 * @param DayCloseConflict $e Conflict.
	 */
	public static function conflict( DayCloseConflict $e ): WP_Error {
		return match ( $e->reason ) {
			DayCloseConflict::INVALID_DATE => new WP_Error( 'lwdispatch_bad_date', __( 'Pick a valid date.', 'logicweft-dispatch' ), array( 'status' => 422 ) ),
			DayCloseConflict::NOT_STARTED  => new WP_Error( 'lwdispatch_day_not_started', __( 'A day cannot be closed before it starts.', 'logicweft-dispatch' ), array( 'status' => 422 ) ),
			DayCloseConflict::CLOSED       => new WP_Error( 'lwdispatch_day_closed', __( 'This day is already closed.', 'logicweft-dispatch' ), array( 'status' => 409 ) ),
			DayCloseConflict::NOT_CLOSED   => new WP_Error( 'lwdispatch_day_open', __( 'This day is not closed.', 'logicweft-dispatch' ), array( 'status' => 409 ) ),
			DayCloseConflict::NO_REASON    => new WP_Error( 'lwdispatch_reason_required', __( 'Say why the day is being reopened.', 'logicweft-dispatch' ), array( 'status' => 422 ) ),
			default                        => new WP_Error( 'lwdispatch_day_blocked', __( 'Resolve the items under “Before closing” first.', 'logicweft-dispatch' ), array( 'status' => 409 ) ),
		};
	}
}
