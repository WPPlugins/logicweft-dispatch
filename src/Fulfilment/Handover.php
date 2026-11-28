<?php
/**
 * Pickup handover.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;

/**
 * Marks a pickup order Collected from a scanned QR code or a typed 4-digit code, matched only among open Ready
 * orders (docs/spec.md "Handover"). Misses count against the device's limit; a match clears the code.
 */
final class Handover {

	/**
	 * Hands over the order a token or code belongs to.
	 *
	 * @param string   $token   Scanned QR text ("" when typing).
	 * @param string   $code    Typed code ("" when scanning).
	 * @param string   $device  The app's device id.
	 * @param string[] $caps    The user's Dispatch capabilities.
	 * @param string   $op_id   Client op id.
	 * @throws FulfilmentError When nothing matches, the device is limited, or the change is refused.
	 */
	public static function hand_over( string $token, string $code, string $device, array $caps, string $op_id = '' ): Outcome {
		$user = get_current_user_id();
		if ( HandoverLimit::blocked( $user, $device ) ) {
			$error = new FulfilmentError( FulfilmentError::RATE_LIMITED ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$via   = '' !== $token ? 'qr' : 'code';
		$order = '' !== $token ? PickupCodes::find_by_token( $token ) : PickupCodes::find_by_code( $code );
		if ( null === $order ) {
			HandoverLimit::miss( $user, $device );
			$error = new FulfilmentError( FulfilmentError::NO_MATCH ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		HandoverLimit::reset( $user, $device );
		return StatusChange::apply(
			$order->get_id(),
			FulfilmentStatus::COLLECTED,
			null,
			array(
				'caps'    => $caps,
				'user_id' => $user,
				'via'     => $via,
				'op_id'   => $op_id,
			)
		);
	}
}
