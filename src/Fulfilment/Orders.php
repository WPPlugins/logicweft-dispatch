<?php
/**
 * Reads Dispatch orders.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use Automattic\WooCommerce\Utilities\OrderUtil;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Woo\Methods;
use WC_Order;

/**
 * Orders with a Dispatch slot, found only through `wc_get_orders()` meta queries on the OrderMeta keys, so HPOS and
 * the older storage both work (CLAUDE.md). The slot engine writes the slot keys when a slot is booked; this class
 * only reads them.
 */
final class Orders {

	/**
	 * Most orders one day returns (docs/spec.md: 200 orders a day in one request, with room).
	 */
	public const DAY_LIMIT = 500;

	/**
	 * This plugin's own shipping method ids. Orders of another method carry a slot too when
	 * `lwdispatch_method_of_rate` maps it (Woo\Methods::of_order()).
	 */
	public const SHIPPING_METHODS = array( 'lwdispatch_delivery', 'lwdispatch_pickup' );

	/**
	 * Statuses of an order the customer has placed and the store still has to fulfil or has fulfilled.
	 */
	private const PLACED_STATUSES = array( 'pending', 'on-hold', 'processing', 'completed' );

	/**
	 * The query var that carries Dispatch's meta query to the older order storage.
	 */
	public const QUERY_VAR = 'lwdispatch_meta_query';

