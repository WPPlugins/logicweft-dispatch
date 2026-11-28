<?php
/**
 * Suggested privacy policy text.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Privacy;

/**
 * The text shown under Settings → Privacy → Policy guide, for the owner to adapt: what is kept with a delivery or
 * pickup order, the pickup code, "Use my location", the two customer emails, staff and drivers, and export and
 * erasure.
 */
final class PolicyText {

	/**
	 * `admin_init`: registers the text.
	 */
	public static function add(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'LogicWeft Dispatch', 'logicweft-dispatch' ), wp_kses_post( self::content() ) );
		}
	}

	/**
	 * The suggested text (HTML).
	 */
	public static function content(): string {
		$p = static fn( string $text ): string => '<p>' . esc_html( $text ) . '</p>';
		return '<h2>' . esc_html__( 'Delivery and pickup', 'logicweft-dispatch' ) . '</h2>'
			. '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Change it to match how your store delivers and hands over orders.', 'logicweft-dispatch' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'logicweft-dispatch' ) . '</strong></p>'
			. $p( __( 'When you choose delivery or pickup, we keep the slot you chose with your order, together with how far the order has got (packed, ready, out for delivery, delivered or collected), when that changed, which member of staff handed it over and, for cash on delivery, the cash collected. We use this to pack and deliver your order on time and to balance the day\'s takings.', 'logicweft-dispatch' ) )
			. $p( __( 'For pickup orders we give you a QR code and a 4-digit code. We store them only as fingerprints that cannot be read back, and they stop working once you have collected your order.', 'logicweft-dispatch' ) )
			. $p( __( 'If you use "Use my location" at checkout, your browser shares your location with this site to check that we deliver to you. It is kept only for your checkout session and is not saved with your order. No map or location service is contacted.', 'logicweft-dispatch' ) )
			. $p( __( 'We email you when your order is ready for pickup or out for delivery. We keep a short record of these emails (which email, when, and a shortened form of your address) to avoid sending them twice; it is deleted automatically after a while.', 'logicweft-dispatch' ) )
			. $p( __( 'Our drivers see your name, phone number, address and order notes for the day of delivery so they can reach you. If a driver taps "Open in maps", your address is opened in the maps app on their own device.', 'logicweft-dispatch' ) )
			. $p( __( 'You can ask for a copy of the data we hold about you, or ask us to erase it. When we erase it, your pickup codes and the record of emails we sent you are removed. The slot and status of past orders stay, without your details, so our records of how many orders each slot took stay correct. Orders and invoices are kept as the law requires.', 'logicweft-dispatch' ) );
	}
}
