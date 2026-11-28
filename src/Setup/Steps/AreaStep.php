<?php
/**
 * Setup step: the delivery area.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup\Steps;

use LogicWeft\Dispatch\Area\InvalidData;
use LogicWeft\Dispatch\Area\StoreArea;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Rest\AdminAreaController;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Where the store delivers (D-004): a postcode list in WooCommerce's shipping-zone syntax or a radius around the
 * store's point, one flat fee and a minimum order. Validated and saved exactly as the Delivery area screen does
 * (Area\StoreArea, audited). May be skipped: an empty postcode list adds no limit beyond the shipping zone (D-023).
 */
final class AreaStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'area';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * Setup can finish without it.
	 */
	public function required(): bool {
		return false;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'type'        => array(
				'type' => 'key',
				'enum' => array( StoreArea::TYPE_POSTCODE, StoreArea::TYPE_RADIUS ),
			),
			'postcodes'   => array(
				'type' => 'textarea',
				'max'  => 20000,
			),
			'radius_km'   => array(
				'type' => 'text',
				'max'  => 12,
			),
			'store_point' => array(
				'type' => 'text',
				'max'  => 64,
			),
			'fee'         => array(
				'type' => 'text',
				'max'  => 20,
			),
			'min_order'   => array(
				'type' => 'text',
				'max'  => 20,
			),
		);
	}

	/**
	 * Current values, as the Delivery area screen sees them.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return AdminAreaController::payload() + array( 'delivery' => true === Settings::get( Settings::DELIVERY_ENABLED ) );
	}

	/**
	 * Validates and saves the area.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When a field is invalid.
	 */
	public function save( AuditContext $context, array $data ): void {
		$before = AdminAreaController::payload();
		$input  = array();
		foreach ( array( 'type', 'postcodes', 'radius_km', 'store_point', 'fee', 'min_order' ) as $key ) {
			$input[ $key ] = $data[ $key ] ?? $before[ $key ];
		}
		try {
			$area = StoreArea::from_array( $input );
		} catch ( InvalidData $e ) {
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => $e->errors ) );
			throw $refusal;
		}
		Settings::update( $area->to_settings() );
		$after = AdminAreaController::payload();
		( new StoreAuditTrail() )->record( 'area.updated', 'settings', null, array_diff_key( $before, array( 'currency' => 1 ) ), array_diff_key( $after, array( 'currency' => 1 ) ) );
	}
}
