<?php
/**
 * REST permission callbacks.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use WP_Error;
use WP_REST_Request;

/**
 * Shared permission_callback builders for `lwdispatch/v1` and add-on namespaces. Every route uses one: staff
 * routes check a Dispatch capability (cookie auth with the wp_rest nonce, which WordPress verifies before the
 * callback runs); public write routes check the public nonce. Rate limiting lives in the public controllers.
 */
final class Permissions {

	/**
	 * Nonce action for public write requests (sent as X-Lwdispatch-Nonce by the checkout slot picker).
	 */
	public const PUBLIC_NONCE_ACTION = 'lwdispatch_public';

	/**
	 * A callback allowing users with a capability.
	 *
	 * @param string $capability Capability, e.g. Roles::CAP_PACK.
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function capability( string $capability ): callable {
		return static function () use ( $capability ) {
			if ( current_user_can( $capability ) ) {
				return true;
			}
			return new WP_Error( 'lwdispatch_forbidden', __( 'You do not have permission to do that.', 'logicweft-dispatch' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * A callback allowing users with any of the capabilities.
	 *
	 * @param string[] $capabilities Capabilities.
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function any( array $capabilities ): callable {
		return static function () use ( $capabilities ) {
			foreach ( $capabilities as $capability ) {
				if ( current_user_can( $capability ) ) {
					return true;
				}
			}
			return new WP_Error( 'lwdispatch_forbidden', __( 'You do not have permission to do that.', 'logicweft-dispatch' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * Public write routes (holding a slot): a valid public nonce in the X-Lwdispatch-Nonce header.
	 *
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function public_nonce(): callable {
		return static function ( WP_REST_Request $request ) {
			$nonce = (string) $request->get_header( 'x_lwdispatch_nonce' );
			if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, self::PUBLIC_NONCE_ACTION ) ) {
				return true;
			}
			return new WP_Error( 'lwdispatch_bad_nonce', __( 'Your session expired. Reload the page and try again.', 'logicweft-dispatch' ), array( 'status' => 403 ) );
		};
	}
}
