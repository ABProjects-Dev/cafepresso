<?php
/**
 * Site footer.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
	</div><!-- #cp-main -->

	<footer id="cp-footer" class="cp-footer" role="contentinfo">
		<div class="cp-container cp-footer__inner">
			<div class="cp-footer__col cp-footer__col--brand">
				<?php cafepress_site_branding(); ?>
				<?php get_template_part( 'template-parts/footer/business-info' ); ?>
			</div>

			<?php if ( is_active_sidebar( 'footer-1' ) ) : ?>
				<div class="cp-footer__col">
					<?php dynamic_sidebar( 'footer-1' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( has_nav_menu( 'footer' ) ) : ?>
				<nav class="cp-footer__col" aria-label="<?php esc_attr_e( 'Footer', 'cafepress' ); ?>">
					<h2 class="cp-footer__title"><?php esc_html_e( 'Links', 'cafepress' ); ?></h2>
					<?php
					wp_nav_menu( array(
						'theme_location' => 'footer',
						'container'      => false,
						'menu_class'     => 'cp-footer__menu',
						'depth'          => 1,
						'fallback_cb'    => false,
					) );
					?>
				</nav>
			<?php endif; ?>
		</div>

		<div class="cp-container cp-footer__bottom">
			<p class="cp-footer__copy">
				<?php
				printf(
					/* translators: 1: current year, 2: site name. */
					esc_html__( '© %1$s %2$s', 'cafepress' ),
					esc_html( (string) wp_date( 'Y' ) ),
					esc_html( (string) get_bloginfo( 'name' ) )
				);
				?>
			</p>
		</div>
	</footer>
</div><!-- #cp-page -->

<?php wp_footer(); ?>
</body>
</html>
