<?php
/**
 * SMS channel.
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
 * Iranian SMS providers, behind one interface.
 *
 * The three providers the schema offers speak almost the same protocol —
 * a GET or POST with an API key, a sender line, a receptor and a message — and
 * differ only in the URL, the parameter names and the shape of the answer. That is
 * small enough to keep in one file with three tables rather than three classes
 * plus an interface plus a factory.
 *
 * Rules this class holds to:
 *
 *  - **No key, no sending.** Without `sms_api_key` the channel reports itself as
 *    unconfigured; it never half-tries.
 *  - **One request, short timeout.** A provider having a bad afternoon must not
 *    make a guest wait for their confirmation page. Five seconds, then give up.
 *  - **The response body is parsed, not trusted.** Some providers answer 200 with
 *    an error object; "ok" is whatever the provider considers success.
 *  - **The key never reaches a log.** Errors are scrubbed of the API key before
 *    they are stored, because support tickets contain log lines.
 */
final class SmsChannel implements Channel {

	/** Seconds to wait for a provider. */
	const TIMEOUT = 5;

	/**
	 * @return string
	 */
	public function slug(): string {
		return 'sms';
	}

	/**
	 * @return string
	 */
	public function label(): string {
		return __( 'SMS', 'cafepresso' );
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
		if ( 'none' === $this->provider() ) {
			return __( 'No SMS provider is selected.', 'cafepresso' );
		}

		if ( '' === $this->key() ) {
			return __( 'The SMS provider API key is empty.', 'cafepresso' );
		}

		if ( '' === $this->sender() ) {
			return __( 'The SMS sender line is empty.', 'cafepresso' );
		}

		if ( '' === Sanitizer::phone( $event->phone() ) ) {
			return __( 'There is no phone number to send to.', 'cafepresso' );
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

		$request = $this->request( $event );

		if ( null === $request ) {
			return array(
				'ok'    => false,
				'error' => __( 'That SMS provider is not supported.', 'cafepresso' ),
			);
		}

		$response = wp_remote_request(
			$request['url'],
			array(
				'method'  => $request['method'],
				'body'    => $request['body'],
				'timeout' => self::TIMEOUT,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		return $this->interpret( $response );
	}

	/**
	 * The HTTP request for the configured provider.
	 *
	 * @param Event $event Event.
	 * @return array{url:string,method:string,body:array<string,string>}|null
	 */
	public function request( Event $event ): ?array {
		$message = $event->sms_text();
		$phone   = Sanitizer::phone( $event->phone() );
		$key     = $this->key();
		$sender  = $this->sender();

		switch ( $this->provider() ) {
			case 'kavenegar':
				return array(
					'url'    => 'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/sms/send.json',
					'method' => 'POST',
					'body'   => array(
						'receptor' => $phone,
						'sender'   => $sender,
						'message'  => $message,
					),
				);

			case 'ghasedak':
				return array(
					'url'    => 'https://api.ghasedak.me/v2/sms/send/simple?agent=php',
					'method' => 'POST',
					'body'   => array(
						'apikey'  => $key,
						'receptor' => $phone,
						'sender'  => $sender,
						'message' => $message,
					),
				);

			case 'mellipayamak':
				return array(
					'url'    => 'https://console.melipayamak.com/api/send/simple/' . rawurlencode( $key ),
					'method' => 'POST',
					'body'   => array(
						'from' => $sender,
						'to'   => $phone,
						'text' => $message,
					),
				);
		}

		return null;
	}

	/**
	 * Turns a provider answer into ok/failed.
	 *
	 * @param mixed $response `wp_remote_request()` result.
	 * @return array{ok:bool,error:string}
	 */
	public function interpret( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'error' => $this->scrub( $response->get_error_message() ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			return array(
				'ok'    => false,
				'error' => sprintf(
					/* translators: 1: HTTP status code, 2: response body. */
					__( 'The SMS provider answered %1$d: %2$s', 'cafepresso' ),
					$code,
					$this->scrub( substr( $body, 0, 200 ) )
				),
			);
		}

		$decoded = json_decode( $body, true );

		// A 200 with an error payload is the common failure mode; the providers
		// disagree on the field name, so look for the usual suspects.
		if ( is_array( $decoded ) ) {
			foreach ( array( 'error', 'message', 'status' ) as $field ) {
				if ( ! isset( $decoded[ $field ] ) ) {
					continue;
				}

				$value = $decoded[ $field ];

				if ( is_string( $value ) && '' !== $value && in_array( strtolower( $value ), array( 'error', 'failed', 'fail' ), true ) ) {
					// Prefer the provider's explanation over the word "error": the
					// log is read by a human trying to fix something.
					$detail = isset( $decoded['message'] ) && is_string( $decoded['message'] ) && '' !== $decoded['message']
						? $decoded['message']
						: $value;

					return array(
						'ok'    => false,
						'error' => $this->scrub( $detail ),
					);
				}

				if ( is_numeric( $value ) && (int) $value < 0 ) {
					return array(
						'ok'    => false,
						'error' => $this->scrub( (string) ( $decoded['message'] ?? $value ) ),
					);
				}
			}
		}

		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/**
	 * The configured key, trimmed.
	 *
	 * @return string
	 */
	private function key(): string {
		return trim( (string) Settings::get( 'notifications.sms_api_key', '' ) );
	}

	/**
	 * The configured sender line.
	 *
	 * @return string
	 */
	private function sender(): string {
		return trim( (string) Settings::get( 'notifications.sms_sender', '' ) );
	}

	/**
	 * Provider slug, `none` when unset.
	 *
	 * @return string
	 */
	private function provider(): string {
		$provider = (string) Settings::get( 'notifications.sms_provider', 'none' );

		return in_array( $provider, array( 'kavenegar', 'ghasedak', 'mellipayamak' ), true ) ? $provider : 'none';
	}

	/**
	 * Removes the API key from anything about to be stored.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function scrub( string $text ): string {
		$key = $this->key();

		if ( '' !== $key ) {
			$text = str_replace( $key, '[redacted]', $text );
		}

		return trim( wp_strip_all_tags( $text ) );
	}
}
