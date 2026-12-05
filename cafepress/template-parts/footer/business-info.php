<?php
/**
 * Business contact block used in the footer.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafepress_info = cafepress_business();
?>
<ul class="cp-business-info">
	<?php if ( '' !== $cafepress_info['address'] ) : ?>
		<li class="cp-business-info__item cp-business-info__item--address">
			<span class="screen-reader-text"><?php esc_html_e( 'Address', 'cafepress' ); ?>: </span>
			<?php echo esc_html( $cafepress_info['address'] ); ?>
		</li>
	<?php endif; ?>

	<?php if ( '' !== $cafepress_info['phone'] ) : ?>
		<li class="cp-business-info__item cp-business-info__item--phone">
			<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $cafepress_info['phone'] ) ); ?>" dir="ltr">
				<?php echo esc_html( $cafepress_info['phone'] ); ?>
			</a>
		</li>
	<?php endif; ?>

	<?php if ( '' !== $cafepress_info['email'] ) : ?>
		<li class="cp-business-info__item cp-business-info__item--email">
			<a href="<?php echo esc_url( 'mailto:' . $cafepress_info['email'] ); ?>" dir="ltr">
				<?php echo esc_html( $cafepress_info['email'] ); ?>
			</a>
		</li>
	<?php endif; ?>

	<?php
	$cafepress_wa = cafepress_whatsapp_url();
	if ( '' !== $cafepress_wa ) :
		?>
		<li class="cp-business-info__item cp-business-info__item--whatsapp">
			<a href="<?php echo esc_url( $cafepress_wa ); ?>" target="_blank" rel="noopener nofollow">
				<?php esc_html_e( 'WhatsApp', 'cafepress' ); ?>
			</a>
		</li>
	<?php endif; ?>
</ul>
