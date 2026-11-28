<?php
/**
 * Alert: orders whose late payment found their slot full.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Fulfilment\Orders;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * The slot engine flags `_lwdispatch_slot_conflict` instead of overbooking silently; staff pick a new slot.
 */
final class SlotConflict implements AlertRule {

	public const ID = 'slot_conflict';

	/**
	 * Rule id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * The alert, or null.
	 *
	 * @param int               $scope Scope (unused).
	 * @param DateTimeImmutable $now   Now.
	 */
	public function evaluate( int $scope, DateTimeImmutable $now ): ?Alert {
		unset( $scope, $now );
		$ids = array_map( static fn( WC_Order $o ): int => $o->get_id(), Orders::conflicts( Days::today() ) );
		return array() === $ids ? null : new Alert( self::ID, Alert::DANGER, count( $ids ), '/order/' . $ids[0], array( 'orders' => $ids ) );
	}
}
