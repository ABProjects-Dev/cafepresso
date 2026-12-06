<?php
/**
 * Gallery widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Elementor\Assets;
use CafePress\CafeCore\Elementor\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A grid of images from the media library.
 *
 * The lightbox is progressive: without JavaScript (or before it loads) each image is a
 * plain link to the full-size file, so the gallery is never a dead end.
 */
final class Gallery extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-gallery';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Photo gallery', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'gallery', 'photos', 'images', 'grid', 'pictures' );
	}

	/**
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( Assets::SCRIPT_HANDLE );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Photos', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'gallery',
			array(
				'label'   => __( 'Choose photos', 'cafe-core' ),
				'type'    => 'gallery',
				'default' => array(),
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'   => __( 'Columns', 'cafe-core' ),
				'type'    => 'select',
				'default' => '3',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'6' => '6',
				),
			)
		);

		$this->add_control(
			'aspect',
			array(
				'label'   => __( 'Shape', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'square',
				'options' => array(
					'square'    => __( 'Square', 'cafe-core' ),
					'landscape' => __( 'Landscape', 'cafe-core' ),
					'portrait'  => __( 'Portrait', 'cafe-core' ),
					'auto'      => __( 'Original', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'lightbox',
			array(
				'label'        => __( 'Open in a lightbox', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();

		$this->add_spacing_controls();
	}

	/**
	 * Normalises the widget's gallery control and Elementor's newer repeater shape.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return int[]
	 */
	private function image_ids( array $settings ): array {
		if ( isset( $settings['gallery'] ) && is_array( $settings['gallery'] ) && array() !== $settings['gallery'] ) {
			return Data::ids( $settings['gallery'] );
		}

		// Fall back to the site-wide gallery so a freshly dropped widget is not empty.
		return Data::ids( (array) \CafePress\CafeCore\Core\Settings::get( 'general.gallery', array() ) );
	}

	/**
	 * The CSS aspect-ratio a shape control maps to.
	 *
	 * A single named ratio per option rather than a free number: the point of the
	 * control is that a row of photos lines up, and `auto` is the opt-out.
	 *
	 * @param string $aspect square|landscape|portrait|auto.
	 * @return string
	 */
	private static function ratio( string $aspect ): string {
		$map = array(
			'square'    => '1 / 1',
			'landscape' => '4 / 3',
			'portrait'  => '3 / 4',
			'auto'      => 'auto',
		);

		return isset( $map[ $aspect ] ) ? $map[ $aspect ] : $map['square'];
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$ids      = $this->image_ids( $settings );
		$images   = Data::images( $ids, 'large' );

		if ( array() === $images ) {
			$this->render_empty( __( 'Add photos in the widget settings, or in CafePress → General.', 'cafe-core' ) );

			return;
		}

		$this->render_template(
			'elementor/gallery.php',
			array(
				'images'   => $images,
				'heading'  => $this->heading_data( $settings ),
				'columns'  => isset( $settings['columns'] ) ? max( 1, min( 6, (int) $settings['columns'] ) ) : 3,
				'ratio'    => self::ratio( isset( $settings['aspect'] ) ? (string) $settings['aspect'] : 'square' ),
				'lightbox' => isset( $settings['lightbox'] ) && 'yes' === $settings['lightbox'],
			)
		);
	}
}
