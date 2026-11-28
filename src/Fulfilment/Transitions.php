<?php
/**
 * Who may make which fulfilment change.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Domain\FulfilmentStatus as S;
use LogicWeft\Dispatch\Install\Roles;

/**
 * The capability a change of fulfilment status needs (docs/spec.md "Roles and capabilities"): packers move an order
 * up to Ready or Out, handover staff mark it Collected, drivers mark it Delivered or failed, and only managers (who
 * close the day) mark a pickup Not collected or take an order back from Cancelled. The state machine itself
 * (Domain\FulfilmentStatus) decides which changes exist; this decides who. Pure.
 */
final class Transitions {

	/**
	 * The capability needed to move an order to $to.
	 *
	 * @param string $to Next status.
	 */
	public static function capability( string $to ): string {
		return match ( $to ) {
			S::COLLECTED                    => Roles::CAP_HANDOVER,
			S::DELIVERED, S::FAILED_DELIVERY => Roles::CAP_DELIVER,
			S::NOT_COLLECTED, S::CANCELLED  => Roles::CAP_CLOSE_DAY,
			default                         => Roles::CAP_PACK,
		};
	}

	/**
	 * Extra capabilities that may also make the change: a driver sends a failed delivery out again, and drivers and
	 * packers both may put an order Out.
	 *
	 * @param string $from Current status.
	 * @param string $to   Next status.
	 * @return string[]
	 */
	public static function capabilities( string $from, string $to ): array {
		$caps = array( self::capability( $to ) );
		if ( S::OUT === $to || ( S::FAILED_DELIVERY === $from && S::PACKED === $to ) ) {
			$caps[] = Roles::CAP_DELIVER;
		}
		return array_values( array_unique( $caps ) );
	}

	/**
	 * Whether a user with these capabilities may make the change.
	 *
	 * @param string   $from Current status.
	 * @param string   $to   Next status.
	 * @param string[] $caps The user's Dispatch capabilities.
	 */
	public static function allowed( string $from, string $to, array $caps ): bool {
		return array() !== array_intersect( self::capabilities( $from, $to ), $caps );
	}

	/**
	 * The hook-worthy event of a change: ready, out, delivered, collected, not_collected, failed; or null.
	 *
	 * @param string $to Next status.
	 */
	public static function milestone( string $to ): ?string {
		return match ( $to ) {
			S::READY           => 'ready',
			S::OUT             => 'out',
			S::DELIVERED       => 'delivered',
			S::COLLECTED       => 'collected',
			S::NOT_COLLECTED   => 'not_collected',
			S::FAILED_DELIVERY => 'failed',
			default            => null,
		};
	}

	/**
	 * Whether the pickup codes stay valid in a status.
	 *
	 * @param string $status Status.
	 */
	public static function keeps_codes( string $status ): bool {
		return in_array( $status, array( S::READY, S::NOT_COLLECTED ), true );
	}
}
