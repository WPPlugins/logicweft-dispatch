<?php
/**
 * The pickup QR code of an order.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Qr;

use LogicWeft\Dispatch\Fulfilment\PickupCodes;
use WC_Order;

/**
 * Draws a Ready order's pickup QR code (the token only, D-017) as SVG for screens and as a table for emails (mail
 * clients drop SVG; Studio's rule). The "ready for pickup" email and the customer's order view call these.
 */
final class PickupQr {

	/**
	 * The QR code as SVG, or "" when the order has no pickup code.
	 *
	 * @param WC_Order $order Order.
	 * @param int      $scale Pixels per module.
	 */
	public static function svg( WC_Order $order, int $scale = 6 ): string {
		$codes = PickupCodes::reveal( $order );
		return null === $codes ? '' : ( new QrCode( $codes['qr'] ) )->svg( $scale );
	}

	/**
	 * The QR code as an HTML table of cells for emails, or "" when the order has no pickup code.
	 *
	 * @param WC_Order $order Order.
	 * @param int      $cell  Cell size in pixels.
	 */
	public static function email_table( WC_Order $order, int $cell = 4 ): string {
		$codes = PickupCodes::reveal( $order );
		if ( null === $codes ) {
			return '';
		}
		$qr   = new QrCode( $codes['qr'] );
		$size = $qr->size + 8;
		$rows = '';
		for ( $y = -4; $y < $qr->size + 4; $y++ ) {
			$rows .= '<tr>';
			for ( $x = -4; $x < $qr->size + 4; $x++ ) {
				$dark  = $x >= 0 && $y >= 0 && $x < $qr->size && $y < $qr->size && $qr->dark( $x, $y );
				$rows .= '<td style="width:' . $cell . 'px;height:' . $cell . 'px;padding:0;background-color:' . ( $dark ? '#000000' : '#ffffff' ) . '"></td>';
			}
			$rows .= '</tr>';
		}
		return '<table role="img" aria-label="' . esc_attr__( 'Pickup QR code', 'logicweft-dispatch' ) . '" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:' . ( $size * $cell ) . 'px">' . $rows . '</table>';
	}
}
