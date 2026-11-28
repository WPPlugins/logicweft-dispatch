<?php
/**
 * Changes an order's fulfilment status.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use DateTimeImmutable;
use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Operator\Events;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use WC_Order;

/**
 * The only writer of `_lwdispatch_status` (CLAUDE.md): one change runs under the order's lock and in one
 * transaction, checks the order's version, the state machine (Domain\FulfilmentStatus) and the capability for the
 * change (Transitions), writes the status, its time, who handled it and the next version, issues or clears pickup
 * codes, and writes an audit row. After the commit it records `order.status` on the change feed, adds an order note,
 * fires the fulfilment actions (docs/hooks.md) and, with "complete on handover" on, completes the WooCommerce order
 * when it is delivered or collected.
 *
 * Replays are safe: when the order already has the asked status the call answers with the order unchanged, so an
 * offline change that did reach the server before the connection dropped is not applied twice.
 */
final class StatusChange {

	/**
	 * How a pickup was handed over.
	 */
	public const VIA = array( 'qr', 'code', 'manual' );

	/**
	 * Changes the status.
	 *
	 * @param int                  $order_id Order id.
	 * @param string               $to       Next status.
	 * @param int|null             $version  The version the client saw; null skips the check (system changes).
	 * @param array<string, mixed> $context  `caps` (string[]|null: null skips the capability check), `user_id`,
	 *                                       `via` (qr|code|manual), `cash` (decimal string|null), `reason`, `op_id`.
	 * @throws FulfilmentError When the change is refused.
	 */
	public static function apply( int $order_id, string $to, ?int $version, array $context = array() ): Outcome {
		return OrderLock::with(
			$order_id,
			static fn(): Outcome => Transaction::run( static fn(): Outcome => self::write( $order_id, $to, $version, $context ) )
		);
	}

