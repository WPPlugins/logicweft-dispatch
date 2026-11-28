<?php
/**
 * WordPress privacy tools.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Privacy;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Fulfilment\PickupCodes;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Woo\Emails;
use WC_Order;
use WP_User;

/**
 * A personal-data exporter and eraser for what Dispatch keeps about a customer (docs/spec.md "Privacy"): on their
 * orders, the method, slot, fulfilment status, cash collected and the pickup code and QR (stored as keyed hashes,
 * D-040); in the message log, the "ready" and "out for delivery" messages sent about those orders. Orders are found
 * as WooCommerce's own tools find them: by billing email, and by the customer account with that email. The order
 * itself (name, address, items) is WooCommerce's to export and erase.
 *
 * Erasing removes the pickup code and QR hashes of orders that are no longer waiting for pickup, and the message log
 * rows and opt-outs of the address. The slot and fulfilment status stay on the order without personal data, so slot
 * counts and the day close stay correct. "Use my location" points are kept in the WooCommerce session only.
 */
final class Privacy {

	public const PAGE = 20;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( PolicyText::class, 'add' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $exporters ): array {
		$exporters                        = is_array( $exporters ) ? $exporters : array();
		$exporters['lwdispatch-orders']   = array(
			'exporter_friendly_name' => __( 'Delivery and pickup slots', 'logicweft-dispatch' ),
			'callback'               => array( self::class, 'export' ),
		);
		$exporters['lwdispatch-messages'] = array(
			'exporter_friendly_name' => __( 'Delivery and pickup messages', 'logicweft-dispatch' ),
			'callback'               => array( self::class, 'export_messages' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $erasers ): array {
		$erasers                      = is_array( $erasers ) ? $erasers : array();
		$erasers['lwdispatch-orders'] = array(
			'eraser_friendly_name' => __( 'Delivery and pickup slots and messages', 'logicweft-dispatch' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter: Dispatch's data on each of the person's orders, PAGE orders at a time.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$orders = self::orders( (string) $email, max( 1, (int) $page ) );
		$data   = array();
		foreach ( $orders as $order ) {
			if ( '' === (string) $order->get_meta( OrderMeta::METHOD ) ) {
				continue;
			}
			$methods  = Method::labels();
			$statuses = FulfilmentStatus::labels();
			$method   = (string) $order->get_meta( OrderMeta::METHOD );
			$status   = (string) $order->get_meta( OrderMeta::STATUS );
			$data[]   = array(
				'group_id'          => 'lwdispatch-orders',
				'group_label'       => __( 'Delivery and pickup slots', 'logicweft-dispatch' ),
				'group_description' => __( 'The delivery or pickup slot of your orders and how far each got.', 'logicweft-dispatch' ),
				'item_id'           => 'lwdispatch-order-' . (int) $order->get_id(),
				'data'              => self::pairs(
					array(
						__( 'Order', 'logicweft-dispatch' ) => '#' . $order->get_order_number(),
						__( 'Method', 'logicweft-dispatch' ) => $methods[ $method ] ?? $method,
						__( 'Slot', 'logicweft-dispatch' ) => (string) $order->get_meta( OrderMeta::SLOT_LABEL ),
						__( 'Status', 'logicweft-dispatch' ) => $statuses[ $status ] ?? $status,
						__( 'Status changed', 'logicweft-dispatch' ) => self::local( $order->get_meta( OrderMeta::STATUS_AT ) ),
						__( 'Cash collected', 'logicweft-dispatch' ) => (string) $order->get_meta( OrderMeta::CASH_COLLECTED ),
						__( 'Pickup code issued', 'logicweft-dispatch' ) => '' === (string) $order->get_meta( OrderMeta::PICKUP_CODE ) ? '' : __( 'Yes (stored only as a fingerprint)', 'logicweft-dispatch' ),
					)
				),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PAGE,
		);
	}

	/**
	 * Exporter: the messages sent about the person's orders, PAGE orders at a time.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_messages( $email, $page = 1 ): array {
		global $wpdb;
		$orders = self::orders( (string) $email, max( 1, (int) $page ) );
		$names  = array();
		foreach ( Emails::events() as $event ) {
			$names[ $event->id ] = $event->label;
		}
		$data = array();
		foreach ( $orders as $order ) {
			$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; a privacy export.
				$wpdb->prepare( 'SELECT id, event, channel, address_hint, status, created_at FROM %i WHERE subject_type = %s AND subject_id = %d ORDER BY id', self::log_table(), 'order', (int) $order->get_id() ),
				ARRAY_A
			);
			foreach ( $rows as $row ) {
				$data[] = array(
					'group_id'    => 'lwdispatch-messages',
					'group_label' => __( 'Delivery and pickup messages', 'logicweft-dispatch' ),
					'item_id'     => 'lwdispatch-message-' . (int) $row['id'],
					'data'        => self::pairs(
						array(
							__( 'Order', 'logicweft-dispatch' )   => '#' . $order->get_order_number(),
							__( 'Message', 'logicweft-dispatch' ) => $names[ (string) $row['event'] ] ?? (string) $row['event'],
							__( 'Sent to', 'logicweft-dispatch' ) => (string) $row['address_hint'],
							__( 'Result', 'logicweft-dispatch' )  => (string) $row['status'],
							__( 'When', 'logicweft-dispatch' )    => self::local( $row['created_at'] ),
						)
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PAGE,
		);
	}

	/**
	 * Eraser: pickup code and QR hashes of finished orders, then the address's message log rows and opt-outs.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{items_removed: int, items_retained: int, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		$orders   = self::orders( (string) $email, max( 1, (int) $page ) );
		$removed  = 0;
		$retained = 0;
		$messages = array();
		foreach ( $orders as $order ) {
			if ( '' === (string) $order->get_meta( OrderMeta::METHOD ) ) {
				continue;
			}
			$has_code = '' !== (string) $order->get_meta( OrderMeta::PICKUP_CODE ) || '' !== (string) $order->get_meta( OrderMeta::PICKUP_TOKEN );
			if ( $has_code && in_array( (string) $order->get_meta( OrderMeta::STATUS ), array( FulfilmentStatus::READY, FulfilmentStatus::NOT_COLLECTED ), true ) ) {
				++$retained;
				/* translators: %s: order number. */
				$messages[] = sprintf( __( 'Order #%s is waiting for pickup, so its pickup code was kept. Erase again once it is collected.', 'logicweft-dispatch' ), $order->get_order_number() );
				continue;
			}
			if ( $has_code ) {
				PickupCodes::clear( $order );
				$order->save();
				++$removed;
			}
			++$retained;
		}
		$done = count( $orders ) < self::PAGE;
		if ( $done ) {
			$removed += Emails::messenger()->erase_for( (string) $email );
		}
		if ( $retained > 0 ) {
			$messages[] = __( 'The delivery or pickup slot and status of each order were kept without personal data, so slot counts and the day close stay correct. The orders themselves are handled by WooCommerce.', 'logicweft-dispatch' );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * The person's orders, one page: by billing email and by the account with that email.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return WC_Order[]
	 */
	private static function orders( string $email, int $page ): array {
		if ( '' === $email || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$customer = array( $email );
		$user     = get_user_by( 'email', $email );
		if ( $user instanceof WP_User ) {
			$customer[] = (int) $user->ID;
		}
		$orders = wc_get_orders(
			array(
				'limit'    => self::PAGE,
				'page'     => $page,
				'customer' => $customer,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'type'     => 'shop_order',
			)
		);
		return array_values( array_filter( is_array( $orders ) ? $orders : array(), static fn( $o ): bool => $o instanceof WC_Order ) );
	}

	/**
	 * The message log table.
	 */
	private static function log_table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'message_log' );
	}

	/**
	 * Name/value pairs, leaving out empty values.
	 *
	 * @param array<string, mixed> $values Label => value.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function pairs( array $values ): array {
		$out = array();
		foreach ( $values as $name => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$out[] = array(
				'name'  => (string) $name,
				'value' => (string) $value,
			);
		}
		return $out;
	}

	/**
	 * A stored UTC time in the store's time zone, or '' when empty.
	 *
	 * @param mixed $utc `Y-m-d H:i:s` (UTC) or empty.
	 */
	private static function local( mixed $utc ): string {
		if ( ! is_string( $utc ) || '' === $utc || str_starts_with( $utc, '0000' ) ) {
			return '';
		}
		$time = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc, new DateTimeZone( 'UTC' ) );
		if ( false === $time ) {
			return $utc;
		}
		$text = wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $time->getTimestamp() );
		return is_string( $text ) ? $text : $utc;
	}
}
