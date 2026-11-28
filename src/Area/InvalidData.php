<?php
/**
 * Invalid delivery-area input.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Area;

use InvalidArgumentException;

/**
 * Thrown with every field's error at once, keyed by field (list items as `postcodes.3`), so the admin screen marks
 * each one. Takes the place of Plattivo's `InvalidMenuData` (docs/decisions.md D-002).
 */
final class InvalidData extends InvalidArgumentException {

	public const REQUIRED = 'required';
	public const INVALID  = 'invalid';
	public const RANGE    = 'range';

	/**
	 * Creates the exception.
	 *
	 * @param array<string, string> $errors Field => error code.
	 */
	public function __construct( public readonly array $errors ) {
		parent::__construct( 'Invalid delivery area.' );
	}
}
