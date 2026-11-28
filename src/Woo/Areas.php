<?php
/**
 * The delivery area in use.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

/**
 * The DeliveryArea check the delivery method and checkout use: the store's area (StoreAreaCheck).
 */
final class Areas {

	/**
	 * The area.
	 *
	 * @var DeliveryArea|null
	 */
	private static ?DeliveryArea $area = null;

	/**
	 * Sets the area.
	 *
	 * @param DeliveryArea $area Area.
	 */
	public static function use( DeliveryArea $area ): void {
		self::$area = $area;
	}

	/**
	 * The area in use.
	 */
	public static function current(): DeliveryArea {
		if ( null === self::$area ) {
			self::$area = new StoreAreaCheck();
		}
		return self::$area;
	}
}
