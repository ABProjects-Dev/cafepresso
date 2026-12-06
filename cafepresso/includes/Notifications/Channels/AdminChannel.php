<?php
/**
 * Admin notice channel.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications\Channels;

use CafePresso\CafeCore\Notifications\Event;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Something happened" inside wp-admin, without hitting the mail server.
 *
 * This is the channel a cafe actually watches during service: the owner is
 * standing at the counter with the dashboard open on a tablet, and a browser
 * notification that the third flat white is ready beats an email nobody reads
 * until closing time.
 *
 * Notices are stored in a short-lived option rather than a transient: they must
 * survive across requests and be dismissible per user, and a transient eviction
 * silently losing an order notice would be worse than the row it costs.
 */
final class AdminChannel implements Channel {

	/** Option holding pending notices. */
	const OPTION = 'cafecore_admin_notices';

	/** How many notices are kept. */
	const MAX_KEPT = 20;

	/** How long a notice stays before it is dropped. */
	const TTL = DAY_IN_SECONDS;

	/**
	 * @return string
	 */
	public function slug(): string {
		return 'admin';
	}

	/**
	 * @return string
	 */
	public function label(): string {
		return __( 'Admin notice', 'cafepresso' );
	}

	/**
	 * @param Event $event Event.
	 * @return bool
	 */
	public function supports( Event $event ): bool {
		return $event->is_for_admin() && '' === $this->skip_reason( $event );
	}

	/**
	 * A customer confirmation has nothing to say to the admin notice list.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	public function skip_reason( Event $event ): string {
		return $event->is_for_admin() ? '' : __( 'Admin notices are only for the cafe owner.', 'cafepresso' );
	}

	/**
	 * @param Event $event Event.
	 * @return array{ok:bool,error:string}
	 */
	public function send( Event $event ): array {
		if ( ! $this->supports( $event ) ) {
			return array(
				'ok'    => false,
				'error' => $this->skip_reason( $event ),
			);
		}

		$notices = self::pending();

		$notices[] = array(
			'id'      => substr( $event->fingerprint(), 0, 12 ),
			'event'   => $event->key(),
			'subject' => $event->subject(),
			'body'    => $event->body(),
			'links'   => $event->links(),
			'at'      => time(),
		);

		// Oldest out first: a full list of yesterday's orders teaches nobody
		// anything, and the log keeps the history.
		$notices = array_slice( $notices, -self::MAX_KEPT );

		update_option( self::OPTION, $notices, false );

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * Notices that have not expired.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function pending(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$cutoff = time() - self::TTL;
		$out    = array();

		foreach ( $stored as $notice ) {
			if ( ! is_array( $notice ) || empty( $notice['at'] ) ) {
				continue;
			}

			if ( (int) $notice['at'] < $cutoff ) {
				continue;
			}

			$out[] = $notice;
		}

		return $out;
	}

	/**
	 * Dismisses one notice.
	 *
	 * @param string $id Notice id.
	 * @return bool
	 */
	public static function dismiss( string $id ): bool {
		$id      = preg_replace( '/[^a-z0-9]/', '', $id );
		$id      = is_string( $id ) ? $id : '';
		$notices = self::pending();
		$kept    = array();

		foreach ( $notices as $notice ) {
			if ( (string) ( $notice['id'] ?? '' ) === $id ) {
				continue;
			}

			$kept[] = $notice;
		}

		update_option( self::OPTION, $kept, false );

		return count( $kept ) !== count( $notices );
	}

	/**
	 * Clears every notice (the admin screen's "clear all").
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
