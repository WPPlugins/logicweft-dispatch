<?php
/**
 * The Dispatch panel on the admin order screen.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Capacity\AuditLog;
use LogicWeft\Dispatch\Checkout\Availability;
use LogicWeft\Dispatch\Domain\FulfilmentStatus;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\OrderMeta;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Install\Roles;
use WC_Order;
use WP_Error;
use WP_Post;

/**
 * A side panel on the order screen (HPOS and the posts storage) with the method, slot, fulfilment status, a slot
 * conflict warning, "Move to slot" (through the capacity guard, with "Add even though the slot is full"), and the
 * order's Dispatch history. The move runs when staff save the order, with its own nonce and the
 * `lwdispatch_move_orders` capability.
 */
final class AdminOrderPanel {

	public const NONCE  = 'lwdispatch_order_panel_nonce';
	public const ACTION = 'lwdispatch_order_panel';
	public const FIELD  = 'lwdispatch_move_to';
	public const FORCE  = 'lwdispatch_move_force';

	/**
	 * Notice of the last move, per user.
	 */
	private const NOTICE = 'lwdispatch_move_notice';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 60, 1 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Adds the panel on both order screens.
	 */
	public static function add(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'lwdispatch-order-panel', __( 'Delivery or pickup', 'logicweft-dispatch' ), array( self::class, 'render' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * Prints the panel.
	 *
	 * @param WC_Order|WP_Post|mixed $item Order (HPOS) or post.
	 */
	public static function render( $item ): void {
		$order = $item instanceof WC_Order ? $item : ( $item instanceof WP_Post ? wc_get_order( $item->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$method = OrderSlots::method( $order );
		$line   = OrderDisplay::line( $order );
		echo '<div class="lwdispatch-order-panel">';
		if ( null === $method ) {
			echo '<p>' . esc_html__( 'This order has no delivery or pickup slot.', 'logicweft-dispatch' ) . '</p>';
		} else {
			$labels = Method::labels();
			$status = (string) $order->get_meta( OrderMeta::STATUS );
			echo '<p><strong>' . esc_html( $labels[ $method->value ] ?? $method->value ) . '</strong><br />' . esc_html( null === $line ? '' : $line['value'] ) . '</p>';
			if ( '' !== $status ) {
				/* translators: %s: fulfilment status, e.g. "Packing" */
				echo '<p>' . esc_html( sprintf( __( 'Status: %s', 'logicweft-dispatch' ), FulfilmentStatus::labels()[ $status ] ?? $status ) ) . '</p>';
			}
			if ( 'yes' === $order->get_meta( OrderMeta::SLOT_CONFLICT ) ) {
				echo '<p class="lwdispatch-order-panel__conflict" style="color:#b42318;"><strong>' . esc_html__( 'Slot conflict: the payment arrived after the slot filled up. Move this order to another slot.', 'logicweft-dispatch' ) . '</strong></p>';
			} elseif ( ! OrderSlots::is_booked( $order ) && in_array( $order->get_status(), OrderSlots::booked_statuses(), true ) ) {
				echo '<p>' . esc_html__( 'The slot is not booked yet.', 'logicweft-dispatch' ) . '</p>';
			}
		}
		if ( current_user_can( Roles::CAP_MOVE_ORDERS ) ) {
			self::move_form( $order, $method );
		}
		$history = AuditLog::for_entity( 'order', (int) $order->get_id(), 10 );
		if ( array() !== $history ) {
			echo '<details><summary>' . esc_html__( 'History', 'logicweft-dispatch' ) . '</summary><ul>';
			foreach ( $history as $row ) {
				$user = $row['user'] > 0 ? get_userdata( $row['user'] ) : false;
				$who  = false === $user ? __( 'System', 'logicweft-dispatch' ) : $user->display_name;
				$when = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['at'] . ' UTC' ) );
				echo '<li>' . esc_html( $when . ' · ' . self::history_text( $row ) . ' · ' . $who ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</div>';
	}

	/**
	 * Saves a move when staff saved the order.
	 *
	 * @param int $order_id Order.
	 */
	public static function save( $order_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( '' === $nonce || false === wp_verify_nonce( $nonce, self::ACTION ) || ! current_user_can( Roles::CAP_MOVE_ORDERS ) ) {
			return;
		}
		$ref   = isset( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';
		$force = ! empty( $_POST[ self::FORCE ] );
		$to    = SlotRef::try_parse( $ref );
		$order = wc_get_order( (int) $order_id );
		if ( null === $to || ! $order instanceof WC_Order ) {
			return;
		}
		$current = OrderSlots::ref( $order );
		if ( null !== $current && $current->equals( $to ) && 'yes' !== $order->get_meta( OrderMeta::SLOT_CONFLICT ) ) {
			return;
		}
		$result = ( new OrderSlots() )->move( $order, $to, $force );
		set_transient( self::NOTICE . '_' . get_current_user_id(), $result instanceof WP_Error ? array( 'error', $result->get_error_message() ) : array( 'success', __( 'The order moved to the new slot.', 'logicweft-dispatch' ) ), 60 );
	}

	/**
	 * Shows the result of the last move once.
	 */
	public static function notice(): void {
		$key    = self::NOTICE . '_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || 2 !== count( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'error' === $notice[0] ? 'error' : 'success', esc_html( (string) $notice[1] ) );
	}

	/**
	 * Prints "Move to slot".
	 *
	 * @param WC_Order    $order  Order.
	 * @param Method|null $method Its method.
	 */
	private static function move_form( WC_Order $order, ?Method $method ): void {
		$current = OrderSlots::ref( $order );
		$methods = null === $method ? Method::cases() : array( $method );
		echo '<p><label for="lwdispatch-move-to"><strong>' . esc_html( null === $method ? __( 'Add a slot', 'logicweft-dispatch' ) : __( 'Move to slot', 'logicweft-dispatch' ) ) . '</strong></label><br />';
		echo '<select id="lwdispatch-move-to" name="' . esc_attr( self::FIELD ) . '" style="width:100%;">';
		echo '<option value="">' . esc_html__( 'Keep the current slot', 'logicweft-dispatch' ) . '</option>';
		$availability = new Availability();
		$labels       = Method::labels();
		foreach ( $methods as $m ) {
			echo '<optgroup label="' . esc_attr( $labels[ $m->value ] ?? $m->value ) . '">';
			foreach ( $availability->days( $m, 14 ) as $day ) {
				foreach ( $day['slots'] as $card ) {
					$text = wp_date( (string) get_option( 'date_format' ), (int) strtotime( $card['starts_at'] ) ) . ' ' . $card['label'];
					if ( 'full' === $card['availability'] ) {
						$text .= ' — ' . __( 'full', 'logicweft-dispatch' );
					} elseif ( in_array( $card['availability'], array( 'paused', 'closed' ), true ) ) {
						$text .= ' — ' . __( 'unavailable', 'logicweft-dispatch' );
					} else {
						/* translators: %d: places left */
						$text .= ' — ' . sprintf( _n( '%d place left', '%d places left', (int) $card['left'], 'logicweft-dispatch' ), (int) $card['left'] );
					}
					printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $card['ref'] ), null !== $current && $current->to_string() === $card['ref'] ? ' disabled' : '', esc_html( $text ) );
				}
			}
			echo '</optgroup>';
		}
		echo '</select></p>';
		echo '<p><label><input type="checkbox" name="' . esc_attr( self::FORCE ) . '" value="1" /> ' . esc_html__( 'Add even though the slot is full', 'logicweft-dispatch' ) . '</label></p>';
		wp_nonce_field( self::ACTION, self::NONCE, false );
		echo '<p class="description">' . esc_html__( 'The move happens when you update the order.', 'logicweft-dispatch' ) . '</p>';
	}

	/**
	 * A history row in words.
	 *
	 * @param array{action: string, before: string, after: string, reason: string, user: int, at: string} $row Row.
	 */
	private static function history_text( array $row ): string {
		$after = trim( $row['after'], '"' );
		return match ( $row['action'] ) {
			/* translators: %s: slot reference */
			'order.moved'      => sprintf( __( 'Moved to %s', 'logicweft-dispatch' ), self::ref_text( $after ) ),
			/* translators: %s: slot reference */
			'order.overbooked' => sprintf( __( 'Added to the full slot %s', 'logicweft-dispatch' ), self::ref_text( $after ) ),
			/* translators: %s: fulfilment status, e.g. "Packing" */
			'order.status'     => sprintf( __( 'Status: %s', 'logicweft-dispatch' ), FulfilmentStatus::labels()[ $after ] ?? $after ),
			default            => $row['action'],
		};
	}

	/**
	 * A slot reference as a local date and time.
	 *
	 * @param string $ref Reference.
	 */
	private static function ref_text( string $ref ): string {
		$parsed = SlotRef::try_parse( $ref );
		return null === $parsed ? $ref : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $parsed->start->getTimestamp() );
	}
}
