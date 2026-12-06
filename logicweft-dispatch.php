<?php
/**
 * Plugin Name:          LogicWeft Dispatch – Delivery Slots, Click & Collect and Drivers for WooCommerce
 * Plugin URI:           https://logicweft.com/plugins
 * Description:          Delivery and pickup time slots at checkout with capacity, a packing board, QR pickup handover, a driver view and day close for local stores on WooCommerce.
 * Version:              1.2.0
 * Author:               LogicWeft
 * Author URI:           https://logicweft.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          logicweft-dispatch
 * Domain Path:          /languages
 * Requires at least:    6.6
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.5
 * WC tested up to:      11.3
 *
 * @package LogicWeft\Dispatch
 */

defined( 'ABSPATH' ) || exit;

define( 'LWDISPATCH_VERSION', '1.2.0' );
define( 'LWDISPATCH_FILE', __FILE__ );
define( 'LWDISPATCH_PATH', plugin_dir_path( __FILE__ ) );
define( 'LWDISPATCH_URL', plugin_dir_url( __FILE__ ) );

require_once LWDISPATCH_PATH . 'logicweft-dispatch-autoload.php';

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LWDISPATCH_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', LWDISPATCH_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! \LogicWeft\Dispatch\Requirements::met() ) {
			return; // Requirements shows its single admin notice.
		}
		\LogicWeft\Dispatch\Plugin::boot();
	}
);

register_activation_hook( __FILE__, array( \LogicWeft\Dispatch\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \LogicWeft\Dispatch\Install\Installer::class, 'deactivate' ) );
