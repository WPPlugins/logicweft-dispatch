<?php
/**
 * Demo part: products and weekly hours.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Demo;

use DateTimeImmutable;
use LogicWeft\Dispatch\Domain\SlotRule;
use LogicWeft\Dispatch\Rest\AdminSlotRulesController;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Setup\Presets;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Slots\SlotRuleRepository;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Slots\VersionConflict;
use WC_Product;
use WC_Product_Simple;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoRecorder;

/**
 * Six products for the store type (DemoData), and weekly hours where the store has none: for each method that is on,
 * the store type's window (Presets) on its days when the method has no hours yet, and on today's and tomorrow's
 * weekday when those have none, so the demo orders have slots. The store's own hours are never changed; the rules
 * the demo adds are removed with it.
 */
final class CatalogPart implements DemoPart {

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'catalog';
	}

	/**
	 * Manifest kinds.
	 *
	 * @return list<string>
	 */
	public function kinds(): array {
		return array( 'products', 'slot_rules' );
	}

	/**
	 * Seeds the products and hours.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		$type = (string) Settings::get( Settings::STORE_TYPE );
		foreach ( DemoData::products( $type ) as $row ) {
			$product = new WC_Product_Simple();
			$product->set_name( $row[0] );
			$product->set_regular_price( $row[1] );
			$product->set_status( 'publish' );
			$product->set_catalog_visibility( 'visible' );
			$recorder->flag_object( 'products', $product );
		}

		$repo  = new SlotRuleRepository();
		$audit = new StoreAuditTrail();
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$near  = array( (int) $today->format( 'N' ), (int) $today->modify( '+1 day' )->format( 'N' ) );
		foreach ( Checks::enabled() as $method ) {
			$window = Presets::hours( $type, $method );
			$days   = array() === $repo->active( $method ) ? $window['days'] : array();
			foreach ( array_unique( array_merge( $days, $near ) ) as $day ) {
				$rule = new SlotRule( 0, $method, (int) $day, $window['opens'], $window['closes'], $window['slot_minutes'], $window['capacity'] );
				if ( in_array( (int) $day, $near, true ) && ! in_array( (int) $day, $days, true ) && self::has_day( $repo->active( $method ), (int) $day ) ) {
					continue;
				}
				if ( null !== $repo->overlapping( $rule ) ) {
					continue;
				}
				$saved = $repo->create( $rule );
				$audit->record( 'slot_rule.created', 'slot_rule', $saved->id, null, AdminSlotRulesController::shape( $saved ) );
				$recorder->record( 'slot_rules', $saved->id );
			}
		}
	}

	/**
	 * Removes the hours the demo added and the products still flagged.
	 *
	 * @param AuditContext             $context Context.
	 * @param array<string, list<int>> $ids     Ids by kind.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		$repo  = new SlotRuleRepository();
		$audit = new StoreAuditTrail();
		foreach ( $ids['slot_rules'] ?? array() as $id ) {
			$rule = $repo->find( (int) $id );
			if ( null === $rule ) {
				continue;
			}
			try {
				$repo->delete( $rule->id, $rule->version );
			} catch ( VersionConflict ) {
				continue; // Changed meanwhile; the guard counts it as left.
			}
			$audit->record( 'slot_rule.deleted', 'slot_rule', $rule->id, AdminSlotRulesController::shape( $rule ), null );
		}
		foreach ( $this->flagged( $ids['products'] ?? array() ) as $product ) {
			$product->delete( true );
		}
	}

	/**
	 * How many of the demo's rules and flagged products are left.
	 *
	 * @param array<string, list<int>> $ids Ids by kind.
	 */
	public function remaining( array $ids ): int {
		$repo = new SlotRuleRepository();
		$left = count( $this->flagged( $ids['products'] ?? array() ) );
		foreach ( $ids['slot_rules'] ?? array() as $id ) {
			if ( null !== $repo->find( (int) $id ) ) {
				++$left;
			}
		}
		return $left;
	}

	/**
	 * Whether any rule opens on a weekday.
	 *
	 * @param SlotRule[] $rules Rules.
	 * @param int        $day   ISO weekday.
	 */
	private static function has_day( array $rules, int $day ): bool {
		foreach ( $rules as $rule ) {
			if ( $rule->weekday === $day ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The products among ids that still carry the demo flag.
	 *
	 * @param int[] $ids Product ids.
	 * @return WC_Product[]
	 */
	private function flagged( array $ids ): array {
		$flag = Setup::demo()->flag();
		$out  = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( $product instanceof WC_Product && $flag->is_object( $product ) ) {
				$out[] = $product;
			}
		}
		return $out;
	}
}
