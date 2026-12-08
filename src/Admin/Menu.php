<?php
/**
 * The admin menu.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;

/**
 * The top-level "Dispatch" menu. Each area (slot rules, closures, delivery area, settings) adds a submenu to
 * Api::MENU_SLUG from its own class; add-ons add their screens the same way. The top page is an overview with
 * links into the areas.
 */
final class Menu {

	/**
	 * Hooks the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add' ), 9 );
	}

	/**
	 * Adds the top-level page.
	 */
	public static function add(): void {
		add_menu_page(
			__( 'LogicWeft Dispatch', 'logicweft-dispatch' ),
			__( 'Dispatch', 'logicweft-dispatch' ),
			Roles::CAP_VIEW_ORDERS,
			Api::MENU_SLUG,
			array( self::class, 'render' ),
			'dashicons-car',
			56
		);
		add_submenu_page( Api::MENU_SLUG, __( 'Overview', 'logicweft-dispatch' ), __( 'Overview', 'logicweft-dispatch' ), Roles::CAP_VIEW_ORDERS, Api::MENU_SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Renders the overview page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::CAP_VIEW_ORDERS ) ) {
			return;
		}
		echo '<div class="wrap lwdispatch-admin"><h1>' . esc_html__( 'LogicWeft Dispatch', 'logicweft-dispatch' ) . '</h1>';
		echo '<p>' . esc_html__( 'Delivery and pickup slots at checkout, packing, handover, deliveries and day close, on WooCommerce.', 'logicweft-dispatch' ) . '</p>';
		/**
		 * Prints overview panels (each area adds its own).
		 *
		 * @since 0.1.0
		 */
		do_action( 'lwdispatch_admin_overview' ); // Hooks::ADMIN_OVERVIEW.
		MorePlugins::render();
		PluginLinks::help();
		echo '</div>';
	}

	/**
	 * Whether the current admin screen belongs to the plugin (notices are limited to these, the Dashboard,
	 * Plugins and WooCommerce screens).
	 */
	public static function is_plugin_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		return str_contains( (string) $screen->id, Api::MENU_SLUG );
	}
}
