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

<?php
// Social profiles live in Cafe Core's settings; without the plugin there is
// nothing to list and nothing is printed.
$cafepress_social = array();

if ( cafepress_has_core() && class_exists( 'CafePress\\CafeCore\\Core\\Settings' ) ) {
	$cafepress_social = (array) \CafePress\CafeCore\Core\Settings::get( 'contact.social', array() );
}

$cafepress_social = array_filter(
	array_map( 'strval', $cafepress_social ),
	static function ( string $url ): bool {
		return '' !== $url;
	}
);

if ( $cafepress_social ) :
	?>
	<ul class="cp-business-info cp-social" role="list">
		<?php foreach ( $cafepress_social as $cafepress_network => $cafepress_url ) : ?>
			<li class="cp-social__item">
				<a href="<?php echo esc_url( $cafepress_url ); ?>" rel="noopener nofollow" target="_blank">
					<span class="screen-reader-text"><?php echo esc_html( ucfirst( (string) $cafepress_network ) ); ?></span>
					<span aria-hidden="true"><?php echo esc_html( strtoupper( substr( (string) $cafepress_network, 0, 2 ) ) ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
endif;
?>
