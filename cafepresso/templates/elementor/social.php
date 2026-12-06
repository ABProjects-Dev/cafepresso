<?php
/**
 * Social links.
 *
 * Plain text labels instead of imported brand icons: no icon font to load, no
 * trademark artwork to ship, and each link is readable as a word.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array{key:string,label:string,url:string}> $links Links.
 * @var array  $heading Heading data.
 * @var string $layout  inline|stacked.
 * @var string $label   Accessible list label.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<nav class="cafecore cafecore-widget cafecore-widget--social cafecore-social cafecore-social--<?php echo esc_attr( (string) $layout ); ?>"
	aria-label="<?php echo esc_attr( (string) $label ); ?>">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( ! $links ) : ?>
		<?php
		if ( isset( $widget ) && is_object( $widget ) && method_exists( $widget, 'render_empty' ) ) {
			$widget->render_empty( __( 'Add your profiles in CafePresso → Business info → Social.', 'cafepresso' ) );
		}
		?>
	<?php else : ?>
		<ul class="cafecore-social__list" role="list">
			<?php foreach ( $links as $cafecore_link ) : ?>
				<li class="cafecore-social__item">
					<a class="cafecore-social__link cafecore-social__link--<?php echo esc_attr( (string) $cafecore_link['key'] ); ?>"
						href="<?php echo esc_url( (string) $cafecore_link['url'] ); ?>"
						rel="noopener nofollow me"
						target="_blank">
						<?php echo esc_html( (string) $cafecore_link['label'] ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</nav>
