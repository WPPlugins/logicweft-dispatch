<?php
/**
 * Where slot rules come from.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRule;

/**
 * The active rules of a method (SlotRuleRepository; a fixed list in tests).
 */
interface RuleSource {

	/**
	 * Active rules of a method.
	 *
	 * @param Method $method Method.
	 * @return SlotRule[]
	 */
	public function active( Method $method ): array;
}
