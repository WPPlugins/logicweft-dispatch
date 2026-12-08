<?php
/**
 * The plugin.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch;

use LogicWeft\Dispatch\Admin\ActivationNotice;
use LogicWeft\Dispatch\Admin\ActivationRedirect;
use LogicWeft\Dispatch\Admin\Menu;
use LogicWeft\Dispatch\Admin\MorePlugins;
use LogicWeft\Dispatch\Admin\OperatorAppLink;
use LogicWeft\Dispatch\Admin\PluginLinks;
use LogicWeft\Dispatch\Admin\ProPage;
use LogicWeft\Dispatch\Admin\ReviewPrompt;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Installer;

/**
 * Boots the plugin once its requirements are met. Each area registers itself here, one line each, under its
 * phase's comment (docs/progress.md "Ownership"); then `lwdispatch_loaded` tells add-ons the API is ready.
 */
final class Plugin {

	/**
	 * Whether boot() ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hooks everything; safe to call twice.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Installer::maybe_upgrade(); // Translations: WordPress.org language packs load automatically.
		if ( Installer::failed() ) {
			// Without every table nothing would work: register only the notice that explains it.
			if ( is_admin() ) {
				Admin\InstallNotice::register();
			}
			return;
		}

		// Phase 2: slots and settings.
		Slots\Registrar::register();
		// Phase 3: slot engine and checkout.
		Woo\Module::register();
		// Phase 4: Operator App.
		Operator\Module::register();
		self::wire();
		// Phase 5: setup, demo, privacy.
		Setup\Setup::register();
		Privacy\Privacy::register();

		ProPage::register();
		if ( is_admin() ) {
			Menu::register();
			OperatorAppLink::register();
			ActivationNotice::register();
			ActivationRedirect::register();
			PluginLinks::register();
			ReviewPrompt::register();
			MorePlugins::register();
		}

		/**
		 * LogicWeft Dispatch is booted. Add-ons check Api::is_compatible() and register their hooks here.
		 *
		 * @since 0.1.0
		 * @param string $api_version Extend\Api::VERSION.
		 */
		do_action( 'lwdispatch_loaded', Api::VERSION ); // Hooks::LOADED; fired by literal name so WPCS checks the prefix.
	}

	/**
	 * Connects the modules: the checkout and the capacity guard read the slot rules, and the
	 * "ready for pickup" email shows the pickup code and QR code.
	 */
	public static function wire(): void {
		Capacity\Slots::use( new Capacity\AvailabilitySource() );
		Woo\PickupPasses::use( new Fulfilment\EmailPickupPass() );
	}
}
