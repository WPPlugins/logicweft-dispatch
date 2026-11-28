<?php
/**
 * Cash on delivery.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Domain\OrderMeta;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * What a driver should collect and what was collected (D-008). An order paid with WooCommerce's own "Cash on
 * delivery" gateway (`cod`) and not yet paid is due its total; everything else is due nothing. The collected amount
 * is a decimal string on the order (`_lwdispatch_cash_collected`); money is never a float.
 */
final class Cash {

	/**
	 * WooCommerce's cash on delivery gateway id.
	 */
	public const GATEWAY = 'cod';

	/**
	 * Whether the order is cash on delivery.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function is_cod( WC_Order $order ): bool {
		return self::GATEWAY === $order->get_payment_method();
	}

	/**
	 * The amount due at the door (decimal string, "0" when nothing is due).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function due( WC_Order $order ): string {
		if ( ! self::is_cod( $order ) || null !== $order->get_date_paid() ) {
			return '0';
		}
		return self::decimal( (string) $order->get_total() );
	}

	/**
	 * The cash recorded as collected, or null when none was recorded.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function collected( WC_Order $order ): ?string {
		$value = (string) $order->get_meta( OrderMeta::CASH_COLLECTED );
		return '' === $value ? null : $value;
	}

	/**
	 * A WooCommerce amount as a decimal string with the store's decimals.
	 *
	 * @param string $amount Amount.
	 */
	public static function decimal( string $amount ): string {
		$decimal = wc_format_decimal( $amount, Money::SCALE );
		return Money::of( '' === $decimal ? '0' : $decimal )->to_decimal( wc_get_price_decimals() );
	}

	/**
	 * Money for REST: `{ amount, formatted, currency }` (docs/rest.md conventions).
	 *
	 * @param string      $decimal  Decimal string.
	 * @param string|null $currency Currency; the store's by default.
	 * @return array{amount: string, formatted: string, currency: string}
	 */
	public static function money( string $decimal, ?string $currency = null ): array {
		$currency = null === $currency || '' === $currency ? get_woocommerce_currency() : $currency;
		return array(
			'amount'    => $decimal,
			'formatted' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $decimal, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' ),
			'currency'  => $currency,
		);
	}
}
