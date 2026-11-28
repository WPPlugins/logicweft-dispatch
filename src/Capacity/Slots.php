<?php
/**
 * The slot source in use.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Capacity;

/**
 * Holds the SlotSource the plugin uses (set once in Plugin::boot(), replaced in tests).
 */
final class Slots {

	/**
	 * The source.
	 *
	 * @var SlotSource|null
	 */
	private static ?SlotSource $source = null;

	/**
	 * Sets the source.
	 *
	 * @param SlotSource $source Source.
	 */
	public static function use( SlotSource $source ): void {
		self::$source = $source;
	}

	/**
	 * The source (NoSlots until one is set).
	 */
	public static function source(): SlotSource {
		if ( null === self::$source ) {
			self::$source = new NoSlots();
		}
		return self::$source;
	}
}
