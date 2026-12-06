<?php
/**
 * Social links widget.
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
		return __( 'Social links', 'cafepresso' );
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
				'label' => __( 'Links', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'inline',
				'options' => array(
					'inline'  => __( 'In a row', 'cafepresso' ),
					'stacked' => __( 'In a list', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'label',
			array(
				'label'       => __( 'Accessible label', 'cafepresso' ),
				'type'        => 'text',
				'default'     => __( 'Follow us', 'cafepresso' ),
				'label_block' => true,
				'description' => __( 'Read by screen readers to announce what the list is.', 'cafepresso' ),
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
					: __( 'Follow us', 'cafepresso' ),
			)
		);
	}
}
