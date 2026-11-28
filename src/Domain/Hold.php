<?php
/**
 * A checkout hold on a slot.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

use DateTimeImmutable;

/**
 * A row of `wp_lwdispatch_holds`: one cart keeps one place in one slot (`load_id`) until `expires_at` (UTC). When
 * checkout creates the order the hold gets its `order_id`; when the order reaches a booked status the place becomes
 * a booking and the hold row goes.
 */
final class Hold {

	/**
	 * Creates the hold.
	 *
	 * @param int               $id         Row id.
	 * @param int               $load_id    Slot-load row.
	 * @param string            $cart_key   Hash of the cart's session id (64 hex characters).
	 * @param int|null          $order_id   Order, once checkout created it.
	 * @param DateTimeImmutable $expires_at UTC expiry.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $load_id,
		public readonly string $cart_key,
		public readonly ?int $order_id,
		public readonly DateTimeImmutable $expires_at,
	) {
	}

	/**
	 * Whether it has run out at $now.
	 *
	 * @param DateTimeImmutable $now Now.
	 */
	public function expired( DateTimeImmutable $now ): bool {
		return $now >= $this->expires_at;
	}

	/**
	 * The cart key for a WooCommerce session customer id: a keyed hash, so the table never stores the id itself.
	 *
	 * @param string $session_id WooCommerce session customer id.
	 * @param string $salt       Site secret (wp_salt()).
	 */
	public static function cart_key( string $session_id, string $salt ): string {
		return hash_hmac( 'sha256', $session_id, $salt );
	}
}
