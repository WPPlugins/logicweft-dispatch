<?php
/**
 * The slot on the customer's side of an order.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\OrderMeta;
use WC_Order;

/**
 * Adds "Delivery time" or "Pickup time" to the order's totals, which WooCommerce shows on the order received page,
 * in My Account → View order and in customer and admin emails, and a column to My Account → Orders. Reads order
 * meta through WC_Order only.
 */
final class OrderDisplay {

	public const ACCOUNT_COLUMN = 'lwdispatch-slot';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_order_item_totals', array( self::class, 'totals' ), 20, 2 );
		add_filter( 'woocommerce_account_orders_columns', array( self::class, 'account_columns' ) );
		add_action( 'woocommerce_my_account_my_orders_column_' . self::ACCOUNT_COLUMN, array( self::class, 'account_cell' ) );
	}

	/**
	 * Label and value of an order's slot, or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array{label: string, value: string}|null
	 */
	public static function line( WC_Order $order ): ?array {
		$method = OrderSlots::method( $order );
		$label  = (string) $order->get_meta( OrderMeta::SLOT_LABEL );
		if ( null === $method || '' === $label ) {
			return null;
		}
		$status = (string) $order->get_meta( OrderMeta::STATUS );
		$value  = $label;
		if ( '' !== $status && FulfilmentStatus::NEW !== $status ) {
			$value .= ' (' . ( FulfilmentStatus::labels()[ $status ] ?? $status ) . ')';
		}
		return array(
			'label' => Method::PICKUP === $method ? __( 'Pickup time:', 'logicweft-dispatch' ) : __( 'Delivery time:', 'logicweft-dispatch' ),
			'value' => $value,
		);
	}

	/**
	 * Adds the slot after the shipping line.
	 *
	 * @param array<string, array{label: string, value: string}> $totals Totals rows.
	 * @param WC_Order|mixed                                     $order  Order.
	 * @return array<string, array{label: string, value: string}>
	 */
	public static function totals( $totals, $order ): array {
		$totals = (array) $totals;
		if ( ! $order instanceof WC_Order ) {
			return $totals;
		}
		$line = self::line( $order );
		if ( null === $line ) {
			return $totals;
		}
		$row = array(
			'lwdispatch_slot' => array(
				'label' => esc_html( $line['label'] ),
				'value' => esc_html( $line['value'] ),
			),
		);
		$at  = array_search( 'shipping', array_keys( $totals ), true );
		if ( false === $at ) {
			return $row + $totals;
		}
		return array_slice( $totals, 0, $at + 1, true ) + $row + array_slice( $totals, $at + 1, null, true );
	}

	/**
	 * Adds the column before the order total.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function account_columns( $columns ): array {
		$columns = (array) $columns;
		$out     = array();
		foreach ( $columns as $key => $label ) {
			if ( 'order-total' === $key ) {
				$out[ self::ACCOUNT_COLUMN ] = __( 'Delivery or pickup', 'logicweft-dispatch' );
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out[ self::ACCOUNT_COLUMN ] ) ) {
			$out[ self::ACCOUNT_COLUMN ] = __( 'Delivery or pickup', 'logicweft-dispatch' );
		}
		return $out;
	}

	/**
	 * Prints the column cell.
	 *
	 * @param WC_Order|mixed $order Order.
	 */
	public static function account_cell( $order ): void {
		$line = $order instanceof WC_Order ? self::line( $order ) : null;
		if ( null === $line ) {
			echo '&ndash;';
			return;
		}
		echo esc_html( $line['label'] . ' ' . $line['value'] );
	}
}
