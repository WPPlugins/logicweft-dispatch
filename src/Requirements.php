<?php
/**
 * Minimum versions.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch;

/**
 * Checks PHP, WordPress and WooCommerce before the plugin boots. When something is missing the plugin does
 * nothing but show one admin notice saying what.
 */
final class Requirements {

	public const PHP = '8.1';
	public const WP  = '6.6';
	public const WC  = '9.5';

	/**
	 * What is missing, as translated sentences; empty when everything is met.
	 *
	 * @param string      $php PHP version.
	 * @param string      $wp  WordPress version.
	 * @param string|null $wc  WooCommerce version, null when WooCommerce is not active.
	 * @return string[]
	 */
	public static function missing( string $php, string $wp, ?string $wc ): array {
		$missing = array();
		if ( version_compare( $php, self::PHP, '<' ) ) {
			/* translators: 1: required PHP version, 2: running PHP version. */
			$missing[] = sprintf( __( 'LogicWeft Dispatch needs PHP %1$s or later; this site runs %2$s.', 'logicweft-dispatch' ), self::PHP, $php );
		}
		if ( version_compare( $wp, self::WP, '<' ) ) {
			/* translators: 1: required WordPress version, 2: running WordPress version. */
			$missing[] = sprintf( __( 'LogicWeft Dispatch needs WordPress %1$s or later; this site runs %2$s.', 'logicweft-dispatch' ), self::WP, $wp );
		}
		if ( null === $wc ) {
			$missing[] = __( 'LogicWeft Dispatch needs WooCommerce. Install and activate WooCommerce.', 'logicweft-dispatch' );
		} elseif ( version_compare( $wc, self::WC, '<' ) ) {
			/* translators: 1: required WooCommerce version, 2: running WooCommerce version. */
			$missing[] = sprintf( __( 'LogicWeft Dispatch needs WooCommerce %1$s or later; this site runs %2$s.', 'logicweft-dispatch' ), self::WC, $wc );
		}
		return $missing;
	}

	/**
	 * Whether this site meets them; when not, queues the admin notice.
	 */
	public static function met(): bool {
		$missing = self::missing( PHP_VERSION, (string) get_bloginfo( 'version' ), defined( 'WC_VERSION' ) ? (string) WC_VERSION : null );
		if ( array() === $missing ) {
			return true;
		}
		add_action(
			'admin_notices',
			static function () use ( $missing ): void {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				wp_admin_notice(
					implode( ' ', array_map( 'esc_html', $missing ) ),
					array( 'type' => 'error' )
				);
			}
		);
		return false;
	}
}
