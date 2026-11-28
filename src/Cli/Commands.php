<?php
/**
 * `wp lwdispatch …`: demo and maintenance commands.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Cli;

use LogicWeft\Dispatch\Capacity\Jobs;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoCommand;
use WP_CLI;

/**
 * Registered only when WP-CLI runs:
 * - `wp lwdispatch demo create|seed|remove|reset --user=<admin>`: the core's DemoCommand over the demo store
 *   (`create` is `seed`); the user needs Dispatch's settings capability;
 * - `wp lwdispatch reconcile [--all]`: the capacity guard's reconcile now — today and tomorrow, or with `--all`
 *   yesterday to the end of the booking window (the nightly run);
 * - `wp lwdispatch holds release`: releases expired cart holds now.
 * Output is WP-CLI's, untranslated, as WP-CLI's own is.
 */
final class Commands {

	/**
	 * Registers the commands when WP-CLI runs.
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( WP_CLI::class ) ) {
			return;
		}
		$demo = new DemoCommand( Setup::demo(), 'lwdispatch demo', Setup::CAPABILITY, Setup::context( ... ) );
		$demo->register();
		WP_CLI::add_command(
			'lwdispatch demo create',
			static function ( array $args, array $assoc_args ) use ( $demo ): void {
				$demo->seed( $args, $assoc_args );
			},
			array( 'shortdesc' => 'Loads the demo store (nothing when it is loaded). Run with --user.' )
		);
		WP_CLI::add_command(
			'lwdispatch reconcile',
			array( self::class, 'reconcile' ),
			array(
				'shortdesc' => 'Recounts the booked and held places of today\'s and tomorrow\'s slots and repairs any drift.',
				'synopsis'  => array(
					array(
						'type'        => 'flag',
						'name'        => 'all',
						'description' => 'Recount from yesterday to the end of the booking window, as the nightly run does.',
						'optional'    => true,
					),
				),
			)
		);
		WP_CLI::add_command( 'lwdispatch holds release', array( self::class, 'release' ), array( 'shortdesc' => 'Releases expired cart holds now.' ) );
	}

	/**
	 * `reconcile [--all]`.
	 *
	 * @param array<int, string>         $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Flags.
	 */
	public static function reconcile( array $args, array $assoc_args ): void {
		unset( $args );
		$drift = isset( $assoc_args['all'] ) ? Jobs::reconcile_nightly() : Jobs::reconcile_hourly();
		if ( array() === $drift ) {
			WP_CLI::success( 'All slot counters are correct.' );
			return;
		}
		foreach ( $drift as $load => $counts ) {
			WP_CLI::log( sprintf( 'Slot %1$d: booked %2$d → %3$d, held %4$d → %5$d', $load, $counts['booked'][0], $counts['booked'][1], $counts['held'][0], $counts['held'][1] ) );
		}
		WP_CLI::success( sprintf( 'Repaired the counters of %d slots.', count( $drift ) ) );
	}

	/**
	 * `holds release`.
	 */
	public static function release(): void {
		WP_CLI::success( sprintf( 'Released %d expired holds.', Jobs::release_holds() ) );
	}
}
