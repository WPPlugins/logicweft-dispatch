<?php
/**
 * The plugin's links on the Plugins screen.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Setup\SetupPage;

/**
 * In the plugin's row on the Plugins screen: "Set up" beside Deactivate until setup is finished, "Settings"
 * afterwards; and under the description, links to the WordPress.org support forum, a setup guide on logicweft.com
 * and the WordPress.org review form; and a "Need help?" line on the plugin's own screens. Plain links the admin
 * chooses to open; nothing is loaded or sent.
 */
final class PluginLinks {

	public const SUPPORT_URL = 'https://wordpress.org/support/plugin/logicweft-dispatch/';

	public const GUIDES_URL = 'https://logicweft.com/guides/woocommerce-delivery-date-time-slots';

	/**
	 * Hooks the two filters.
	 */
	public static function register(): void {
		add_filter( 'plugin_action_links_' . plugin_basename( LWDISPATCH_FILE ), array( self::class, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
	}

	/**
	 * "Need help? Ask in the support forum", for the plugin's own screens (Overview and the setup wizard).
	 */
	public static function help(): void {
		printf(
			'<p class="lwdispatch-help">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s<span class="screen-reader-text"> %4$s</span></a></p>',
			esc_html__( 'Need help?', 'logicweft-dispatch' ),
			esc_url( self::SUPPORT_URL ),
			esc_html__( 'Ask in the support forum', 'logicweft-dispatch' ),
			/* translators: accessibility text for a link that opens in a new tab. */
			esc_html__( '(opens in a new tab)', 'logicweft-dispatch' )
		);
	}

	/**
	 * "Set up" or "Settings", first in the row's actions, for users who can manage the settings.
	 *
	 * @param mixed $links The row's action links.
	 * @return array<int|string, string>
	 */
	public static function action_links( $links ): array {
		$links = is_array( $links ) ? array_map( 'strval', $links ) : array();
		if ( ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			return $links;
		}
		$link = Setup::complete()
			? sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=lwdispatch-settings' ) ), esc_html__( 'Settings', 'logicweft-dispatch' ) )
			: sprintf( '<a href="%1$s">%2$s</a>', esc_url( SetupPage::url() ), esc_html__( 'Set up', 'logicweft-dispatch' ) );
		return array( 'lwdispatch' => $link ) + $links;
	}

	/**
	 * Support, Guides and "Rate this plugin" under the plugin's description.
	 *
	 * @param mixed $meta The row's meta links.
	 * @param mixed $file The row's plugin file, relative to the plugins folder.
	 * @return array<int|string, string>
	 */
	public static function row_meta( $meta, $file ): array {
		$meta = is_array( $meta ) ? array_map( 'strval', $meta ) : array();
		if ( plugin_basename( LWDISPATCH_FILE ) !== $file ) {
			return $meta;
		}
		$links = array(
			self::SUPPORT_URL        => __( 'Support', 'logicweft-dispatch' ),
			self::GUIDES_URL         => __( 'Guides', 'logicweft-dispatch' ),
			ReviewPrompt::REVIEW_URL => __( 'Rate this plugin', 'logicweft-dispatch' ),
		);
		foreach ( $links as $url => $label ) {
			$meta[] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( $url ),
				esc_html( $label ),
				/* translators: accessibility text for a link that opens in a new tab. */
				esc_html__( '(opens in a new tab)', 'logicweft-dispatch' )
			);
		}
		return $meta;
	}
}
