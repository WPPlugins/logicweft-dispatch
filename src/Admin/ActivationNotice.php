<?php
/**
 * The one notice after activation.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Setup\SetupPage;

/**
 * A single dismissible "set up delivery and pickup" notice after activation, shown only on the Dashboard, Plugins,
 * WooCommerce and plugin screens, until dismissed or setup is finished. It links to the setup wizard and to the
 * wizard's demo store step. Nothing else nags.
 */
final class ActivationNotice {

	public const OPTION = 'lwdispatch_activation_notice';
	private const NONCE = 'lwdispatch_dismiss_activation';

	/**
	 * Hooks the notice and its dismiss action.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_lwdispatch_dismiss_activation', array( self::class, 'dismiss' ) );
	}

	/**
	 * Prints the notice where allowed.
	 */
	public static function render(): void {
		if ( ! get_option( self::OPTION ) || Setup::complete() || ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) || ! self::allowed_screen() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=lwdispatch_dismiss_activation' ), self::NONCE );
		$start   = SetupPage::url();
		wp_admin_notice(
			sprintf(
				'%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a> · <a href="%6$s">%7$s</a>',
				esc_html__( 'LogicWeft Dispatch is active, but customers cannot choose a delivery or pickup time yet. Set it up in under 10 minutes, or try it with a demo store first.', 'logicweft-dispatch' ),
				esc_url( $start ),
				esc_html__( 'Set up delivery and pickup', 'logicweft-dispatch' ),
				esc_url( SetupPage::url( 'demo' ) ),
				esc_html__( 'Try a demo store', 'logicweft-dispatch' ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'logicweft-dispatch' )
			),
			array( 'type' => 'info' )
		);
	}

	/**
	 * Dismisses it for the site.
	 */
	public static function dismiss(): void {
		check_admin_referer( self::NONCE );
		if ( current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			delete_option( self::OPTION );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Dashboard, Plugins, WooCommerce and plugin screens only.
	 */
	public static function allowed_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		return in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || str_starts_with( (string) $screen->id, 'woocommerce' ) || Menu::is_plugin_screen();
	}
}
