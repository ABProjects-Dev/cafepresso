<?php
/**
 * Front page: reserve a table.
 *
 * Shows the booking button when the plugin has reservations on, and falls back to
 * the phone number when it does not — the section is never a button that does
 * nothing.
 *
 * @package CafePress\Theme
 *
 * @var array{url:string,phone:string,whatsapp:string,enabled:bool} $cta Reservation data.
 * @var string                                                      $address Business address.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cta     = isset( $cta ) && is_array( $cta ) ? $cta : array();
$address = isset( $address ) ? (string) $address : '';
$digits  = cafepress_has_core() && class_exists( 'CafePress\\CafeCore\\Helpers\\Sanitizer' )
	? \CafePress\CafeCore\Helpers\Sanitizer::phone( (string) ( $cta['phone'] ?? '' ) )
	: preg_replace( '/[^0-9+]/', '', (string) ( $cta['phone'] ?? '' ) );
?>
<section class="cp-section cp-cta" aria-labelledby="cp-cta-title">
	<div class="cp-container cp-cta__inner">
		<div class="cp-cta__copy">
			<h2 class="cp-section__title" id="cp-cta-title"><?php esc_html_e( 'Save yourself a table', 'cafepress' ); ?></h2>
			<p><?php esc_html_e( 'Fridays fill up. Book in a few seconds — we hold the table for fifteen minutes.', 'cafepress' ); ?></p>

			<?php if ( '' !== $address ) : ?>
				<p class="cp-cta__address"><?php echo esc_html( $address ); ?></p>
			<?php endif; ?>
		</div>

		<p class="cp-cta__actions">
			<?php if ( ! empty( $cta['enabled'] ) ) : ?>
				<a class="cp-button" href="<?php echo esc_url( (string) $cta['url'] ); ?>">
					<?php esc_html_e( 'Reserve a table', 'cafepress' ); ?>
				</a>
			<?php endif; ?>

			<?php if ( '' !== $digits ) : ?>
				<a class="cp-button cp-button--ghost" href="tel:<?php echo esc_attr( $digits ); ?>" dir="ltr">
					<?php echo esc_html( (string) $cta['phone'] ); ?>
				</a>
			<?php endif; ?>
		</p>
	</div>
</section>
