<?php
/**
 * Uninstall: nothing is removed unless the owner turned on "Delete all data on uninstall"; then LogicWeft
 * Dispatch's tables, options, transients, user meta and roles go. WooCommerce orders always stay.
 *
 * @package LogicWeft\Dispatch
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/logicweft-dispatch-autoload.php';

\LogicWeft\Dispatch\Install\Installer::uninstall();
