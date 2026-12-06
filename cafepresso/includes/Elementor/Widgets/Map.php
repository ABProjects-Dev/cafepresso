<?php
/**
 * Map widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Elementor\BaseWidget;
use CafePresso\CafeCore\Elementor\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An address card that opens the guest's own maps app.
 */
final class Map extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-map';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Location', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-google-maps';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'map', 'location', 'address', 'directions', 'find us' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Content', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'label',
			array(
				'label'   => __( 'Link label', 'cafepresso' ),
				'type'    => 'text',
				'default' => __( 'Get directions', 'cafepresso' ),
			)
		);

		$this->add_control(
			'show_address',
			array(
				'label'        => __( 'Show the address', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'height',
			array(
				'label'   => __( 'Height', 'cafepresso' ),
				'type'    => 'slider',
				'range'   => array(
					'px' => array(
						'min' => 120,
						'max' => 600,
					),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 220,
				),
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
		$height   = isset( $settings['height']['size'] ) ? (int) $settings['height']['size'] : 220;

		$this->render_template(
			'elementor/map.php',
			array(
				'business'     => Data::business(),
				'heading'      => $this->heading_data( $settings ),
				'height'       => $height,
				'label'        => isset( $settings['label'] ) && '' !== (string) $settings['label'] ? (string) $settings['label'] : __( 'Get directions', 'cafepresso' ),
				'show_address' => ! isset( $settings['show_address'] ) || 'yes' === $settings['show_address'],
			)
		);
	}
}
