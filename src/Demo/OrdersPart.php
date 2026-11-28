<?php
/**
 * Demo part: orders for today and tomorrow.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Demo;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Capacity\SlotLoad;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Fulfilment\Cash;
use LogicWeft\Dispatch\Fulfilment\StatusChange;
use LogicWeft\Dispatch\Printing\PrintMarks;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Slots\MethodPolicy;
use LogicWeft\Dispatch\Slots\SlotGenerator;
use LogicWeft\Dispatch\Slots\SlotRuleRepository;
use LogicWeft\Dispatch\Woo\Emails;
use LogicWeft\Dispatch\Woo\Methods;
use LogicWeft\Dispatch\Woo\OrderSlots;
use Throwable;
use WC_Order;
use WC_Order_Item_Shipping;
use WC_Product;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Demo\DemoRecorder;

/**
 * About twenty orders (DemoData::plan) in today's and tomorrow's slots, every one through the real services: a
 * WooCommerce order (CRUD, so both order storages), its place taken through the capacity guard
 * (Woo\OrderSlots::assign), then moved along through the fulfilment state machine (StatusChange) to New, Packing,
 * Packed, Ready, Out, Collected or Delivered, with cash recorded on cash-on-delivery deliveries and the packing
 * slip marked printed on every order that got to Packed. Earlier slots of today hold the finished orders, later ones
 * the new orders.
 *
 * Nothing is emailed: WooCommerce's emails and wp_mail() are off, and the "ready" and "out for delivery" messages
 * are not queued while it seeds. Orders get the demo flag and are deleted with the demo, with their log rows; the
 * slot-load rows the demo created go too while nothing real is booked in them.
 */
