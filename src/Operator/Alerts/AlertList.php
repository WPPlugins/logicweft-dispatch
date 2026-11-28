<?php
/**
 * The Today board's alerts.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator\Alerts;

use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\AlertCenter;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Alerts\AlertRules;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\DayNotClosed;

/**
 * The core's AlertCenter with Dispatch's rules (docs/spec.md "Operator App", Today): over capacity, slot conflict,
 * no slot saved on recent orders, and the core's "day not closed".
 */
final class AlertList {

	/**
	 * User meta for snoozed alerts.
	 */
	public const SNOOZE_META = 'lwdispatch_alert_snooze';

	/**
	 * The alert center.
	 */
	public static function center(): AlertCenter {
		return new AlertCenter(
			static function ( AlertRules $rules ): void {
				$rules->register( new OverCapacity() );
				$rules->register( new SlotConflict() );
				$rules->register( new MissingSlot() );
				$rules->register( new DayNotClosed( Days::business_days(), static fn( string $date ): string => '/day-close?date=' . rawurlencode( $date ) ) );
			},
			self::SNOOZE_META
		);
	}

	/**
	 * The alerts for the current user, most severe first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_user(): array {
		return self::center()->list( Schema::LIBRARY_KEY, get_current_user_id() );
	}
}
