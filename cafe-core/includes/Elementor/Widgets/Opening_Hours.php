<?php
/**
 * Opening hours widget.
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
 * The week, with an honest "open now" line.
 */
final class Opening_Hours extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-hours';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Opening hours', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-clock-o';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'hours', 'open', 'closed', 'schedule', 'time' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls( __( 'Opening hours', 'cafe-core' ) );

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Content', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'show_status',
			array(
				'label'        => __( 'Show “open until …”', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
				'description'  => __( 'The line follows the site timezone and today’s special hours.', 'cafe-core' ),
			)
		);

		$this->add_control(
			'show_today',
			array(
				'label'        => __( 'Highlight today', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'collapse',
			array(
				'label'        => __( 'Short day names', 'cafe-core' ),
				'type'         => 'switcher',
				'return_value' => 'yes',
				'description'  => __( 'Useful in a narrow column or a footer.', 'cafe-core' ),
			)
		);

		$this->add_control(
			'today_label',
			array(
				'label'       => __( 'Today badge', 'cafe-core' ),
				'type'        => 'text',
				'default'     => __( 'Today', 'cafe-core' ),
				'label_block' => true,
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
			'elementor/hours.php',
			array(
				'hours'       => Data::hours(),
				'heading'     => $this->heading_data( $settings ),
				'show_status' => ! isset( $settings['show_status'] ) || 'yes' === $settings['show_status'],
				'show_today'  => ! isset( $settings['show_today'] ) || 'yes' === $settings['show_today'],
				'collapse'    => isset( $settings['collapse'] ) && 'yes' === $settings['collapse'],
				'today_label' => isset( $settings['today_label'] ) ? (string) $settings['today_label'] : __( 'Today', 'cafe-core' ),
			)
		);
	}
}
