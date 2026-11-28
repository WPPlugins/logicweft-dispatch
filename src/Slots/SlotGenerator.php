<?php
/**
 * Turns slot rules into slots.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\Closure;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Domain\SlotRule;

/**
 * The slots of a method per store-local date, from its weekly rules, the closures and pauses, the method's policy
 * and "now". Adapted from Plattivo 1.2.1's `Domain/Restaurant/OrderingWindows` (docs/decisions.md D-002).
 *
 * Slots are made on the store's wall clock and converted to UTC: a local time that a DST change skips is not a
 * slot; a local time that happens twice is offered once, at its first occurrence; a slot ends at its local end time,
 * so neighbouring slots never overlap or leave a gap. A slot is offered when it starts at or after now plus the
 * lead time, on a date from today to today plus days ahead, and not today once the same-day cut-off has passed.
 * Closures and pauses do not remove slots: they come back marked closed or paused, so the picker can say why.
 * Pure: no WordPress calls, unit tested.
 */
final class SlotGenerator {

	/**
	 * Creates the generator.
	 *
	 * @param DateTimeZone $timezone The store's time zone.
	 */
	public function __construct( private readonly DateTimeZone $timezone ) {
	}

	/**
	 * The store's time zone.
	 */
	public function timezone(): DateTimeZone {
		return $this->timezone;
	}

	/**
	 * Slots per local date, earliest first; every date in the window is a key, with an empty list when it has none.
	 *
	 * @param Method            $method   Method.
	 * @param SlotRule[]        $rules    Rules (other methods and inactive rules are ignored).
	 * @param Closure[]         $closures Closures and pauses.
	 * @param MethodPolicy      $policy   Lead time, cut-off, days ahead.
	 * @param DateTimeImmutable $now      Now.
	 * @param string|null       $from     First local date wanted (`Y-m-d`); today when null.
	 * @param int|null          $days     Dates wanted from $from; up to days ahead when null.
	 * @return array<string, Slot[]> Local date => slots.
	 */
	public function generate( Method $method, array $rules, array $closures, MethodPolicy $policy, DateTimeImmutable $now, ?string $from = null, ?int $days = null ): array {
		$today = $now->setTimezone( $this->timezone )->setTime( 0, 0 );
		$last  = $today->modify( '+' . max( 0, $policy->days_ahead ) . ' days' )->format( 'Y-m-d' );
		$start = $today->format( 'Y-m-d' );
		if ( null !== $from && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) && $from > $start ) {
			$start = $from;
		}
		if ( null !== $from && null !== $days ) {
			if ( $days < 1 ) {
				return array();
			}
			$last = min( $last, $this->midnight( $from )->modify( '+' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ) );
		}

