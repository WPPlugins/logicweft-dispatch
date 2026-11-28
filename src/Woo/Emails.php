<?php
/**
 * "Ready for pickup" and "Out for delivery" emails.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Settings\Settings;
use WC_Order;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Category;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\ChannelRegistry;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Email\EmailChannel;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\EmailText;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\MergeFields;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Message;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\MessageEvent;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\MessageSettings;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\MessagingDefinition;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Messenger;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Recipient;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\Schema as MessagingSchema;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Messaging\WpdbSendLog;

/**
 * The two customer emails, sent through the core's Messenger and its WooCommerce email channel, so they are
 * WooCommerce emails (editable under WooCommerce → Settings → Emails) and quiet hours (Dispatch → Settings → Emails)
 * hold them until the morning. They go out on `lwdispatch_order_ready` and `lwdispatch_out_for_delivery`, and only
 * while the order is still Ready or Out when the message is sent.
 */
final class Emails {

	public const PREFIX           = 'lwdispatch';
	public const ORDER_READY      = 'order_ready';
	public const OUT_FOR_DELIVERY = 'out_for_delivery';

	/**
	 * The messenger, once registered.
	 *
	 * @var Messenger|null
	 */
	private static ?Messenger $messenger = null;

	/**
	 * Hooks the messenger and the two fulfilment actions.
	 */
	public static function register(): void {
		self::messenger()->register();
		add_action( 'lwdispatch_order_ready', array( self::class, 'on_ready' ) ); // Hooks::ORDER_READY.
		add_action( 'lwdispatch_out_for_delivery', array( self::class, 'on_out' ) ); // Hooks::OUT_FOR_DELIVERY.
	}

	/**
	 * The messenger.
	 */
	public static function messenger(): Messenger {
		if ( null === self::$messenger ) {
			self::$messenger = new Messenger( self::definition() );
		}
		return self::$messenger;
	}

	/**
	 * A pickup order became Ready.
	 *
	 * @param WC_Order|mixed $order Order.
	 */
	public static function on_ready( $order ): void {
		self::send( self::ORDER_READY, $order );
	}

	/**
	 * A delivery order went Out.
	 *
	 * @param WC_Order|mixed $order Order.
	 */
	public static function on_out( $order ): void {
		self::send( self::OUT_FOR_DELIVERY, $order );
	}

	/**
	 * Queues a message.
	 *
	 * @param string         $event Event.
	 * @param WC_Order|mixed $order Order.
	 */
	private static function send( string $event, $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$message = self::resolve( $event, 'order', (int) $order->get_id(), 'order:' . $order->get_id() );
		if ( null !== $message ) {
			self::messenger()->notify( $message );
		}
	}

	/**
	 * The events.
	 *
	 * @return MessageEvent[]
	 */
	public static function events(): array {
		$email = array( EmailChannel::ID );
		return array(
			new MessageEvent(
				self::ORDER_READY,
				__( 'Ready for pickup', 'logicweft-dispatch' ),
				Category::REMINDER, // Waits out quiet hours (the core sends transactional messages at once; D-031).
				$email,
				true,
				Recipient::CLIENT,
				new EmailText(
					__( 'Dispatch: ready for pickup', 'logicweft-dispatch' ),
					__( 'Sent to the customer when staff mark a pickup order Ready, with the pickup code. Held during quiet hours.', 'logicweft-dispatch' ),
					/* translators: placeholders are WooCommerce email placeholders; keep the braces. */
					__( 'Your order {order_number} is ready for pickup', 'logicweft-dispatch' ),
					__( 'Your order is ready', 'logicweft-dispatch' )
				)
			),
			new MessageEvent(
				self::OUT_FOR_DELIVERY,
				__( 'Out for delivery', 'logicweft-dispatch' ),
				Category::REMINDER, // Waits out quiet hours (the core sends transactional messages at once; D-031).
				$email,
				true,
				Recipient::CLIENT,
				new EmailText(
					__( 'Dispatch: out for delivery', 'logicweft-dispatch' ),
					__( 'Sent to the customer when a delivery order leaves the store. Held during quiet hours.', 'logicweft-dispatch' ),
					/* translators: placeholders are WooCommerce email placeholders; keep the braces. */
					__( 'Your order {order_number} is on its way', 'logicweft-dispatch' ),
					__( 'Your order is on its way', 'logicweft-dispatch' )
				)
			),
		);
	}

