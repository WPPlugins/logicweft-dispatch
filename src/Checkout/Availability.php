<?php
/**
 * Slots with their load, as the picker shows them.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Checkout;

use DateTimeImmutable;
use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Capacity\SlotLoad;
use LogicWeft\Dispatch\Capacity\Slots;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Slots\Availability as SlotRules;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * Joins the slot source with the slot-load rows (one query for the rows, one for live holds) and shapes the
 * `SlotCard`s of docs/rest.md. A slot the cart itself holds counts that place as its own, so the picker never shows
 * the customer's own slot as full.
 */
final class Availability {

	/**
	 * Constructor.
	 *
	 * @param SlotLoad $guard Capacity guard.
	 */
	public function __construct( private readonly SlotLoad $guard = new SlotLoad() ) {
	}

	/**
	 * Days with their slots: [{date, slots: SlotCard[]}].
	 *
	 * @param Method   $method Method.
	 * @param int      $days   Days from today.
	 * @param int|null $own    Slot-load row the cart holds.
	 * @return array<int, array{date: string, slots: array<int, array<string, mixed>>}>
	 */
	public function days( Method $method, int $days, ?int $own = null ): array {
		$now   = Clock::now();
		$days  = max( 1, min( $days, max( 1, (int) Settings::get( Settings::DAYS_AHEAD ) + 1 ) ) );
		$byday = Slots::source()->slots( $method, $now, $days );
		$all   = array_merge( ...array_values( $byday ) );
		if ( array() === $all ) {
			return array();
		}
		$from  = min( array_map( static fn( Slot $s ): DateTimeImmutable => $s->ref->start, $all ) );
		$to    = max( array_map( static fn( Slot $s ): DateTimeImmutable => $s->ref->start, $all ) )->modify( '+1 second' );
		$loads = $this->guard->loads( $method, $from, $to );
		$out   = array();
		foreach ( $byday as $date => $slots ) {
			$cards = array();
			foreach ( $slots as $slot ) {
				$load = $loads[ $slot->ref->to_string() ] ?? null;
				if ( null !== $load ) {
					$held = $load['held'] - ( $own === $load['id'] ? 1 : 0 );
					$slot = $slot->with_load( $load['capacity'], $load['booked'], max( 0, $held ) );
				} else {
					// No row yet: the source gives the rule's capacity, so apply `lwdispatch_slot_capacity` once here.
					$slot = $slot->with_load( SlotRules::capacity( $slot->capacity, $slot->ref ), 0, 0 );
				}
				$cards[] = self::card( $slot );
			}
			$out[] = array(
				'date'  => (string) $date,
				'slots' => $cards,
			);
		}
		return $out;
	}

	/**
	 * A SlotCard.
	 *
	 * @param Slot $slot Slot.
	 * @return array<string, mixed>
	 */
	public static function card( Slot $slot ): array {
		$zone = wp_timezone();
		return array(
			'ref'          => $slot->ref->to_string(),
			'method'       => $slot->ref->method->value,
			'starts_at'    => $slot->ref->start->setTimezone( $zone )->format( DATE_ATOM ),
			'ends_at'      => $slot->end->setTimezone( $zone )->format( DATE_ATOM ),
			'date'         => $slot->local_date,
			'label'        => $slot->label,
			'capacity'     => $slot->capacity,
			'left'         => $slot->left(),
			'availability' => $slot->availability(),
		);
	}
}
