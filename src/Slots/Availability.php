<?php
/**
 * Which slots a customer can choose, and how full they are.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Settings\Settings;

/**
 * The generator's slots with their load: a slot that has a slot-load row takes that row's capacity, booked places
 * and unexpired holds; one without starts empty at its rule's capacity (through `lwdispatch_slot_capacity`). The
 * result passes through `lwdispatch_available_slots`. A method switched off in the settings has no slots.
 */
final class Availability {

	/**
	 * Creates the service.
	 *
	 * @param RuleSource           $rules    Slot rules.
	 * @param ClosureSource        $closures Closures and pauses.
	 * @param LoadReader           $loads    Slot load.
	 * @param DateTimeZone         $timezone The store's time zone.
	 * @param array<string, mixed> $settings Settings values (Settings::all()).
	 * @param bool                 $filtered Whether a slot without a load row takes its capacity through
	 *                                       `lwdispatch_slot_capacity` (false: the rule's own, for the capacity
	 *                                       guard, which applies the filter itself).
	 */
	public function __construct(
		private readonly RuleSource $rules,
		private readonly ClosureSource $closures,
		private readonly LoadReader $loads,
		private readonly DateTimeZone $timezone,
		private readonly array $settings,
		private readonly bool $filtered = true,
	) {
	}

	/**
	 * The site's availability over a load reader (the capacity guard's, or EmptyLoadReader).
	 *
	 * @param LoadReader|null $loads    Load reader.
	 * @param bool            $filtered Whether slots without a load row take `lwdispatch_slot_capacity`.
	 */
	public static function for_site( ?LoadReader $loads = null, bool $filtered = true ): self {
		return new self( new SlotRuleRepository(), new ClosureRepository(), $loads ?? new EmptyLoadReader(), wp_timezone(), Settings::all(), $filtered );
	}

	/**
	 * The store's time zone.
	 */
	public function timezone(): DateTimeZone {
		return $this->timezone;
	}

	/**
	 * Whether a method is switched on.
	 *
	 * @param Method $method Method.
	 */
	public function enabled( Method $method ): bool {
		return ! empty( $this->settings[ $method->value . '_enabled' ] );
	}

	/**
	 * The method's policy (lead time, cut-off, days ahead).
	 *
	 * @param Method $method Method.
	 */
	public function policy( Method $method ): MethodPolicy {
		return MethodPolicy::from_settings( $method, $this->settings );
	}

	/**
	 * Slots per local date with their load; every date of the window is a key.
	 *
	 * @param Method            $method Method.
	 * @param DateTimeImmutable $now    Now.
	 * @param string|null       $from   First local date (`Y-m-d`); today when null.
	 * @param int|null          $days   Dates from $from; up to days ahead when null.
	 * @param \WC_Cart|null     $cart   Cart being checked out, if any.
	 * @return array<string, Slot[]>
	 */
	public function days( Method $method, DateTimeImmutable $now, ?string $from = null, ?int $days = null, $cart = null ): array {
		if ( ! $this->enabled( $method ) ) {
			return array();
		}
		$policy    = $this->policy( $method );
		$generator = new SlotGenerator( $this->timezone );
		$window    = $generator->generate( $method, array(), array(), $policy, $now, $from, $days );
		if ( array() === $window ) {
			return array();
		}
		$dates = array_keys( $window );
		$start = new DateTimeImmutable( (string) reset( $dates ) . ' 00:00:00', $this->timezone );
		$end   = ( new DateTimeImmutable( (string) end( $dates ) . ' 00:00:00', $this->timezone ) )->modify( '+1 day' );

		$generated = $generator->generate( $method, $this->rules->active( $method ), $this->closures->between( $start, $end->modify( '+1 day' ) ), $policy, $now, $from, $days );
		$loads     = $this->loads->loads( $method, $start, $end, $now );

		$slots = array();
		foreach ( $generated as $list ) {
			foreach ( $list as $slot ) {
				$key     = $slot->ref->to_string();
				$slots[] = isset( $loads[ $key ] )
					? $slot->with_load( (int) $loads[ $key ]['capacity'], (int) $loads[ $key ]['booked'], (int) $loads[ $key ]['held'] )
					: $slot->with_load( $this->filtered ? self::capacity( $slot->capacity, $slot->ref ) : max( 0, $slot->capacity ), 0, 0 );
			}
		}

		/**
		 * The slots offered for a method, after their load is known. Return fewer to hide some, or copies marked with
		 * Slot::blocked_as() to show them unavailable.
		 *
		 * @since 0.1.0
		 * @param Slot[]        $slots  Slots, earliest first.
		 * @param string        $method "delivery" or "pickup".
		 * @param \WC_Cart|null $cart   The customer's cart when a customer is choosing, holding or checking out a
		 *                              slot (the picker, `POST public/hold`, both checkouts); null for staff, the
		 *                              demo and add-on calls.
		 */
		$slots = apply_filters( 'lwdispatch_available_slots', $slots, $method->value, $cart ); // Hooks::AVAILABLE_SLOTS.

		$out = array_fill_keys( $dates, array() );
		foreach ( (array) $slots as $slot ) {
			if ( $slot instanceof Slot && isset( $out[ $slot->local_date ] ) ) {
				$out[ $slot->local_date ][] = $slot;
			}
		}
		return $out;
	}

	/**
	 * The slot a reference names, with its load, if a customer could see it now (null when it is not a slot of
	 * the rules, is in the past or beyond days ahead, or the method is off).
	 *
	 * @param SlotRef           $ref  Reference.
	 * @param DateTimeImmutable $now  Now.
	 * @param \WC_Cart|null     $cart Cart, if any.
	 */
	public function slot( SlotRef $ref, DateTimeImmutable $now, $cart = null ): ?Slot {
		$date = $ref->start->setTimezone( $this->timezone )->format( 'Y-m-d' );
		foreach ( $this->days( $ref->method, $now, $date, 1, $cart )[ $date ] ?? array() as $slot ) {
			if ( $slot->ref->equals( $ref ) ) {
				return $slot;
			}
		}
		return null;
	}

	/**
	 * A slot's capacity before it has a slot-load row: its rule's, through `lwdispatch_slot_capacity`.
	 *
	 * @param int     $capacity The rule's capacity.
	 * @param SlotRef $ref      The slot.
	 */
	public static function capacity( int $capacity, SlotRef $ref ): int {
		/**
		 * A slot's capacity, from its rule. Applied when a slot is shown or first held, and when an owner edits the
		 * rule's capacity.
		 *
		 * @since 0.1.0
		 * @param int     $capacity The rule's capacity.
		 * @param SlotRef $ref      The slot.
		 */
		return max( 0, (int) apply_filters( 'lwdispatch_slot_capacity', $capacity, $ref ) ); // Hooks::SLOT_CAPACITY.
	}
}
