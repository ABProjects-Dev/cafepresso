<?php
/**
 * Email channel.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications\Channels;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Notifications\Event;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends through `wp_mail()`, which means whatever SMTP plugin the site already
 * uses keeps working — this plugin never opens a socket of its own.
 *
 * Two details that matter more than they look:
 *
 *  - **From address.** WordPress defaults to `wordpress@site`, which fails SPF on
 *    most hosts and lands in spam. If the owner configured a sender address we use
 *    it; otherwise we use the site domain, and we never invent a third-party one.
 *  - **Reply-To.** An owner replying to "new order" should answer the guest, not
 *    themselves, so a customer message carries its own Reply-To.
 */
final class EmailChannel implements Channel {

	/**
	 * @return string
	 */
	public function slug(): string {
		return 'email';
	}

	/**
	 * @return string
	 */
	public function label(): string {
		return __( 'Email', 'cafepresso' );
	}

	/**
	 * @param Event $event Event.
	 * @return bool
	 */
	public function supports( Event $event ): bool {
		return '' === $this->skip_reason( $event );
	}

	/**
	 * @param Event $event Event.
	 * @return string
	 */
	public function skip_reason( Event $event ): string {
		if ( ! function_exists( 'wp_mail' ) ) {
			return __( 'WordPress mail is unavailable.', 'cafepresso' );
		}

		if ( '' === $this->to( $event ) ) {
			return $event->is_for_admin()
				? __( 'No admin email address is configured.', 'cafepresso' )
				: __( 'This customer did not give an email address.', 'cafepresso' );
		}

		return '';
	}

	/**
	 * @param Event $event Event.
	 * @return array{ok:bool,error:string}
	 */
	public function send( Event $event ): array {
		$reason = $this->skip_reason( $event );

		if ( '' !== $reason ) {
			return array(
				'ok'    => false,
				'error' => $reason,
			);
		}

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		$from_email = Sanitizer::email( (string) Settings::get( 'notifications.from_email', '' ) );
		$from_name  = Sanitizer::text( (string) Settings::get( 'notifications.from_name', '' ) );

		if ( '' === $from_email ) {
			// The site's own domain is the only address we can claim without
			// breaking SPF; `wp_mail` would otherwise use wordpress@example.com.
			$from_email = 'wordpress@' . (string) wp_parse_url( (string) home_url(), PHP_URL_HOST );
		}

		if ( '' !== $from_email ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name . ' ' : '' ) . '<' . $from_email . '>';
		}

		if ( ! $event->is_for_admin() && '' !== $event->email() ) {
			$headers[] = 'Reply-To: ' . ( '' !== $event->name() ? $event->name() . ' ' : '' ) . '<' . $event->email() . '>';
		}

		$sent = wp_mail( $this->to( $event ), $event->subject(), $event->body_with_links(), $headers );

		return array(
			'ok'    => (bool) $sent,
			'error' => $sent ? '' : __( 'WordPress could not hand the message to the mail server.', 'cafepresso' ),
		);
	}

	/**
	 * Who this email goes to.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	private function to( Event $event ): string {
		if ( ! $event->is_for_admin() ) {
			return $event->email();
		}

		$configured = $this->recipients();

		if ( $configured ) {
			return implode( ',', $configured );
		}

		return Sanitizer::email( (string) get_option( 'admin_email', '' ) );
	}

	/**
	 * The owner's recipient list, comma separated in settings.
	 *
	 * @return string[]
	 */
	public function recipients(): array {
		$raw = (string) Settings::get( 'notifications.admin_recipients', '' );

		$out = array();

		foreach ( explode( ',', $raw ) as $candidate ) {
			$email = Sanitizer::email( $candidate );

			if ( '' !== $email ) {
				$out[] = $email;
			}
		}

		return array_values( array_unique( $out ) );
	}
}
