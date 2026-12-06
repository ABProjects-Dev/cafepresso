<?php
/**
 * Public gallery.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Helpers\Media;
use CafePresso\CafeCore\Helpers\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders `[cafecore_gallery]` on the provisioned Gallery page.
 *
 * The grid is a plain list of links to the full-size files, exactly like the
 * Elementor widget: the lightbox is an enhancement layered on top by
 * `elementor.js`, which is also enqueued here. A gallery whose images only work
 * with JavaScript is a gallery that fails for a guest on a train.
 */
final class Gallery {

	const SHORTCODE = 'cafecore_gallery';

	/**
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );

		add_filter( 'cafecore/frontend/assets/needed', array( $this, 'needs_assets' ) );
	}

	/**
	 * The shortcode callback.
	 *
	 * @param array<string,mixed>|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'columns' => '3',
				'heading' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		return $this->render(
			array(
				'images'  => Media::gallery(),
				'columns' => max( 1, min( 4, (int) $atts['columns'] ) ),
				'heading' => (string) $atts['heading'],
			)
		);
	}

	/**
	 * @param array<string,mixed> $data Template data.
	 * @return string
	 */
	public function render( array $data ): string {
		return View::render( 'gallery.php', $data );
	}

	/**
	 * The gallery page needs the widget stylesheet and script too.
	 *
	 * @param bool $needed Current answer.
	 * @return bool
	 */
	public function needs_assets( bool $needed ): bool {
		if ( $needed ) {
			return true;
		}

		if ( ! is_singular() ) {
			return false;
		}

		$post = get_post();

		return $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
	}
}
