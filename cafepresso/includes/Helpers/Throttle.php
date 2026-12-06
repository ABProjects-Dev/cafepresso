<?php
/**
 * Rate-limit buckets for the public endpoints.
 *
 * The cart, the order and the contact form are all reachable without an account,
 * so each one counts requests per client. A bucket is a transient: it expires on
 * its own, so nothing has to be pruned and a forgotten bucket costs one row for
 * the length of its window.
 *
 * The key is a hash of the address *and* the shop session (or the user id), never
 * the address alone: a cafe's staff, a hotel's Wi-Fi or a mobile carrier's NAT
 * all put many guests behind one address, and a bucket keyed on the address
 * alone lets the first guest to click lock everyone else out. The values are
 * hashed with the site's salt before they are stored, so the transient table
 * carries no personal data.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Count requests per client inside a time window.
 */
final class Throttle {

	/**
	 * Bucket key for the current client.
	 *
	 * @param string $prefix Namespace, e.g. 'cafecore_cart'.
	 * @return string
	 */
	public static function key( string $prefix ): string {
		$parts = array( Input::client_ip(), self::client() );

		return $prefix . '_' . substr( hash( 'sha256', implode( '|', $parts ) . wp_salt( 'nonce' ) ), 0, 24 );
	}

	/**
	 * How many requests this client has already made in the bucket.
	 *
	 * @param string $key Bucket key.
	 * @return int
	 */
	public static function count( string $key ): int {
		return max( 0, (int) get_transient( $key ) );
	}

	/**
	 * Counts one request against the bucket and returns the new total.
	 *
	 * @param string $key    Bucket key.
	 * @param int    $window Window in seconds; the bucket restarts when it lapses.
	 * @return int
	 */
	public static function hit( string $key, int $window ): int {
		$count = self::count( $key ) + 1;

		set_transient( $key, $count, max( 1, $window ) );

		return $count;
	}

	/**
	 * Whether the client may make another request.
	 *
	 * @param string $key   Bucket key.
	 * @param int    $limit Requests allowed per window.
	 * @return bool
	 */
	public static function allowed( string $key, int $limit ): bool {
		return self::count( $key ) < max( 1, $limit );
	}

	/**
	 * Something that separates two guests sharing an address.
	 *
	 * @return string
	 */
	private static function client(): string {
		if ( function_exists( 'WC' ) ) {
			$wc = WC();

			if ( is_object( $wc ) && isset( $wc->session ) && is_object( $wc->session ) && method_exists( $wc->session, 'get_customer_id' ) ) {
				$customer = (string) $wc->session->get_customer_id();

				if ( '' !== $customer ) {
					return 'wc:' . $customer;
				}
			}
		}

		$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		return $user > 0 ? 'user:' . $user : '';
	}
}
