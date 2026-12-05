<?php
/**
 * Front page.
 *
 * When the page is built with Elementor or the block editor, its content is
 * rendered as-is. Otherwise a theme-provided hero + intro is shown, so a fresh
 * install never looks broken.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$cafepress_core = cafepress_core();
?>
<main id="cp-content" class="cp-main cp-main--flush">
	<?php if ( is_home() && ! is_front_page() ) : ?>
		<div class="cp-container"><h1><?php single_post_title(); ?></h1></div>
	<?php endif; ?>

	<?php
	if ( have_posts() ) :
		while ( have_posts() ) :
			the_post();

			$cafepress_has_content = '' !== trim( (string) get_the_content() );

			if ( $cafepress_has_content || cafepress_is_elementor_page() ) :
				?>
				<article <?php post_class( 'cp-front' ); ?>>
					<div class="cp-entry-content cp-container">
						<?php the_content(); ?>
					</div>
				</article>
				<?php
			else :
				?>
				<section class="cp-hero" <?php echo has_post_thumbnail() ? 'style="background-image:url(' . esc_url( (string) get_the_post_thumbnail_url( null, 'cafepress-wide' ) ) . ')"' : ''; ?>>
					<div class="cp-container">
						<h1 class="cp-hero__title"><?php echo esc_html( $cafepress_core['business']['name'] ); ?></h1>
						<?php if ( '' !== $cafepress_core['business']['tagline'] ) : ?>
							<p class="cp-hero__subtitle"><?php echo esc_html( $cafepress_core['business']['tagline'] ); ?></p>
						<?php endif; ?>

						<p class="cp-hero__actions">
							<?php if ( '' !== $cafepress_core['menu_url'] ) : ?>
								<a class="cp-button" href="<?php echo esc_url( (string) $cafepress_core['menu_url'] ); ?>">
									<?php esc_html_e( 'Browse the menu', 'cafepress' ); ?>
								</a>
							<?php endif; ?>

							<?php if ( '' !== $cafepress_core['reservations'] ) : ?>
								<a class="cp-button cp-button--ghost" href="<?php echo esc_url( (string) $cafepress_core['reservations'] ); ?>">
									<?php esc_html_e( 'Reserve a table', 'cafepress' ); ?>
								</a>
							<?php endif; ?>
						</p>
					</div>
				</section>

				<?php
				/*
				 * Three sections, each rendered only when it has data: featured
				 * items from the plugin's menu, the week's hours, and the
				 * reservation call to action. They are template parts, so a child
				 * theme can replace one without touching this file.
				 */
				$cafepress_sections = array(
					'featured'        => array(
						'items'    => cafepress_featured_items(),
						'menu_url' => (string) $cafepress_core['menu_url'],
					),
					'hours'           => array( 'hours' => cafepress_hours() ),
					'reservation-cta' => array(
						'cta'     => cafepress_reservation_cta(),
						'address' => (string) $cafepress_core['business']['address'],
					),
				);

				foreach ( $cafepress_sections as $cafepress_slug => $cafepress_args ) {
					if ( 'featured' === $cafepress_slug && ! $cafepress_args['items'] ) {
						continue;
					}

					if ( 'hours' === $cafepress_slug && ! $cafepress_args['hours'] ) {
						continue;
					}

					if ( 'reservation-cta' === $cafepress_slug && empty( $cafepress_args['cta']['enabled'] ) && '' === (string) $cafepress_args['cta']['phone'] ) {
						continue;
					}

					cafepress_part( 'sections/' . $cafepress_slug, '', $cafepress_args );
				}
				?>
				<?php
			endif;
		endwhile;
	else :
		?>
		<section class="cp-section">
			<div class="cp-container cp-empty-state">
				<h1><?php esc_html_e( 'Publish a page to get started', 'cafepress' ); ?></h1>
				<p><?php esc_html_e( 'Create a page and assign it as the static front page in Settings → Reading.', 'cafepress' ); ?></p>
			</div>
		</section>
	<?php endif; ?>
</main>
<?php
get_footer();
