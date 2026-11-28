<?php
/**
 * Loads the autoloaders. In a release vendor-prefixed/ holds wc-ops-core prefixed with Strauss as
 * LogicWeft\Dispatch\Vendor\WcOpsCore (wc-ops-core ADR-008); in a checkout it is absent and Composer's
 * autoloader finds the unprefixed core through the ../wc-ops-core path repository.
 *
 * @package LogicWeft\Dispatch
 */

defined( 'ABSPATH' ) || exit;

if ( is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';
