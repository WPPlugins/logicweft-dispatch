<?php
/**
 * Setup step: delivery and pickup.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup\Steps;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Which methods the store offers, their lead times and same-day cut-offs, how far ahead customers may book and the
 * pickup instructions, saved through Settings::update() so the settings schema sanitizes them; and the WooCommerce
 * shipping zone the methods go into (checkout offers only the methods of the customer's zone). A zone that already
 * holds a method keeps it; nothing is removed. May be skipped: the defaults work once the methods are in a zone.
 */
final class MethodsStep implements SetupStep {

	/**
	 * Settings this step shows, in order.
	 */
	public const KEYS = array(
		Settings::DELIVERY_ENABLED,
		Settings::DELIVERY_LEAD_MINUTES,
		Settings::DELIVERY_CUTOFF,
		Settings::PICKUP_ENABLED,
		Settings::PICKUP_LEAD_MINUTES,
		Settings::PICKUP_CUTOFF,
		Settings::PICKUP_INSTRUCTIONS,
		Settings::DAYS_AHEAD,
	);

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'methods';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return 'manage_woocommerce';
	}

	/**
	 * Setup can finish without it.
	 */
	public function required(): bool {
		return false;
	}

	/**
	 * Fields, from the settings schema.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		$fields = Settings::core_fields();
		$args   = array(
			'zone' => array(
				'type' => 'int',
				'min'  => 0,
			),
		);
		foreach ( self::KEYS as $key ) {
			$field        = $fields[ $key ];
			$args[ $key ] = match ( $field['type'] ) {
				'bool'     => 'bool',
				'int'      => array(
					'type' => 'int',
					'min'  => (int) $field['min'],
					'max'  => (int) $field['max'],
				),
				'textarea' => array(
					'type' => 'textarea',
					'max'  => (int) $field['max'],
				),
				default    => array(
					'type' => 'text',
					'max'  => 5,
				),
			};
		}
		return $args;
	}

	/**
	 * Current values, the shipping zones and where the methods are.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$values = array();
		foreach ( self::KEYS as $key ) {
			$values[ $key ] = Settings::get( $key );
		}
		$values['zones']     = Checks::zones();
		$values['in_zones']  = array(
			Method::DELIVERY->value => Checks::zones_with( Method::DELIVERY ),
			Method::PICKUP->value   => Checks::zones_with( Method::PICKUP ),
		);
		$values['wc_pickup'] = Checks::woocommerce_pickup_on();
		return $values;
	}

	/**
	 * Saves the settings and adds the methods that are on to the chosen zone. A checkbox left unticked arrives
	 * absent, so booleans default to false here.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		$fields = Settings::core_fields();
		$values = array();
		foreach ( self::KEYS as $key ) {
			if ( 'bool' === $fields[ $key ]['type'] ) {
				$values[ $key ] = true === ( $data[ $key ] ?? false );
			} elseif ( array_key_exists( $key, $data ) && null !== $data[ $key ] ) {
				$values[ $key ] = $data[ $key ];
			}
		}
		Settings::update( $values );
		if ( ! isset( $data['zone'] ) || ! array_key_exists( (int) $data['zone'], Checks::zones() ) ) {
			return;
		}
		foreach ( Checks::enabled() as $method ) {
			Checks::add_to_zone( (int) $data['zone'], $method );
		}
	}
}
