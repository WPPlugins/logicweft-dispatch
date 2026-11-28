<?php
/**
 * The pickup pass in use.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

/**
 * Holds the PickupPass the "ready for pickup" email uses (none until the handover module sets one).
 */
final class PickupPasses {

	/**
	 * The pass.
	 *
	 * @var PickupPass|null
	 */
	private static ?PickupPass $pass = null;

	/**
	 * Sets the pass.
	 *
	 * @param PickupPass|null $pass Pass.
	 */
	public static function use( ?PickupPass $pass ): void {
		self::$pass = $pass;
	}

	/**
	 * The pass, or null.
	 */
	public static function current(): ?PickupPass {
		return self::$pass;
	}
}
