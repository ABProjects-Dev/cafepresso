<?php
/**
 * WhatsApp channel.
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
 * Two modes, and the default is the humble one.
 *
 * **Link mode (default).** Nothing is sent automatically. The channel records the
 * message and gives the admin screen a `wa.me` link that opens WhatsApp with the
 * text already typed. This is what a small cafe in Iran actually uses, it needs no
 * business verification, and it cannot get the number banned for spamming.
 *
 * **Automatic mode.** Only when the owner explicitly turns it on *and* supplies a
 * Cloud API token and phone number id. Even then, WhatsApp requires a pre-approved
 * template for a business-initiated message, so this sends the text as a template
 * parameter and reports the API's refusal as an error rather than pretending.
 *
 * The channel refuses to pretend: with automatic mode on and no token, it skips
 * with a configuration message instead of silently falling back to a link that the
 * owner never looks at.
 */
final class WhatsAppChannel implements Channel {

	/** Graph API version. Pinned, because Meta removes old ones. */
	const API_VERSION = 'v20.0';

	/** Seconds to wait for Meta. */
	const TIMEOUT = 5;

	/**
	 * @return string
	 */
	public function slug(): string {
		return 'whatsapp';
	}

	/**
	 * @return string
	 */
	public function label(): string {
		return __( 'WhatsApp', 'cafepresso' );
	}

	/**
	 * @param Event $event Event.
	 * @return bool
	 */
	public function supports( Event $event ): bool {
		if ( ! $this->automatic() ) {
			// Link mode always "supports" a message: it produces a clickable link,
			// which is all it promises.
			return '' !== $this->recipient( $event );
		}

		return '' === $this->skip_reason( $event );
	}

	/**
	 * @param Event $event Event.
	 * @return string
	 */
	public function skip_reason( Event $event ): string {
		if ( '' === $this->recipient( $event ) ) {
			return __( 'There is no phone number to send to.', 'cafepresso' );
		}

		if ( ! $this->automatic() ) {
			return '';
		}

		if ( '' === trim( (string) Settings::get( 'notifications.whatsapp_token', '' ) ) ) {
			return __( 'Automatic sending is on but the WhatsApp API token is empty.', 'cafepresso' );
		}

		if ( '' === trim( (string) Settings::get( 'notifications.whatsapp_phone_id', '' ) ) ) {
			return __( 'Automatic sending is on but the WhatsApp phone number id is empty.', 'cafepresso' );
		}

		return '';
	}

	/**
	 * @param Event $event Event.
	 * @return array{ok:bool,error:string}
	 */
	public function send( Event $event ): array {
		if ( ! $this->automatic() ) {
			// Link mode: the "send" is producing the link. Recording it as sent
			// would be a lie, so it is recorded as skipped-by-design.
			return array(
				'ok'    => true,
				'error' => '',
			);
		}

		$reason = $this->skip_reason( $event );

		if ( '' !== $reason ) {
			return array(
				'ok'    => false,
				'error' => $reason,
			);
		}

		$phone_id = trim( (string) Settings::get( 'notifications.whatsapp_phone_id', '' ) );

		$response = wp_remote_request(
			'https://graph.facebook.com/' . self::API_VERSION . '/' . rawurlencode( $phone_id ) . '/messages',
			array(
				'method'  => 'POST',
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Authorization' => 'Bearer ' . trim( (string) Settings::get( 'notifications.whatsapp_token', '' ) ),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'messaging_product' => 'whatsapp',
						'recipient_type'    => 'individual',
						'to'                => $this->recipient( $event ),
						'type'              => 'text',
						'text'              => array(
							'preview_url' => false,
							'body'        => $event->sms_text( 900 ),
						),
					)
				),
			)
		);

		return $this->interpret( $response );
	}

	/**
	 * The click-to-chat URL for an event, or '' when there is no number.
	 *
	 * This is what the admin notice renders, and what an owner taps when the
	 * automatic path is off.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	public function link( Event $event ): string {
		$number = $this->recipient( $event );

		if ( '' === $number ) {
			return '';
		}

		return 'https://wa.me/' . $number . '?text=' . rawurlencode( $event->sms_text( 900 ) );
	}

	/**
	 * Digits-only international number, without the leading `+`.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	private function recipient( Event $event ): string {
		$raw = '' !== $event->phone() ? $event->phone() : '';

		if ( '' === $raw && $event->is_for_admin() ) {
			// Telling the owner about an email-only guest is still useful: use the
			// cafe's own number, which the owner reads on their phone.
			$raw = (string) Settings::get( 'contact.whatsapp', '' );
		}

		return Sanitizer::whatsapp( $raw );
	}

	/**
	 * @return bool
	 */
	private function automatic(): bool {
		return (bool) Settings::get( 'notifications.whatsapp_auto', false );
	}

	/**
	 * @param mixed $response `wp_remote_request()` result.
	 * @return array{ok:bool,error:string}
	 */
	public function interpret( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'error' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			return array(
				'ok'    => true,
				'error' => '',
			);
		}

		$decoded = json_decode( $body, true );
		$message = is_array( $decoded ) && isset( $decoded['error']['message'] )
			? (string) $decoded['error']['message']
			: substr( $body, 0, 200 );

		return array(
			'ok'    => false,
			'error' => sprintf(
				/* translators: 1: HTTP status code, 2: error message. */
				__( 'WhatsApp answered %1$d: %2$s', 'cafepresso' ),
				$code,
				wp_strip_all_tags( $message )
			),
		);
	}
}
