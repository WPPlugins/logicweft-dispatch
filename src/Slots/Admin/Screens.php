<?php
/**
 * The slot rules, closures, delivery area and settings screens.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots\Admin;

use DateTimeImmutable;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Assets\Assets;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Assets\ViteManifest;

/**
 * Submenus under Dispatch (Api::MENU_SLUG): Slot rules, Closures, Delivery area and Settings. Each screen is a mount
 * for the apps/admin React app, enqueued through the core's Assets layer only on these screens, with WordPress's
 * React; its config (REST root, nonce, words) is an inline script.
 */
final class Screens {

	public const CONFIG_GLOBAL = 'LwdispatchAdmin';

	private const PREFIX = 'lwdispatch-';

	/**
	 * Hook suffix of each added page => screen id.
	 *
	 * @var array<string, string>
	 */
	private static array $hooks = array();

	/**
	 * Screen id => [page title, menu title, capability].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function screens(): array {
		return array(
			'slot-rules' => array( __( 'Slot rules', 'logicweft-dispatch' ), __( 'Slot rules', 'logicweft-dispatch' ), Roles::CAP_MANAGE_SLOTS ),
			'closures'   => array( __( 'Closures', 'logicweft-dispatch' ), __( 'Closures', 'logicweft-dispatch' ), Roles::CAP_MANAGE_SLOTS ),
			'area'       => array( __( 'Delivery area', 'logicweft-dispatch' ), __( 'Delivery area', 'logicweft-dispatch' ), Roles::CAP_MANAGE_SETTINGS ),
			'settings'   => array( __( 'Settings', 'logicweft-dispatch' ), __( 'Settings', 'logicweft-dispatch' ), Roles::CAP_MANAGE_SETTINGS ),
		);
	}

	/**
	 * Hooks the menu and assets.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the submenus.
	 */
	public static function menu(): void {
		foreach ( self::screens() as $id => [ $title, $menu, $cap ] ) {
			$hook = add_submenu_page( Api::MENU_SLUG, $title, $menu, $cap, self::PREFIX . $id, array( self::class, 'render' ) );
			if ( is_string( $hook ) ) {
				self::$hooks[ $hook ] = $id;
			}
		}
	}

	/**
	 * The screen id for an admin page hook suffix, or '' when it is not one of these.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function screen_for( string $hook ): string {
		return self::$hooks[ $hook ] ?? '';
	}

	/**
	 * Prints the mount for the current screen.
	 */
	public static function render(): void {
		$id = self::screen_for( (string) current_action() );
		if ( '' === $id || ! current_user_can( self::screens()[ $id ][2] ) ) {
			return;
		}
		echo '<div class="wrap lwdispatch-admin-wrap"><h1 class="wp-heading-inline">' . esc_html( self::screens()[ $id ][0] ) . '</h1>';
		echo '<div id="lwdispatch-admin" class="lwdispatch-app lwdispatch-admin" data-screen="' . esc_attr( $id ) . '">';
		echo '<p class="lwdispatch-admin__loading">' . esc_html__( 'Loading…', 'logicweft-dispatch' ) . '</p>';
		echo '<noscript>' . esc_html__( 'This screen needs JavaScript.', 'logicweft-dispatch' ) . '</noscript>';
		echo '</div></div>';
	}

	/**
	 * Enqueues the admin app on these screens only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue( $hook ): void {
		$id = self::screen_for( (string) $hook );
		if ( '' === $id || ! current_user_can( self::screens()[ $id ][2] ) ) {
			return;
		}
		$assets = new Assets( 'lwdispatch', LWDISPATCH_VERSION, new ViteManifest( plugin_dir_path( LWDISPATCH_FILE ) . 'assets/', plugin_dir_url( LWDISPATCH_FILE ) . 'assets/' ) );
		// React from WordPress (handles since 6.6), never bundled: the build maps its imports to these globals.
		foreach ( array( 'react', 'react-dom', 'react-jsx-runtime' ) as $handle ) {
			wp_enqueue_script( $handle );
		}
		$assets->config( 'admin', self::CONFIG_GLOBAL, self::config( $id ) );
		$assets->app( 'admin' );
	}

	/**
	 * Runtime config for the app.
	 *
	 * @param string $screen Screen id.
	 * @return array<string, mixed>
	 */
	public static function config( string $screen ): array {
		$links = array();
		foreach ( array_keys( self::screens() ) as $id ) {
			$links[ $id ] = esc_url_raw( admin_url( 'admin.php?page=' . self::PREFIX . $id ) );
		}
		return array(
			'screen'    => $screen,
			'restRoot'  => esc_url_raw( rest_url( Api::REST_NAMESPACE . '/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'locale'    => str_replace( '_', '-', determine_locale() ),
			'weekStart' => (int) get_option( 'start_of_week', 1 ),
			'today'     => ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ),
			'timezone'  => wp_timezone_string(),
			'links'     => $links,
			'labels'    => AdminStrings::all(),
		);
	}
}
