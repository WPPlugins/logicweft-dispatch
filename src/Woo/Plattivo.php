<?php
/**
 * Plattivo's food orders.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use WC_Cart;
use WC_Order;

/**
 * When Plattivo runs on the same site, Dispatch leaves its food carts and orders alone. The markers are read from
 * Plattivo 1.2.1's source (docs/decisions.md D-030): a cart line carries the `plattivo` key
 * (Integration\Cart\CartItemData::KEY) or a product has `_plattivo_is_food` = yes (Application\Menu\SaveMenuItem);
 * an order carries `_plattivo_fulfillment` (Integration\Checkout\CheckoutFulfillment::META) or `_plattivo_source`
 * (Application\Orders\OrderMirror), is created via `plattivo-*`, or ships with `plattivo_delivery`.
 */
final class Plattivo {

	/**
	 * Whether Plattivo is active.
	 */
	public static function active(): bool {
		return defined( 'PLATTIVO_VERSION' );
	}

	/**
	 * Whether a cart is a Plattivo food cart.
	 *
	 * @param WC_Cart|null $cart Cart.
	 */
	public static function cart( ?WC_Cart $cart ): bool {
		if ( null === $cart || ! self::active() ) {
			return false;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['plattivo'] ) ) {
				return true;
			}
			$product_id = (int) ( $item['product_id'] ?? 0 );
			if ( $product_id > 0 && 'yes' === get_post_meta( $product_id, '_plattivo_is_food', true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an order is a Plattivo food order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order( WC_Order $order ): bool {
		if ( '' !== (string) $order->get_meta( '_plattivo_fulfillment' ) || '' !== (string) $order->get_meta( '_plattivo_source' ) ) {
			return true;
		}
		if ( str_starts_with( (string) $order->get_created_via(), 'plattivo-' ) ) {
			return true;
		}
		foreach ( $order->get_shipping_methods() as $line ) {
			if ( 'plattivo_delivery' === $line->get_method_id() ) {
				return true;
			}
		}
		return false;
	}
}
