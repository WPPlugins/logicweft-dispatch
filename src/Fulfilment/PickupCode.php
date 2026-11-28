<?php
/**
 * Pickup tokens and 4-digit codes.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

/**
 * The customer's proof at pickup (docs/decisions.md D-017, D-040): a QR code that carries a random token, and a
 * 4-digit code. Both are derived from a site secret, a random per-order nonce and, for the code, an attempt number,
 * so the "ready for pickup" email can show them when it is sent (quiet hours may delay it) while the order keeps only
 * their keyed hashes: a copy of the database alone reveals neither. The token never contains the order id or an
 * email. Pure, so it is unit tested without WordPress.
 */
final class PickupCode {

	/**
	 * What the QR code holds before the token.
	 */
	public const QR_PREFIX = 'lwdispatch:';

	/**
	 * Version of the stored format.
	 */
	public const FORMAT = 'v1';

	/**
	 * Codes tried before giving up on a unique one (10 000 codes; open Ready orders are far fewer).
	 */
	public const MAX_ATTEMPTS = 50;

	/**
	 * A new random nonce (hex).
	 */
	public static function nonce(): string {
		return bin2hex( random_bytes( 12 ) );
	}

	/**
	 * The QR token: 40 hex characters (160 bits of a keyed hash).
	 *
	 * @param string $key      Site secret.
	 * @param int    $order_id Order id (only an input of the keyed hash; never readable from the token).
	 * @param string $nonce    The order's nonce.
	 */
	public static function token( string $key, int $order_id, string $nonce ): string {
		return substr( hash_hmac( 'sha256', 'token|' . $order_id . '|' . $nonce, $key ), 0, 40 );
	}

	/**
	 * The 4-digit code for an attempt, leading zeros kept ("0042").
	 *
	 * @param string $key      Site secret.
	 * @param int    $order_id Order id.
	 * @param string $nonce    The order's nonce.
	 * @param int    $attempt  0 for the first try, then 1, 2… until the code is unique among open orders.
	 */
	public static function code( string $key, int $order_id, string $nonce, int $attempt ): string {
		$raw = hash_hmac( 'sha256', 'code|' . $order_id . '|' . $nonce . '|' . $attempt, $key, true );
		$int = unpack( 'N', substr( $raw, 0, 4 ) );
		return str_pad( (string) ( ( is_array( $int ) ? (int) $int[1] : 0 ) % 10000 ), 4, '0', STR_PAD_LEFT );
	}

	/**
	 * A keyed hash of a token or a code. Codes hash without the order id, so the same code on two orders hashes the
	 * same: that is how uniqueness among open orders is checked and how a typed code is matched.
	 *
	 * @param string $key   Site secret.
	 * @param string $kind  "token" or "code".
	 * @param string $value Plain value.
	 */
	public static function hash( string $key, string $kind, string $value ): string {
		return hash_hmac( 'sha256', 'hash|' . $kind . '|' . $value, $key );
	}

	/**
	 * The token meta value: format, nonce and the token's hash.
	 *
	 * @param string $nonce Nonce.
	 * @param string $hash  Token hash.
	 */
	public static function stored_token( string $nonce, string $hash ): string {
		return self::FORMAT . '.' . $nonce . '.' . $hash;
	}

	/**
	 * The code meta value: format, attempt and the code's hash.
	 *
	 * @param int    $attempt Attempt.
	 * @param string $hash    Code hash.
	 */
	public static function stored_code( int $attempt, string $hash ): string {
		return self::FORMAT . '.' . $attempt . '.' . $hash;
	}

	/**
	 * Reads a stored token value.
	 *
	 * @param string $stored Meta value.
	 * @return array{nonce: string, hash: string}|null
	 */
	public static function parse_token( string $stored ): ?array {
		if ( 1 !== preg_match( '/^v1\.([0-9a-f]{24})\.([0-9a-f]{64})$/', $stored, $m ) ) {
			return null;
		}
		return array(
			'nonce' => $m[1],
			'hash'  => $m[2],
		);
	}

	/**
	 * Reads a stored code value.
	 *
	 * @param string $stored Meta value.
	 * @return array{attempt: int, hash: string}|null
	 */
	public static function parse_code( string $stored ): ?array {
		if ( 1 !== preg_match( '/^v1\.(\d{1,3})\.([0-9a-f]{64})$/', $stored, $m ) ) {
			return null;
		}
		return array(
			'attempt' => (int) $m[1],
			'hash'    => $m[2],
		);
	}

	/**
	 * What the QR code holds.
	 *
	 * @param string $token Token.
	 */
	public static function qr_payload( string $token ): string {
		return self::QR_PREFIX . $token;
	}

	/**
	 * The token in a scanned value (with or without the prefix), or null.
	 *
	 * @param string $raw Scanned text.
	 */
	public static function token_from_scan( string $raw ): ?string {
		$value = trim( $raw );
		if ( str_starts_with( strtolower( $value ), self::QR_PREFIX ) ) {
			$value = substr( $value, strlen( self::QR_PREFIX ) );
		}
		$value = strtolower( $value );
		return 1 === preg_match( '/^[0-9a-f]{40}$/', $value ) ? $value : null;
	}

	/**
	 * A typed code as four digits ("12 34" → "1234"), or null.
	 *
	 * @param string $raw Typed text.
	 */
	public static function normalise_code( string $raw ): ?string {
		$digits = (string) preg_replace( '/\s+/', '', $raw );
		return 1 === preg_match( '/^\d{4}$/', $digits ) ? $digits : null;
	}

	/**
	 * The first attempt whose code is not taken, with the code and its hash; null when every attempt is taken.
	 *
	 * @param string   $key      Site secret.
	 * @param int      $order_id Order id.
	 * @param string   $nonce    Nonce.
	 * @param string[] $taken    Code hashes of other open orders.
	 * @return array{attempt: int, code: string, hash: string}|null
	 */
	public static function unique_code( string $key, int $order_id, string $nonce, array $taken ): ?array {
		$taken = array_flip( $taken );
		for ( $attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++ ) {
			$code = self::code( $key, $order_id, $nonce, $attempt );
			$hash = self::hash( $key, 'code', $code );
			if ( ! isset( $taken[ $hash ] ) ) {
				return array(
					'attempt' => $attempt,
					'code'    => $code,
					'hash'    => $hash,
				);
			}
		}
		return null;
	}
}
