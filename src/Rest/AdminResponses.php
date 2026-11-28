<?php
/**
 * Shared pieces of the admin routes.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use WP_Error;
use WP_REST_Response;

/**
 * Errors, the id argument and no-cache responses for `admin/*` (docs/rest.md conventions): a stale `version` is
 * `409 lwdispatch_conflict` with `data.current`; invalid fields are `400 lwdispatch_invalid` with `data.errors`
 * (field => code); a missing row is `404 lwdispatch_not_found`.
 */
final class AdminResponses {

	/**
	 * A response with no-cache headers.
	 *
	 * @param mixed $data   Body.
	 * @param int   $status Status.
	 */
	public static function ok( mixed $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}

	/**
	 * Someone else changed this.
	 *
	 * @param mixed $current The current object's payload, or null when it was deleted.
	 */
	public static function conflict( mixed $current ): WP_Error {
		return new WP_Error(
			'lwdispatch_conflict',
			__( 'Someone else changed this. The latest version is shown.', 'logicweft-dispatch' ),
			array(
				'status'  => 409,
				'current' => $current,
			)
		);
	}

	/**
	 * Invalid fields.
	 *
	 * @param array<string, string> $errors Field => code.
	 */
	public static function invalid( array $errors ): WP_Error {
		return new WP_Error(
			'lwdispatch_invalid',
			__( 'Check the highlighted fields.', 'logicweft-dispatch' ),
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}

	/**
	 * No such row.
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'lwdispatch_not_found', __( 'That item no longer exists.', 'logicweft-dispatch' ), array( 'status' => 404 ) );
	}

	/**
	 * The `{id}` path argument.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => static fn( $value ): bool => is_numeric( $value ) && (int) $value > 0,
			),
		);
	}

	/**
	 * A route definition.
	 *
	 * @param string                              $method   HTTP method.
	 * @param callable                            $callback Callback.
	 * @param callable                            $perm     Permission callback.
	 * @param array<string, array<string, mixed>> $args     Args.
	 * @return array<string, mixed>
	 */
	public static function route( string $method, callable $callback, callable $perm, array $args = array() ): array {
		return array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => $perm,
			'args'                => $args,
		);
	}
}
