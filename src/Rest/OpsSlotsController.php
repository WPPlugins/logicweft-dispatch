<?php
/**
 * `GET ops/slots`, `POST ops/pauses`, `DELETE ops/pauses/{id}`.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Fulfilment\Transaction;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Operator\Board;
use LogicWeft\Dispatch\Operator\Events;
use LogicWeft\Dispatch\Operator\Services;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The Slots screen (docs/rest.md): load per day and method, and pausing a slot or a method until a time, closing a
 * range, or resuming one early. Pauses and closures are audited and reach other screens through the change feed.
 */
final class OpsSlotsController {

	/**
	 * Longest pause or closure, in days.
	 */
	public const MAX_DAYS = 90;

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/slots',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'slots' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_ORDERS ),
				'args'                => Input::rest_args(
					array(
						'from' => array(
							'type' => 'text',
							'max'  => 10,
						),
						'days' => array(
							'type' => 'int',
							'min'  => 1,
							'max'  => 31,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/pauses',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'pause' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MANAGE_SLOTS ),
				'args'                => Input::rest_args(
					array(
						'method'    => array(
							'type' => 'key',
							'enum' => array( '', 'delivery', 'pickup' ),
						),
						'kind'      => array(
							'type' => 'key',
							'enum' => array( 'paused', 'closed' ),
						),
						'slot'      => array(
							'type' => 'text',
							'max'  => 40,
						),
						'starts_at' => array(
							'type' => 'text',
							'max'  => 40,
						),
						'until'     => array(
							'type' => 'text',
							'max'  => 40,
						),
						'reason'    => array(
							'type' => 'text',
							'max'  => 190,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/pauses/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'resume' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MANAGE_SLOTS ),
				'args'                => Input::rest_args(
					array(
						'id' => array(
							'type' => 'int',
							'min'  => 1,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/slots?from&days`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function slots( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$from = OpsErrors::date( $request->get_param( 'from' ) );
		if ( $from instanceof WP_Error ) {
			return $from;
		}
		$days = (int) ( $request->get_param( 'days' ) ?? 0 );
		$days = $days > 0 ? $days : max( 1, (int) Settings::get( Settings::DAYS_AHEAD ) );
		return new WP_REST_Response( Board::slots( $from, min( 31, $days ) ) );
	}

	/**
	 * A local or ISO time as UTC `Y-m-d H:i:s`, or null.
	 *
	 * @param string $value Value.
	 */
	public static function utc( string $value ): ?string {
		if ( '' === trim( $value ) ) {
			return null;
		}
		try {
			$at = new DateTimeImmutable( $value, Days::timezone() );
		} catch ( Exception ) {
			return null;
		}
		return $at->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * `POST ops/pauses { slot } | { method?, kind?, starts_at?, until, reason? }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function pause( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$kind   = 'closed' === $request->get_param( 'kind' ) ? 'closed' : 'paused';
		$reason = trim( (string) $request->get_param( 'reason' ) );
		$slot   = SlotRef::try_parse( (string) $request->get_param( 'slot' ) );
		$now    = gmdate( 'Y-m-d H:i:s' );
		if ( null !== $slot ) {
			$method = $slot->method->value;
			$starts = $slot->start->format( 'Y-m-d H:i:s' );
			$ends   = self::utc( (string) $request->get_param( 'until' ) ) ?? $slot->start->modify( '+1 minute' )->format( 'Y-m-d H:i:s' );
		} else {
			$method = (string) ( $request->get_param( 'method' ) ?? '' );
			$starts = self::utc( (string) $request->get_param( 'starts_at' ) ) ?? $now;
			$ends   = self::utc( (string) $request->get_param( 'until' ) );
		}
		if ( '' !== $method && null === Method::tryFrom( $method ) ) {
			return new WP_Error( 'lwdispatch_bad_method', __( 'Pick delivery, pickup or both.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
		}
		if ( null === $ends || $ends <= $starts || $ends <= $now ) {
			return new WP_Error( 'lwdispatch_bad_until', __( 'Pick an end time later than the start and later than now.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
		}
		if ( strtotime( $ends . ' UTC' ) - strtotime( $starts . ' UTC' ) > self::MAX_DAYS * DAY_IN_SECONDS ) {
			return new WP_Error( 'lwdispatch_too_long', __( 'A pause or closure can last 90 days at most.', 'logicweft-dispatch' ), array( 'status' => 422 ) );
		}
		$user = get_current_user_id();
		$id   = Transaction::run(
			static function () use ( $method, $kind, $starts, $ends, $reason, $user ): int {
				$id = Services::pauses()->add( $method, $kind, $starts, $ends, $reason, $user );
				Days::audit()->record(
					new AuditContext( Schema::LIBRARY_KEY, $user, new DateTimeImmutable( 'now' ) ),
					'closed' === $kind ? 'closure_added' : 'slot_paused',
					'closure',
					$id,
					null,
					array(
						'method'    => $method,
						'kind'      => $kind,
						'starts_at' => $starts,
						'ends_at'   => $ends,
					),
					null,
					'' === $reason ? null : $reason
				);
				Transaction::after_commit(
					static function () use ( $id, $method, $kind ): void {
						Events::record(
							'slot.paused',
							'closure',
							$id,
							array(
								'method' => $method,
								'kind'   => $kind,
							)
						);
					}
				);
				return $id;
			}
		);
		return new WP_REST_Response( self::current( (int) $id ), 201 );
	}

	/**
	 * `DELETE ops/pauses/{id}`: ends it now.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function resume( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id   = (int) $request->get_param( 'id' );
		$user = get_current_user_id();
		$done = Transaction::run(
			static function () use ( $id, $user ): bool {
				if ( ! Services::pauses()->end( $id, gmdate( 'Y-m-d H:i:s' ) ) ) {
					return false;
				}
				Days::audit()->record( new AuditContext( Schema::LIBRARY_KEY, $user, new DateTimeImmutable( 'now' ) ), 'slot_resumed', 'closure', $id, null, array( 'ended' => true ) );
				Transaction::after_commit(
					static function () use ( $id ): void {
						Events::record( 'slot.resumed', 'closure', $id );
					}
				);
				return true;
			}
		);
		if ( ! $done ) {
			return new WP_Error( 'lwdispatch_not_found', __( 'That pause has already ended.', 'logicweft-dispatch' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response(
			array(
				'id'      => $id,
				'resumed' => true,
			)
		);
	}

	/**
	 * A pause as REST, from the store.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>
	 */
	private static function current( int $id ): array {
		foreach ( Services::pauses()->current( '1970-01-01 00:00:00' ) as $row ) {
			if ( $row['id'] === $id ) {
				return Board::pause( $row );
			}
		}
		return array( 'id' => $id );
	}
}
