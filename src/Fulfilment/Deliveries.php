<?php
/**
 * Delivered and failed deliveries.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use WP_Error;

/**
 * The driver's two endings (D-008): Delivered, with the cash collected for a cash on delivery order, after the
 * `lwdispatch_delivery_completing` filter lets an add-on ask for a step first; or failed, with a reason, after which
 * the order shows "Delivery failed" until staff send it out again or put it back to Packed.
 */
final class Deliveries {

	/**
	 * Marks an order Delivered.
	 *
	 * @param int                  $order_id Order id.
	 * @param int|null             $version  Version seen.
	 * @param string|null          $cash     Cash collected (decimal string) or null.
	 * @param string[]             $caps     The user's Dispatch capabilities.
	 * @param array<string, mixed> $input    The request's values, for the filter.
	 * @param string               $op_id    Client op id.
	 * @throws FulfilmentError When refused.
	 */
	public static function delivered( int $order_id, ?int $version, ?string $cash, array $caps, array $input = array(), string $op_id = '' ): Outcome {
		$order = Orders::get( $order_id );
		if ( null === $order ) {
			$error = new FulfilmentError( FulfilmentError::NOT_FOUND ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		if ( FulfilmentStatus::DELIVERED !== Orders::status( $order ) ) {
			if ( null !== $cash && ! Cash::is_cod( $order ) ) {
				$cash = null; // Nothing to collect on a paid order.
			}
			if ( null === $cash && Cash::is_cod( $order ) && '0' !== Cash::due( $order ) && 0.0 !== (float) Cash::due( $order ) ) {
				$error = new FulfilmentError( FulfilmentError::BAD_CASH, $order ); // Its message is a fixed literal and never printed.
				throw $error;
			}
			/**
			 * Whether a delivery may be marked Delivered now. Return a WP_Error (with a translated message) to refuse
			 * until an extra step is done.
			 *
			 * @since 0.1.0
			 * @param true|WP_Error        $ok    True to allow.
			 * @param \WC_Order            $order Order.
			 * @param array<string, mixed> $input `cash`, `note` and the values delivery steps added
			 *                                    (`registerDeliveryStep`'s `setInput`; since 0.3.0).
			 */
			$ok = apply_filters( 'lwdispatch_delivery_completing', true, $order, $input ); // Hooks::DELIVERY_COMPLETING.
			if ( $ok instanceof WP_Error ) {
				$error = new FulfilmentError( FulfilmentError::REFUSED, $order, $ok->get_error_message() ); // Its message is a fixed literal and never printed.
				throw $error;
			}
		}
		return StatusChange::apply(
			$order_id,
			FulfilmentStatus::DELIVERED,
			$version,
			array(
				'caps'  => $caps,
				'cash'  => null === $cash ? null : Cash::decimal( $cash ),
				'op_id' => $op_id,
			)
		);
	}

	/**
	 * Marks a delivery failed.
	 *
	 * @param int      $order_id Order id.
	 * @param int|null $version  Version seen.
	 * @param string   $reason   Why.
	 * @param string[] $caps     The user's Dispatch capabilities.
	 * @param string   $op_id    Client op id.
	 * @throws FulfilmentError When refused.
	 */
	public static function failed( int $order_id, ?int $version, string $reason, array $caps, string $op_id = '' ): Outcome {
		return StatusChange::apply(
			$order_id,
			FulfilmentStatus::FAILED_DELIVERY,
			$version,
			array(
				'caps'   => $caps,
				'reason' => $reason,
				'op_id'  => $op_id,
			)
		);
	}
}