	/**
	 * Hooks the older storage's query: its data store drops `meta_query` from wc_get_orders() arguments, so the same
	 * clauses travel in QUERY_VAR and are added back here. HPOS reads `meta_query` itself.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( self::class, 'legacy_query' ), 10, 2 );
	}

	/**
	 * Adds QUERY_VAR's clauses to a WP_Query for orders stored as posts.
	 *
	 * @param mixed $wp_query_args WP_Query arguments.
	 * @param mixed $query_vars    wc_get_orders() arguments.
	 * @return mixed
	 */
	public static function legacy_query( $wp_query_args, $query_vars ) {
		if ( ! is_array( $wp_query_args ) || ! is_array( $query_vars ) || ! is_array( $query_vars[ self::QUERY_VAR ] ?? null ) ) {
			return $wp_query_args;
		}
		$existing                    = is_array( $wp_query_args['meta_query'] ?? null ) ? $wp_query_args['meta_query'] : array();
		$wp_query_args['meta_query'] = array_merge( array( 'relation' => 'AND' ), array_filter( $existing, 'is_array' ), array( $query_vars[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are found by their Dispatch meta (docs/spec.md "Rules").
		return $wp_query_args;
	}

	/**
	 * One order, read afresh, or null when it is not an order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function get( int $order_id ): ?WC_Order {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		return $order instanceof WC_Order && 'shop_order' === $order->get_type() ? $order : null;
	}

	/**
	 * The order's method, or null when it has no Dispatch slot.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function method( WC_Order $order ): ?Method {
		return Method::tryFrom( (string) $order->get_meta( OrderMeta::METHOD ) );
	}

	/**
	 * The order's fulfilment status ("new" until the first change).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function status( WC_Order $order ): string {
		$status = (string) $order->get_meta( OrderMeta::STATUS );
		return FulfilmentStatus::exists( $status ) ? $status : FulfilmentStatus::NEW;
	}

	/**
	 * The order's version (0 before the first change).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function version( WC_Order $order ): int {
		return max( 0, (int) $order->get_meta( OrderMeta::VERSION ) );
	}

	/**
	 * Orders of a store-local slot date, in slot order.
	 *
	 * @param string      $date   Y-m-d.
	 * @param Method|null $method Only this method.
	 * @return WC_Order[]
	 */
	public static function for_date( string $date, ?Method $method = null ): array {
		$meta = array(
			array(
				'key'   => OrderMeta::SLOT_DATE,
				'value' => $date,
			),
		);
		if ( null !== $method ) {
			$meta[] = array(
				'key'   => OrderMeta::METHOD,
				'value' => $method->value,
			);
		}
		return self::sorted( self::query( $meta, self::DAY_LIMIT ) );
	}

	/**
	 * Pickup orders waiting at the counter (Ready or Not collected): where handover codes are matched.
	 *
	 * @return WC_Order[]
	 */
	public static function open_pickups(): array {
		return self::query(
			array(
				array(
					'key'   => OrderMeta::METHOD,
					'value' => Method::PICKUP->value,
				),
				array(
					'key'     => OrderMeta::STATUS,
					'value'   => array( FulfilmentStatus::READY, FulfilmentStatus::NOT_COLLECTED ),
					'compare' => 'IN',
				),
			),
			self::DAY_LIMIT
		);
	}

	/**
	 * Orders flagged with a slot conflict (a late payment found its slot full), today or later.
	 *
	 * @param string $from Y-m-d.
	 * @return WC_Order[]
	 */
	public static function conflicts( string $from ): array {
		return self::query(
			array(
				array(
					'key'     => OrderMeta::SLOT_CONFLICT,
					'value'   => array( '', '0' ),
					'compare' => 'NOT IN',
				),
				array(
					'key'     => OrderMeta::SLOT_DATE,
					'value'   => $from,
					'compare' => '>=',
				),
			),
			100
		);
	}

	/**
	 * Placed orders, created since a time, with a shipping method that has slots (this plugin's own, or another
	 * mapped by `lwdispatch_method_of_rate`) but no slot saved on them. Checkout drafts (a block checkout the
	 * customer has not finished), failed, cancelled and refunded orders are left out.
	 *
	 * @param int $since Unix time.
	 * @return int[] Order ids.
	 */
	public static function without_slot( int $since ): array {
		$orders = self::query(
			array(
				array(
					'key'     => OrderMeta::METHOD,
					'compare' => 'NOT EXISTS',
				),
			),
			200,
			array(
				'date_created' => '>' . $since,
				'status'       => self::PLACED_STATUSES,
			)
		);
		$ids    = array();
		foreach ( $orders as $order ) {
			if ( null !== Methods::of_order( $order ) ) {
				$ids[] = $order->get_id();
			}
		}
		return $ids;
	}

	/**
	 * How many orders reached Delivered or Collected (not Not collected, Delivery failed or Cancelled), in any order
	 * status but trash, counted no further than $cap.
	 *
	 * @param int $cap Stop counting here.
	 */
	public static function count_delivered_or_collected( int $cap ): int {
		if ( $cap <= 0 ) {
			return 0;
		}
		$clauses = array(
			'relation' => 'AND',
			array(
				'key'     => OrderMeta::STATUS,
				'value'   => array( FulfilmentStatus::DELIVERED, FulfilmentStatus::COLLECTED ),
				'compare' => 'IN',
			),
		);
		$ids     = wc_get_orders(
			array(
				'type'   => 'shop_order',
				'status' => array_keys( wc_get_order_statuses() ),
				'limit'  => $cap,
				'return' => 'ids',
			) + self::meta_args( $clauses )
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/**
	 * How many orders were handed over: those that reached Delivered or Collected (count_delivered_or_collected()),
	 * plus orders with a slot that WooCommerce marked Completed, for stores that complete orders in WooCommerce rather
	 * than in the Operator App. Each order counts once; counted no further than $cap.
	 *
	 * @param int $cap Stop counting here.
	 */
	public static function count_handed_over( int $cap ): int {
		if ( $cap <= 0 ) {
			return 0;
		}
		$done      = array(
			array(
				'key'     => OrderMeta::STATUS,
				'value'   => array( FulfilmentStatus::DELIVERED, FulfilmentStatus::COLLECTED ),
				'compare' => 'IN',
			),
		);
		$completed = array(
			array(
				'key'     => OrderMeta::SLOT_START,
				'compare' => 'EXISTS',
			),
		);
		$ids       = array();
		foreach ( array( array( $done, array_keys( wc_get_order_statuses() ) ), array( $completed, array( 'wc-completed' ) ) ) as $query ) {
			$found = wc_get_orders(
				array(
					'type'   => 'shop_order',
					'status' => $query[1],
					'limit'  => $cap,
					'return' => 'ids',
				) + self::meta_args( array( 'relation' => 'AND' ) + $query[0] )
			);
			$ids   = array_merge( $ids, is_array( $found ) ? wp_parse_id_list( $found ) : array() );
		}
		return min( $cap, count( array_unique( $ids ) ) );
	}

	/**
	 * Orders sorted by slot start, then id.
	 *
	 * @param WC_Order[] $orders Orders.
	 * @return WC_Order[]
	 */
	public static function sorted( array $orders ): array {
		usort(
			$orders,
			static fn( WC_Order $a, WC_Order $b ): int => array( (string) $a->get_meta( OrderMeta::SLOT_START ), $a->get_id() ) <=> array( (string) $b->get_meta( OrderMeta::SLOT_START ), $b->get_id() )
		);
		return $orders;
	}

	/**
	 * Runs an order query.
	 *
	 * @param array<int, array<string, mixed>> $meta  Meta query clauses (AND).
	 * @param int                              $limit At most.
	 * @param array<string, mixed>             $extra More query args.
	 * @return WC_Order[]
	 */
	private static function query( array $meta, int $limit, array $extra = array() ): array {
		$clauses = array_merge( array( 'relation' => 'AND' ), $meta );
		$found   = wc_get_orders(
			array(
				'type'  => 'shop_order',
				'limit' => $limit,
			) + self::meta_args( $clauses ) + $extra
		);
		return array_values( array_filter( is_array( $found ) ? $found : array(), static fn( $o ): bool => $o instanceof WC_Order ) );
	}

	/**
	 * Arguments for wc_get_orders() with meta clauses, on either order storage: HPOS reads `meta_query`; the older storage
	 * reports it as unsupported (WooCommerce 9.2+, though it keeps it), so there the clauses travel only in QUERY_VAR
	 * and legacy_query() adds them back. register() must have run.
	 *
	 * @param array<int|string, mixed> $clauses Meta query clauses.
	 * @return array<string, mixed>
	 */
	public static function meta_args( array $clauses ): array {
		$args = array( self::QUERY_VAR => $clauses );
		if ( self::hpos() ) {
			$args['meta_query'] = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are found by their Dispatch meta (docs/spec.md "Rules"), through wc_get_orders() so HPOS works.
		}
		return $args;
	}

	/**
	 * Whether orders are in WooCommerce's own tables.
	 */
	private static function hpos(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}
}
