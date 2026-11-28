<?php
/**
 * Day close: cash on delivery.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\DayClose;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Fulfilment\Cash;
use LogicWeft\Dispatch\Fulfilment\Orders;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\Check;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\LedgerSource;

/**
 * Cash drivers collected against what the day's delivered cash on delivery orders expected (D-008, CashTally).
 */
final class CashSource implements LedgerSource {

	public const ID = 'cash';

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * The day's tally.
	 *
	 * @param string $business_date Y-m-d.
	 * @return array{orders: int, expected: string, collected: string, difference: string, missing: int[], out: int[]}
	 */
	private function tally( string $business_date ): array {
		$rows = array_map(
			static fn( WC_Order $o ): array => array(
				'id'        => $o->get_id(),
				'cod'       => Cash::is_cod( $o ),
				'status'    => Orders::status( $o ),
				'total'     => Cash::decimal( (string) $o->get_total() ),
				'collected' => Cash::collected( $o ),
			),
			Orders::for_date( $business_date, Method::DELIVERY )
		);
		return CashTally::tally( $rows, wc_get_price_decimals() );
	}

	/**
	 * Missing cash records and a difference.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return Check[]
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope );
		$tally = $this->tally( $business_date );
		return array(
			new Check( 'cash_missing', Check::WARN, count( $tally['missing'] ), array_map( static fn( int $id ): array => array( 'id' => $id ), $tally['missing'] ) ),
			new Check( 'cash_difference', Check::WARN, 0.0 === (float) $tally['difference'] ? 0 : 1, array( array( 'difference' => $tally['difference'] ) ) ),
		);
	}

	/**
	 * The cash section.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		return $this->tally( $business_date ) + array( 'currency' => get_woocommerce_currency() );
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
