<?php
/**
 * Gallery widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Elementor\BaseWidget;
use CafePresso\CafeCore\Elementor\Assets;
use CafePresso\CafeCore\Elementor\Data;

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
		return __( 'Photo gallery', 'cafepresso' );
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
				'label' => __( 'Photos', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'gallery',
			array(
				'label'   => __( 'Choose photos', 'cafepresso' ),
				'type'    => 'gallery',
				'default' => array(),
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'   => __( 'Columns', 'cafepresso' ),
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
				'label'   => __( 'Shape', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'square',
				'options' => array(
					'square'    => __( 'Square', 'cafepresso' ),
					'landscape' => __( 'Landscape', 'cafepresso' ),
					'portrait'  => __( 'Portrait', 'cafepresso' ),
					'auto'      => __( 'Original', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'lightbox',
			array(
				'label'        => __( 'Open in a lightbox', 'cafepresso' ),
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
		return Data::ids( (array) \CafePresso\CafeCore\Core\Settings::get( 'general.gallery', array() ) );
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
			$this->render_empty( __( 'Add photos in the widget settings, or in CafePresso → General.', 'cafepresso' ) );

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
