<?php
/**
 * To the setup wizard, once, after the plugin is activated.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Requirements;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Setup\SetupPage;
use WP_Screen;

/**
 * Activating from Plugins → Add New happens in the background: no page loads, so no notice shows and the new menu
 * is not there yet. The activation hook therefore leaves a short-lived flag (never a redirect of its own), and the
 * next ordinary wp-admin screen a user who can set the plugin up opens goes to Dispatch → Set up, once.
 *
 * Not flagged: a network-wide activation, WP-CLI, a site that does not meet the requirements, and a bulk activation
 * (the Plugins screen's Bulk actions form, even with only this plugin ticked, or another plugin activated in the same
 * request, before or after this one). Not redirected: AJAX, REST and cron
 * requests, form posts, the network admin, users who cannot manage the settings (the flag waits for one who can),
 * and a site whose setup is already finished.
 */
final class ActivationRedirect {

	public const FLAG = 'lwdispatch_activation_redirect';

	/**
	 * Seconds the flag lives: long enough to leave the Add Plugins screen, short enough not to surprise later.
	 */
	public const LIFETIME = 120;

	/**
	 * Hooks the redirect on ordinary admin screens (the hook does not fire for admin-ajax.php or admin-post.php).
	 */
	public static function register(): void {
		add_action( 'current_screen', array( self::class, 'maybe_redirect' ) );
	}

	/**
	 * Leaves the flag. Called by the activation hook.
	 *
	 * @param bool $network_wide Whether the plugin is being activated for the whole network.
	 */
	public static function flag( bool $network_wide ): void {
		if ( $network_wide || self::cli() || did_action( 'activated_plugin' ) > 0 || self::bulk() ) {
			return;
		}
		if ( array() !== Requirements::missing( PHP_VERSION, (string) get_bloginfo( 'version' ), defined( 'WC_VERSION' ) ? (string) WC_VERSION : null ) ) {
			return;
		}
		set_transient( self::FLAG, 1, self::LIFETIME );
		add_action( 'activated_plugin', array( self::class, 'another_plugin' ) );
	}

	/**
	 * Another plugin activated in the same request means a bulk activation: no redirect.
	 *
	 * @param mixed $plugin The activated plugin's file, relative to the plugins folder.
	 */
	public static function another_plugin( $plugin ): void {
		if ( plugin_basename( LWDISPATCH_FILE ) !== $plugin ) {
			delete_transient( self::FLAG );
		}
	}

	/**
	 * Where this request should go, or null. Takes the flag away once it has decided for a user who can set up.
	 *
	 * @param WP_Screen|null $screen The screen being opened.
	 */
	public static function target( ?WP_Screen $screen ): ?string {
		if ( ! get_transient( self::FLAG ) ) {
			return null;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method || wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() || is_network_admin() || self::cli() || self::iframe() ) {
			return null;
		}
		if ( ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			return null;
		}
		delete_transient( self::FLAG );
		if ( Setup::complete() || ( null !== $screen && str_ends_with( (string) $screen->id, '_page_' . SetupPage::SLUG ) ) ) {
			return null;
		}
		return SetupPage::url();
	}

	/**
	 * Goes to the wizard when target() says so.
	 *
	 * @param mixed $screen The current screen.
	 */
	public static function maybe_redirect( $screen = null ): void {
		$to = self::target( $screen instanceof WP_Screen ? $screen : null );
		if ( null !== $to ) {
			wp_safe_redirect( $to );
			exit;
		}
	}

	/**
	 * Whether this request is the Plugins screen's Bulk actions form, which carries the `bulk-plugins` nonce (a single
	 * "Activate" link and the Add Plugins screen use other nonces). WordPress has checked that nonce already; it is
	 * read again here only to tell the two apart.
	 */
	private static function bulk(): bool {
		return isset( $_POST['_wpnonce'] ) && false !== wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'bulk-plugins' );
	}

	/**
	 * Whether the screen opens inside a modal or frame (the "More details" plugin information, update.php's frames):
	 * the wizard would open in that small window, so the flag waits for an ordinary screen.
	 */
	private static function iframe(): bool {
		return defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST;
	}

	/**
	 * Whether WP-CLI runs this request.
	 */
	private static function cli(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}
}
