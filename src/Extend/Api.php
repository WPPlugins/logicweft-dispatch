<?php
/**
 * The public extension API version and fixed names.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Extend;

use LogicWeft\Dispatch\Woo\Methods;

/**
 * What an add-on may rely on. An add-on declares the API range it supports and checks it with is_compatible() on
 * `lwdispatch_loaded`. VERSION follows semver and is separate from the plugin version (docs/decisions.md D-010): a
 * minor bump adds hooks or methods, a major bump removes or changes them (after a deprecation release). Before API
 * 1.0 it is 0.x and may still change. Every hook is listed in docs/hooks.md.
 */
final class Api {

	public const VERSION = '0.3.0';

	public const REST_NAMESPACE = 'lwdispatch/v1';

	/**
	 * Top-level admin menu slug; add-ons add their screens as submenus of it.
	 */
	public const MENU_SLUG = 'logicweft-dispatch';

	/**
	 * Operator App script handle; a module bundle from another plugin declares it as a dependency so it loads after the shell.
	 */
	public const OPERATOR_SCRIPT_HANDLE = 'lwdispatch-operator';

	/**
	 * The Operator App's JS module registry global: registerRoute, registerOrderAction, registerOrderPanel,
	 * registerTodayCard, registerDeliveryStep.
	 */
	public const OPERATOR_JS_GLOBAL = 'LwdispatchOps';

	/**
	 * The delivery shipping method's id, as WooCommerce rates and orders carry it (a rate id is "lwdispatch_delivery:N").
	 */
	public const DELIVERY_METHOD_ID = Methods::DELIVERY;

	/**
	 * The pickup shipping method's id.
	 */
	public const PICKUP_METHOD_ID = Methods::PICKUP;

	/**
	 * Whether this API version is inside [min, below) — e.g. is_compatible( '0.1.0', '1.0.0' ).
	 *
	 * @param string      $min   Lowest supported version, inclusive.
	 * @param string|null $below First unsupported version, exclusive; null for no upper bound.
	 * @param string      $have  Version to test; this API's by default.
	 */
	public static function is_compatible( string $min, ?string $below = null, string $have = self::VERSION ): bool {
		if ( version_compare( $have, $min, '<' ) ) {
			return false;
		}
		return null === $below || version_compare( $have, $below, '<' );
	}
}
