<?php
/**
 * Cash on delivery, expected against collected.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\DayClose;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * The day close's cash check (docs/spec.md "Day close": cash on delivery collected against expected). Expected is the
 * total of every cash on delivery order marked Delivered; collected is what drivers recorded on them. A delivered
 * cash order with nothing recorded is listed as missing. Pure, so it is unit tested.
 */
final class CashTally {

	/**
	 * Tallies a day's delivery orders.
	 *
	 * @param array<int, array{id: int, cod: bool, status: string, total: string, collected: string|null}> $rows   Orders.
	 * @param int                                                                                          $places Decimals.
	 * @return array{orders: int, expected: string, collected: string, difference: string, missing: int[], out: int[]}
	 */
	public static function tally( array $rows, int $places ): array {
		$expected  = Money::zero();
		$collected = Money::zero();
		$orders    = 0;
		$missing   = array();
		$out       = array();
		foreach ( $rows as $row ) {
			if ( ! $row['cod'] ) {
				continue;
			}
			if ( in_array( $row['status'], array( FulfilmentStatus::OUT, FulfilmentStatus::FAILED_DELIVERY ), true ) ) {
				$out[] = $row['id'];
				continue;
			}
			if ( FulfilmentStatus::DELIVERED !== $row['status'] ) {
				continue;
			}
			++$orders;
			$expected = $expected->plus( Money::of( $row['total'] ) );
			if ( null === $row['collected'] ) {
				$missing[] = $row['id'];
				continue;
			}
			$collected = $collected->plus( Money::of( $row['collected'] ) );
		}
		return array(
			'orders'     => $orders,
			'expected'   => $expected->to_decimal( $places ),
			'collected'  => $collected->to_decimal( $places ),
			'difference' => $collected->minus( $expected )->to_decimal( $places ),
			'missing'    => $missing,
			'out'        => $out,
		);
	}
}
