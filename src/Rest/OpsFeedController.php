<?php
/**
 * `GET lwdispatch/v1/ops/feed`: the change feed the Operator App polls.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Operator\Events;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Operator\Feed\ChangeFeed;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The core's ChangeFeed over Operator\Events (docs/rest.md, wc-ops-core ADR-001 §5): an ETag of the latest seq, a 304
 * when nothing changed, else up to 200 events. The app polls every 15 s while visible and refetches its screen when
 * an event arrives.
 */
final class OpsFeedController {

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'respond' ),
				'permission_callback' => Permissions::capability( Roles::CAP_USE_OPERATOR_APP ),
				'args'                => ChangeFeed::args(
					__( 'Sequence number the app already has.', 'logicweft-dispatch' ),
					__( 'Only these event types.', 'logicweft-dispatch' )
				),
			)
		);
	}

	/**
	 * The feed page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function respond( WP_REST_Request $request ): WP_REST_Response {
		return ( new ChangeFeed( new Events() ) )->respond( $request, Schema::LIBRARY_KEY );
	}
}