	/**
	 * The change, inside the lock and transaction.
	 *
	 * @param int                  $order_id Order id.
	 * @param string               $to       Next status.
	 * @param int|null             $version  Version seen.
	 * @param array<string, mixed> $context  Context.
	 * @throws FulfilmentError When the change is refused.
	 */
	private static function write( int $order_id, string $to, ?int $version, array $context ): Outcome {
		$order = Orders::get( $order_id );
		if ( null === $order ) {
			$error = new FulfilmentError( FulfilmentError::NOT_FOUND ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$method = Orders::method( $order );
		if ( null === $method ) {
			$error = new FulfilmentError( FulfilmentError::NOT_DISPATCH, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$from    = Orders::status( $order );
		$current = Orders::version( $order );
		if ( $from === $to ) {
			return new Outcome( $order, $from, $to, false );
		}
		if ( null !== $version && $version !== $current ) {
			$error = new FulfilmentError( FulfilmentError::CONFLICT, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		if ( ! FulfilmentStatus::fits( $from, $method ) || ! FulfilmentStatus::can( $from, $to, $method ) ) {
			$error = new FulfilmentError( FulfilmentError::TRANSITION, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$caps = $context['caps'] ?? null;
		if ( is_array( $caps ) && ! Transitions::allowed( $from, $to, $caps ) ) {
			$error = new FulfilmentError( FulfilmentError::FORBIDDEN, $order ); // Its message is a fixed literal and never printed.
			throw $error;
		}

		$user_id = (int) ( $context['user_id'] ?? get_current_user_id() );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$after   = array(
			'status'  => $to,
			'version' => $current + 1,
		);
		$order->update_meta_data( OrderMeta::STATUS, $to );
		$order->update_meta_data( OrderMeta::STATUS_AT, $now );
		$order->update_meta_data( OrderMeta::VERSION, (string) ( $current + 1 ) );
		if ( in_array( $to, array( FulfilmentStatus::DELIVERED, FulfilmentStatus::COLLECTED ), true ) && $user_id > 0 ) {
			$order->update_meta_data( OrderMeta::HANDLED_BY, (string) $user_id );
		}
		$cash = isset( $context['cash'] ) && is_string( $context['cash'] ) ? $context['cash'] : null;
		if ( FulfilmentStatus::DELIVERED === $to && null !== $cash ) {
			$order->update_meta_data( OrderMeta::CASH_COLLECTED, $cash );
			$after['cash'] = $cash;
		}
		if ( FulfilmentStatus::READY === $to && FulfilmentStatus::NOT_COLLECTED !== $from ) {
			PickupCodes::issue( $order );
		} elseif ( ! Transitions::keeps_codes( $to ) && Transitions::keeps_codes( $from ) ) {
			PickupCodes::clear( $order );
		}
		$via = in_array( $context['via'] ?? '', self::VIA, true ) ? (string) $context['via'] : null;
		if ( null !== $via ) {
			$after['via'] = $via;
		}
		$order->save();

		$days = Days::business_days();
		$days->resolve_for( Schema::LIBRARY_KEY, new DateTimeImmutable( 'now' ) ); // Opens today's business day on its first change, so an unclosed day shows on the Today board.
		$reason = isset( $context['reason'] ) ? mb_substr( (string) $context['reason'], 0, 255 ) : null;
		$op_id  = isset( $context['op_id'] ) && is_string( $context['op_id'] ) && 1 === preg_match( '/^[A-Za-z0-9-]{8,64}$/', $context['op_id'] ) ? $context['op_id'] : null;
		Days::audit()->record(
			new AuditContext( Schema::LIBRARY_KEY, $user_id, new DateTimeImmutable( 'now' ), null, $op_id ),
			'fulfilment_status',
			'order',
			$order->get_id(),
			array(
				'status'  => $from,
				'version' => $current,
			),
			$after,
			null,
			'' === (string) $reason ? null : $reason
		);

		Transaction::after_commit(
			static function () use ( $order_id, $from, $to, $method, $current, $user_id, $cash, $via, $reason ): void {
				Events::record(
					'order.status',
					'order',
					$order_id,
					array(
						'from'    => $from,
						'to'      => $to,
						'method'  => $method->value,
						'version' => $current + 1,
					)
				);
				$fresh = Orders::get( $order_id );
				if ( null === $fresh ) {
					return;
				}
				self::after( $fresh, $from, $to, $user_id, $cash, $via ?? 'manual', (string) $reason );
			}
		);

		return new Outcome( $order, $from, $to, true );
	}

	/**
	 * Note, actions and order completion after the commit.
	 *
	 * @param WC_Order    $order   Order.
	 * @param string      $from    Status before.
	 * @param string      $to      Status now.
	 * @param int         $user_id Who.
	 * @param string|null $cash    Cash collected.
	 * @param string      $via     Handover method.
	 * @param string      $reason  Failure reason.
	 */
	private static function after( WC_Order $order, string $from, string $to, int $user_id, ?string $cash, string $via, string $reason ): void {
		$labels = FulfilmentStatus::labels();
		$note   = sprintf(
			/* translators: 1: previous fulfilment status, 2: new fulfilment status. */
			__( 'Dispatch: %1$s → %2$s.', 'logicweft-dispatch' ),
			$labels[ $from ] ?? $from,
			$labels[ $to ] ?? $to
		);
		if ( '' !== $reason ) {
			$note .= ' ' . $reason;
		}
		$order->add_order_note( $note, 0, $user_id > 0 );

		/**
		 * Any fulfilment status change, after commit and audit.
		 *
		 * @since 0.1.0
		 * @param WC_Order $order Order.
		 * @param string   $from  Status before.
		 * @param string   $to    Status now.
		 */
		do_action( 'lwdispatch_status_changed', $order, $from, $to ); // Hooks::STATUS_CHANGED.

		switch ( Transitions::milestone( $to ) ) {
			case 'ready':
				/**
				 * A pickup order became Ready (sends the "ready for pickup" email). Fulfilment\PickupCodes::reveal()
				 * gives the QR text and code for it.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order Order.
				 */
				do_action( 'lwdispatch_order_ready', $order ); // Hooks::ORDER_READY.
				break;
			case 'out':
				/**
				 * A delivery order went Out (sends the "out for delivery" email).
				 *
				 * @since 0.1.0
				 * @param WC_Order $order Order.
				 */
				do_action( 'lwdispatch_out_for_delivery', $order ); // Hooks::OUT_FOR_DELIVERY.
				break;
			case 'delivered':
				/**
				 * Marked Delivered.
				 *
				 * @since 0.1.0
				 * @param WC_Order    $order   Order.
				 * @param int         $user_id Who delivered it.
				 * @param string|null $cash    Cash collected (decimal string), or null.
				 */
				do_action( 'lwdispatch_delivered', $order, $user_id, $cash ); // Hooks::DELIVERED.
				break;
			case 'collected':
				/**
				 * Handed over at pickup.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order   Order.
				 * @param int      $user_id Who handed it over.
				 * @param string   $method  qr, code or manual.
				 */
				do_action( 'lwdispatch_collected', $order, $user_id, $via ); // Hooks::COLLECTED.
				break;
			case 'not_collected':
				/**
				 * Day close marked a Ready pickup order as not collected.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order Order.
				 */
				do_action( 'lwdispatch_not_collected', $order ); // Hooks::NOT_COLLECTED.
				break;
			case 'failed':
				/**
				 * A driver marked a delivery failed.
				 *
				 * @since 0.1.0
				 * @param WC_Order $order  Order.
				 * @param string   $reason Reason.
				 */
				do_action( 'lwdispatch_delivery_failed', $order, $reason ); // Hooks::DELIVERY_FAILED.
				break;
		}

		if ( in_array( $to, array( FulfilmentStatus::DELIVERED, FulfilmentStatus::COLLECTED ), true ) && (bool) Settings::get( Settings::COMPLETE_ON_HANDOVER ) && ! $order->has_status( array( 'completed', 'cancelled', 'refunded', 'failed' ) ) ) {
			$order->update_status( 'completed', __( 'Completed by Dispatch on handover.', 'logicweft-dispatch' ) );
		}
	}
}
