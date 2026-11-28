<?php
/**
 * "Your order is ready for pickup" (plain text).
 *
 * @package LogicWeft\Dispatch
 *
 * @var \WC_Order|null $order              Order.
 * @var string         $email_heading      Heading.
 * @var string         $body               Message text (placeholders filled).
 * @var string         $additional_content Additional content.
 * @var bool           $sent_to_admin      Whether it goes to staff.
 * @var bool           $plain_text         Plain text.
 * @var \WC_Email      $email              The email.
 */

defined( 'ABSPATH' ) || exit;

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
echo esc_html( wp_strip_all_tags( $body ) ) . "\n\n";

$lwdispatch_pass = $order instanceof WC_Order ? \LogicWeft\Dispatch\Woo\PickupPasses::current() : null;
$lwdispatch_code = null !== $lwdispatch_pass && $order instanceof WC_Order ? $lwdispatch_pass->code( $order ) : null;
if ( null !== $lwdispatch_code ) {
	echo esc_html__( 'Show this code when you collect:', 'logicweft-dispatch' ) . ' ' . esc_html( $lwdispatch_code ) . "\n\n";
}

if ( $order instanceof WC_Order ) {
	/**
	 * WooCommerce's order details in emails (documented in WooCommerce's email templates).
	 *
	 * @since 0.1.0
	 */
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
}

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

/**
 * WooCommerce's email footer text (documented in WooCommerce's email templates).
 *
 * @since 0.1.0
 */
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
