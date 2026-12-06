<?php
/**
 * The Operator App, reachable from wp-admin.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Operator\App;

/**
 * Dispatch → Operator App: a submenu item that opens the staff app (its Today board is the packing board), and the same link as a
 * button for the Overview panel and the setup wizard. The app is served by a rewrite rule, so with plain permalinks
 * its address is a "page not found": then the item and the button show how to fix that instead of a dead link.
 */
final class OperatorAppLink {

	public const SLUG = 'lwdispatch-operator-app';

	/**
	 * Hooks the submenu item.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
	}

	/**
	 * Dispatch → Operator App, after Overview and Set up.
	 */
	public static function menu(): void {
		$hook = add_submenu_page( Api::MENU_SLUG, __( 'Operator App', 'logicweft-dispatch' ), __( 'Operator App', 'logicweft-dispatch' ), Roles::CAP_USE_OPERATOR_APP, self::SLUG, array( self::class, 'render' ), 2 );
		if ( is_string( $hook ) ) {
			add_action( 'load-' . $hook, array( self::class, 'open' ) );
		}
	}

	/**
	 * The app's address.
	 */
	public static function url(): string {
		return App::app()->app_url();
	}

	/**
	 * Whether the app's address works: it needs pretty permalinks.
	 */
	public static function available(): bool {
		return '' !== (string) get_option( 'permalink_structure', '' );
	}

	/**
	 * Opens the app when the menu item is chosen, before the admin page prints anything.
	 */
	public static function open(): void {
		if ( self::available() && current_user_can( Roles::CAP_USE_OPERATOR_APP ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/**
	 * The menu item's page, seen only when the app cannot open.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::CAP_USE_OPERATOR_APP ) ) {
			return;
		}
		echo '<div class="wrap lwdispatch-admin"><h1>' . esc_html__( 'Operator App', 'logicweft-dispatch' ) . '</h1>';
		self::button( true );
		echo '</div>';
	}

	/**
	 * "Open the Operator App" as a button, or what to fix first when the app cannot open.
	 *
	 * @param bool   $primary Whether it is the screen's main button.
	 * @param string $label   The button's words; empty for "Open the Operator App".
	 */
	public static function button( bool $primary, string $label = '' ): void {
		if ( ! self::available() ) {
			printf(
				'<p class="lwdispatch-app-link">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'The Operator App cannot open while permalinks are set to Plain. Choose any other structure, then come back.', 'logicweft-dispatch' ),
				esc_url( admin_url( 'options-permalink.php' ) ),
				esc_html__( 'Open Settings → Permalinks', 'logicweft-dispatch' )
			);
			return;
		}
		printf(
			'<a class="button%1$s lwdispatch-app-link" href="%2$s">%3$s</a>',
			$primary ? ' button-primary' : '',
			esc_url( self::url() ),
			esc_html( '' === $label ? __( 'Open the Operator App', 'logicweft-dispatch' ) : $label )
		);
	}
}
