<?php
/**
 * Hero widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Elementor\BaseWidget;
use CafePresso\CafeCore\Elementor\Data;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Reservations\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The top-of-page banner: one image, one sentence, at most two buttons.
 *
 * The heading is a real `<h1>`/`<h2>` and the image is an `<img>` with alt text, so the
 * banner is still a banner when the stylesheet fails, when the reader uses a screen
 * reader, or when the images are blocked.
 */
final class Hero extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-hero';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Hero banner', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-image-box';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'hero', 'banner', 'header', 'cover', 'top' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls( (string) Settings::get( 'general.business_name', '' ) );

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Banner', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'text',
			array(
				'label'       => __( 'Text', 'cafepresso' ),
				'type'        => 'textarea',
				'default'     => (string) Settings::get( 'general.tagline', '' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'image',
			array(
				'label'       => __( 'Background photo', 'cafepresso' ),
				'type'        => 'media',
				'media_types' => array( 'image' ),
			)
		);

		$this->add_control(
			'primary_label',
			array(
				'label'   => __( 'First button', 'cafepresso' ),
				'type'    => 'text',
				'default' => __( 'Book a table', 'cafepresso' ),
			)
		);

		$this->add_control(
			'secondary_label',
			array(
				'label'       => __( 'Second button', 'cafepresso' ),
				'type'        => 'text',
				'default'     => __( 'See the menu', 'cafepresso' ),
				'description' => __( 'Leave empty for one button only.', 'cafepresso' ),
			)
		);

		$this->add_control(
			'alt',
			array(
				'label'       => __( 'Image description', 'cafepresso' ),
				'type'        => 'text',
				'description' => __( 'What the photo shows, for guests who cannot see it. Leave empty only if the photo is decoration.', 'cafepresso' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'align',
			array(
				'label'   => __( 'Alignment', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'start',
				'options' => array(
					'start'  => __( 'Start', 'cafepresso' ),
					'center' => __( 'Center', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'overlay',
			array(
				'label'   => __( 'Readability overlay', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'dark',
				'options' => array(
					'none'  => __( 'None', 'cafepresso' ),
					'dark'  => __( 'Dark', 'cafepresso' ),
					'light' => __( 'Light', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'min_height',
			array(
				'label'   => __( 'Minimum height', 'cafepresso' ),
				'type'    => 'slider',
				'range'   => array(
					'px' => array(
						'min' => 160,
						'max' => 900,
					),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 420,
				),
			)
		);

		$this->end_controls_section();

		$this->add_shared_style_controls();
	}

	/**
	 * Resolves the chosen media control into the shape the template wants.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array{url:string,alt:string,width:int,height:int}
	 */
	private function image( array $settings ): array {
		$url = '';
		$id  = 0;

		if ( isset( $settings['image']['url'] ) ) {
			$url = Sanitizer::url( $settings['image']['url'] );
		}

		if ( isset( $settings['image']['id'] ) ) {
			$id = (int) $settings['image']['id'];
		}

		// Elementor's dynamic tag may hand back only an id.
		if ( '' === $url && $id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = (string) wp_get_attachment_image_url( $id, 'full' );
		}

		$chosen = isset( $settings['alt'] ) ? (string) $settings['alt'] : '';
		$alt    = '';

		if ( '' !== $chosen ) {
			$alt = $chosen;
		} elseif ( $id > 0 && function_exists( 'get_post_meta' ) ) {
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}

		return array(
			'url'    => $url,
			'alt'    => $alt,
			'width'  => isset( $settings['image']['width'] ) ? (int) $settings['image']['width'] : 0,
			'height' => isset( $settings['image']['height'] ) ? (int) $settings['image']['height'] : 0,
		);
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$buttons  = array();

		$primary = isset( $settings['primary_label'] ) ? trim( (string) $settings['primary_label'] ) : '';
		$booking = Pages::url( 'reservations' );

		if ( '' !== $primary && Rules::enabled() && '' !== $booking ) {
			$buttons[] = array(
				'label'    => $primary,
				'url'      => $booking,
				'style'    => 'primary',
				'external' => false,
			);
		}

		$secondary = isset( $settings['secondary_label'] ) ? trim( (string) $settings['secondary_label'] ) : '';
		$menu      = Pages::url( 'menu' );

		if ( '' !== $secondary && '' !== $menu ) {
			$buttons[] = array(
				'label'    => $secondary,
				'url'      => $menu,
				'style'    => 'ghost',
				'external' => false,
			);
		}

		$this->render_template(
			'elementor/hero.php',
			array(
				'heading'    => $this->heading_data( $settings ),
				'text'       => isset( $settings['text'] ) ? (string) $settings['text'] : '',
				'image'      => $this->image( $settings ),
				'buttons'    => $buttons,
				'align'      => isset( $settings['align'] ) && 'center' === $settings['align'] ? 'center' : 'start',
				'overlay'    => isset( $settings['overlay'] ) ? (string) $settings['overlay'] : 'dark',
				'min_height' => isset( $settings['min_height']['size'] ) ? (int) $settings['min_height']['size'] : 420,
			)
		);
	}
}
