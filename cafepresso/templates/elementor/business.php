<?php
/**
 * Business card: logo, name, tagline, phone, address, socials.
 *
 * Uses an address element and tel:/mailto:/geo: links rather than JavaScript: on a
 * phone a tap on the address should open the guest's maps app, and that works with
 * no script at all.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $business    Data::business().
 * @var array               $heading     Heading data.
 * @var bool                $show_logo   Logo.
 * @var bool                $show_phone  Phone.
 * @var bool                $show_email  Email.
 * @var bool                $show_address Address.
 * @var bool                $show_map    Map link.
 * @var bool                $show_social Socials.
 * @var string              $layout      stacked|inline.
 * @var array<string,string> $labels     Labels.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_digits = (string) preg_replace( '/[^0-9+]/', '', (string) $business['phone'] );
?>
<div class="cafecore cafecore-widget cafecore-widget--business cafecore-business cafecore-business--<?php echo esc_attr( (string) $layout ); ?>">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( $show_logo && '' !== (string) $business['logo']['url'] ) : ?>
		<img class="cafecore-business__logo"
			src="<?php echo esc_url( (string) $business['logo']['url'] ); ?>"
			alt="<?php echo esc_attr( (string) $business['logo']['alt'] ); ?>"
			loading="lazy" decoding="async">
	<?php endif; ?>

	<?php if ( '' !== (string) $business['name'] ) : ?>
		<p class="cafecore-business__name"><?php echo esc_html( (string) $business['name'] ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== (string) $business['tagline'] ) : ?>
		<p class="cafecore-business__tagline"><?php echo esc_html( (string) $business['tagline'] ); ?></p>
	<?php endif; ?>

	<address class="cafecore-business__details">
		<?php if ( $show_phone && '' !== $cafecore_digits ) : ?>
			<p class="cafecore-business__row">
				<span class="cafecore-label"><?php echo esc_html( (string) $labels['phone'] ); ?></span>
				<a href="tel:<?php echo esc_attr( $cafecore_digits ); ?>"><span dir="ltr"><?php echo esc_html( (string) $business['phone'] ); ?></span></a>
			</p>
		<?php endif; ?>

		<?php if ( $show_email && '' !== (string) $business['email'] ) : ?>
			<p class="cafecore-business__row">
				<span class="cafecore-label"><?php echo esc_html( (string) $labels['email'] ); ?></span>
				<a href="mailto:<?php echo esc_attr( (string) $business['email'] ); ?>"><span dir="ltr"><?php echo esc_html( (string) $business['email'] ); ?></span></a>
			</p>
		<?php endif; ?>

		<?php if ( $show_address && '' !== (string) $business['address'] ) : ?>
			<p class="cafecore-business__row">
				<span class="cafecore-label"><?php echo esc_html( (string) $labels['address'] ); ?></span>
				<span class="cafecore-business__address"><?php echo esc_html( (string) $business['address'] ); ?></span>
			</p>
		<?php endif; ?>

		<?php if ( $show_map && '' !== (string) $business['map_url'] ) : ?>
			<p class="cafecore-business__row">
				<a class="cafecore-button cafecore-button--ghost" href="<?php echo esc_url( (string) $business['map_url'] ); ?>" rel="noopener nofollow" target="_blank">
					<?php echo esc_html( (string) $labels['map'] ); ?>
				</a>
			</p>
		<?php endif; ?>
	</address>

	<?php if ( $show_social && ! empty( $business['social'] ) ) : ?>
		<ul class="cafecore-business__social" role="list" aria-label="<?php echo esc_attr( (string) $labels['social'] ); ?>">
			<?php foreach ( (array) $business['social'] as $cafecore_link ) : ?>
				<li>
					<a class="cafecore-business__social-link cafecore-business__social-link--<?php echo esc_attr( (string) $cafecore_link['key'] ); ?>"
						href="<?php echo esc_url( (string) $cafecore_link['url'] ); ?>"
						rel="noopener nofollow me"
						target="_blank">
						<?php echo esc_html( (string) $cafecore_link['label'] ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
