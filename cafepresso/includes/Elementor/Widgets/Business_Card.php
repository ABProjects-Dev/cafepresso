<?php
/**
 * Business card widget.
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
		return __( 'Business card', 'cafepresso' );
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
				'label' => __( 'What to show', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'stacked',
				'options' => array(
					'stacked' => __( 'Stacked', 'cafepresso' ),
					'inline'  => __( 'Inline', 'cafepresso' ),
				),
			)
		);

		foreach ( array(
			'show_logo'    => __( 'Logo', 'cafepresso' ),
			'show_phone'   => __( 'Phone', 'cafepresso' ),
			'show_email'   => __( 'Email', 'cafepresso' ),
			'show_address' => __( 'Address', 'cafepresso' ),
			'show_social'  => __( 'Social profiles', 'cafepresso' ),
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
				'label'        => __( 'Map link', 'cafepresso' ),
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
					'phone'   => __( 'Phone', 'cafepresso' ),
					'email'   => __( 'Email', 'cafepresso' ),
					'address' => __( 'Address', 'cafepresso' ),
					'map'     => __( 'Open in maps', 'cafepresso' ),
					'social'  => __( 'Find us on', 'cafepresso' ),
				),
			)
		);
	}
}
