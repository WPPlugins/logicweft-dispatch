<?php
/**
 * Issues, reveals, matches and clears an order's pickup token and code.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

use LogicWeft\Dispatch\Domain\OrderMeta;
use WC_Order;

/**
 * The WordPress side of PickupCode (D-017, D-040). A pickup order gets a new token and a code unique among open
 * Ready orders when it becomes Ready; both are cleared when it is collected, cancelled or put back. The order keeps
 * only hashes; reveal() derives the plain values again with the site secret for the "ready for pickup" email and
 * the customer's order view.
 */
final class PickupCodes {

	/**
	 * The site secret the values are derived from (from wp-config.php, never stored in the database).
	 */
	public static function key(): string {
		return hash_hmac( 'sha256', 'lwdispatch-pickup', wp_salt( 'secure_auth' ) );
	}

	/**
	 * Gives the order a new token and code (meta only; the caller saves the order).
	 *
	 * @param WC_Order $order Order.
	 * @throws FulfilmentError When no unique code is left.
	 */
	public static function issue( WC_Order $order ): void {
		$key   = self::key();
		$nonce = PickupCode::nonce();
		$taken = array();
		foreach ( Orders::open_pickups() as $other ) {
			if ( $other->get_id() === $order->get_id() ) {
				continue;
			}
			$parsed = PickupCode::parse_code( (string) $other->get_meta( OrderMeta::PICKUP_CODE ) );
			if ( null !== $parsed ) {
				$taken[] = $parsed['hash'];
			}
		}
		$code = PickupCode::unique_code( $key, $order->get_id(), $nonce, $taken );
		if ( null === $code ) {
			$error = new FulfilmentError( FulfilmentError::NO_CODE ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$token = PickupCode::token( $key, $order->get_id(), $nonce );
		$order->update_meta_data( OrderMeta::PICKUP_TOKEN, PickupCode::stored_token( $nonce, PickupCode::hash( $key, 'token', $token ) ) );
		$order->update_meta_data( OrderMeta::PICKUP_CODE, PickupCode::stored_code( $code['attempt'], $code['hash'] ) );
	}

	/**
	 * Removes the token and code (meta only; the caller saves the order).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function clear( WC_Order $order ): void {
		$order->delete_meta_data( OrderMeta::PICKUP_TOKEN );
		$order->delete_meta_data( OrderMeta::PICKUP_CODE );
	}

	/**
	 * The plain token, QR text and code of an order that has them, or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array{token: string, qr: string, code: string}|null
	 */
	public static function reveal( WC_Order $order ): ?array {
		$token_meta = PickupCode::parse_token( (string) $order->get_meta( OrderMeta::PICKUP_TOKEN ) );
		$code_meta  = PickupCode::parse_code( (string) $order->get_meta( OrderMeta::PICKUP_CODE ) );
		if ( null === $token_meta || null === $code_meta ) {
			return null;
		}
		$key   = self::key();
		$token = PickupCode::token( $key, $order->get_id(), $token_meta['nonce'] );
		$code  = PickupCode::code( $key, $order->get_id(), $token_meta['nonce'], $code_meta['attempt'] );
		if ( ! hash_equals( $token_meta['hash'], PickupCode::hash( $key, 'token', $token ) ) || ! hash_equals( $code_meta['hash'], PickupCode::hash( $key, 'code', $code ) ) ) {
			return null; // The site's salts changed since the code was issued.
		}
		return array(
			'token' => $token,
			'qr'    => PickupCode::qr_payload( $token ),
			'code'  => $code,
		);
	}

	/**
	 * The open pickup order a scanned QR belongs to, or null.
	 *
	 * @param string $scanned Scanned text.
	 */
	public static function find_by_token( string $scanned ): ?WC_Order {
		$token = PickupCode::token_from_scan( $scanned );
		if ( null === $token ) {
			return null;
		}
		$hash = PickupCode::hash( self::key(), 'token', $token );
		foreach ( Orders::open_pickups() as $order ) {
			$stored = PickupCode::parse_token( (string) $order->get_meta( OrderMeta::PICKUP_TOKEN ) );
			if ( null !== $stored && hash_equals( $stored['hash'], $hash ) ) {
				return $order;
			}
		}
		return null;
	}

	/**
	 * The open pickup order a typed code belongs to, or null (codes are unique among open orders).
	 *
	 * @param string $typed Typed code.
	 */
	public static function find_by_code( string $typed ): ?WC_Order {
		$code = PickupCode::normalise_code( $typed );
		if ( null === $code ) {
			return null;
		}
		$hash = PickupCode::hash( self::key(), 'code', $code );
		foreach ( Orders::open_pickups() as $order ) {
			$stored = PickupCode::parse_code( (string) $order->get_meta( OrderMeta::PICKUP_CODE ) );
			if ( null !== $stored && hash_equals( $stored['hash'], $hash ) ) {
				return $order;
			}
		}
		return null;
	}
}