		$by_day = $this->by_weekday( $method, $rules );
		$out    = array();
		$date   = $this->midnight( $start );
		while ( $date->format( 'Y-m-d' ) <= $last ) {
			$out[ $date->format( 'Y-m-d' ) ] = $this->day( $method, $date, $by_day[ (int) $date->format( 'N' ) ] ?? array(), $closures, $policy, $now );
			$date                            = $this->midnight( $date->modify( '+1 day' )->format( 'Y-m-d' ) );
		}
		return $out;
	}

	/**
	 * The slot a reference names, if it is one a customer may choose now (closed or paused slots included, marked).
	 *
	 * @param SlotRef           $ref      Reference.
	 * @param SlotRule[]        $rules    Rules.
	 * @param Closure[]         $closures Closures and pauses.
	 * @param MethodPolicy      $policy   Policy.
	 * @param DateTimeImmutable $now      Now.
	 */
	public function find( SlotRef $ref, array $rules, array $closures, MethodPolicy $policy, DateTimeImmutable $now ): ?Slot {
		$date = $ref->start->setTimezone( $this->timezone )->format( 'Y-m-d' );
		foreach ( $this->generate( $ref->method, $rules, $closures, $policy, $now, $date, 1 )[ $date ] ?? array() as $slot ) {
			if ( $slot->ref->equals( $ref ) ) {
				return $slot;
			}
		}
		return null;
	}

	/**
	 * Slots of one local date.
	 *
	 * @param Method            $method   Method.
	 * @param DateTimeImmutable $midnight Local midnight (or the first moment) of the date.
	 * @param SlotRule[]        $rules    That weekday's rules, by opening time.
	 * @param Closure[]         $closures Closures and pauses.
	 * @param MethodPolicy      $policy   Policy.
	 * @param DateTimeImmutable $now      Now.
	 * @return Slot[]
	 */
	private function day( Method $method, DateTimeImmutable $midnight, array $rules, array $closures, MethodPolicy $policy, DateTimeImmutable $now ): array {
		$date  = $midnight->format( 'Y-m-d' );
		$local = $now->setTimezone( $this->timezone );
		if ( '' !== $policy->cutoff && $local->format( 'Y-m-d' ) === $date && $local->format( 'H:i:s' ) >= $policy->cutoff . ':00' ) {
			return array();
		}
		$earliest = $now->modify( '+' . max( 0, $policy->lead_minutes ) . ' minutes' );
		$utc      = new DateTimeZone( 'UTC' );
		$seen     = array();
		$slots    = array();
		foreach ( $rules as $rule ) {
			foreach ( $rule->starts() as $minute ) {
				$start = $this->wall( $midnight, $minute );
				if ( null === $start || isset( $seen[ $start->getTimestamp() ] ) || $start < $earliest ) {
					continue;
				}
				$seen[ $start->getTimestamp() ] = true;

				$end_minute = $minute + $rule->slot_minutes;
				$end        = $midnight->setTime( intdiv( $end_minute, 60 ), $end_minute % 60 );
				if ( $end <= $start ) {
					$end = $start->modify( '+' . $rule->slot_minutes . ' minutes' );
				}
				$slot    = new Slot(
					SlotRef::of( $method, $start ),
					$end->setTimezone( $utc ),
					$date,
					self::hm( $minute ) . '–' . self::hm( $end_minute ),
					$rule->capacity,
				);
				$blocked = $this->blocked( $method, $start, $end, $closures );
				$slots[] = '' === $blocked ? $slot : $slot->blocked_as( $blocked );
			}
		}
		usort( $slots, static fn( Slot $a, Slot $b ): int => $a->ref->start <=> $b->ref->start );
		return $slots;
	}

	/**
	 * The instant a local wall-clock time names on a date, or null when a DST change skips it. For a time that
	 * happens twice, DateTime::setTime() gives the first occurrence.
	 *
	 * @param DateTimeImmutable $midnight Local midnight of the date.
	 * @param int               $minute   Minutes after midnight.
	 */
	private function wall( DateTimeImmutable $midnight, int $minute ): ?DateTimeImmutable {
		$at = $midnight->setTime( intdiv( $minute, 60 ), $minute % 60 );
		return $at->format( 'Y-m-d H:i' ) === $midnight->format( 'Y-m-d' ) . ' ' . self::hm( $minute ) ? $at : null;
	}

	/**
	 * Closed, paused or "" for a slot. Closed wins over paused.
	 *
	 * @param Method            $method   Method.
	 * @param DateTimeImmutable $start    Start.
	 * @param DateTimeImmutable $end      End.
	 * @param Closure[]         $closures Closures and pauses.
	 */
	private function blocked( Method $method, DateTimeImmutable $start, DateTimeImmutable $end, array $closures ): string {
		$blocked = '';
		foreach ( $closures as $closure ) {
			if ( $closure->blocks( $method, $start, $end ) ) {
				if ( Closure::CLOSED === $closure->kind ) {
					return Slot::CLOSED;
				}
				$blocked = Slot::PAUSED;
			}
		}
		return $blocked;
	}

	/**
	 * Active rules of a method by ISO weekday, each day's windows by opening time then id.
	 *
	 * @param Method     $method Method.
	 * @param SlotRule[] $rules  Rules.
	 * @return array<int, SlotRule[]>
	 */
	private function by_weekday( Method $method, array $rules ): array {
		$out = array();
		foreach ( $rules as $rule ) {
			if ( $rule->active && $rule->method === $method ) {
				$out[ $rule->weekday ][] = $rule;
			}
		}
		foreach ( $out as &$day ) {
			usort( $day, static fn( SlotRule $a, SlotRule $b ): int => array( $a->opens, $a->id ) <=> array( $b->opens, $b->id ) );
		}
		unset( $day );
		return $out;
	}

	/**
	 * Local midnight of a `Y-m-d` date (the first moment of the date where midnight itself is skipped).
	 *
	 * @param string $date Date.
	 */
	private function midnight( string $date ): DateTimeImmutable {
		return new DateTimeImmutable( $date . ' 00:00:00', $this->timezone );
	}

	/**
	 * `H:i` for minutes after midnight.
	 *
	 * @param int $minute Minutes.
	 */
	private static function hm( int $minute ): string {
		return sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
	}
}
