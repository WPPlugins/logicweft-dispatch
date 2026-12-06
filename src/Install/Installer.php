<?php
/**
 * Activation, upgrade, deactivation and uninstall.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Install;

use LogicWeft\Dispatch\Admin\ActivationNotice;
use LogicWeft\Dispatch\Admin\ActivationRedirect;
use LogicWeft\Dispatch\Admin\ReviewPrompt;
use LogicWeft\Dispatch\Settings\Settings;

/**
 * Creates and upgrades the tables with dbDelta, runs numbered migrations, installs roles, and removes data on
 * uninstall only when the owner turned on "Delete all data on uninstall" (docs/decisions.md D-015).
 */
final class Installer {

	public const DB_VERSION_OPTION = 'lwdispatch_db_version';

	/**
	 * Tables the last install could not create (not autoloaded; absent when every table exists).
	 */
	public const INSTALL_ERROR_OPTION = 'lwdispatch_install_error';

	/**
	 * Action Scheduler group for every job the plugin schedules.
	 */
	public const AS_GROUP = 'lwdispatch';

	/**
	 * Activation hook: tables, roles, the one activation notice flag, the flag that sends the next admin screen to
	 * the setup wizard once (Admin\ActivationRedirect), and the start of the review request's 14 days.
	 *
	 * @param mixed $network_wide Whether the plugin is being activated for the whole network.
	 */
	public static function activate( $network_wide = false ): void {
		if ( ! self::install() ) {
			return; // InstallNotice explains it; activation itself prints nothing.
		}
		add_option( ActivationNotice::OPTION, 1, '', false );
		ActivationRedirect::flag( true === $network_wide );
		ReviewPrompt::start_clock();
		/**
		 * After LogicWeft Dispatch is activated and its tables exist.
		 *
		 * @since 0.1.0
		 */
		do_action( 'lwdispatch_activated' ); // Hooks::ACTIVATED.
	}

	/**
	 * Deactivation: unschedules our Action Scheduler jobs; data stays.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::AS_GROUP );
		}
		/**
		 * After LogicWeft Dispatch is deactivated.
		 *
		 * @since 0.1.0
		 */
		do_action( 'lwdispatch_deactivated' ); // Hooks::DEACTIVATED.
	}

	/**
	 * Creates or upgrades every table when the stored schema version is older. Runs on every boot; cheap when
	 * up to date (one autoloaded option).
	 */
	public static function maybe_upgrade(): void {
		// After a failed install, try again only in the dashboard, where the owner sees the notice.
		if ( (int) get_option( self::DB_VERSION_OPTION, 0 ) < Schema::VERSION && ( ! self::failed() || is_admin() ) ) {
			self::install();
		}
		Roles::maybe_upgrade();
		// A site updated from 1.1.0 or earlier starts the review request's 14 days on its first admin screen after the
		// update, unless it has a start already; checked once per version.
		if ( is_admin() && ! wp_doing_ajax() ) {
			ReviewPrompt::maybe_start_clock();
		}
	}

	/**
	 * Runs dbDelta over every statement, then pending migrations. Idempotent. The schema version is recorded only
	 * when every table exists afterwards; otherwise the missing tables are kept for InstallNotice and the next try.
	 *
	 * @return bool Whether every table exists.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$from = (int) get_option( self::DB_VERSION_OPTION, 0 );
		dbDelta( Schema::statements( $wpdb->prefix, $wpdb->get_charset_collate() ) );
		$missing = self::missing_tables();
		if ( array() !== $missing ) {
			update_option( self::INSTALL_ERROR_OPTION, $missing, false );
			return false;
		}
		delete_option( self::INSTALL_ERROR_OPTION );
		foreach ( Migrations::pending( $from, Schema::VERSION ) as $step ) {
			$step();
		}
		Roles::install();
		update_option( self::DB_VERSION_OPTION, Schema::VERSION, true ); // Autoloaded: maybe_upgrade() reads it on every request.
		return true;
	}

	/**
	 * Whether the last install left tables missing.
	 */
	public static function failed(): bool {
		return array() !== self::missing_from_last_install();
	}

	/**
	 * The tables the last install could not create.
	 *
	 * @return string[]
	 */
	public static function missing_from_last_install(): array {
		$missing = get_option( self::INSTALL_ERROR_OPTION, array() );
		return is_array( $missing ) ? array_values( array_map( 'strval', $missing ) ) : array();
	}

	/**
	 * The plugin's tables that do not exist.
	 *
	 * @return string[]
	 */
	public static function missing_tables(): array {
		global $wpdb;
		$missing = array();
		foreach ( Schema::names( $wpdb->prefix ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking our own tables right after creating them.
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	/**
	 * Uninstall: nothing is removed unless "Delete all data on uninstall" is on; then the tables, options,
	 * transients, user meta and roles go. WooCommerce orders, and the slot details saved on them, always stay.
	 */
	public static function uninstall(): void {
		global $wpdb;
		if ( true !== (bool) Settings::get( Settings::DELETE_DATA_ON_UNINSTALL ) ) {
			return;
		}
		foreach ( Schema::names( $wpdb->prefix ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping our own tables, only when the owner asked for it.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
		$like = $wpdb->esc_like( 'lwdispatch_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing our own options and transients on uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $like, '_transient_' . $like, '_transient_timeout_' . $like ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above, our own user meta.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::AS_GROUP );
		}
		Roles::uninstall();
		wp_cache_flush();
	}
}
