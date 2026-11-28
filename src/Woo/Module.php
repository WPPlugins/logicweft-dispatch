<?php
/**
 * Slot engine and checkout wiring.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Capacity\Jobs;
use LogicWeft\Dispatch\Checkout\BlockIntegration;
use LogicWeft\Dispatch\Checkout\ClassicFields;
use LogicWeft\Dispatch\Checkout\StoreApi;
use LogicWeft\Dispatch\Rest\OpsMoveController;
use LogicWeft\Dispatch\Rest\PublicSlotsController;

/**
 * Registers the slot engine (capacity jobs), the WooCommerce integration (shipping methods, order sync, emails,
 * order display) and the checkout slot picker.
 */
final class Module {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		Jobs::register();
		OrderStatusSync::register();
		Methods::register();
		StoreApi::register();
		BlockIntegration::register();
		ClassicFields::register();
		PublicSlotsController::register();
		OpsMoveController::register();
		add_action( 'init', array( Emails::class, 'register' ), 1 ); // Event names are translated, so not before init.
		OrderDisplay::register();
		if ( is_admin() ) {
			AdminOrderPanel::register();
			OrdersList::register();
		}
	}
}
