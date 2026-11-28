<?php
/**
 * Pick list totals.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Printing;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Fulfilment\Orders;
use WC_Order;
use WC_Order_Item_Product;

/**
 * A slot's pick list (docs/spec.md "Printing"): product totals across its orders, so staff pick each product once.
 * Lines are keyed by product and variation; options a customer chose (item meta) keep lines apart. totals() is pure
 * and unit tested; rows() reads the orders.
 */
final class PickList {

	/**
	 * Item rows of orders: one per order line. Cancelled orders are left out.
	 *
	 * @param WC_Order[] $orders Orders.
	 * @return array<int, array{key: string, name: string, sku: string, qty: int, order_id: int}>
	 */
	public static function rows( array $orders ): array {
		$rows = array();
		foreach ( $orders as $order ) {
			if ( FulfilmentStatus::CANCELLED === Orders::status( $order ) ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$options = array();
				foreach ( $item->get_all_formatted_meta_data() as $entry ) {
					$options[] = wp_strip_all_tags( (string) $entry->display_key ) . ': ' . wp_strip_all_tags( (string) $entry->display_value );
				}
				$product = $item->get_product();
				$name    = $item->get_name() . ( array() === $options ? '' : ' (' . implode( ', ', $options ) . ')' );
				$rows[]  = array(
					'key'      => $item->get_product_id() . ':' . $item->get_variation_id() . ':' . md5( implode( '|', $options ) ),
					'name'     => $name,
					'sku'      => $product ? (string) $product->get_sku() : '',
					'qty'      => (int) $item->get_quantity(),
					'order_id' => $order->get_id(),
				);
			}
		}
		return $rows;
	}

	/**
	 * Totals per product, by name.
	 *
	 * @param array<int, array{key: string, name: string, sku: string, qty: int, order_id: int}> $rows Rows.
	 * @return array<int, array{key: string, name: string, sku: string, qty: int, orders: int}>
	 */
	public static function totals( array $rows ): array {
		$lines  = array();
		$orders = array();
		foreach ( $rows as $row ) {
			$key = $row['key'];
			if ( ! isset( $lines[ $key ] ) ) {
				$lines[ $key ] = array(
					'key'    => $key,
					'name'   => $row['name'],
					'sku'    => $row['sku'],
					'qty'    => 0,
					'orders' => 0,
				);
			}
			$lines[ $key ]['qty'] += $row['qty'];
			if ( ! isset( $orders[ $key ][ $row['order_id'] ] ) ) {
				$orders[ $key ][ $row['order_id'] ] = true;
				++$lines[ $key ]['orders'];
			}
		}
		$lines = array_values( $lines );
		usort( $lines, static fn( array $a, array $b ): int => array( mb_strtolower( $a['name'] ), $a['key'] ) <=> array( mb_strtolower( $b['name'] ), $b['key'] ) );
		return $lines;
	}
}
