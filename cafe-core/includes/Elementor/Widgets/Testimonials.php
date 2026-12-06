<?php
/**
 * Testimonials widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Elementor\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guest quotes, entered by hand in the editor.
 *
 * No third-party embed and no fake "live" reviews: the text is exactly what the owner
 * typed, and the widget says nothing about where it came from.
 */
final class Testimonials extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-testimonials';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Testimonials', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-testimonial';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'testimonials', 'reviews', 'quotes', 'guests', 'rating' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Quotes', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'quote',
			array(
				'label'       => __( 'Quote', 'cafe-core' ),
				'type'        => 'textarea',
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'name',
			array(
				'label' => __( 'Name', 'cafe-core' ),
				'type'  => 'text',
			)
		);

		$repeater->add_control(
			'role',
			array(
				'label'       => __( 'Small line under the name', 'cafe-core' ),
				'type'        => 'text',
				'description' => __( 'Optional, e.g. "regular since 2019".', 'cafe-core' ),
			)
		);

		$repeater->add_control(
			'rating',
			array(
				'label' => __( 'Stars (0 to hide)', 'cafe-core' ),
				'type'  => 'number',
				'min'   => 0,
				'max'   => 5,
				'step'  => 1,
			)
		);

		$this->add_control(
			'quotes',
			array(
				'label'       => __( 'Quotes', 'cafe-core' ),
				'type'        => 'repeater',
				'fields'      => $repeater->get_controls(),
				'default'     => array(),
				'title_field' => '{{{ name }}}',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'grid',
				'options' => array(
					'grid'     => __( 'Grid', 'cafe-core' ),
					'carousel' => __( 'Scrolling row', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'        => __( 'Show the stars', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();

		$this->add_shared_style_controls();
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$rows     = isset( $settings['quotes'] ) && is_array( $settings['quotes'] ) ? $settings['quotes'] : array();
		$quotes   = Data::testimonials( $rows );

		if ( array() === $quotes ) {
			$this->render_empty( __( 'Add a quote in the widget settings.', 'cafe-core' ) );

			return;
		}

		$this->render_template(
			'elementor/testimonials.php',
			array(
				'testimonials' => $quotes,
				'heading'      => $this->heading_data( $settings ),
				'layout'       => isset( $settings['layout'] ) && 'carousel' === $settings['layout'] ? 'carousel' : 'grid',
				'show_rating'  => ! isset( $settings['show_rating'] ) || 'yes' === $settings['show_rating'],
				'rating_label' => __( 'Rating', 'cafe-core' ),
			)
		);
	}
}
