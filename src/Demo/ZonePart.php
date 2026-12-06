<?php
/**
 * Demo part: Delivery and Pickup in a shipping zone.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Demo;

use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Setup\Setup;
use WC_Shipping_Zones;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoRecorder;

/**
 * Checkout offers a method only in a shipping zone that holds it, so a demo store whose Delivery or Pickup is in no
 * zone would show no time slots. Each method that is on and in no zone goes into the zone the wizard suggests (the
 * one that covers the store's address; "Locations not covered by your other zones" only on a store with no other
 * zone, Checks::suggested_zone()). With no such zone nothing is added, and the "Add to this zone" form stays. A method
 * already in a zone is never touched; the ones the demo added are taken out again when it is removed, unless the
 * owner took them over first (keep(): finishing setup, or choosing their zone on the Delivery and pickup step), so
 * removing the demo before going live never takes delivery and pickup away from a store that relies on them (D-064).
 */
final class ZonePart implements DemoPart {

	/**
	 * The instance ids the owner took over (not autoloaded): removing the demo leaves them in their zone.
	 */
	public const KEPT = 'lwdispatch_demo_zone_kept';

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'zone';
	}

	/**
	 * Manifest kinds: the shipping method instances the demo added.
	 *
	 * @return list<string>
	 */
	public function kinds(): array {
		return array( 'zone_methods' );
	}

	/**
	 * Adds the methods that are on and in no zone to the suggested zone.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		delete_option( self::KEPT ); // A new demo: what was kept from an earlier one is the owner's already.
		$zone = Checks::suggested_zone();
		if ( null === $zone ) {
			return;
		}
		foreach ( Checks::without_zone() as $method ) {
			$instance = Checks::add_to_zone( $zone, $method );
			if ( null !== $instance ) {
				$recorder->record( 'zone_methods', $instance );
			}
		}
	}

	/**
	 * Takes the methods the demo added out of their zone, except the ones the owner took over.
	 *
	 * @param AuditContext             $context Context.
	 * @param array<string, list<int>> $ids     Ids by kind.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		if ( ! class_exists( WC_Shipping_Zones::class ) ) {
			return;
		}
		foreach ( self::removable( $ids['zone_methods'] ?? array() ) as $instance ) {
			$zone = WC_Shipping_Zones::get_zone_by( 'instance_id', $instance );
			if ( false !== $zone ) {
				$zone->delete_shipping_method( $instance );
			}
		}
	}

	/**
	 * How many of the methods the demo added are still in a zone, leaving out the ones the owner took over.
	 *
	 * @param array<string, list<int>> $ids Ids by kind.
	 */
	public function remaining( array $ids ): int {
		return count( self::removable( $ids['zone_methods'] ?? array() ) );
	}

	/**
	 * The owner takes over the methods the demo added (all of them, or those in one zone): removing the demo then
	 * leaves them where they are. Called when setup is finished and when the owner chooses a zone on the Delivery
	 * and pickup step. Nothing happens while no demo is loaded.
	 *
	 * @param int|null $zone_id Only the methods in this zone; null for all.
	 */
	public static function keep( ?int $zone_id = null ): void {
		$added = Setup::demo_ids( 'zone_methods' );
		if ( array() === $added || ! class_exists( WC_Shipping_Zones::class ) ) {
			return;
		}
		$kept = self::kept();
		foreach ( self::existing( $added ) as $instance ) {
			$zone = WC_Shipping_Zones::get_zone_by( 'instance_id', $instance );
			if ( null === $zone_id || ( false !== $zone && $zone_id === (int) $zone->get_id() ) ) {
				$kept[] = $instance;
			}
		}
		update_option( self::KEPT, array_values( array_unique( $kept ) ), false );
	}

	/**
	 * The methods that removing the demo would take out of their zone now: the ones it added that still exist and
	 * that the owner did not take over.
	 *
	 * @return int[]
	 */
	public static function pending(): array {
		return self::removable( Setup::demo_ids( 'zone_methods' ) );
	}

	/**
	 * The instance ids the owner took over.
	 *
	 * @return int[]
	 */
	private static function kept(): array {
		$kept = get_option( self::KEPT, array() );
		return is_array( $kept ) ? array_values( array_map( 'intval', $kept ) ) : array();
	}

	/**
	 * The instance ids among $ids that still exist and were not taken over.
	 *
	 * @param int[] $ids Shipping method instance ids.
	 * @return int[]
	 */
	private static function removable( array $ids ): array {
		return array_values( array_diff( self::existing( $ids ), self::kept() ) );
	}

	/**
	 * The instance ids among $ids that still exist.
	 *
	 * @param int[] $ids Shipping method instance ids.
	 * @return int[]
	 */
	private static function existing( array $ids ): array {
		if ( ! class_exists( WC_Shipping_Zones::class ) ) {
			return array();
		}
		$out = array();
		foreach ( $ids as $id ) {
			if ( (int) $id > 0 && false !== WC_Shipping_Zones::get_shipping_method( (int) $id ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}
}