	/**
	 * Default message text, with `{field}` merge fields.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function templates(): array {
		$texts = array(
			self::ORDER_READY      => __( 'Hi {customer_name}, your order {order_number} is ready for you to collect.', 'logicweft-dispatch' ) . "\n\n" . __( 'Pickup time: {slot}', 'logicweft-dispatch' ) . "\n" . __( 'Where: {store_address}', 'logicweft-dispatch' ) . "\n\n{pickup_instructions}",
			self::OUT_FOR_DELIVERY => __( 'Hi {customer_name}, your order {order_number} has left the store and is on its way to you.', 'logicweft-dispatch' ) . "\n\n" . __( 'Delivery time: {slot}', 'logicweft-dispatch' ),
		);
		return array_map( static fn( string $text ): array => array( EmailChannel::ID => $text ), $texts );
	}

	/**
	 * Merge fields.
	 *
	 * @param MergeFields $fields Fields.
	 */
	public static function fields( MergeFields $fields ): void {
		$samples = array(
			'customer_name'       => __( 'Sam', 'logicweft-dispatch' ),
			'order_number'        => '1203',
			'slot'                => __( 'Tuesday 8 December, 10:00–11:00', 'logicweft-dispatch' ),
			'store_name'          => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'store_address'       => '',
			'pickup_instructions' => '',
		);
		foreach ( $samples as $name => $sample ) {
			$fields->register( $name, static fn( Message $message ): string => (string) ( $message->context[ $name ] ?? '' ), (string) $sample );
		}
	}

	/**
	 * Rebuilds a message, or null when it should no longer go out (the order moved on, or has no email address).
	 *
	 * @param string $event Event.
	 * @param string $type  Subject type.
	 * @param int    $id    Subject id.
	 * @param string $ref   Recipient ref.
	 */
	public static function resolve( string $event, string $type, int $id, string $ref ): ?Message {
		$order = 'order' === $type ? wc_get_order( $id ) : null;
		if ( ! $order instanceof WC_Order || 'order:' . $id !== $ref ) {
			return null;
		}
		$status = (string) $order->get_meta( OrderMeta::STATUS );
		$wanted = self::ORDER_READY === $event ? FulfilmentStatus::READY : ( self::OUT_FOR_DELIVERY === $event ? FulfilmentStatus::OUT : null );
		if ( null === $wanted || $status !== $wanted || '' === $order->get_billing_email() ) {
			return null;
		}
		$user      = $order->get_customer_id();
		$recipient = new Recipient( $ref, Recipient::CLIENT, $order->get_billing_first_name(), $order->get_billing_email(), $order->get_billing_phone(), '', $user > 0 ? $user : null );
		$first     = strtok( trim( $order->get_billing_first_name() ), ' ' );
		$context   = array(
			'customer_name'       => false === $first ? __( 'there', 'logicweft-dispatch' ) : $first,
			'order_number'        => (string) $order->get_order_number(),
			'slot'                => (string) $order->get_meta( OrderMeta::SLOT_LABEL ),
			'store_name'          => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'store_address'       => Methods::store_address(),
			'pickup_instructions' => trim( (string) Settings::get( Settings::PICKUP_INSTRUCTIONS ) ),
		);
		// The status time is in the key: Ready again after "not collected" is a new message.
		$key = 'order:' . $id . ':' . $event . ':' . (int) strtotime( (string) $order->get_meta( OrderMeta::STATUS_AT ) . ' UTC' );
		return new Message( $event, $recipient, 'order', $id, $key, $context );
	}

	/**
	 * The core's definition.
	 */
	private static function definition(): MessagingDefinition {
		global $wpdb;
		$tables = MessagingSchema::names( Schema::prefix( $wpdb->prefix ) );
		$events = self::events();
		return new MessagingDefinition(
			self::PREFIX,
			$events,
			static fn(): MessageSettings => self::settings(),
			static function ( MergeFields $fields ): void {
				self::fields( $fields );
			},
			static function ( ChannelRegistry $channels ) use ( $events ): void {
				$channels->register( new EmailChannel( self::PREFIX, $events, self::messenger()->fields(), 'logicweft-dispatch/', dirname( __DIR__, 2 ) . '/templates/' ) );
			},
			static fn(): array => self::templates(),
			static fn( string $event, string $type, int $id, string $ref ): ?Message => self::resolve( $event, $type, $id, $ref ),
			new WpdbSendLog( $wpdb, $tables['log'] ),
			new NoOptOuts(),
			wp_salt( 'auth' )
		);
	}

	/**
	 * Messaging settings: quiet hours in the store's time zone (an empty start or end means none).
	 */
	public static function settings(): MessageSettings {
		$start = (string) Settings::get( Settings::QUIET_HOURS_START );
		$end   = (string) Settings::get( Settings::QUIET_HOURS_END );
		if ( '' === $start || '' === $end ) {
			$start = '00:00';
			$end   = '00:00';
		}
		return new MessageSettings( array(), $start, $end, wp_timezone(), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	}
}
