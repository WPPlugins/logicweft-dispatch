<?php
/**
 * Registers slots and settings.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use LogicWeft\Dispatch\Rest\AdminAreaController;
use LogicWeft\Dispatch\Rest\AdminClosuresController;
use LogicWeft\Dispatch\Rest\AdminSettingsController;
use LogicWeft\Dispatch\Rest\AdminSlotRulesController;
use LogicWeft\Dispatch\Slots\Admin\Screens;
use LogicWeft\Dispatch\Slots\Pauses\Pauses;

/**
 * Hooks the pause resume job, the admin routes (slot rules, closures, delivery area, settings) and their screens.
 */
final class Registrar {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		Pauses::register();
		AdminSlotRulesController::register();
		AdminClosuresController::register();
		AdminAreaController::register();
		AdminSettingsController::register();
		if ( is_admin() ) {
			Screens::register();
		}
	}
}
