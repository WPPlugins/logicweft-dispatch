<?php
/**
 * The day close response.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\DayClose;

use LogicWeft\Dispatch\Fulfilment\Cash;
use LogicWeft\Dispatch\Printing\PrintPage;

/**
 * The core's preview or close result with the date in words and money as `{ amount, formatted, currency }`.
 */
final class DayCloseView {

	/**
	 * Builds the response.
	 *
	 * @param array<string, mixed> $result Core result.
	 * @return array<string, mixed>
	 */
	public static function build( array $result ): array {
		$date    = (string) ( $result['business_date'] ?? '' );
		$summary = is_array( $result['summary'] ?? null ) ? $result['summary'] : array();
		$cash    = is_array( $summary[ CashSource::ID ] ?? null ) ? $summary[ CashSource::ID ] : array();
		$money   = is_array( $summary[ MoneySource::ID ] ?? null ) ? $summary[ MoneySource::ID ] : array();
		$out     = array(
			'business_date' => $date,
			'date_text'     => PrintPage::date_text( $date ),
			'state'         => (string) ( $result['state'] ?? 'open' ),
			'today'         => Days::today(),
			'checks'        => $result['checks'] ?? array(),
			'summary'       => $summary,
		);
		if ( array() !== $cash ) {
			$out['cash'] = array(
				'orders'     => (int) ( $cash['orders'] ?? 0 ),
				'expected'   => Cash::money( (string) ( $cash['expected'] ?? '0' ) ),
				'collected'  => Cash::money( (string) ( $cash['collected'] ?? '0' ) ),
				'difference' => Cash::money( (string) ( $cash['difference'] ?? '0' ) ),
				'missing'    => array_values( (array) ( $cash['missing'] ?? array() ) ),
			);
		}
		if ( array() !== $money ) {
			$out['money'] = array(
				'total'    => Cash::money( (string) ( $money['total'] ?? '0' ) ),
				'paid'     => Cash::money( (string) ( $money['paid'] ?? '0' ) ),
				'refunds'  => Cash::money( (string) ( $money['refunds']['amount'] ?? '0' ) ),
				'payments' => array_values(
					array_map(
						static fn( array $p ): array => array(
							'label'  => (string) $p['label'],
							'orders' => (int) ( $p['orders'] ?? 0 ),
							'amount' => Cash::money( (string) $p['amount'] ),
						),
						is_array( $money['payments'] ?? null ) ? $money['payments'] : array()
					)
				),
			);
		}
		return $out;
	}
}
