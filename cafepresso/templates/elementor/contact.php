<?php
/**
 * Contact block.
 *
 * The form here is *not* a second messaging system: it posts to the same
 * `cafecore_contact_message` handler the contact page uses, with the same field
 * names, the same nonce action and the same honeypot — so one inbox, one rate
 * limit, one set of fields. When that handler is not registered the widget
 * renders the direct channels — phone, email — which never pretend to have
 * saved anything.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $business   Data::business().
 * @var array               $heading    Heading data.
 * @var bool                $form       Whether the message form is offered.
 * @var bool                $available  Whether that handler exists.
 * @var string              $action     Form action, '' when unavailable.
 * @var string              $nonce      Nonce action.
 * @var array<string,string> $labels    Channel labels.
 * @var string              $note       Line under the form.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_digits = (string) preg_replace( '/[^0-9+]/', '', (string) $business['phone'] );

// The handler answers with a redirect back to the page it was posted from, so
// the widget has to say what happened: a form that reloads into silence reads
// as a message that went nowhere.
$cafecore_sent  = '1' === \CafePresso\CafeCore\Helpers\Input::get_string( \CafePresso\CafeCore\Frontend\Contact::FLAG_SENT );
$cafecore_error = \CafePresso\CafeCore\Helpers\Input::get_string( 'cafecore_error' );
?>
<div class="cafecore cafecore-widget cafecore-widget--contact cafecore-contact">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( $cafecore_sent ) : ?>
		<p class="cafecore-alert cafecore-alert--success" role="status"><?php esc_html_e( 'Thanks — your message is on its way. We reply during opening hours.', 'cafepresso' ); ?></p>
	<?php elseif ( 'fields' === $cafecore_error ) : ?>
		<p class="cafecore-alert cafecore-alert--error" role="alert"><?php esc_html_e( 'Please add your name and a message.', 'cafepresso' ); ?></p>
	<?php elseif ( '' !== $cafecore_error ) : ?>
		<p class="cafecore-alert cafecore-alert--error" role="alert"><?php esc_html_e( 'That message could not be sent. Please call us instead.', 'cafepresso' ); ?></p>
	<?php endif; ?>

	<?php if ( $form && $available && '' !== (string) $action ) : ?>
		<form class="cafecore-contact__form cafecore-form" method="post" action="<?php echo esc_url( (string) $action ); ?>">
			<?php wp_nonce_field( (string) $nonce ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( \CafePresso\CafeCore\Frontend\Contact::ACTION ); ?>">

			<div class="cafecore-field">
				<label for="cafecore-contact-name"><?php esc_html_e( 'Your name', 'cafepresso' ); ?></label>
				<input type="text" id="cafecore-contact-name" name="cafecore_name" required maxlength="120" autocomplete="name">
			</div>

			<div class="cafecore-field">
				<label for="cafecore-contact-email"><?php esc_html_e( 'Email or phone (optional)', 'cafepresso' ); ?></label>
				<input type="text" id="cafecore-contact-email" name="cafecore_email" inputmode="email" maxlength="190" autocomplete="email">
			</div>

			<div class="cafecore-field">
				<label for="cafecore-contact-message"><?php esc_html_e( 'Message', 'cafepresso' ); ?></label>
				<textarea id="cafecore-contact-message" name="cafecore_message" rows="4" required maxlength="2000"></textarea>
			</div>

			<?php // Honeypot: hidden from people, irresistible to bots. ?>
			<p class="cafecore-hp" aria-hidden="true">
				<label for="cafecore-website"><?php esc_html_e( 'Leave this field empty', 'cafepresso' ); ?></label>
				<input type="text" id="cafecore-website" name="cafecore_website" tabindex="-1" autocomplete="off">
			</p>

			<button type="submit" class="cafecore-button"><?php esc_html_e( 'Send', 'cafepresso' ); ?></button>
			<?php if ( '' !== (string) $note ) : ?>
				<p class="cafecore-contact__note"><?php echo esc_html( (string) $note ); ?></p>
			<?php endif; ?>
		</form>
	<?php else : ?>
		<ul class="cafecore-contact__channels" role="list">
			<?php if ( '' !== $cafecore_digits ) : ?>
				<li>
					<span class="cafecore-label"><?php echo esc_html( (string) $labels['phone'] ); ?></span>
					<a href="tel:<?php echo esc_attr( $cafecore_digits ); ?>"><span dir="ltr"><?php echo esc_html( (string) $business['phone'] ); ?></span></a>
				</li>
			<?php endif; ?>

			<?php if ( '' !== (string) $business['email'] ) : ?>
				<li>
					<span class="cafecore-label"><?php echo esc_html( (string) $labels['email'] ); ?></span>
					<a href="mailto:<?php echo esc_attr( (string) $business['email'] ); ?>"><span dir="ltr"><?php echo esc_html( (string) $business['email'] ); ?></span></a>
				</li>
			<?php endif; ?>
		</ul>
	<?php endif; ?>
</div>
