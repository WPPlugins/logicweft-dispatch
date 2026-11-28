<?php
/**
 * Rate limit for wrong handover codes.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Fulfilment;

/**
 * Wrong codes and tokens are limited per device (D-017): ATTEMPTS misses in WINDOW seconds, then the device waits
 * out the window. A device is the signed-in user plus the app's install id (header `X-Lwdispatch-Device`), so a
 * shared tablet and a phone are counted apart. 10 tries in 10 minutes make guessing a 4-digit code hopeless.
 */
final class HandoverLimit {

	public const ATTEMPTS = 10;

	public const WINDOW = 600;

	/**
	 * The transient key for a device.
	 *
	 * @param int    $user_id User.
	 * @param string $device  Device id from the app ("" when none).
	 */
	public static function key( int $user_id, string $device ): string {
		return 'lwdispatch_handover_' . substr( hash( 'sha256', $user_id . '|' . $device ), 0, 32 );
	}

	/**
	 * Whether the device has used up its tries.
	 *
	 * @param int    $user_id User.
	 * @param string $device  Device.
	 */
	public static function blocked( int $user_id, string $device ): bool {
		return (int) get_transient( self::key( $user_id, $device ) ) >= self::ATTEMPTS;
	}

	/**
	 * Counts a miss.
	 *
	 * @param int    $user_id User.
	 * @param string $device  Device.
	 */
	public static function miss( int $user_id, string $device ): void {
		$key = self::key( $user_id, $device );
		set_transient( $key, (int) get_transient( $key ) + 1, self::WINDOW );
	}

	/**
	 * Forgets the misses after a match.
	 *
	 * @param int    $user_id User.
	 * @param string $device  Device.
	 */
	public static function reset( int $user_id, string $device ): void {
		delete_transient( self::key( $user_id, $device ) );
	}
}
