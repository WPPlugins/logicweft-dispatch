<?php
/**
 * The per-method limits on which slots a customer may choose.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRule;

/**
 * Lead time (minutes from now to the earliest slot start), the same-day cut-off (store-local `H:i`, or "" for none)
 * and how many days after today may be chosen. Lead time and cut-off are per method; days ahead is shared. Pure.
 */
final class MethodPolicy {

	/**
	 * Creates the policy.
	 *
	 * @param int    $lead_minutes Minutes from now to the earliest slot start (0 or more).
	 * @param string $cutoff       Store-local `H:i` after which no slots are offered today, or "".
	 * @param int    $days_ahead   Days after today that may be chosen (0 = today only).
	 */
	public function __construct(
		public readonly int $lead_minutes,
		public readonly string $cutoff,
		public readonly int $days_ahead,
	) {
	}

	/**
	 * The policy of a method from the settings values (Settings::all()); out-of-range values fall back to none.
	 *
	 * @param Method               $method   Method.
	 * @param array<string, mixed> $settings Settings values.
	 */
	public static function from_settings( Method $method, array $settings ): self {
		$lead   = $settings[ $method->value . '_lead_minutes' ] ?? 0;
		$cutoff = (string) ( $settings[ $method->value . '_cutoff' ] ?? '' );
		$days   = $settings['days_ahead'] ?? 7;
		return new self(
			is_numeric( $lead ) ? max( 0, (int) $lead ) : 0,
			null === SlotRule::minutes( $cutoff ) ? '' : $cutoff,
			is_numeric( $days ) ? max( 0, (int) $days ) : 7,
		);
	}
}
