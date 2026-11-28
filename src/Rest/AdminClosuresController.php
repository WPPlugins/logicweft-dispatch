<?php
/**
 * Admin closure routes.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use LogicWeft\Dispatch\Domain\Closure;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Slots\AuditTrail;
use LogicWeft\Dispatch\Slots\ClosureRepository;
use LogicWeft\Dispatch\Slots\Pauses\Pauses;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Slots\VersionConflict;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST admin/closures`, `PUT/DELETE admin/closures/{id}` (capability lwdispatch_manage_slots): holidays and
 * other closed periods set in advance, plus the timed pauses staff set from the Operator App (shown so they can be
 * ended here too). Times come in as ISO 8601 with an offset, or as store-local `Y-m-d`, `Y-m-d H:i` or
 * `Y-m-dTH:i`; they go out as ISO 8601 with the store's offset plus the local wall-clock time. Every change is
 * audited; a pause's end stays scheduled to match its row.
 */
final class AdminClosuresController {

	/**
	 * Longest closure, in days.
	 */
	public const MAX_DAYS = 366;

	/**
	 * Hooks the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$perm = Permissions::capability( Roles::CAP_MANAGE_SLOTS );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/closures',
			array(
				AdminResponses::route(
					'GET',
					array( self::class, 'index' ),
					$perm,
					Input::rest_args(
						array(
							'kind' => array(
								'type' => 'key',
								'enum' => array( Closure::CLOSED, Closure::PAUSED ),
							),
						)
					)
				),
				AdminResponses::route( 'POST', array( self::class, 'create' ), $perm, Input::rest_args( self::schema( true ) ) ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/closures/(?P<id>\d+)',
			array(
				AdminResponses::route( 'PUT', array( self::class, 'update' ), $perm, AdminResponses::id_arg() + Input::rest_args( self::schema( false ) ) ),
				AdminResponses::route(
					'DELETE',
					array( self::class, 'delete' ),
					$perm,
					AdminResponses::id_arg() + Input::rest_args(
						array(
							'version' => array(
								'type'     => 'int',
								'min'      => 1,
								'required' => true,
							),
						)
					)
				),
			)
		);
	}

	/**
	 * Closure fields.
	 *
	 * @param bool $create Whether the times are required.
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema( bool $create ): array {
		return array(
			'method'    => array(
				'type' => 'text',
				'max'  => 16,
			),
			'kind'      => array(
				'type' => 'key',
				'enum' => array( Closure::CLOSED, Closure::PAUSED ),
			),
			'starts_at' => array(
				'type'     => 'text',
				'max'      => 40,
				'required' => $create,
			),
			'ends_at'   => array(
				'type'     => 'text',
				'max'      => 40,
				'required' => $create,
			),
			'reason'    => array(
				'type' => 'text',
				'max'  => 190,
			),
			'version'   => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => ! $create,
			),
		);
	}

	/**
	 * GET admin/closures: everything that has not ended yet.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function index( WP_REST_Request $request ): WP_REST_Response {
		$kind = $request->get_param( 'kind' );
		$list = ( new ClosureRepository() )->upcoming( self::now(), is_string( $kind ) && '' !== $kind ? $kind : null );
		return AdminResponses::ok(
			array(
				'closures' => array_map( array( self::class, 'shape' ), $list ),
				'timezone' => wp_timezone_string(),
				'now'      => self::now()->setTimezone( wp_timezone() )->format( 'c' ),
			)
		);
	}

	/**
	 * POST admin/closures.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$closure = self::build( $request, null );
		if ( $closure instanceof WP_Error ) {
			return $closure;
		}
		$saved = ( new ClosureRepository() )->create( $closure, get_current_user_id() );
		Pauses::schedule( $saved );
		self::audit()->record( Closure::PAUSED === $saved->kind ? 'pause.created' : 'closure.created', 'closure', $saved->id, null, Pauses::plain( $saved ), $saved->reason );
		return AdminResponses::ok( self::shape( $saved ), 201 );
	}

	/**
	 * PUT admin/closures/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$repo    = new ClosureRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		$version = (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( self::shape( $current ) );
		}
		$closure = self::build( $request, $current );
		if ( $closure instanceof WP_Error ) {
			return $closure;
		}
		try {
			$saved = $repo->update( $closure, $version );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof Closure ? self::shape( $e->current ) : null );
		}
		Pauses::unschedule( $current );
		Pauses::schedule( $saved );
		self::audit()->record( 'closure.updated', 'closure', $saved->id, Pauses::plain( $current ), Pauses::plain( $saved ), $saved->reason );
		return AdminResponses::ok( self::shape( $saved ) );
	}

	/**
	 * DELETE admin/closures/{id}: reopens a closed period or ends a pause now.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$repo    = new ClosureRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		try {
			$repo->delete( $current->id, (int) $request->get_param( 'version' ) );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof Closure ? self::shape( $e->current ) : null );
		}
		Pauses::unschedule( $current );
		self::audit()->record( Closure::PAUSED === $current->kind ? 'pause.resumed' : 'closure.deleted', 'closure', $current->id, Pauses::plain( $current ), null );
		return AdminResponses::ok(
			array(
				'deleted' => true,
				'id'      => $current->id,
			)
		);
	}

	/**
	 * A closure as the admin screen sees it.
	 *
	 * @param Closure $closure Closure.
	 * @return array<string, mixed>
	 */
	public static function shape( Closure $closure ): array {
		$tz = wp_timezone();
		return array(
			'id'           => $closure->id,
			'method'       => null === $closure->method ? '' : $closure->method->value,
			'kind'         => $closure->kind,
			'starts_at'    => $closure->starts->setTimezone( $tz )->format( 'c' ),
			'ends_at'      => $closure->ends->setTimezone( $tz )->format( 'c' ),
			'starts_local' => $closure->starts->setTimezone( $tz )->format( 'Y-m-d H:i' ),
			'ends_local'   => $closure->ends->setTimezone( $tz )->format( 'Y-m-d H:i' ),
			'reason'       => $closure->reason,
			'version'      => $closure->version,
		);
	}

