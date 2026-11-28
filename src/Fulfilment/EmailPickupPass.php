<?php
/**
 * The pickup code and QR code for the "ready for pickup" email.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Qr\QrCode;
use LogicWeft\Dispatch\Woo\PickupPass;
use WC_Order;

/**
 * Gives the email the code and QR code that PickupCodes issued when the order became Ready (D-040). Both are
 * re-derived at send time, so nothing readable is stored; once the order is collected, cancelled or back to Packed,
 * there is nothing to show.
 */
final class EmailPickupPass implements PickupPass {

	/**
	 * Light modules around the code, as QR readers expect.
	 */
	private const QUIET_ZONE = 4;

	/**
	 * The 4-digit code, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public function code( WC_Order $order ): ?string {
		$codes = PickupCodes::reveal( $order );
		return null === $codes ? null : $codes['code'];
	}

	/**
	 * The QR code as rows of modules, with its quiet zone, or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array<int, bool>>|null
	 */
	public function qr( WC_Order $order ): ?array {
		$codes = PickupCodes::reveal( $order );
		if ( null === $codes ) {
			return null;
		}
		$qr   = new QrCode( $codes['qr'] );
		$rows = array();
		for ( $y = -self::QUIET_ZONE; $y < $qr->size + self::QUIET_ZONE; $y++ ) {
			$row = array();
			for ( $x = -self::QUIET_ZONE; $x < $qr->size + self::QUIET_ZONE; $x++ ) {
				$row[] = $x >= 0 && $y >= 0 && $x < $qr->size && $y < $qr->size && $qr->dark( $x, $y );
			}
			$rows[] = $row;
		}
		return $rows;
	}
}
