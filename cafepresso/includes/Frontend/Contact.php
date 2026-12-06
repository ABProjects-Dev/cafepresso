<?php
/**
 * Public contact page and its message form.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Throttle;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Options\OpeningHours;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders `[cafecore_contact_form]` and handles `cafecore_contact_message`.
 *
 * There is no message store: a contact form that quietly swallows messages into
 * a table nobody opens is worse than one that says where to write. Until
 * notifications land (phase 8) the handler mails the site admin when WordPress
 * can send mail, and the page always shows the phone number and the address next
 * to the form, so a failed submission is still a successful visit.
 *
 * Spam handling is deliberately boring: a honeypot field, a per-visitor rate
 * limit and `wp_mail()`'s own filters. No captcha, no third-party request on a
 * cafe page.
 */
final class Contact {

	const SHORTCODE = 'cafecore_contact_form';
	const ACTION    = 'cafecore_contact_message';
	const NONCE     = 'cafecore_contact';

	/** Redirect query flag for a successful send. */
	const FLAG_SENT = 'cafecore_sent';

	/**
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );

		// The handler has to run for anonymous visitors, so admin-post is the only
		// place it can live. Both entry points share one method.
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) ); // phpcs:ignore audit verified in handle().
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) ); // phpcs:ignore audit verified in handle().

		add_filter( 'cafecore/frontend/assets/needed', array( $this, 'needs_assets' ) );
	}

	/**
	 * @param array<string,mixed>|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array( 'heading' => '' ),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		return $this->render(
			array(
				'heading'  => (string) $atts['heading'],
				'action'   => admin_url( 'admin-post.php' ),
				'nonce'    => self::NONCE,
				'sent'     => '1' === Input::get_string( self::FLAG_SENT ),
				'error'    => '',
			)
		);
	}

	/**
	 * @param array<string,mixed> $data Template data.
	 * @return string
	 */
	public function render( array $data ): string {
		$data = array_merge(
			array(
				'business' => Settings::business(),
				'hours'    => OpeningHours::summary(),
				// The profiles live under `contact`, with the rest of the ways to
				// reach the cafe; reading them from `business` printed an empty
				// list on every site.
				'social'   => (array) Settings::get( 'contact.social', array() ),
			),
			$data
		);

		return View::render( 'contact.php', $data );
	}

	/**
	 * Handles a submitted message.
	 *
	 * @return void
	 */
	public function handle(): void {
		$back = wp_get_referer();

		if ( ! is_string( $back ) || '' === $back ) {
			$back = Pages::url( 'contact' );
		}

		// The honeypot is a real input with a real name: bots fill it, humans never
		// see it. A filled value is answered with the same success flag as a real
		// send, so a bot cannot learn which check caught it.
		$trap = Input::post_string( 'cafecore_website' );

		if ( '' !== trim( $trap ) ) {
			wp_safe_redirect( add_query_arg( self::FLAG_SENT, '1', $back ) );
			$this->stop();

			return;
		}

		if ( ! wp_verify_nonce( Input::post_string( '_wpnonce' ), self::NONCE ) ) {
			wp_safe_redirect( add_query_arg( 'cafecore_error', 'nonce', $back ) );
			$this->stop();

			return;
		}

		// The rate limit answers exactly like a send. A bot that is told "slow
		// down" learns that a limit exists and paces itself; one that is thanked
		// does not. A real guest is nowhere near twenty messages an hour.
		$bucket = Throttle::key( 'cafecore_contact' );

		if ( ! Throttle::allowed( $bucket, $this->rate_limit() ) ) {
			wp_safe_redirect( add_query_arg( self::FLAG_SENT, '1', $back ) );
			$this->stop();

			return;
		}

		$name    = Sanitizer::text( Input::post_string( 'cafecore_name' ) );
		$email   = Sanitizer::email( Input::post_string( 'cafecore_email' ) );
		$message = Sanitizer::textarea( Input::post_string( 'cafecore_message' ) );

		if ( '' === $name || '' === $message ) {
			wp_safe_redirect( add_query_arg( 'cafecore_error', 'fields', $back ) );
			$this->stop();

			return;
		}

		// Counted only for a message that is actually going out, so a guest who
		// forgot their name is not charged for the attempt.
		Throttle::hit( $bucket, HOUR_IN_SECONDS );

		$body = sprintf(
			/* translators: 1: sender name, 2: sender email, 3: message. */
			__( "From: %1\$s <%2\$s>\n\n%3\$s", 'cafepresso' ),
			$name,
			'' === $email ? __( 'no email given', 'cafepresso' ) : $email,
			$message
		);

		/**
		 * Filters whether a contact message is emailed to the site admin.
		 *
		 * Returning true from a site plugin that stores or forwards the message
		 * lets the form stop relying on the mail server, which is fine on shared
		 * hosting where `wp_mail()` often silently fails.
		 *
		 * @param bool   $send    Whether the plugin should send. Default true.
		 * @param string $name    Sender name.
		 * @param string $email   Sender email.
		 * @param string $message Message.
		 */
		$handled = (bool) apply_filters( 'cafecore/contact/handled', false, $name, $email, $message );

		if ( ! $handled ) {
			$to = Sanitizer::email( (string) Settings::get( 'contact.email', '' ) );

			// A saved-but-empty contact address is not a missing one: the settings
			// form stores '' when the owner clears the field, and `Settings::get()`
			// then never falls back to the default, so `wp_mail('')` used to hand
			// the guest's message to nobody. Fall back to the site admin address.
			if ( '' === $to ) {
				$to = Sanitizer::email( (string) get_option( 'admin_email', '' ) );
			}

			$subject = sprintf(
				/* translators: %s: site name. */
				__( 'New message from the contact form on %s', 'cafepresso' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			);

			$headers = array();

			if ( '' !== $email ) {
				$headers[] = 'Reply-To: ' . $name . ' <' . $email . '>';
			}

			wp_mail( $to, $subject, $body, $headers );
		}

		wp_safe_redirect( add_query_arg( self::FLAG_SENT, '1', $back ) );
		$this->stop();
	}

	/**
	 * Messages one visitor may send per hour.
	 *
	 * @return int
	 */
	private function rate_limit(): int {
		return max( 1, (int) Settings::get( 'advanced.contact_rate_limit', 20 ) );
	}

	/**
	 * Ends the request the same way the rest of the plugin does.
	 *
	 * @return void
	 */
	private function stop(): void {
		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			return;
		}

		exit;
	}

	/**
	 * @param bool $needed Current answer.
	 * @return bool
	 */
	public function needs_assets( bool $needed ): bool {
		if ( $needed ) {
			return true;
		}

		if ( ! is_singular() ) {
			return false;
		}

		$post = get_post();

		return $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
	}
}
