<?php
/**
 * Phase 4: the Operator App, fulfilment, printing and day close.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Printing\PrintPage;
use LogicWeft\Dispatch\Rest\OpsDayCloseController;
use LogicWeft\Dispatch\Rest\OpsFeedController;
use LogicWeft\Dispatch\Rest\OpsHandoverController;
use LogicWeft\Dispatch\Rest\OpsOrdersController;
use LogicWeft\Dispatch\Rest\OpsPrintController;
use LogicWeft\Dispatch\Rest\OpsSlotsController;
use LogicWeft\Dispatch\Rest\OpsTodayController;

/**
 * Registers everything Phase 4 owns, so Plugin.php needs one line.
 */
final class Module {

	/**
	 * Hooks the app, the feed, the staff routes, the print views and day close.
	 */
	public static function register(): void {
		App::register();
		NoCache::register();
		Events::register();
		Orders::register();
		PrintPage::register();
		add_action(
			'rest_api_init',
			static function (): void {
				OpsFeedController::routes();
				OpsTodayController::routes();
				OpsOrdersController::routes();
				OpsHandoverController::routes();
				OpsPrintController::routes();
				OpsSlotsController::routes();
				OpsDayCloseController::routes();
			}
		);
	}
}
