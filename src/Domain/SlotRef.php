<?php
/**
 * A stable reference to one slot.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A slot is identified by its method and its UTC start, written `delivery:2026-12-08T10:00:00Z` in REST, the
 * checkout picker and cart data. Immutable; the start is always UTC with whole minutes.
 */
final class SlotRef {

	private const PATTERN = '/^(delivery|pickup):(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}):00Z$/';

	/**
	 * Creates the reference.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $start  Slot start (converted to UTC).
	 */
	public function __construct(
		public readonly Method $method,
		public readonly DateTimeImmutable $start,
	) {
	}

	/**
	 * A reference for a method and start, normalised to UTC with seconds dropped.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $start  Start, in any zone.
	 */
	public static function of( Method $method, DateTimeImmutable $start ): self {
		$utc = $start->setTimezone( new DateTimeZone( 'UTC' ) );
		return new self( $method, $utc->setTime( (int) $utc->format( 'G' ), (int) $utc->format( 'i' ) ) );
	}

	/**
	 * Parses `method:YYYY-MM-DDTHH:MM:00Z`.
	 *
	 * @param string $ref Reference.
	 * @throws InvalidArgumentException When it is not a slot reference.
	 */
	public static function parse( string $ref ): self {
		if ( 1 !== preg_match( self::PATTERN, $ref, $m ) ) {
			throw new InvalidArgumentException( 'Not a slot reference.' );
		}
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $m[2], new DateTimeZone( 'UTC' ) );
		if ( false === $start || $start->format( 'Y-m-d\TH:i' ) !== $m[2] ) {
			throw new InvalidArgumentException( 'Not a slot reference.' );
		}
		return new self( Method::from( $m[1] ), $start );
	}

	/**
	 * Parses a reference, or null when it is not one.
	 *
	 * @param string $ref Reference.
	 */
	public static function try_parse( string $ref ): ?self {
		try {
			return self::parse( $ref );
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * The reference as a string.
	 */
	public function to_string(): string {
		return $this->method->value . ':' . $this->start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i' ) . ':00Z';
	}

	/**
	 * Whether two references name the same slot.
	 *
	 * @param self $other Other reference.
	 */
	public function equals( self $other ): bool {
		return $this->to_string() === $other->to_string();
	}
}
