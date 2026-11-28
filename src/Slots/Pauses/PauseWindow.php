<?php
/**
 * When a pause ends.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots\Pauses;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use LogicWeft\Dispatch\Slots\InvalidInput;

/**
 * A pause lasts `minutes` (5 to 1440) or runs `until` a time in the future (ISO 8601, at most 60 days ahead).
 * Adapted from Plattivo 1.2.1's `Application/Operations/PauseWindow` (docs/decisions.md D-002); "until the next
 * opening" is not offered, as a pause here applies to one method or one slot, not the whole store. Pure.
 */
final class PauseWindow {

	public const MIN_MINUTES = 5;
	public const MAX_MINUTES = 1440;
	public const MAX_DAYS    = 60;

	/**
	 * The end of a pause.
	 *
	 * @param array<string, mixed> $input `minutes` or `until`.
	 * @param DateTimeImmutable    $now   Now.
	 * @throws InvalidInput When neither is valid.
	 */
	public static function end( array $input, DateTimeImmutable $now ): DateTimeImmutable {
		$now = $now->setTimezone( new DateTimeZone( 'UTC' ) );
		if ( isset( $input['minutes'] ) && '' !== $input['minutes'] ) {
			$minutes = is_numeric( $input['minutes'] ) ? (int) $input['minutes'] : 0;
			if ( $minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES ) {
				$invalid = new InvalidInput( array( 'minutes' => InvalidInput::RANGE ) );
				throw $invalid;
			}
			return $now->modify( '+' . $minutes . ' minutes' );
		}
		$raw = is_string( $input['until'] ?? null ) ? trim( $input['until'] ) : '';
		if ( '' === $raw ) {
			$invalid = new InvalidInput( array( 'until' => InvalidInput::REQUIRED ) );
			throw $invalid;
		}
		try {
			$until = ( new DateTimeImmutable( $raw ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		} catch ( Exception ) {
			$invalid = new InvalidInput( array( 'until' => InvalidInput::INVALID ) );
			throw $invalid;
		}
		if ( $until <= $now ) {
			$invalid = new InvalidInput( array( 'until' => InvalidInput::PAST ) );
			throw $invalid;
		}
		if ( $until > $now->modify( '+' . self::MAX_DAYS . ' days' ) ) {
			$invalid = new InvalidInput( array( 'until' => InvalidInput::RANGE ) );
			throw $invalid;
		}
		return $until;
	}
}
