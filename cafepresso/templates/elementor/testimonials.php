<?php
/**
 * Testimonials.
 *
 * Quotes are marked up with <blockquote> and <cite> rather than styled divs: a
 * review is a quotation, and the markup says so. A rating is rendered as text plus
 * an aria-label, never as five unlabelled stars.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array{quote:string,name:string,role:string,rating:int}> $testimonials Rows.
 * @var array  $heading Heading data.
 * @var string $layout  grid|carousel.
 * @var bool   $show_rating Whether to show the stars.
 * @var string $rating_label Accessible label for the rating.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cafecore cafecore-widget cafecore-widget--testimonials cafecore-testimonials cafecore-testimonials--<?php echo esc_attr( (string) $layout ); ?>">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( ! $testimonials ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( __( 'Add a quote in the widget settings.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
		<ul class="cafecore-testimonials__list" role="list">
			<?php foreach ( $testimonials as $cafecore_quote ) : ?>
				<li class="cafecore-testimonials__item">
					<figure>
						<blockquote class="cafecore-testimonials__quote">
							<p><?php echo esc_html( (string) $cafecore_quote['quote'] ); ?></p>
						</blockquote>
						<figcaption class="cafecore-testimonials__author">
							<?php if ( '' !== (string) $cafecore_quote['name'] ) : ?>
								<cite class="cafecore-testimonials__name"><?php echo esc_html( (string) $cafecore_quote['name'] ); ?></cite>
							<?php endif; ?>
							<?php if ( '' !== (string) $cafecore_quote['role'] ) : ?>
								<span class="cafecore-testimonials__role"><?php echo esc_html( (string) $cafecore_quote['role'] ); ?></span>
							<?php endif; ?>
							<?php if ( $show_rating && (int) $cafecore_quote['rating'] > 0 ) : ?>
								<span class="cafecore-testimonials__rating"
									role="img"
									aria-label="<?php echo esc_attr( sprintf( /* translators: %d: number of stars. */ _n( '%d star out of 5', '%d stars out of 5', (int) $cafecore_quote['rating'], 'cafepresso' ), (int) $cafecore_quote['rating'] ) ); ?>">
									<?php
									// Five glyphs, the filled ones first: readable as text if the
									// font is missing, and the label above carries the meaning.
									echo esc_html( str_repeat( '★', (int) $cafecore_quote['rating'] ) . str_repeat( '☆', 5 - (int) $cafecore_quote['rating'] ) );
									?>
								</span>
							<?php endif; ?>
						</figcaption>
					</figure>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
