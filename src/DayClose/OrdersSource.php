<?php
/**
 * Day close: the day's orders.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\DayClose;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Fulfilment\StatusChange;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\Check;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\LedgerSource;

/**
 * Orders in the day's slots by fulfilment status and method: delivered, collected, not collected, still open
 * (docs/spec.md "Day close"). Closing marks Ready pickup orders Not collected through the status machine, in the
 * close's transaction, so their hooks fire after it commits. Warnings, not blocks: a store may close with orders
 * still open.
 */
final class OrdersSource implements LedgerSource {

	public const ID = 'orders';

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * Open and uncollected orders.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return Check[]
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope );
		$open  = array();
		$ready = array();
		foreach ( Orders::for_date( $business_date ) as $order ) {
			$status = Orders::status( $order );
			if ( in_array( $status, array( FulfilmentStatus::READY, FulfilmentStatus::NOT_COLLECTED ), true ) ) {
				$ready[] = array(
					'id'     => $order->get_id(),
					'number' => (string) $order->get_order_number(),
				);
			} elseif ( ! FulfilmentStatus::is_final( $status ) ) {
				$open[] = array(
					'id'     => $order->get_id(),
					'number' => (string) $order->get_order_number(),
					'status' => $status,
				);
			}
		}
		return array(
			new Check( 'open_orders', Check::WARN, count( $open ), $open ),
			new Check( 'not_collected', Check::WARN, count( $ready ), $ready ),
		);
	}

	/**
	 * Counts by status and method.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		$orders = Orders::for_date( $business_date );
		$status = array_fill_keys( FulfilmentStatus::all(), 0 );
		$method = array(
			'delivery' => 0,
			'pickup'   => 0,
		);
		foreach ( $orders as $order ) {
			++$status[ Orders::status( $order ) ];
			$m = Orders::method( $order );
			if ( null !== $m ) {
				++$method[ $m->value ];
			}
		}
		return array(
			'total'         => count( $orders ),
			'by_status'     => $status,
			'by_method'     => $method,
			'delivered'     => $status[ FulfilmentStatus::DELIVERED ],
			'collected'     => $status[ FulfilmentStatus::COLLECTED ],
			'not_collected' => $status[ FulfilmentStatus::NOT_COLLECTED ] + $status[ FulfilmentStatus::READY ],
			'cancelled'     => $status[ FulfilmentStatus::CANCELLED ],
		);
	}

	/**
	 * Marks the day's Ready pickup orders Not collected.
	 *
	 * @param int                  $scope         Scope.
	 * @param string               $business_date Y-m-d.
	 * @param array<string, mixed> $options       Options.
	 */
	public function close( int $scope, string $business_date, array $options ): void {
		unset( $scope, $options );
		$ready = array_filter( Orders::for_date( $business_date ), static fn( WC_Order $o ): bool => FulfilmentStatus::READY === Orders::status( $o ) );
		foreach ( $ready as $order ) {
			StatusChange::apply( $order->get_id(), FulfilmentStatus::NOT_COLLECTED, null );
		}
	}
}
