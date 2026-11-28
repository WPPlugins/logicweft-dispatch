<?php
/**
 * Invalid slot-rule, closure or pause input.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use InvalidArgumentException;

/**
 * Every field's error at once, keyed by field, so the admin screen marks each one.
 */
final class InvalidInput extends InvalidArgumentException {

	public const REQUIRED = 'required';
	public const INVALID  = 'invalid';
	public const RANGE    = 'range';
	public const ORDER    = 'order';
	public const OVERLAP  = 'overlap';
	public const PAST     = 'past';

	/**
	 * Creates the exception.
	 *
	 * @param array<string, string> $errors Field => error code.
	 */
	public function __construct( public readonly array $errors ) {
		parent::__construct( 'Invalid input: ' . implode( ', ', array_keys( $errors ) ) );
	}
}