	/**
	 * An instant from ISO 8601 with an offset, or a store-local date or date and time; null when it is neither.
	 *
	 * @param string       $text Text.
	 * @param DateTimeZone $tz   Store time zone.
	 */
	public static function parse_time( string $text, DateTimeZone $tz ): ?DateTimeImmutable {
		$text = trim( $text );
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $text ) ) {
			$at = DateTimeImmutable::createFromFormat( '!Y-m-d', $text, $tz );
			return false === $at || $at->format( 'Y-m-d' ) !== $text ? null : $at->setTime( 0, 0 );
		}
		if ( 1 === preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})$/', $text, $m ) ) {
			$at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $m[1] . ' ' . $m[2], $tz );
			return false === $at || $at->format( 'Y-m-d H:i' ) !== $m[1] . ' ' . $m[2] ? null : $at;
		}
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:?\d{2})$/', $text ) ) {
			try {
				return new DateTimeImmutable( $text );
			} catch ( Exception ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * A closure from the request over the current one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param Closure|null    $current Current row when updating.
	 * @return Closure|WP_Error
	 */
	private static function build( WP_REST_Request $request, ?Closure $current ) {
		$tz     = wp_timezone();
		$utc    = new DateTimeZone( 'UTC' );
		$errors = array();

		$method_raw = $request->get_param( 'method' );
		$method     = $current?->method;
		if ( null !== $method_raw ) {
			$method = '' === $method_raw ? null : Method::tryFrom( (string) $method_raw );
			if ( '' !== $method_raw && null === $method ) {
				$errors['method'] = 'invalid';
			}
		}
		$kind = (string) ( $request->get_param( 'kind' ) ?? $current?->kind ?? Closure::CLOSED );

		$starts = null === $request->get_param( 'starts_at' ) ? $current?->starts : self::parse_time( (string) $request->get_param( 'starts_at' ), $tz );
		$ends   = null === $request->get_param( 'ends_at' ) ? $current?->ends : self::parse_time( (string) $request->get_param( 'ends_at' ), $tz );
		if ( null === $starts ) {
			$errors['starts_at'] = 'invalid';
		}
		if ( null === $ends ) {
			$errors['ends_at'] = 'invalid';
		}
		if ( null !== $starts && null !== $ends ) {
			if ( $ends <= $starts ) {
				$errors['ends_at'] = 'order';
			} elseif ( $ends <= self::now() ) {
				$errors['ends_at'] = 'past';
			} elseif ( $ends > $starts->modify( '+' . self::MAX_DAYS . ' days' ) ) {
				$errors['ends_at'] = 'range';
			}
		}
		if ( array() !== $errors || null === $starts || null === $ends ) {
			return AdminResponses::invalid( $errors );
		}
		try {
			return new Closure(
				$current?->id ?? 0,
				$method,
				$kind,
				$starts->setTimezone( $utc ),
				$ends->setTimezone( $utc ),
				(string) ( $request->get_param( 'reason' ) ?? $current?->reason ?? '' ),
				$current?->version ?? 1,
			);
		} catch ( InvalidArgumentException ) {
			return AdminResponses::invalid( array( 'kind' => 'invalid' ) );
		}
	}

	/**
	 * Now, UTC.
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
	}

	/**
	 * The audit log.
	 */
	private static function audit(): AuditTrail {
		return new StoreAuditTrail();
	}
}
