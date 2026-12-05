<?php
/**
 * Business card widget.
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
 * Name, contact details and social profiles, from the settings screen.
 */
final class Business_Card extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-business';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Business card', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-address-card';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'contact', 'address', 'phone', 'card', 'social' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'What to show', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'stacked',
				'options' => array(
					'stacked' => __( 'Stacked', 'cafe-core' ),
					'inline'  => __( 'Inline', 'cafe-core' ),
				),
			)
		);

		foreach ( array(
			'show_logo'    => __( 'Logo', 'cafe-core' ),
			'show_phone'   => __( 'Phone', 'cafe-core' ),
			'show_email'   => __( 'Email', 'cafe-core' ),
			'show_address' => __( 'Address', 'cafe-core' ),
			'show_social'  => __( 'Social profiles', 'cafe-core' ),
		) as $key => $label ) {
			$this->add_control(
				$key,
				array(
					'label'        => $label,
					'type'         => 'switcher',
					'default'      => 'yes',
					'return_value' => 'yes',
				)
			);
		}

		$this->add_control(
			'show_map',
			array(
				'label'        => __( 'Map link', 'cafe-core' ),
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

		$this->render_template(
			'elementor/business.php',
			array(
				'business'     => Data::business(),
				'heading'      => $this->heading_data( $settings ),
				'layout'       => isset( $settings['layout'] ) && 'inline' === $settings['layout'] ? 'inline' : 'stacked',
				'show_logo'    => ! isset( $settings['show_logo'] ) || 'yes' === $settings['show_logo'],
				'show_phone'   => ! isset( $settings['show_phone'] ) || 'yes' === $settings['show_phone'],
				'show_email'   => ! isset( $settings['show_email'] ) || 'yes' === $settings['show_email'],
				'show_address' => ! isset( $settings['show_address'] ) || 'yes' === $settings['show_address'],
				'show_map'     => ! isset( $settings['show_map'] ) || 'yes' === $settings['show_map'],
				'show_social'  => ! isset( $settings['show_social'] ) || 'yes' === $settings['show_social'],
				'labels'       => array(
					'phone'   => __( 'Phone', 'cafe-core' ),
					'email'   => __( 'Email', 'cafe-core' ),
					'address' => __( 'Address', 'cafe-core' ),
					'map'     => __( 'Open in maps', 'cafe-core' ),
					'social'  => __( 'Find us on', 'cafe-core' ),
				),
			)
		);
	}
}
