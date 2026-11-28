<?php
/**
 * Alert: recent orders with a Dispatch shipping method but no slot saved.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * Catches a checkout that saved no slot (a theme or plugin conflict), so staff can call the customer.
 */
final class MissingSlot implements AlertRule {

	public const ID = 'no_slot';

	/**
	 * Hours looked back.
	 */
	public const HOURS = 24;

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
		unset( $scope );
		$ids = Orders::without_slot( $now->getTimestamp() - self::HOURS * HOUR_IN_SECONDS );
		return array() === $ids ? null : new Alert( self::ID, Alert::WARN, count( $ids ), '/today', array( 'orders' => array_slice( $ids, 0, 20 ) ) );
	}
}
