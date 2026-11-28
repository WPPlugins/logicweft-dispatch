<?php
/**
 * Print views: pick lists and packing slips.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Printing;

use LogicWeft\Dispatch\DayClose\Days;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Operator\NoCache;
use LogicWeft\Dispatch\Operator\OrderCards;
use WC_Order;
use WC_Order_Item_Product;

/**
 * `admin-post.php?action=lwdispatch_print` (WooCommerce lets every signed-in role reach admin-post.php): a plain,
 * printable page opened from the Operator App in a new tab, with a nonce and the packing capability. It prints itself
 * on load; the app then asks whether it printed and marks it (D-012). Styles and the print script are registered
 * handles printed by WordPress; everything else is escaped in templates/print/.
 */
final class PrintPage {

	public const ACTION = 'lwdispatch_print';

	public const HANDLE = 'lwdispatch-print';

	/**
	 * Hooks the action.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'serve' ) );
	}

	/**
	 * Orders of a date, or of one slot of it.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot Slot reference or "".
	 * @return WC_Order[]
	 */
	public static function slot_orders( string $date, string $slot ): array {
		$ref    = '' === $slot ? null : SlotRef::try_parse( $slot );
		$orders = Orders::for_date( $date, null === $ref ? null : $ref->method );
		if ( null === $ref ) {
			return $orders;
		}
		return array_values(
			array_filter(
				$orders,
				static function ( WC_Order $order ) use ( $ref ): bool {
					$own = OrderCards::order_slot( $order );
					return null !== $own && $own->ref->equals( $ref );
				}
			)
		);
	}

	/**
	 * Prints the page and stops.
	 */
	public static function serve(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Roles::CAP_PACK ) ) {
			wp_die( esc_html__( 'You do not have permission to print this.', 'logicweft-dispatch' ), '', array( 'response' => 403 ) );
		}
		$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$date = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$slot = isset( $_GET['slot'] ) ? sanitize_text_field( wp_unslash( $_GET['slot'] ) ) : '';
		$ids  = isset( $_GET['ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) ) : array();
		$date = Days::is_date( $date ) ? $date : Days::today();
		$slot = null === SlotRef::try_parse( $slot ) ? '' : $slot;

		NoCache::send();
		self::assets();
		$page = 'picklist' === $kind ? self::picklist( $date, $slot ) : self::slips( $date, $slot, $ids );
		load_template( dirname( __DIR__, 2 ) . '/templates/print/document.php', false, $page );
		exit;
	}

	/**
	 * Registers the print stylesheet and the print-on-load script.
	 */
	private static function assets(): void {
		wp_register_style( self::HANDLE, false, array(), LWDISPATCH_VERSION );
		wp_add_inline_style( self::HANDLE, self::css() );
		wp_register_script( self::HANDLE, false, array(), LWDISPATCH_VERSION, true );
		wp_add_inline_script( self::HANDLE, 'document.querySelectorAll("[data-lwdispatch-print]").forEach(function(b){b.addEventListener("click",function(){window.print();});});window.addEventListener("load",function(){setTimeout(function(){window.print();},150);});' );
	}

	/**
	 * Print CSS.
	 */
	private static function css(): string {
		return 'body{font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111;margin:24px}'
			. 'h1{font-size:20px;margin:0 0 4px}h2{font-size:16px;margin:16px 0 4px}.lwdispatch-print-muted{color:#555}'
			. 'table{border-collapse:collapse;width:100%;margin-top:8px}th,td{text-align:start;padding:6px 8px;border-bottom:1px solid #ccc;vertical-align:top}'
			. 'td.lwdispatch-print-num,th.lwdispatch-print-num{text-align:end;font-variant-numeric:tabular-nums}.lwdispatch-print-box{width:18px}'
			. '.lwdispatch-print-slip{page-break-after:always;break-after:page;margin-bottom:32px}.lwdispatch-print-slip:last-child{page-break-after:auto;break-after:auto}'
			. '.lwdispatch-print-bar{margin-bottom:16px}.lwdispatch-print-bar button{font:inherit;padding:10px 16px;min-height:44px}'
			. '@media print{.lwdispatch-print-bar{display:none}body{margin:0}}';
	}

	/**
	 * The pick list page.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot Slot reference or "".
	 * @return array<string, mixed>
	 */
	public static function picklist( string $date, string $slot ): array {
		$orders = self::slot_orders( $date, $slot );
		$first  = array() === $orders ? null : OrderCards::order_slot( $orders[0] );
		return array(
			'template' => 'picklist.php',
			'title'    => __( 'Pick list', 'logicweft-dispatch' ),
			'date'     => self::date_text( $date ),
			'slot'     => '' === $slot || null === $first ? __( 'Whole day', 'logicweft-dispatch' ) : ( Method::labels()[ $first->ref->method->value ] . ' · ' . $first->label ),
			'lines'    => PickList::totals( PickList::rows( $orders ) ),
			'orders'   => array_map(
				static fn( WC_Order $o ): array => array(
					'number' => (string) $o->get_order_number(),
					'name'   => trim( $o->get_formatted_billing_full_name() ),
				),
				$orders
			),
		);
	}

	/**
	 * The packing slips page: the orders asked for, else the slot's or day's.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot Slot reference or "".
	 * @param int[]  $ids  Order ids.
	 * @return array<string, mixed>
	 */
	public static function slips( string $date, string $slot, array $ids ): array {
		$orders = array() === $ids ? self::slot_orders( $date, $slot ) : array_values( array_filter( array_map( array( Orders::class, 'get' ), $ids ), static fn( ?WC_Order $o ): bool => null !== $o && null !== Orders::method( $o ) ) );
		$slips  = array();
		foreach ( $orders as $order ) {
			$card  = OrderCards::card( $order );
			$lines = array();
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof WC_Order_Item_Product ) {
					$product = $item->get_product();
					$lines[] = array(
						'name' => $item->get_name(),
						'sku'  => $product ? (string) $product->get_sku() : '',
						'qty'  => (int) $item->get_quantity(),
					);
				}
			}
			$slips[] = array(
				'number'  => $card['number'],
				'name'    => $card['customer']['name'],
				'phone'   => $card['customer']['phone'],
				'method'  => Method::labels()[ $card['method'] ] ?? $card['method'],
				'slot'    => null === $card['slot'] ? '' : self::date_text( (string) $card['slot']['date'] ) . ' · ' . $card['slot']['label'],
				'address' => is_array( $card['address'] ) ? $card['address']['lines'] : array(),
				'note'    => (string) $order->get_customer_note(),
				'lines'   => $lines,
				'due'     => $card['payment']['cod'] && ! $card['payment']['paid'] ? $card['payment']['due']['formatted'] : '',
			);
		}
		return array(
			'template' => 'slips.php',
			'title'    => __( 'Packing slips', 'logicweft-dispatch' ),
			'date'     => self::date_text( $date ),
			'slips'    => $slips,
			'store'    => get_bloginfo( 'name' ),
		);
	}

	/**
	 * A date in the site's date format.
	 *
	 * @param string $date Y-m-d.
	 */
	public static function date_text( string $date ): string {
		$at = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, Days::timezone() );
		return false === $at ? $date : wp_date( (string) get_option( 'date_format' ), $at->getTimestamp(), Days::timezone() );
	}
}
