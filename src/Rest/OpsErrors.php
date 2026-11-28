<?php
/**
 * Staff route errors.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Fulfilment\FulfilmentError;
use LogicWeft\Dispatch\Operator\OrderCards;
use WP_Error;

/**
 * Turns a refused fulfilment change into the `WP_Error` docs/rest.md names: 409 `lwdispatch_conflict` with the order
 * as it is now in `data.current` ("Someone else changed this"), 422 `lwdispatch_transition`, 403, 404, 429.
 */
final class OpsErrors {

	/**
	 * The error for a refusal.
	 *
	 * @param FulfilmentError $e Refusal.
	 */
	public static function from( FulfilmentError $e ): WP_Error {
		$current = null === $e->current ? null : OrderCards::card( $e->current );
		$data    = static fn( int $status ): array => array( 'status' => $status ) + ( null === $current ? array() : array( 'current' => $current ) );
		return match ( $e->reason ) {
			FulfilmentError::NOT_FOUND    => new WP_Error( 'lwdispatch_not_found', __( 'That order was not found.', 'logicweft-dispatch' ), array( 'status' => 404 ) ),
			FulfilmentError::NOT_DISPATCH => new WP_Error( 'lwdispatch_no_slot', __( 'That order has no delivery or pickup slot.', 'logicweft-dispatch' ), $data( 422 ) ),
			FulfilmentError::CONFLICT     => new WP_Error( 'lwdispatch_conflict', __( 'Someone else changed this order. Check it and try again.', 'logicweft-dispatch' ), $data( 409 ) ),
			FulfilmentError::TRANSITION   => new WP_Error( 'lwdispatch_transition', __( 'The order cannot move to that status from where it is now.', 'logicweft-dispatch' ), $data( 422 ) ),
			FulfilmentError::FORBIDDEN    => new WP_Error( 'lwdispatch_forbidden', __( 'Your role cannot make that change.', 'logicweft-dispatch' ), $data( 403 ) ),
			FulfilmentError::BUSY         => new WP_Error( 'lwdispatch_busy', __( 'Someone is changing this order right now. Try again.', 'logicweft-dispatch' ), array( 'status' => 503 ) ),
			FulfilmentError::NO_MATCH     => new WP_Error( 'lwdispatch_no_match', __( 'No order waiting for pickup has that code.', 'logicweft-dispatch' ), array( 'status' => 404 ) ),
			FulfilmentError::RATE_LIMITED => new WP_Error( 'lwdispatch_rate_limited', __( 'Too many wrong codes on this device. Wait ten minutes or find the order by name.', 'logicweft-dispatch' ), array( 'status' => 429 ) ),
			FulfilmentError::REFUSED      => new WP_Error( 'lwdispatch_delivery_refused', '' !== $e->detail ? $e->detail : __( 'This delivery cannot be marked delivered yet.', 'logicweft-dispatch' ), $data( 422 ) ),
			FulfilmentError::BAD_CASH     => new WP_Error( 'lwdispatch_cash_required', __( 'Enter the cash collected for this cash on delivery order.', 'logicweft-dispatch' ), $data( 422 ) ),
			FulfilmentError::NO_CODE      => new WP_Error( 'lwdispatch_no_code', __( 'No free pickup code is left. Hand over some Ready orders first.', 'logicweft-dispatch' ), $data( 409 ) ),
			default                       => new WP_Error( 'lwdispatch_error', __( 'That change was not saved.', 'logicweft-dispatch' ), array( 'status' => 500 ) ),
		};
	}

	/**
	 * A `date` request value: a real Y-m-d, or today when empty.
	 *
	 * @param mixed $value Value.
	 * @return string|WP_Error
	 */
	public static function date( mixed $value ): string|WP_Error {
		$date = is_string( $value ) ? $value : '';
		if ( '' === $date ) {
			return Days::today();
		}
		return Days::is_date( $date ) ? $date : new WP_Error( 'lwdispatch_bad_date', __( 'Pick a valid date.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
	}
}
