<?php
/**
 * Roles and capabilities.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Install;

/**
 * The four store roles (docs/spec.md "Roles and capabilities"). Administrators and WooCommerce shop managers get
 * every capability. Every REST route and admin action checks one of these capabilities, never a role name. map()
 * is pure for tests.
 */
final class Roles {

	public const VERSION        = 1;
	public const VERSION_OPTION = 'lwdispatch_roles_version';

	public const OWNER   = 'lwdispatch_owner';
	public const MANAGER = 'lwdispatch_manager';
	public const PACKER  = 'lwdispatch_packer';
	public const DRIVER  = 'lwdispatch_driver';

	public const CAP_MANAGE_SETTINGS  = 'lwdispatch_manage_settings';
	public const CAP_MANAGE_SLOTS     = 'lwdispatch_manage_slots';
	public const CAP_VIEW_ORDERS      = 'lwdispatch_view_orders';
	public const CAP_PACK             = 'lwdispatch_pack';
	public const CAP_HANDOVER         = 'lwdispatch_handover';
	public const CAP_DELIVER          = 'lwdispatch_deliver';
	public const CAP_MOVE_ORDERS      = 'lwdispatch_move_orders';
	public const CAP_CLOSE_DAY        = 'lwdispatch_close_day';
	public const CAP_USE_OPERATOR_APP = 'lwdispatch_use_operator_app';

	/**
	 * Roles besides ours that get every Dispatch capability.
	 */
	public const FULL_ACCESS_ROLES = array( 'administrator', 'shop_manager' );

	/**
	 * WooCommerce order capabilities for the owner and manager, who work with orders in wp-admin too.
	 */
	private const ORDER_CAPS = array( 'read_shop_order', 'edit_shop_order', 'edit_shop_orders', 'edit_others_shop_orders', 'edit_published_shop_orders', 'read_private_shop_orders' );

	/**
	 * Every Dispatch capability.
	 *
	 * @return string[]
	 */
	public static function capabilities(): array {
		return array(
			self::CAP_MANAGE_SETTINGS,
			self::CAP_MANAGE_SLOTS,
			self::CAP_VIEW_ORDERS,
			self::CAP_PACK,
			self::CAP_HANDOVER,
			self::CAP_DELIVER,
			self::CAP_MOVE_ORDERS,
			self::CAP_CLOSE_DAY,
			self::CAP_USE_OPERATOR_APP,
		);
	}

	/**
	 * Role => capabilities (each granted true).
	 *
	 * @return array<string, string[]>
	 */
	public static function map(): array {
		$manager = array(
			self::CAP_MANAGE_SLOTS,
			self::CAP_VIEW_ORDERS,
			self::CAP_PACK,
			self::CAP_HANDOVER,
			self::CAP_DELIVER,
			self::CAP_MOVE_ORDERS,
			self::CAP_CLOSE_DAY,
			self::CAP_USE_OPERATOR_APP,
		);
		return array(
			self::OWNER   => array_merge( array( 'read', 'manage_woocommerce', 'view_woocommerce_reports' ), self::ORDER_CAPS, self::capabilities() ),
			self::MANAGER => array_merge( array( 'read' ), self::ORDER_CAPS, $manager ),
			self::PACKER  => array( 'read', self::CAP_VIEW_ORDERS, self::CAP_PACK, self::CAP_HANDOVER, self::CAP_USE_OPERATOR_APP ),
			self::DRIVER  => array( 'read', self::CAP_DELIVER, self::CAP_USE_OPERATOR_APP ),
		);
	}

	/**
	 * Translated role names.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::OWNER   => __( 'Store owner', 'logicweft-dispatch' ),
			self::MANAGER => __( 'Store manager', 'logicweft-dispatch' ),
			self::PACKER  => __( 'Packer', 'logicweft-dispatch' ),
			self::DRIVER  => __( 'Driver', 'logicweft-dispatch' ),
		);
	}

	/**
	 * Creates or refreshes the roles and gives administrators and shop managers every capability. Idempotent.
	 */
	public static function install(): void {
		$labels = self::labels();
		foreach ( self::map() as $role => $caps ) {
			remove_role( $role ); // Refresh: a later version may change a role's capabilities.
			add_role( $role, $labels[ $role ], array_fill_keys( $caps, true ) );
		}
		foreach ( self::FULL_ACCESS_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::capabilities() as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Reinstalls the roles when this version changed them.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Removes the roles and the capabilities given to administrators and shop managers.
	 */
	public static function uninstall(): void {
		foreach ( array_keys( self::map() ) as $role ) {
			remove_role( $role );
		}
		foreach ( self::FULL_ACCESS_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::capabilities() as $cap ) {
					$role->remove_cap( $cap );
				}
			}
		}
		delete_option( self::VERSION_OPTION );
	}
}
