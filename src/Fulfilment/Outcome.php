<?php
/**
 * The result of a fulfilment change.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use WC_Order;

/**
 * The order after the change, where it came from and whether anything changed: a replayed offline change that the
 * server already has (the order is at the asked status) is answered with `changed` false and no second audit row.
 */
final class Outcome {

	/**
	 * Creates the outcome.
	 *
	 * @param WC_Order $order   The order as it is now.
	 * @param string   $from    Status before.
	 * @param string   $to      Status now.
	 * @param bool     $changed Whether this call changed it.
	 */
	public function __construct(
		public readonly WC_Order $order,
		public readonly string $from,
		public readonly string $to,
		public readonly bool $changed,
	) {
	}
}
