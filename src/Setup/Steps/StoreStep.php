<?php
/**
 * Setup step: the store and its type.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup\Steps;

use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Presets;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Woo\Methods;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * The store type (`store_type`). With "Use the starting values" ticked, the type's preset (Presets) fills the
 * methods' lead times, cut-offs, days ahead and the new-rule defaults, and the Weekly hours step offers its window.
 * The store's address and time zone are WooCommerce's and WordPress's own; this step shows them with a link.
 */
final class StoreStep implements SetupStep {

	/**
	 * Remembered in the setup progress: the type whose preset was applied last.
	 */
	public const PRESET = 'preset';

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'store';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * Setup needs a store type.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'store_type' => array(
				'type'     => 'key',
				'enum'     => Settings::STORE_TYPES,
				'required' => true,
			),
			'preset'     => 'bool',
		);
	}

	/**
	 * Current values.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return array(
			'store_type' => (string) Settings::get( Settings::STORE_TYPE ),
			'address'    => function_exists( 'WC' ) ? Methods::store_address() : '',
			'timezone'   => wp_timezone_string(),
			'applied'    => (string) Setup::progress()->value( self::PRESET ),
		);
	}

	/**
	 * Saves the type and, when asked, its preset.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		$type   = (string) $data['store_type'];
		$values = array( Settings::STORE_TYPE => $type );
		if ( true === ( $data['preset'] ?? false ) ) {
			$values += Presets::for_type( $type )['settings'];
			Setup::progress()->remember( self::PRESET, $type );
		}
		Settings::update( $values );
	}
}
