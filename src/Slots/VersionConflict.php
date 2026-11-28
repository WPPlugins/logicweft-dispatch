<?php
/**
 * A write against a stale version.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use RuntimeException;

/**
 * Someone else changed the row since it was read. Carries the current row (null when it was deleted), which the
 * REST layer returns as `409 lwdispatch_conflict` with `data.current`.
 */
final class VersionConflict extends RuntimeException {

	/**
	 * Creates the exception.
	 *
	 * @param object|null $current The row as it is now, or null when it is gone.
	 */
	public function __construct( public readonly ?object $current ) {
		parent::__construct( 'Someone else changed this.' );
	}
}
