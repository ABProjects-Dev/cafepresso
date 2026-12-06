<?php
/**
 * 404 template.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$cafepress_home = cafepress_core();
?>
<main id="cp-content" class="cp-main">
	<div class="cp-container">
		<div class="cp-empty-state">
			<h1><?php esc_html_e( 'Page not found', 'cafepress' ); ?></h1>
			<p><?php esc_html_e( 'The page you were looking for has moved or never existed.', 'cafepress' ); ?></p>

			<p>
				<a class="cp-button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to the homepage', 'cafepress' ); ?></a>
				<?php if ( '' !== $cafepress_home['menu_url'] ) : ?>
					<a class="cp-button cp-button--ghost" href="<?php echo esc_url( (string) $cafepress_home['menu_url'] ); ?>">
						<?php esc_html_e( 'See the menu', 'cafepress' ); ?>
					</a>
				<?php endif; ?>
			</p>

			<?php get_search_form(); ?>
		</div>
	</div>
</main>
<?php
get_footer();
