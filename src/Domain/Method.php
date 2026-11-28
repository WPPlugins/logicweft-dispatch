<?php
/**
 * Fulfilment method.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

/**
 * How an order reaches the customer: delivered from the store, or picked up at it. Stored as its value (VARCHAR).
 */
enum Method: string {

	case DELIVERY = 'delivery';
	case PICKUP   = 'pickup';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::DELIVERY->value => __( 'Delivery', 'logicweft-dispatch' ),
			self::PICKUP->value   => __( 'Pickup', 'logicweft-dispatch' ),
		);
	}

	/**
	 * Every value.
	 *
	 * @return string[]
	 */
	public static function values(): array {
		return array_map( static fn( self $m ): string => $m->value, self::cases() );
	}
}
