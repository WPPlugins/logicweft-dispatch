<?php
/**
 * The fulfilment state machine.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

/**
 * Where an order is between checkout and the customer, stored in order meta (OrderMeta::STATUS) and separate from
 * the WooCommerce order status. Only the transitions below are allowed; ready, collected and not collected belong
 * to pickup, out, delivered and failed delivery to delivery. Pure, so every transition is unit tested.
 */
final class FulfilmentStatus {

	public const NEW             = 'new';
	public const PACKING         = 'packing';
	public const PACKED          = 'packed';
	public const READY           = 'ready';
	public const OUT             = 'out';
	public const COLLECTED       = 'collected';
	public const DELIVERED       = 'delivered';
	public const NOT_COLLECTED   = 'not_collected';
	public const FAILED_DELIVERY = 'failed_delivery';
	public const CANCELLED       = 'cancelled';

	/**
	 * From => allowed next statuses (either method; method rules applied by can()).
	 */
	private const NEXT = array(
		self::NEW             => array( self::PACKING, self::PACKED, self::CANCELLED ),
		self::PACKING         => array( self::NEW, self::PACKED, self::CANCELLED ),
		self::PACKED          => array( self::PACKING, self::READY, self::OUT, self::CANCELLED ),
		self::READY           => array( self::PACKED, self::COLLECTED, self::NOT_COLLECTED, self::CANCELLED ),
		self::OUT             => array( self::PACKED, self::DELIVERED, self::FAILED_DELIVERY, self::CANCELLED ),
		self::NOT_COLLECTED   => array( self::READY, self::COLLECTED, self::CANCELLED ),
		self::FAILED_DELIVERY => array( self::PACKED, self::OUT, self::CANCELLED ),
		self::COLLECTED       => array(),
		self::DELIVERED       => array(),
		self::CANCELLED       => array( self::NEW ),
	);

	private const PICKUP_ONLY   = array( self::READY, self::COLLECTED, self::NOT_COLLECTED );
	private const DELIVERY_ONLY = array( self::OUT, self::DELIVERED, self::FAILED_DELIVERY );

	/**
	 * Every status, in board order.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_keys( self::NEXT );
	}

	/**
	 * Whether a status exists.
	 *
	 * @param string $status Status.
	 */
	public static function exists( string $status ): bool {
		return isset( self::NEXT[ $status ] );
	}

	/**
	 * Whether a status belongs to a method.
	 *
	 * @param string $status Status.
	 * @param Method $method Method.
	 */
	public static function fits( string $status, Method $method ): bool {
		if ( Method::PICKUP === $method ) {
			return ! in_array( $status, self::DELIVERY_ONLY, true );
		}
		return ! in_array( $status, self::PICKUP_ONLY, true );
	}

	/**
	 * Whether an order of $method may go from $from to $to.
	 *
	 * @param string $from   Current status.
	 * @param string $to     Next status.
	 * @param Method $method Method.
	 */
	public static function can( string $from, string $to, Method $method ): bool {
		return self::exists( $from ) && self::fits( $to, $method ) && in_array( $to, self::NEXT[ $from ], true );
	}

	/**
	 * The statuses an order of $method may go to from $from.
	 *
	 * @param string $from   Current status.
	 * @param Method $method Method.
	 * @return string[]
	 */
	public static function next( string $from, Method $method ): array {
		return array_values( array_filter( self::NEXT[ $from ] ?? array(), static fn( string $to ): bool => self::fits( $to, $method ) ) );
	}

	/**
	 * The usual next step on the Today board (one tap), or null at the end.
	 *
	 * @param string $from   Current status.
	 * @param Method $method Method.
	 */
	public static function forward( string $from, Method $method ): ?string {
		return match ( $from ) {
			self::NEW                => self::PACKING,
			self::PACKING            => self::PACKED,
			self::PACKED             => Method::PICKUP === $method ? self::READY : self::OUT,
			self::READY, self::NOT_COLLECTED => Method::PICKUP === $method ? self::COLLECTED : null,
			self::OUT                => Method::DELIVERY === $method ? self::DELIVERED : null,
			self::FAILED_DELIVERY    => Method::DELIVERY === $method ? self::OUT : null,
			default                  => null,
		};
	}

	/**
	 * Whether the order is finished (delivered, collected or cancelled).
	 *
	 * @param string $status Status.
	 */
	public static function is_final( string $status ): bool {
		return in_array( $status, array( self::DELIVERED, self::COLLECTED, self::CANCELLED ), true );
	}

	/**
	 * Translated labels.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::NEW             => __( 'New', 'logicweft-dispatch' ),
			self::PACKING         => __( 'Packing', 'logicweft-dispatch' ),
			self::PACKED          => __( 'Packed', 'logicweft-dispatch' ),
			self::READY           => __( 'Ready', 'logicweft-dispatch' ),
			self::OUT             => __( 'Out for delivery', 'logicweft-dispatch' ),
			self::COLLECTED       => __( 'Collected', 'logicweft-dispatch' ),
			self::DELIVERED       => __( 'Delivered', 'logicweft-dispatch' ),
			self::NOT_COLLECTED   => __( 'Not collected', 'logicweft-dispatch' ),
			self::FAILED_DELIVERY => __( 'Delivery failed', 'logicweft-dispatch' ),
			self::CANCELLED       => __( 'Cancelled', 'logicweft-dispatch' ),
		);
	}
}
