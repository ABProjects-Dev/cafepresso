<?php
/**
 * Contact page.
 *
 * Two columns: where we are and how to reach us, and a short form. The details
 * are on the page whether or not the form works, and whether or not mail is
 * configured, because that is the part a guest actually came for.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,string>              $business Name, tagline, phone, email, address.
 * @var array<int,array<string,mixed>>    $hours    Day rows from OpeningHours::summary().
 * @var array<string,string>              $social   Network => url.
 * @var string                            $heading  Optional heading.
 * @var string                            $action   Form action URL.
 * @var string                            $nonce    Nonce action.
 * @var bool                              $sent     Whether a message was just sent.
 * @var string                            $error    Error code, '' for none.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_digits = \CafePresso\CafeCore\Helpers\Sanitizer::phone( (string) $business['phone'] );
$cafecore_wa     = \CafePresso\CafeCore\Helpers\Sanitizer::whatsapp( (string) $business['whatsapp'] );
?>
<section class="cafecore cafecore-contact-page">
	<?php if ( '' !== (string) $heading ) : ?>
		<h2 class="cafecore-contact-page__title"><?php echo esc_html( (string) $heading ); ?></h2>
	<?php endif; ?>

	<div class="cafecore-contact-page__grid">
		<div class="cafecore-contact-page__details">
			<h3 class="cafecore-contact-page__subtitle"><?php esc_html_e( 'Come by or call', 'cafepresso' ); ?></h3>

			<address class="cafecore-contact-page__address">
				<?php if ( '' !== (string) $business['address'] ) : ?>
					<?php echo nl2br( esc_html( (string) $business['address'] ) ); ?>
				<?php endif; ?>
			</address>

			<ul class="cafecore-contact-page__list" role="list">
				<?php if ( '' !== $cafecore_digits ) : ?>
					<li>
						<a href="tel:<?php echo esc_attr( $cafecore_digits ); ?>" dir="ltr">
							<?php echo esc_html( (string) $business['phone'] ); ?>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( '' !== (string) $business['email'] ) : ?>
					<li>
						<a href="mailto:<?php echo esc_attr( (string) $business['email'] ); ?>">
							<?php echo esc_html( (string) $business['email'] ); ?>
						</a>
					</li>
				<?php endif; ?>

				<?php if ( '' !== $cafecore_wa ) : ?>
					<li>
						<a href="https://wa.me/<?php echo esc_attr( $cafecore_wa ); ?>" rel="noopener nofollow" target="_blank">
							<?php esc_html_e( 'Message us on WhatsApp', 'cafepresso' ); ?>
						</a>
					</li>
				<?php endif; ?>
			</ul>

			<?php if ( $social ) : ?>
				<ul class="cafecore-contact-page__social" role="list">
					<?php foreach ( $social as $cafecore_network => $cafecore_url ) : ?>
						<?php if ( '' === (string) $cafecore_url ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<li>
							<a href="<?php echo esc_url( (string) $cafecore_url ); ?>" rel="noopener nofollow" target="_blank">
								<?php echo esc_html( ucfirst( (string) $cafecore_network ) ); ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h3 class="cafecore-contact-page__subtitle"><?php esc_html_e( 'Opening hours', 'cafepresso' ); ?></h3>
			<dl class="cafecore-hours cafecore-contact-page__hours">
				<?php foreach ( $hours as $cafecore_day ) : ?>
					<?php $cafecore_row_class = 'cafecore-hours__row' . ( $cafecore_day['closed'] ? ' is-closed' : '' ); ?>
					<div class="<?php echo esc_attr( $cafecore_row_class ); ?>">
						<dt class="cafecore-hours__day"><?php echo esc_html( (string) $cafecore_day['label'] ); ?></dt>
						<dd class="cafecore-hours__time" dir="ltr">
							<?php
							$cafecore_time = $cafecore_day['closed']
								? esc_html__( 'Closed', 'cafepresso' )
								: esc_html( (string) $cafecore_day['open'] ) . ' – ' . esc_html( (string) $cafecore_day['close'] );

							echo esc_html( $cafecore_time );
							?>
						</dd>
					</div>
				<?php endforeach; ?>
			</dl>
		</div>

		<div class="cafecore-contact-page__form-wrap">
			<h3 class="cafecore-contact-page__subtitle"><?php esc_html_e( 'Send a message', 'cafepresso' ); ?></h3>

			<?php if ( $sent ) : ?>
				<div class="cafecore-alert cafecore-alert--success" role="status">
					<?php esc_html_e( 'Thanks — your message is on its way. We reply during opening hours.', 'cafepresso' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( 'fields' === (string) $error ) : ?>
				<div class="cafecore-alert cafecore-alert--error" role="alert">
					<?php esc_html_e( 'Please add your name and a message.', 'cafepresso' ); ?>
				</div>
			<?php elseif ( '' !== (string) $error ) : ?>
				<div class="cafecore-alert cafecore-alert--error" role="alert">
					<?php esc_html_e( 'That message could not be sent. Please call us instead.', 'cafepresso' ); ?>
				</div>
			<?php endif; ?>

			<form class="cafecore-form cafecore-contact-page__form" method="post" action="<?php echo esc_url( (string) $action ); ?>" novalidate>
				<input type="hidden" name="action" value="<?php echo esc_attr( \CafePresso\CafeCore\Frontend\Contact::ACTION ); ?>" />
				<?php wp_nonce_field( (string) $nonce ); ?>

				<p class="cafecore-field">
					<label for="cafecore-contact-name"><?php esc_html_e( 'Your name', 'cafepresso' ); ?></label>
					<input type="text" id="cafecore-contact-name" name="cafecore_name" required autocomplete="name" />
				</p>

				<p class="cafecore-field">
					<label for="cafecore-contact-email"><?php esc_html_e( 'Email or phone (optional)', 'cafepresso' ); ?></label>
					<input type="text" id="cafecore-contact-email" name="cafecore_email" inputmode="email" autocomplete="email" />
				</p>

				<p class="cafecore-field">
					<label for="cafecore-contact-message"><?php esc_html_e( 'Message', 'cafepresso' ); ?></label>
					<textarea id="cafecore-contact-message" name="cafecore_message" rows="6" required></textarea>
				</p>

				<?php // Honeypot: hidden from people, irresistible to bots. ?>
				<p class="cafecore-hp" aria-hidden="true">
					<label for="cafecore-website"><?php esc_html_e( 'Leave this field empty', 'cafepresso' ); ?></label>
					<input type="text" id="cafecore-website" name="cafecore_website" tabindex="-1" autocomplete="off" />
				</p>

				<p class="cafecore-form__actions">
					<button type="submit" class="cafecore-button"><?php esc_html_e( 'Send message', 'cafepresso' ); ?></button>
				</p>
			</form>
		</div>
	</div>
</section>
