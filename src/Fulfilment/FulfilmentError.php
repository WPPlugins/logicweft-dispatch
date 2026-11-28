<?php
/**
 * A refused fulfilment change.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use RuntimeException;
use WC_Order;

/**
 * Why a change was refused; the REST layer turns the reason into a `WP_Error` (Rest\OpsErrors). `$current` is the
 * order as it is now, for a 409 "Someone else changed this". The message is a fixed literal and never printed.
 */
final class FulfilmentError extends RuntimeException {

	public const NOT_FOUND    = 'not_found';
	public const NOT_DISPATCH = 'not_dispatch';
	public const TRANSITION   = 'transition';
	public const CONFLICT     = 'conflict';
	public const FORBIDDEN    = 'forbidden';
	public const BUSY         = 'busy';
	public const NO_MATCH     = 'no_match';
	public const RATE_LIMITED = 'rate_limited';
	public const REFUSED      = 'refused';
	public const BAD_CASH     = 'bad_cash';
	public const NO_CODE      = 'no_code';

	/**
	 * Creates the error.
	 *
	 * @param string        $reason  One of the constants.
	 * @param WC_Order|null $current The order as it is now.
	 * @param string        $detail  A translated message from an add-on (REFUSED), or "".
	 */
	public function __construct( public readonly string $reason, public readonly ?WC_Order $current = null, public readonly string $detail = '' ) {
		parent::__construct( 'The fulfilment change was refused.' );
	}
}
