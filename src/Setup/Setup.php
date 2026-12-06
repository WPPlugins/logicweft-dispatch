<?php
/**
 * The setup wizard and the demo store, on the core's Setup and Demo.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Cli\Commands;
use LogicWeft\Dispatch\Demo\CatalogPart;
use LogicWeft\Dispatch\Demo\OrdersPart;
use LogicWeft\Dispatch\Demo\ZonePart;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Requirements;
use LogicWeft\Dispatch\Setup\Steps\AreaStep;
use LogicWeft\Dispatch\Setup\Steps\DemoStep;
use LogicWeft\Dispatch\Setup\Steps\FinishStep;
use LogicWeft\Dispatch\Setup\Steps\HoursStep;
use LogicWeft\Dispatch\Setup\Steps\MethodsStep;
use LogicWeft\Dispatch\Setup\Steps\StaffStep;
use LogicWeft\Dispatch\Setup\Steps\StoreStep;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoRunner;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\Readiness;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupProgress;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupSteps;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\Wizard;

/**
 * Builds the core's wizard and demo runner for the store (as LogicWeft Studio does): steps store, methods, hours,
 * area, staff, demo and finish (the final one), add-on steps through `lwdispatch_setup_steps`; demo parts zone,
 * catalog and orders through `lwdispatch_demo_parts`. The slot rules, settings and capacity guard run their own
 * transactions and fire their hooks after their own commit, so the core's transaction callable runs the callback as
 * it is; a failed demo part is undone by the runner from what it recorded.
 */
final class Setup {

	public const PREFIX = 'lwdispatch';

	public const FINAL_STEP = 'finish';

	public const CAPABILITY = Roles::CAP_MANAGE_SETTINGS;

	/**
	 * The wizard, built once.
	 *
	 * @var Wizard|null
	 */
	private static ?Wizard $wizard = null;

	/**
	 * The demo runner, built once.
	 *
	 * @var DemoRunner|null
	 */
	private static ?DemoRunner $demo = null;

	/**
	 * Hooks the wizard screen, the overview panel and the WP-CLI commands.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			SetupPage::register();
		}
		Commands::register();
	}

	/**
	 * Setup progress (`lwdispatch_setup`, `lwdispatch_setup_complete`).
	 */
	public static function progress(): SetupProgress {
		return new SetupProgress( self::PREFIX, self::FINAL_STEP );
	}

	/**
	 * Whether setup is finished.
	 */
	public static function complete(): bool {
		return self::progress()->complete();
	}

	/**
	 * The wizard.
	 */
	public static function wizard(): Wizard {
		self::$wizard ??= new Wizard(
			self::progress(),
			static function ( SetupSteps $steps ): void {
				$steps->register( new StoreStep() );
				$steps->register( new MethodsStep() );
				$steps->register( new HoursStep() );
				$steps->register( new AreaStep() );
				$steps->register( new StaffStep() );
				$steps->register( new DemoStep() );
				/**
				 * Lets add-ons add setup steps (LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep); the Finish step stays last.
				 *
				 * @since 0.1.0
				 * @param SetupSteps $steps The steps.
				 */
				do_action( 'lwdispatch_setup_steps', $steps ); // Hooks::SETUP_STEPS.
				$steps->register( new FinishStep() );
			},
			self::transaction(),
			static fn( string $capability ): bool => current_user_can( self::CAPABILITY ) && current_user_can( $capability )
		);
		return self::$wizard;
	}

	/**
	 * The demo store.
	 */
	public static function demo(): DemoRunner {
		self::$demo ??= new DemoRunner(
			self::PREFIX,
			static function (): array {
				$parts = array( new ZonePart(), new CatalogPart(), new OrdersPart() );
				/**
				 * Demo parts (LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoPart) in seeding order; add-ons append theirs after these.
				 * Parts are removed in reverse order.
				 *
				 * @since 0.1.0
				 * @param \LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoPart[] $parts Parts.
				 */
				return array_values( (array) apply_filters( 'lwdispatch_demo_parts', $parts ) ); // Hooks::DEMO_PARTS.
			},
			self::transaction()
		);
		return self::$demo;
	}

	/**
	 * The readiness checks: the core's, then the store's own (weekly hours and shipping zones).
	 */
	public static function readiness(): Readiness {
		return new Readiness( Requirements::WC, Requirements::WP, Requirements::PHP, Closure::fromCallable( array( Checks::class, 'store' ) ) );
	}

	/**
	 * The core's command context for a user.
	 *
	 * @param int $user_id User id.
	 */
	public static function context( int $user_id ): AuditContext {
		return new AuditContext( Schema::LIBRARY_KEY, $user_id, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * The demo's manifest ids of one kind.
	 *
	 * @param string $kind Kind.
	 * @return int[]
	 */
	public static function demo_ids( string $kind ): array {
		$manifest = get_option( self::demo()->option(), array() );
		return is_array( $manifest ) && is_array( $manifest[ $kind ] ?? null ) ? array_values( array_map( 'intval', $manifest[ $kind ] ) ) : array();
	}

	/**
	 * Runs the callback as it is (see the class comment).
	 *
	 * @return Closure(Closure(): mixed): mixed
	 */
	private static function transaction(): Closure {
		return static fn( Closure $callback ): mixed => $callback();
	}

	/**
	 * Forgets the built objects (tests).
	 */
	public static function reset(): void {
		self::$wizard = null;
		self::$demo   = null;
	}
}
