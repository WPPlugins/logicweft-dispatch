<?php
/**
 * Where the Operator App reads slot load from.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

use LogicWeft\Dispatch\Domain\Slot;

/**
 * The slots of some store-local dates with their capacity and load, for the Today board, the Slots screen and the
 * over-capacity alert. LoadTableSlots reads the slot-load rows; the slot engine's availability service can take its
 * place through Services::use_slots() so slots nobody has booked yet show too.
 */
interface SlotSource {

	/**
	 * Slots from $from to $to (store-local `Y-m-d`, inclusive), both methods, in start order.
	 *
	 * @param string $from First date.
	 * @param string $to   Last date.
	 * @return Slot[]
	 */
	public function between( string $from, string $to ): array;
}
