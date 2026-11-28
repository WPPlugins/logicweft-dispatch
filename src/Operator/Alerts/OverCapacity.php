<?php
/**
 * Alert: a slot today holds more orders than its capacity.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Operator\Services;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * A capacity lowered below the load, or an audited overbooking, leaves a slot over capacity (docs/spec.md "Rules").
 */
final class OverCapacity implements AlertRule {

	public const ID = 'over_capacity';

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
		$today = Days::today();
		$over  = array();
		foreach ( Services::slots()->between( $today, Days::shift( $today, 1 ) ) as $slot ) {
			if ( $slot->booked > $slot->capacity ) {
				$over[] = $slot->ref->to_string();
			}
		}
		return array() === $over ? null : new Alert( self::ID, Alert::DANGER, count( $over ), '/today', array( 'slots' => array_slice( $over, 0, 20 ) ) );
	}
}
