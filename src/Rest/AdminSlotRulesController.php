<?php
/**
 * Admin slot-rule routes.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Rest;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRule;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Slots\AuditTrail;
use LogicWeft\Dispatch\Slots\FutureCapacity;
use LogicWeft\Dispatch\Slots\SlotRuleRepository;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Slots\VersionConflict;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST admin/slot-rules`, `PUT/DELETE admin/slot-rules/{id}` (capability lwdispatch_manage_slots). A rule is
 * one opening window of a method on a weekday; windows of the same method and weekday may not overlap. A capacity
 * edit carries to the rule's future slots already in use (FutureCapacity). Every change is audited.
 */
final class AdminSlotRulesController {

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
			'/admin/slot-rules',
			array(
				AdminResponses::route( 'GET', array( self::class, 'index' ), $perm ),
				AdminResponses::route( 'POST', array( self::class, 'create' ), $perm, Input::rest_args( self::schema( true ) ) ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/slot-rules/(?P<id>\d+)',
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
	 * Rule fields.
	 *
	 * @param bool $create Whether method, weekday and the times are required.
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema( bool $create ): array {
		return array(
			'method'       => array(
				'type'     => 'key',
				'enum'     => Method::values(),
				'required' => $create,
			),
			'weekday'      => array(
				'type'     => 'int',
				'min'      => 1,
				'max'      => 7,
				'required' => $create,
			),
			'opens'        => array(
				'type'     => 'text',
				'max'      => 5,
				'required' => $create,
			),
			'closes'       => array(
				'type'     => 'text',
				'max'      => 5,
				'required' => $create,
			),
			'slot_minutes' => array(
				'type' => 'int',
				'min'  => SlotRule::MIN_SLOT_MINUTES,
				'max'  => SlotRule::MAX_SLOT_MINUTES,
			),
			'capacity'     => array(
				'type' => 'int',
				'min'  => 1,
				'max'  => SlotRule::MAX_CAPACITY,
			),
			'active'       => array( 'type' => 'bool' ),
			'version'      => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => ! $create,
			),
		);
	}

	/**
	 * GET admin/slot-rules.
	 */
	public static function index(): WP_REST_Response {
		return AdminResponses::ok(
			array(
				'rules'    => array_map( array( self::class, 'shape' ), ( new SlotRuleRepository() )->all() ),
				'defaults' => array(
					'slot_minutes' => (int) Settings::get( Settings::DEFAULT_SLOT_MINUTES ),
					'capacity'     => (int) Settings::get( Settings::DEFAULT_CAPACITY ),
				),
				'timezone' => wp_timezone_string(),
			)
		);
	}

	/**
	 * POST admin/slot-rules.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$rule = self::build( $request, null );
		if ( $rule instanceof WP_Error ) {
			return $rule;
		}
		$repo    = new SlotRuleRepository();
		$overlap = $repo->overlapping( $rule );
		if ( null !== $overlap ) {
			return self::overlap( $overlap );
		}
		$saved = $repo->create( $rule );
		self::audit()->record( 'slot_rule.created', 'slot_rule', $saved->id, null, self::shape( $saved ) );
		return AdminResponses::ok( self::shape( $saved ), 201 );
	}

	/**
	 * PUT admin/slot-rules/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$repo    = new SlotRuleRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		$version = (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( self::shape( $current ) );
		}
		$rule = self::build( $request, $current );
		if ( $rule instanceof WP_Error ) {
			return $rule;
		}
		$overlap = $repo->overlapping( $rule );
		if ( null !== $overlap ) {
			return self::overlap( $overlap );
		}
		try {
			$saved = $repo->update( $rule, $version );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof SlotRule ? self::shape( $e->current ) : null );
		}
		if ( $saved->capacity !== $current->capacity ) {
			( new FutureCapacity() )->apply( $saved, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
		}
		self::audit()->record( 'slot_rule.updated', 'slot_rule', $saved->id, self::shape( $current ), self::shape( $saved ) );
		return AdminResponses::ok( self::shape( $saved ) );
	}

	/**
	 * DELETE admin/slot-rules/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$repo    = new SlotRuleRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		try {
			$repo->delete( $current->id, (int) $request->get_param( 'version' ) );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof SlotRule ? self::shape( $e->current ) : null );
		}
		self::audit()->record( 'slot_rule.deleted', 'slot_rule', $current->id, self::shape( $current ), null );
		return AdminResponses::ok(
			array(
				'deleted' => true,
				'id'      => $current->id,
			)
		);
	}

	/**
	 * A rule as the admin screen sees it.
	 *
	 * @param SlotRule $rule Rule.
	 * @return array<string, mixed>
	 */
	public static function shape( SlotRule $rule ): array {
		return array(
			'id'           => $rule->id,
			'method'       => $rule->method->value,
			'weekday'      => $rule->weekday,
			'opens'        => $rule->opens,
			'closes'       => $rule->closes,
			'slot_minutes' => $rule->slot_minutes,
			'capacity'     => $rule->capacity,
			'active'       => $rule->active,
			'slots'        => count( $rule->starts() ),
			'version'      => $rule->version,
		);
	}

	/**
	 * A rule from the request over the current one (or the defaults).
	 *
	 * @param WP_REST_Request $request Request.
	 * @param SlotRule|null   $current Current rule when updating.
	 * @return SlotRule|WP_Error
	 */
	private static function build( WP_REST_Request $request, ?SlotRule $current ) {
		$value  = static fn( string $key, mixed $fallback ): mixed => null === $request->get_param( $key ) ? $fallback : $request->get_param( $key );
		$opens  = (string) $value( 'opens', $current?->opens ?? '' );
		$closes = (string) $value( 'closes', $current?->closes ?? '' );
		$errors = array();
		if ( null === SlotRule::minutes( $opens ) ) {
			$errors['opens'] = 'invalid';
		}
		if ( null === SlotRule::minutes( $closes ) ) {
			$errors['closes'] = 'invalid';
		} elseif ( ! isset( $errors['opens'] ) && (int) SlotRule::minutes( $closes ) <= (int) SlotRule::minutes( $opens ) ) {
			$errors['closes'] = 'order';
		}
		$minutes = (int) $value( 'slot_minutes', $current?->slot_minutes ?? (int) Settings::get( Settings::DEFAULT_SLOT_MINUTES ) );
		if ( array() === $errors && (int) SlotRule::minutes( $closes ) - (int) SlotRule::minutes( $opens ) < $minutes ) {
			$errors['slot_minutes'] = 'too_long';
		}
		if ( array() !== $errors ) {
			return AdminResponses::invalid( $errors );
		}
		try {
			return new SlotRule(
				$current?->id ?? 0,
				Method::from( (string) $value( 'method', $current?->method->value ?? '' ) ),
				(int) $value( 'weekday', $current?->weekday ?? 0 ),
				$opens,
				$closes,
				$minutes,
				(int) $value( 'capacity', $current?->capacity ?? (int) Settings::get( Settings::DEFAULT_CAPACITY ) ),
				(bool) $value( 'active', $current?->active ?? true ),
				$current?->version ?? 1,
			);
		} catch ( InvalidArgumentException | \ValueError ) {
			return AdminResponses::invalid( array( 'rule' => 'invalid' ) );
		}
	}

	/**
	 * The overlap error.
	 *
	 * @param SlotRule $other The window it overlaps.
	 */
	private static function overlap( SlotRule $other ): WP_Error {
		return new WP_Error(
			'lwdispatch_overlap',
			/* translators: 1: opening time, 2: closing time */
			sprintf( __( 'This overlaps the %1$s–%2$s window on the same day. Change the times or edit that window.', 'logicweft-dispatch' ), $other->opens, $other->closes ),
			array(
				'status' => 409,
				'errors' => array( 'opens' => 'overlap' ),
				'other'  => self::shape( $other ),
			)
		);
	}

	/**
	 * The audit log.
	 */
	private static function audit(): AuditTrail {
		return new StoreAuditTrail();
	}
}
