<?php
/**
 * Keeps page caches and CDNs away from the Operator App and its REST responses.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use LogicWeft\Dispatch\Extend\Api;
use WP_HTTP_Response;
use WP_REST_Request;

/**
 * As Plattivo's Infrastructure\NoCache, plus Cloudflare APO. Besides WordPress's no-cache headers, the signals the
 * common caches read: `DONOTCACHEPAGE` (WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache and most host
 * caches), `X-LiteSpeed-Cache-Control: no-cache` (LiteSpeed's server cache), `CF-Edge-Cache: no-cache` (Cloudflare
 * APO) and `Cache-Control: no-store, private`. REST responses on `ops/*` and `admin/*` get the same
 * headers whoever's controller answers them (docs/rest.md conventions).
 */
final class NoCache {

	/**
	 * Headers every app and staff REST response carries.
	 *
	 * @var array<string, string>
	 */
	public const HEADERS = array(
		'Cache-Control'             => 'no-store, no-cache, must-revalidate, max-age=0, private',
		'X-LiteSpeed-Cache-Control' => 'no-cache',
		'CF-Edge-Cache'             => 'no-cache',
	);

	/**
	 * Hooks the REST headers.
	 */
	public static function register(): void {
		add_filter( 'rest_post_dispatch', array( self::class, 'rest_headers' ), 10, 3 );
	}

	/**
	 * Marks this page request uncacheable and sends the headers.
	 */
	public static function send(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' shared constant.
		}
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		foreach ( self::HEADERS as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}

	/**
	 * Whether a REST route is a staff one.
	 *
	 * @param string $route Route, e.g. "/lwdispatch/v1/ops/today".
	 */
	public static function is_private_route( string $route ): bool {
		$base = '/' . Api::REST_NAMESPACE . '/';
		foreach ( array( 'ops/', 'admin/' ) as $prefix ) {
			if ( str_starts_with( $route, $base . $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds the headers to private REST responses.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_headers( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof WP_HTTP_Response && $request instanceof WP_REST_Request && self::is_private_route( $request->get_route() ) ) {
			foreach ( self::HEADERS as $name => $value ) {
				$response->header( $name, $value );
			}
		}
		return $response;
	}
}
