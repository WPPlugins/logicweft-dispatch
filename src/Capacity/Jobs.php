<?php
/**
 * Scheduled slot-engine jobs.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

use LogicWeft\Dispatch\Install\Installer;
use LogicWeft\Dispatch\Settings\Settings;

/**
 * Action Scheduler jobs (never WP-Cron timing for anything customer-facing):
 *
 * - every minute, expired holds are released (availability already ignores them before that);
 * - hourly, the counters of today's and tomorrow's slots are reconciled;
 * - nightly, the counters of the whole booking window (yesterday to `days_ahead`) are reconciled.
 */
final class Jobs {

	public const RELEASE_HOLDS     = 'lwdispatch_release_holds';
	public const RECONCILE_HOURLY  = 'lwdispatch_reconcile_hourly';
	public const RECONCILE_NIGHTLY = 'lwdispatch_reconcile_nightly';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( self::RELEASE_HOLDS, array( self::class, 'run' ) );
		add_action( self::RECONCILE_HOURLY, array( self::class, 'run' ) );
		add_action( self::RECONCILE_NIGHTLY, array( self::class, 'run' ) );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
		add_action( 'action_scheduler_before_process_queue', array( self::class, 'schedule' ) );
		add_action( 'lwdispatch_activated', array( self::class, 'schedule' ) );
	}

	/**
	 * Runs the job of the current Action Scheduler hook.
	 */
	public static function run(): void {
		match ( current_action() ) {
			self::RELEASE_HOLDS     => self::release_holds(),
			self::RECONCILE_HOURLY  => self::reconcile_hourly(),
			self::RECONCILE_NIGHTLY => self::reconcile_nightly(),
			default                 => null,
		};
	}

	/**
	 * Schedules the recurring jobs once.
	 */
	public static function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$jobs = array(
			self::RELEASE_HOLDS     => array( time() + MINUTE_IN_SECONDS, MINUTE_IN_SECONDS ),
			self::RECONCILE_HOURLY  => array( time() + HOUR_IN_SECONDS, HOUR_IN_SECONDS ),
			self::RECONCILE_NIGHTLY => array( (int) ( new \DateTimeImmutable( 'tomorrow 03:15', wp_timezone() ) )->getTimestamp(), DAY_IN_SECONDS ),
		);
		foreach ( $jobs as $hook => [ $start, $interval ] ) {
			if ( false === as_has_scheduled_action( $hook, array(), Installer::AS_GROUP ) ) {
				as_schedule_recurring_action( $start, $interval, $hook, array(), Installer::AS_GROUP, true );
			}
		}
	}

	/**
	 * Releases expired holds. Returns how many.
	 */
	public static function release_holds(): int {
		return ( new SlotLoad() )->release_expired();
	}

	/**
	 * Reconciles today and tomorrow.
	 *
	 * @return array<int, array{booked: array{int, int}, held: array{int, int}}>
	 */
	public static function reconcile_hourly(): array {
		$today = Clock::now()->setTimezone( wp_timezone() );
		return Reconcile::dates( $today->format( 'Y-m-d' ), $today->modify( '+1 day' )->format( 'Y-m-d' ) );
	}

	/**
	 * Reconciles the booking window.
	 *
	 * @return array<int, array{booked: array{int, int}, held: array{int, int}}>
	 */
	public static function reconcile_nightly(): array {
		$today = Clock::now()->setTimezone( wp_timezone() );
		$days  = max( 1, (int) Settings::get( Settings::DAYS_AHEAD ) );
		return Reconcile::dates( $today->modify( '-1 day' )->format( 'Y-m-d' ), $today->modify( "+{$days} days" )->format( 'Y-m-d' ) );
	}
}
