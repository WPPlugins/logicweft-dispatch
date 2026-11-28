<?php
/**
 * The services the Operator App reads slots and pauses through.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

/**
 * One place that holds the slot source and the pause store, so the slot engine can hand in its own at integration
 * (`Services::use_slots( new … )` in Plugin.php) without the Operator App changing. Defaults read the plugin's
 * tables directly.
 */
final class Services {

	/**
	 * Slot source.
	 *
	 * @var SlotSource|null
	 */
	private static ?SlotSource $slots = null;

	/**
	 * Pause store.
	 *
	 * @var PauseStore|null
	 */
	private static ?PauseStore $pauses = null;

	/**
	 * The slot source.
	 */
	public static function slots(): SlotSource {
		return self::$slots ??= new LoadTableSlots();
	}

	/**
	 * The pause store.
	 */
	public static function pauses(): PauseStore {
		return self::$pauses ??= new ClosureTablePauses();
	}

	/**
	 * Uses another slot source (null for the default).
	 *
	 * @param SlotSource|null $slots Source.
	 */
	public static function use_slots( ?SlotSource $slots ): void {
		self::$slots = $slots;
	}

	/**
	 * Uses another pause store (null for the default).
	 *
	 * @param PauseStore|null $pauses Store.
	 */
	public static function use_pauses( ?PauseStore $pauses ): void {
		self::$pauses = $pauses;
	}
}
