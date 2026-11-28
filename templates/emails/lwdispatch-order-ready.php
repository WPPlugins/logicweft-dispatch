<?php
/**
 * "Your order is ready for pickup" (HTML). Override in the theme as
 * `logicweft-dispatch/emails/lwdispatch-order-ready.php`.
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

$lwdispatch_pass = $order instanceof WC_Order ? \LogicWeft\Dispatch\Woo\PickupPasses::current() : null;
if ( null !== $lwdispatch_pass && $order instanceof WC_Order ) {
	$lwdispatch_code = $lwdispatch_pass->code( $order );
	$lwdispatch_qr   = $lwdispatch_pass->qr( $order );
	if ( null !== $lwdispatch_code ) {
		echo '<p style="text-align:center;">' . esc_html__( 'Show this code when you collect:', 'logicweft-dispatch' ) . '</p>';
		echo '<p style="text-align:center;font-size:32px;font-weight:bold;letter-spacing:8px;margin:0 0 16px;">' . esc_html( $lwdispatch_code ) . '</p>';
	}
	if ( is_array( $lwdispatch_qr ) && array() !== $lwdispatch_qr ) {
		// Mail clients drop SVG, so the QR code is a table of cells.
		echo '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 16px;border-collapse:collapse;">';
		foreach ( $lwdispatch_qr as $lwdispatch_row ) {
			echo '<tr>';
			foreach ( (array) $lwdispatch_row as $lwdispatch_dark ) {
				echo '<td style="width:4px;height:4px;padding:0;background:' . ( $lwdispatch_dark ? '#000000' : '#ffffff' ) . ';"></td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}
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
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/**
 * WooCommerce's email footer (documented in WooCommerce's email templates).
 *
 * @since 0.1.0
 */
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
