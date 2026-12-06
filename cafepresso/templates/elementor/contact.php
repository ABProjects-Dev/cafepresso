<?php
/**
 * Contact block.
 *
 * The form here is *not* a second messaging system: it posts to the same
 * `cafecore_contact_message` handler the contact page will use, so one inbox, one
 * rate limit, one set of fields. Until that handler ships (Phase 8), the widget
 * renders the direct channels — phone, WhatsApp, email — which never pretend to
 * have saved anything.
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
?>
<div class="cafecore cafecore-widget cafecore-widget--contact cafecore-contact">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( $form && $available && '' !== (string) $action ) : ?>
		<form class="cafecore-contact__form cafecore-form" method="post" action="<?php echo esc_url( (string) $action ); ?>">
			<?php wp_nonce_field( (string) $nonce ); ?>
			<input type="hidden" name="action" value="cafecore_contact_message">

			<div class="cafecore-field">
				<label for="cafecore-contact-name"><?php esc_html_e( 'Your name', 'cafepresso' ); ?></label>
				<input type="text" id="cafecore-contact-name" name="cafecore_name" required maxlength="120" autocomplete="name">
			</div>

			<div class="cafecore-field">
				<label for="cafecore-contact-phone"><?php esc_html_e( 'Phone or email', 'cafepresso' ); ?></label>
				<input type="text" id="cafecore-contact-phone" name="cafecore_contact" required maxlength="190" autocomplete="tel">
			</div>

			<div class="cafecore-field">
				<label for="cafecore-contact-message"><?php esc_html_e( 'Message', 'cafepresso' ); ?></label>
				<textarea id="cafecore-contact-message" name="cafecore_message" rows="4" required maxlength="2000"></textarea>
			</div>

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

			<?php if ( '' !== (string) $business['whatsapp'] ) : ?>
				<li>
					<span class="cafecore-label"><?php echo esc_html( (string) $labels['whatsapp'] ); ?></span>
					<a href="<?php echo esc_url( (string) $business['whatsapp'] ); ?>" rel="noopener nofollow" target="_blank"><?php echo esc_html( (string) $labels['whatsapp'] ); ?></a>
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
