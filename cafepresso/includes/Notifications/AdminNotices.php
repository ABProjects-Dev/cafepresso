<?php
/**
 * Renders pending notifications as admin notices.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Notifications\Channels\AdminChannel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "admin notice" channel's other half.
 *
 * `AdminChannel` writes the notice; this class draws it. Kept apart so the channel
 * stays testable without a browser and the drawing stays out of the channel's
 * send path (a notice that is only drawn on the notifications screen would not be
 * a notice).
 *
 * Two rules govern when a notice is drawn:
 *
 *  - **Only for someone who can act on it.** An order notice is useless to a
 *    subscriber who happens to be in wp-admin — and it carries the guest's
 *    name, phone number and what they ordered, so an editor or an author who
 *    has nothing to do with the cafe must not be shown it either. The two
 *    capabilities that can do something about a notice are the ones that see it.
 *  - **Not on the notifications screen.** That page already lists every pending
 *    notice; repeating them as site-wide banners is noise on the one screen where
 *    the owner is specifically looking for them.
 */
final class AdminNotices {

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Prints the pending notices.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! is_admin() || ! $this->current_user_can_act() ) {
			return;
		}

		$page = \CafePresso\CafeCore\Helpers\Input::get_key( 'page' );

		if ( 'cafecore-notifications' === $page ) {
			return;
		}

		foreach ( AdminChannel::pending() as $notice ) {
			$subject = (string) ( $notice['subject'] ?? '' );
			$body    = (string) ( $notice['body'] ?? '' );

			echo '<div class="notice notice-info cafecore-live-notice">';
			echo '<p><strong>' . esc_html( $subject ) . '</strong></p>';

			if ( '' !== $body ) {
				echo '<p>' . nl2br( esc_html( $body ) ) . '</p>';
			}

			$links = array();

			foreach ( (array) ( $notice['links'] ?? array() ) as $label => $url ) {
				if ( '' === (string) $url ) {
					continue;
				}

				$links[] = '<a href="' . esc_url( (string) $url ) . '">' . esc_html( (string) $label ) . '</a>';
			}

			if ( $links ) {
				echo '<p>' . wp_kses_post( implode( ' · ', $links ) ) . '</p>';
			}

			echo '<p><a class="button button-small" href="' . esc_url( $this->screen_url() ) . '">';
			echo esc_html__( 'All notifications', 'cafepresso' );
			echo '</a></p>';

			echo '</div>';
		}
	}

	/**
	 * Whether the current user could do anything about a notice.
	 *
	 * @return bool
	 */
	private function current_user_can_act(): bool {
		return current_user_can( Capabilities::MANAGE_ORDERS ) || current_user_can( Capabilities::MANAGE_RESERVATIONS );
	}

	/**
	 * @return string
	 */
	private function screen_url(): string {
		return (string) add_query_arg( array( 'page' => 'cafecore-notifications' ), admin_url( 'admin.php' ) );
	}
}
