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

				<section class="cp-section">
					<div class="cp-container">
						<?php cafepress_open_status(); ?>
						<h2 class="cp-section__title"><?php esc_html_e( 'Welcome', 'cafepress' ); ?></h2>
						<p>
							<?php esc_html_e( 'This is the theme\'s starting layout. Add your own sections with the block editor, or design the homepage with Elementor.', 'cafepress' ); ?>
						</p>
					</div>
				</section>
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
