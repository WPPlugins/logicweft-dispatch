<?php
/**
 * Where slot changes are recorded.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

/**
 * Records who changed a slot rule, closure or pause, with the state before and after (the audit log).
 */
interface AuditTrail {

	/**
	 * Records a change.
	 *
	 * @param string      $action    E.g. "slot_rule.updated" (lowercase letters, digits, "_" and ".").
	 * @param string      $entity    E.g. "slot_rule" (lowercase letters, digits and "_").
	 * @param int|null    $entity_id Row id.
	 * @param mixed       $before    State before, null for none.
	 * @param mixed       $after     State after, null for none.
	 * @param string|null $reason    Staff note.
	 */
	public function record( string $action, string $entity, ?int $entity_id, mixed $before, mixed $after, ?string $reason = null ): void;
}
