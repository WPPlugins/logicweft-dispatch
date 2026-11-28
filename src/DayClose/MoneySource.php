<?php
/**
 * Day close: money.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\DayClose;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Fulfilment\Orders;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\LedgerSource;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\WooMoneySummary;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * The money of the day's slot orders (cancelled ones left out) through the core's WooMoneySummary: totals, payments
 * by method, discounts, delivery charges, taxes and refunds, so the day balances against WooCommerce.
 */
final class MoneySource implements LedgerSource {

	public const ID = 'money';

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * No checks.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<int, \LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\Check>
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope, $business_date );
		return array();
	}

	/**
	 * The money section.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		$ids      = array_map(
			static fn( WC_Order $o ): int => $o->get_id(),
			array_filter( Orders::for_date( $business_date ), static fn( WC_Order $o ): bool => FulfilmentStatus::CANCELLED !== Orders::status( $o ) )
		);
		$decimals = wc_get_price_decimals();
		$summary  = ( new WooMoneySummary( $decimals, __( 'Delivery', 'logicweft-dispatch' ) ) )->for_orders( array_values( $ids ) );
		$paid     = Money::zero();
		foreach ( $summary['payments'] as $payment ) {
			$paid = $paid->plus( Money::of( (string) $payment['amount'] ) );
		}
		return $summary + array(
			'paid'     => $paid->to_decimal( $decimals ),
			'currency' => get_woocommerce_currency(),
		);
	}

	/**
	 * Nothing to mark.
	 *
	 * @param int                  $scope         Scope.
	 * @param string               $business_date Y-m-d.
	 * @param array<string, mixed> $options       Options.
	 */
	public function close( int $scope, string $business_date, array $options ): void {
		unset( $scope, $business_date, $options );
	}
}
