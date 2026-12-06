<?php
/**
 * A notification event.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One thing that happened, ready to be turned into messages.
 *
 * The object is deliberately plain data plus two formatting helpers: an event is
 * built by the code that knows what happened (a booking, an order), handed to the
 * dispatcher, and never read back. That keeps the dispatcher free of knowledge
 * about reservations and orders, and makes a new event a one-line addition.
 *
 * Two audiences exist and both are first class:
 *
 *  - `admin`     — the cafe owner gets told.
 *  - `customer`  — the guest gets told (a confirmation, a cancellation).
 *
 * A channel sends to one audience at a time, so "email the guest" and "email the
 * owner" are two dispatches with different payloads rather than one message with
 * a recipient guess inside it.
 */
final class Event {

	/** The owner is the audience. */
	const AUDIENCE_ADMIN = 'admin';

	/** The guest is the audience. */
	const AUDIENCE_CUSTOMER = 'customer';

	/** @var string Event key from `Schema` (`order_new`, `reservation_new`, …). */
	private $key;

	/** @var string admin|customer */
	private $audience;

	/** @var string One-line subject. */
	private $subject;

	/** @var string Plain-text body. */
	private $body;

	/** @var array<string,string> Links the message may include. */
	private $links;

	/** @var array<string,string> Recipient data: name, email, phone, whatsapp. */
	private $recipient;

	/** @var array<string,mixed> Structured facts, for the log and for tests. */
	private $context;

	/**
	 * @param string                $key       Event key.
	 * @param string                $audience  admin|customer.
	 * @param string                $subject   Subject line.
	 * @param string                $body      Plain-text body.
	 * @param array<string,string>  $recipient Recipient data.
	 * @param array<string,string>  $links     Optional links (label => url).
	 * @param array<string,mixed>   $context   Structured facts.
	 */
	public function __construct(
		string $key,
		string $audience,
		string $subject,
		string $body,
		array $recipient = array(),
		array $links = array(),
		array $context = array()
	) {
		$this->key       = $key;
		$this->audience  = self::AUDIENCE_CUSTOMER === $audience ? self::AUDIENCE_CUSTOMER : self::AUDIENCE_ADMIN;
		$this->subject   = $subject;
		$this->body      = $body;
		$this->recipient = array_map( 'strval', $recipient );
		$this->links     = $links;
		$this->context   = $context;
	}

	/**
	 * @return string
	 */
	public function key(): string {
		return $this->key;
	}

	/**
	 * @return string
	 */
	public function audience(): string {
		return $this->audience;
	}

	/**
	 * @return bool
	 */
	public function is_for_admin(): bool {
		return self::AUDIENCE_ADMIN === $this->audience;
	}

	/**
	 * @return string
	 */
	public function subject(): string {
		return $this->subject;
	}

	/**
	 * @return string
	 */
	public function body(): string {
		return $this->body;
	}

	/**
	 * @return array<string,string>
	 */
	public function links(): array {
		return $this->links;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function context(): array {
		return $this->context;
	}

	/**
	 * Recipient email, or ''.
	 *
	 * @return string
	 */
	public function email(): string {
		return (string) ( $this->recipient['email'] ?? '' );
	}

	/**
	 * Recipient phone in digits, or ''.
	 *
	 * @return string
	 */
	public function phone(): string {
		return (string) ( $this->recipient['phone'] ?? '' );
	}

	/**
	 * Recipient name, or ''.
	 *
	 * @return string
	 */
	public function name(): string {
		return (string) ( $this->recipient['name'] ?? '' );
	}

	/**
	 * The body with its links appended as plain lines.
	 *
	 * Used by channels that have no markup — SMS, and the admin notice.
	 *
	 * @return string
	 */
	public function body_with_links(): string {
		$text = $this->body;

		foreach ( $this->links as $label => $url ) {
			if ( '' === $url ) {
				continue;
			}

			$text .= "\n" . ( '' !== (string) $label ? $label . ': ' : '' ) . $url;
		}

		return $text;
	}

	/**
	 * A stable hash of "what this message says", for duplicate detection.
	 *
	 * Deliberately excludes the recipient name and the links: the same booking
	 * confirmed twice within a minute is a duplicate even if a token differs, and
	 * a duplicate email is worse than a missing one in a busy cafe.
	 *
	 * @return string
	 */
	public function fingerprint(): string {
		return sha1( $this->key . '|' . $this->audience . '|' . $this->email() . '|' . $this->subject() . '|' . $this->body() );
	}

	/**
	 * Short form of the body for SMS (no link block, cut at a word boundary).
	 *
	 * @param int $limit Maximum characters.
	 * @return string
	 */
	public function sms_text( int $limit = 320 ): string {
		$text = trim( preg_replace( '/\s+/', ' ', $this->body ) ?? '' );

		$link = '';

		foreach ( $this->links as $url ) {
			if ( '' !== $url ) {
				$link = (string) $url;
				break;
			}
		}

		if ( '' === $link ) {
			return self::shorten( $text, $limit );
		}

		// The link is the only part of an SMS that cannot be cut: a truncated
		// booking link is worse than no link, so it is budgeted for first and the
		// body gets what is left.
		$room = $limit - strlen( $link ) - 2;

		return ( $room > 20 ? self::shorten( $text, $room ) : self::shorten( $text, $limit ) ) . ' ' . $link;
	}

	/**
	 * Cuts at a word boundary without mbstring.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Limit.
	 * @return string
	 */
	private static function shorten( string $text, int $limit ): string {
		if ( strlen( $text ) <= $limit ) {
			return $text;
		}

		$cut = substr( $text, 0, $limit );
		$pos = strrpos( $cut, ' ' );

		if ( false !== $pos && $pos > $limit / 2 ) {
			$cut = substr( $cut, 0, $pos );
		}

		return rtrim( $cut ) . '…';
	}
}
