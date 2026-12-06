<?php
/**
 * Setup step: delivery and pickup.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup\Steps;

use LogicWeft\Dispatch\Demo\ZonePart;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Which methods the store offers, their lead times and same-day cut-offs, how far ahead customers may book and the
 * pickup instructions, saved through Settings::update() so the settings schema sanitizes them; and the WooCommerce
 * shipping zone the methods go into (checkout offers only the methods of the customer's zone). Only a method that is
 * on and in no zone yet is added to the chosen zone, so a method the owner already placed is never added to a second
 * one; nothing is removed; "Leave as is" (KEEP) adds nothing, and is what the form offers once every method that is
 * on has a zone. Choosing a zone also makes the methods the demo store put there the owner's (Demo\ZonePart::keep()).
 * May be skipped: the defaults work once the methods are in a zone.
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
	 * The zone field's value for "Leave as is".
	 */
	public const KEEP = -1;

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
				'min'  => self::KEEP,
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
		$values['zones']         = Checks::zones();
		$values['in_zones']      = array(
			Method::DELIVERY->value => Checks::zones_with( Method::DELIVERY ),
			Method::PICKUP->value   => Checks::zones_with( Method::PICKUP ),
		);
		$values['zone']          = array() === Checks::without_zone() ? self::KEEP : ( Checks::suggested_zone() ?? self::KEEP );
		$values['other_methods'] = Checks::other_methods( false );
		$values['wc_pickup']     = Checks::woocommerce_pickup_on();
		return $values;
	}

	/**
	 * Saves the settings and adds the methods that are on and in no zone to the chosen zone ("Leave as is" adds
	 * nothing). A checkbox left unticked arrives absent, so booleans default to false here.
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
		Checks::add_missing_to_zone( (int) $data['zone'] );
		ZonePart::keep( (int) $data['zone'] );
	}
}
