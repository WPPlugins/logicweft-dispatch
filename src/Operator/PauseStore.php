<?php
/**
 * Pauses and closures the Operator App's Slots screen sets.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

/**
 * Pausing a slot or a method until a time, closing a range, and ending one early (docs/spec.md "Operator App",
 * Slots). Rows are `wp_lwdispatch_closures` rows: an empty method covers both delivery and pickup; times are UTC.
 * ClosureTablePauses is the default; the slots module's pause service can take its place through
 * Services::use_pauses().
 */
interface PauseStore {

	/**
	 * Pauses and closures that have not ended by $now, soonest first.
	 *
	 * @param string $now UTC `Y-m-d H:i:s`.
	 * @return array<int, array{id: int, method: string, kind: string, starts_at: string, ends_at: string, reason: string, version: int}>
	 */
	public function current( string $now ): array;

	/**
	 * Adds a pause or closure and returns its id.
	 *
	 * @param string $method  "delivery", "pickup" or "" for both.
	 * @param string $kind    "paused" or "closed".
	 * @param string $starts  UTC `Y-m-d H:i:s`.
	 * @param string $ends    UTC `Y-m-d H:i:s`.
	 * @param string $reason  Reason.
	 * @param int    $user_id Who.
	 */
	public function add( string $method, string $kind, string $starts, string $ends, string $reason, int $user_id ): int;

	/**
	 * Ends one now (resume). False when it does not exist or had already ended.
	 *
	 * @param int    $id  Id.
	 * @param string $now UTC `Y-m-d H:i:s`.
	 */
	public function end( int $id, string $now ): bool;
}
