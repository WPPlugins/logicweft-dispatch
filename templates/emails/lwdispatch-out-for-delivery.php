<?php
/**
 * "Your order is on its way" (HTML). Override in the theme as
 * `logicweft-dispatch/emails/lwdispatch-out-for-delivery.php`.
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

/**
 * WooCommerce's email header (documented in WooCommerce's email templates).
 *
 * @since 0.1.0
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.

echo wp_kses_post( wpautop( wptexturize( esc_html( $body ) ) ) );

if ( $order instanceof WC_Order ) {
	/**
	 * WooCommerce's order details in emails (documented in WooCommerce's email templates).
	 *
	 * @since 0.1.0
	 */
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
}

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/**
 * WooCommerce's email footer (documented in WooCommerce's email templates).
 *
 * @since 0.1.0
 */
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
