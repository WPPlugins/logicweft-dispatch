<?php
/**
 * "More free plugins from LogicWeft" on the Overview page (D-067).
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Extend\Api;

/**
 * A small box at the foot of the Dispatch Overview page that names a few other free LogicWeft plugins from
 * WordPress.org. Each name opens WordPress's own plugin details window (plugin-install.php), where the admin can read
 * about it and choose Install Now. Shown only to users who can install plugins, only on Overview, never as a notice;
 * plugins already installed are left out, "Hide" removes the box for that user, and `lwdispatch_show_more_plugins`
 * turns it off for the site. Nothing is loaded from the plugin: WordPress fetches the details from WordPress.org only
 * when the admin opens them.
 */
final class MorePlugins {

	public const ACTION = 'lwdispatch_more_plugins';

	/** User meta: the user chose "Hide". */
	public const HIDDEN = 'lwdispatch_more_plugins_hidden';

	/**
	 * Hooks the Hide handler and WordPress's details window scripts.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The plugins it may name, WordPress.org slug => name and one line.
	 *
	 * @return array<string, array{name: string, line: string}>
	 */
	public static function catalog(): array {
		return array(
			'logicweft-store-audit-for-woocommerce' => array(
				'name' => __( 'LogicWeft Store Audit', 'logicweft-dispatch' ),
				'line' => __( 'Scores your store out of 100 and lists what to fix first, from setup and speed to SEO and security.', 'logicweft-dispatch' ),
			),
			'logicweft-meals'                       => array(
				'name' => __( 'LogicWeft Meals', 'logicweft-dispatch' ),
				'line' => __( 'Weekly menus, meal plans and subscriptions for meal prep and tiffin services.', 'logicweft-dispatch' ),
			),
		);
	}

	/**
	 * The catalog without the plugins already installed.
	 *
	 * @param array<string, array{name: string, line: string}> $catalog   Slug => name and line.
	 * @param string[]                                         $installed Installed plugin files (folder/file.php).
	 * @return array<string, array{name: string, line: string}>
	 */
	public static function suggestions( array $catalog, array $installed ): array {
		$folders = array();
		foreach ( $installed as $file ) {
			$folders[ strtok( (string) $file, '/' ) ] = true;
		}
		return array_diff_key( $catalog, $folders );
	}

	/**
	 * Whether the box shows for the current user.
	 */
	public static function visible(): bool {
		$show = current_user_can( 'install_plugins' ) && ! get_user_meta( get_current_user_id(), self::HIDDEN, true );
		/**
		 * Whether to show "More free plugins from LogicWeft" on the Dispatch Overview page. False hides it, e.g. for an
		 * agency's client sites.
		 *
		 * @since 1.3.0
		 * @param bool $show True for users who can install plugins and have not hidden it.
		 */
		return (bool) apply_filters( 'lwdispatch_show_more_plugins', $show ); // Hooks::SHOW_MORE_PLUGINS.
	}

	/**
	 * The plugins to name now: the catalog minus what is installed.
	 *
	 * @return array<string, array{name: string, line: string}>
	 */
	private static function current(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return self::suggestions( self::catalog(), array_keys( get_plugins() ) );
	}

	/**
	 * Loads WordPress's plugin details window on Overview, when the box shows.
	 *
	 * @param mixed $hook_suffix The admin page's hook suffix.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( 'toplevel_page_' . Api::MENU_SLUG !== $hook_suffix || ! self::visible() || array() === self::current() ) {
			return;
		}
		add_thickbox();
		wp_enqueue_script( 'plugin-install' );
	}

	/**
	 * Prints the box (called from the Overview page).
	 */
	public static function render(): void {
		if ( ! self::visible() ) {
			return;
		}
		$plugins = self::current();
		if ( array() === $plugins ) {
			return;
		}
		echo '<div class="card lwdispatch-more-plugins">';
		echo '<h2 class="title">' . esc_html__( 'More free plugins from LogicWeft', 'logicweft-dispatch' ) . '</h2><ul>';
		foreach ( $plugins as $slug => $plugin ) {
			$details = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true&width=772&height=600' );
			printf(
				'<li><a class="thickbox open-plugin-details-modal" href="%1$s" data-title="%2$s"><strong>%2$s</strong></a> — %3$s</li>',
				esc_url( $details ),
				esc_attr( $plugin['name'] ),
				esc_html( $plugin['line'] )
			);
		}
		echo '</ul><p>';
		printf(
			'<a href="%1$s">%2$s</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ) ),
			esc_html__( 'Hide this box', 'logicweft-dispatch' )
		);
		echo '</p></div>';
	}

	/**
	 * "Hide this box": stores the choice for this user, then goes back to Overview.
	 */
	public static function handle(): void {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'logicweft-dispatch' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		update_user_meta( get_current_user_id(), self::HIDDEN, 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . Api::MENU_SLUG ) );
		exit;
	}
}
