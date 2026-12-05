<?php
/**
 * Social links widget.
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
 * The profiles the owner entered in Business info, as text links.
 */
final class Social_Links extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-social';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Social links', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-social-icons';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'social', 'instagram', 'telegram', 'links', 'follow' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Links', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'inline',
				'options' => array(
					'inline'  => __( 'In a row', 'cafe-core' ),
					'stacked' => __( 'In a list', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'label',
			array(
				'label'       => __( 'Accessible label', 'cafe-core' ),
				'type'        => 'text',
				'default'     => __( 'Follow us', 'cafe-core' ),
				'label_block' => true,
				'description' => __( 'Read by screen readers to announce what the list is.', 'cafe-core' ),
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
			'elementor/social.php',
			array(
				'links'   => Data::social(),
				'heading' => $this->heading_data( $settings ),
				'layout'  => isset( $settings['layout'] ) && 'stacked' === $settings['layout'] ? 'stacked' : 'inline',
				'label'   => isset( $settings['label'] ) && '' !== (string) $settings['label']
					? (string) $settings['label']
					: __( 'Follow us', 'cafe-core' ),
			)
		);
	}
}