final class OrdersPart implements DemoPart {

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'orders';
	}

	/**
	 * Manifest kinds.
	 *
	 * @return list<string>
	 */
	public function kinds(): array {
		return array( 'orders', 'slot_load' );
	}

	/**
	 * Seeds the orders.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @throws Throwable What a service threw (the runner undoes the demo).
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		$mute   = static fn(): bool => false;
		$emails = self::woocommerce_emails();
		foreach ( $emails as $id ) {
			add_filter( 'woocommerce_email_enabled_' . $id, $mute, 999 );
		}
		add_filter( 'pre_wp_mail', $mute, 999 );
		remove_action( 'lwdispatch_order_ready', array( Emails::class, 'on_ready' ) ); // Hooks::ORDER_READY.
		remove_action( 'lwdispatch_out_for_delivery', array( Emails::class, 'on_out' ) ); // Hooks::OUT_FOR_DELIVERY.
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		if ( function_exists( 'WC' ) ) {
			WC()->payment_gateways(); // Cash on delivery's payment-complete status (completed) keeps a processing order unpaid.
		}
		try {
			$this->place_all( $context, $recorder );
		} finally {
			remove_filter( 'pre_wp_mail', $mute, 999 );
			foreach ( $emails as $id ) {
				remove_filter( 'woocommerce_email_enabled_' . $id, $mute, 999 );
			}
			add_action( 'lwdispatch_order_ready', array( Emails::class, 'on_ready' ) ); // Hooks::ORDER_READY.
			add_action( 'lwdispatch_out_for_delivery', array( Emails::class, 'on_out' ) ); // Hooks::OUT_FOR_DELIVERY.
		}
	}

	/**
	 * Places every planned order whose method is on and whose day has slots.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 */
	private function place_all( AuditContext $context, DemoRecorder $recorder ): void {
		$products = array();
		foreach ( Setup::demo_ids( 'products' ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product ) {
				$products[] = $product;
			}
		}
		if ( array() === $products ) {
			return;
		}
		$enabled  = array_map( static fn( Method $m ): string => $m->value, Checks::enabled() );
		$today    = new DateTimeImmutable( 'today', wp_timezone() );
		$slots    = array();
		$guard    = new SlotLoad();
		$customer = 0;
		foreach ( DemoData::plan() as $n => $row ) {
			if ( ! in_array( $row['method'], $enabled, true ) ) {
				continue;
			}
			$method          = Method::from( $row['method'] );
			$date            = $today->modify( '+' . $row['day'] . ' days' )->format( 'Y-m-d' );
			$key             = $method->value . $date;
			$slots[ $key ] ??= self::slots( $method, $date );
			$index           = DemoData::slot_index( $row['at'], count( $slots[ $key ] ) );
			if ( $index < 0 ) {
				continue;
			}
			$slot = $slots[ $key ][ $index ];
			if ( null === $guard->find( $slot->ref ) ) {
				$recorder->record( 'slot_load', $guard->ensure( $slot )->id );
			}
			$order = $this->order( $recorder, $method, $products, $customer, $n, $row['cod'] );
			++$customer;
			if ( true !== ( new OrderSlots( $guard ) )->assign( $order, $slot->ref ) ) {
				$order->delete( true ); // The slot is full of the store's own orders: leave this one out.
				continue;
			}
			if ( in_array( FulfilmentStatus::PACKED, DemoData::path( $method->value, $row['status'] ), true ) ) {
				PrintMarks::slips( array( (int) $order->get_id() ) ); // Packed orders had their slip printed, as staff do.
			}
			foreach ( DemoData::path( $method->value, $row['status'] ) as $to ) {
				StatusChange::apply(
					(int) $order->get_id(),
					$to,
					null,
					array(
						'caps'    => null,
						'user_id' => $context->user_id,
						'via'     => FulfilmentStatus::COLLECTED === $to ? 'code' : null,
						'cash'    => FulfilmentStatus::DELIVERED === $to && $row['cod'] ? Cash::due( $order ) : null,
					)
				);
			}
		}
	}

	/**
	 * Creates one paid (or cash-on-delivery) processing order and flags it.
	 *
	 * @param DemoRecorder $recorder Recorder.
	 * @param Method       $method   Method.
	 * @param WC_Product[] $products Demo products.
	 * @param int          $customer Customer index.
	 * @param int          $n        Plan row.
	 * @param bool         $cod      Cash on delivery.
	 */
	private function order( DemoRecorder $recorder, Method $method, array $products, int $customer, int $n, bool $cod ): WC_Order {
		$people  = DemoData::customers();
		$person  = $people[ $customer % count( $people ) ];
		$streets = DemoData::streets();
		$order   = new WC_Order();
		$order->set_created_via( 'lwdispatch-demo' );
		$order->set_currency( get_woocommerce_currency() );
		$address = array(
			'first_name' => $person[0],
			'last_name'  => $person[1],
			'address_1'  => ( 3 + 7 * $customer ) . ' ' . $streets[ $customer % count( $streets ) ],
			'city'       => WC()->countries->get_base_city(),
			'postcode'   => WC()->countries->get_base_postcode(),
			'country'    => WC()->countries->get_base_country(),
			'state'      => WC()->countries->get_base_state(),
		);
		$order->set_address(
			$address + array(
				'email' => DemoData::email( $customer ),
				'phone' => DemoData::phone( $customer ),
			),
			'billing'
		);
		if ( Method::DELIVERY === $method ) {
			$order->set_address( $address, 'shipping' );
		}
		for ( $i = 0; $i < 1 + $n % 3; $i++ ) {
			$order->add_product( $products[ ( $n + $i * 2 ) % count( $products ) ], 1 + ( $n + $i ) % 2 );
		}
		$names    = Method::labels();
		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_method_title( $names[ $method->value ] );
		$shipping->set_method_id( Method::DELIVERY === $method ? Methods::DELIVERY : Methods::PICKUP );
		$shipping->set_total( Method::DELIVERY === $method ? (string) Settings::get( Settings::DELIVERY_FEE ) : '0' );
		$order->add_item( $shipping );
		$order->set_payment_method( $cod ? Cash::GATEWAY : '' );
		$order->set_payment_method_title( $cod ? __( 'Cash on delivery', 'logicweft-dispatch' ) : __( 'Paid online (demo)', 'logicweft-dispatch' ) );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$recorder->flag_object( 'orders', $order );
		if ( $cod && null !== $order->get_date_paid() ) {
			$order->set_date_paid( null );
			$order->save();
		}
		return $order;
	}

	/**
	 * A day's slots of a method from the store's hours, whatever the time now (today's earlier slots included).
	 *
	 * @param Method $method Method.
	 * @param string $date   Store-local date.
	 * @return Slot[]
	 */
	private static function slots( Method $method, string $date ): array {
		$zone      = wp_timezone();
		$midnight  = ( new DateTimeImmutable( $date . ' 00:00:00', $zone ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		$generated = ( new SlotGenerator( $zone ) )->generate( $method, ( new SlotRuleRepository() )->active( $method ), array(), new MethodPolicy( 0, '', 1 ), $midnight, $date, 1 );
		return array_values( $generated[ $date ] ?? array() );
	}

	/**
	 * WooCommerce's email ids, switched off while seeding.
	 *
	 * @return string[]
	 */
	private static function woocommerce_emails(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		$ids = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof \WC_Email ) {
				$ids[] = (string) $email->id;
			}
		}
		return $ids;
	}

	/**
	 * Removes the orders still flagged, their log rows, and the demo's empty slot-load rows.
	 *
	 * @param AuditContext             $context Context.
	 * @param array<string, list<int>> $ids     Ids by kind.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		$orders = $ids['orders'] ?? array();
		foreach ( $this->flagged( $orders ) as $order ) {
			$order->delete( true ); // Gives its place back (Woo\OrderStatusSync on woocommerce_before_delete_order).
		}
		DemoRows::forget_orders( $orders );
		DemoRows::delete_empty_loads( $ids['slot_load'] ?? array() );
	}

	/**
	 * How many flagged orders and empty demo slot-load rows are left.
	 *
	 * @param array<string, list<int>> $ids Ids by kind.
	 */
	public function remaining( array $ids ): int {
		return count( $this->flagged( $ids['orders'] ?? array() ) ) + DemoRows::count_empty_loads( $ids['slot_load'] ?? array() );
	}

	/**
	 * The orders among ids that still carry the demo flag.
	 *
	 * @param int[] $ids Order ids.
	 * @return WC_Order[]
	 */
	private function flagged( array $ids ): array {
		$flag = Setup::demo()->flag();
		$out  = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( (int) $id );
			if ( $order instanceof WC_Order && $flag->is_object( $order ) ) {
				$out[] = $order;
			}
		}
		return $out;
	}
}
