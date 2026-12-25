<?php
/**
 * Simple transient-based rate limiter.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate limiter using WordPress transients.
 */
class Rate_Limiter {

	/**
	 * Check whether a request is within the allowed rate limit.
	 *
	 * @param string $action       Action identifier (e.g. 'rsvp_create').
	 * @param string $identifier   Client identifier (IP address).
	 * @param int    $max_attempts Maximum attempts allowed within the window.
	 * @param int    $window       Window length in seconds.
	 * @return bool True if allowed, false if rate limit exceeded.
	 */
	public static function check( string $action, string $identifier, int $max_attempts, int $window ): bool {
		$key  = self::build_key( $action, $identifier );
		$data = get_transient( $key );
		$now  = time();

		if ( false === $data || ! is_array( $data ) ) {
			set_transient(
				$key,
				array(
					'count'   => 1,
					'expires' => $now + $window,
				),
				$window
			);
			return true;
		}

		$expires = isset( $data['expires'] ) ? (int) $data['expires'] : 0;
		$count   = isset( $data['count'] ) ? (int) $data['count'] : 0;

		// Window has expired; reset.
		if ( $now >= $expires ) {
			set_transient(
				$key,
				array(
					'count'   => 1,
					'expires' => $now + $window,
				),
				$window
			);
			return true;
		}

		// Within window — increment and check.
		++$count;
		$remaining_ttl = $expires - $now;

		set_transient(
			$key,
			array(
				'count'   => $count,
				'expires' => $expires,
			),
			$remaining_ttl
		);

		return $count <= $max_attempts;
	}

	/**
	 * Get the number of seconds remaining in the current rate-limit window.
	 *
	 * @param string $action     Action identifier.
	 * @param string $identifier Client identifier (IP address).
	 * @return int Seconds until the window resets (0 if no active window).
	 */
	public static function retry_after( string $action, string $identifier ): int {
		$key  = self::build_key( $action, $identifier );
		$data = get_transient( $key );

		if ( false === $data || ! is_array( $data ) ) {
			return 0;
		}

		$expires   = isset( $data['expires'] ) ? (int) $data['expires'] : 0;
		$remaining = $expires - time();

		return max( $remaining, 0 );
	}

	/**
	 * Get the client IP address.
	 *
	 * @return string
	 */
	public static function get_client_ip(): string {
		$ip = '';

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return $ip;
	}

	/**
	 * Build the transient key for a given action and identifier.
	 *
	 * @param string $action     Action identifier.
	 * @param string $identifier Client identifier.
	 * @return string
	 */
	private static function build_key( string $action, string $identifier ): string {
		// Transient names are limited to 172 characters. Use a short hash.
		$hash = substr( md5( $identifier ), 0, 12 );

		return 'ek_rl_' . $action . '_' . $hash;
	}
}
