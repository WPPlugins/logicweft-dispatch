<?php
/**
 * The Operator App's screens.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Operator\Screens\Screen;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Operator\Screens\ScreenRegistry;

/**
 * The screen catalogue (docs/spec.md "Operator App"). Each screen needs one capability, so a role sees only what it
 * may do: packers get Today, Pick list and Handover; drivers get Deliveries; managers and owners also get Slots and
 * Day close. The order screen opens from Today, Handover and Deliveries and is no tab of its own. Add-ons add
 * JavaScript routes with `LwdispatchOps.registerRoute()`; they show under More.
 */
final class Screens {

	/**
	 * Every screen: path, capability, placement and priority. Labels come from label().
	 *
	 * @return array<string, array{path: string, capability: string, placement: string, priority: int}>
	 */
	public static function catalogue(): array {
		return array(
			'today'      => self::screen( '/today', Roles::CAP_VIEW_ORDERS, Screen::BAR, 10 ),
			'picklist'   => self::screen( '/picklist', Roles::CAP_PACK, Screen::BAR, 20 ),
			'handover'   => self::screen( '/handover', Roles::CAP_HANDOVER, Screen::BAR, 30 ),
			'deliveries' => self::screen( '/deliveries', Roles::CAP_DELIVER, Screen::BAR, 40 ),
			'slots'      => self::screen( '/slots', Roles::CAP_MANAGE_SLOTS, Screen::MORE, 50 ),
			'day-close'  => self::screen( '/day-close', Roles::CAP_CLOSE_DAY, Screen::MORE, 60 ),
			'more'       => self::screen( '/more', Roles::CAP_USE_OPERATOR_APP, Screen::MORE, 900 ),
		);
	}

	/**
	 * A screen's translated tab label.
	 *
	 * @param string $id Screen id.
	 */
	public static function label( string $id ): string {
		return match ( $id ) {
			'today'      => __( 'Today', 'logicweft-dispatch' ),
			'picklist'   => __( 'Pick list', 'logicweft-dispatch' ),
			'handover'   => __( 'Handover', 'logicweft-dispatch' ),
			'deliveries' => __( 'Deliveries', 'logicweft-dispatch' ),
			'slots'      => __( 'Slots', 'logicweft-dispatch' ),
			'day-close'  => __( 'Day close', 'logicweft-dispatch' ),
			'more'       => __( 'More', 'logicweft-dispatch' ),
			default      => $id,
		};
	}

	/**
	 * Registers the screens.
	 *
	 * @param ScreenRegistry $registry The app's registry.
	 */
	public static function register( ScreenRegistry $registry ): void {
		foreach ( self::catalogue() as $id => $screen ) {
			$registry->register( $id, $screen + array( 'label' => self::label( $id ) ) );
		}
	}

	/**
	 * One catalogue entry.
	 *
	 * @param string $path       Route.
	 * @param string $capability Needed to open it.
	 * @param string $placement  Screen::BAR or Screen::MORE.
	 * @param int    $priority   Lower first.
	 * @return array{path: string, capability: string, placement: string, priority: int}
	 */
	private static function screen( string $path, string $capability, string $placement, int $priority ): array {
		return array(
			'path'       => $path,
			'capability' => $capability,
			'placement'  => $placement,
			'priority'   => $priority,
		);
	}
}
