<?php
/**
 * The pickup code and QR code shown in the "ready for pickup" email.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use WC_Order;

/**
 * Codes are stored hashed (D-017), so the email asks the handover module for what to show when it is sent. The
 * handover module (src/Fulfilment, src/Qr) provides the implementation and sets it with PickupPasses::use(); without
 * one the email shows no code.
 */
interface PickupPass {

	/**
	 * The 4-digit pickup code for a Ready order, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public function code( WC_Order $order ): ?string;

	/**
	 * The QR code as rows of dark (true) and light (false) modules, drawn as a table in emails, or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array<int, bool>>|null
	 */
	public function qr( WC_Order $order ): ?array;
}
