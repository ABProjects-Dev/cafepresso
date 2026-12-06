<?php
/**
 * Opening hours widget.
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
		return __( 'Opening hours', 'cafepresso' );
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
		$this->add_heading_controls( __( 'Opening hours', 'cafepresso' ) );

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Content', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'show_status',
			array(
				'label'        => __( 'Show “open until …”', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
				'description'  => __( 'The line follows the site timezone and today’s special hours.', 'cafepresso' ),
			)
		);

		$this->add_control(
			'show_today',
			array(
				'label'        => __( 'Highlight today', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'collapse',
			array(
				'label'        => __( 'Short day names', 'cafepresso' ),
				'type'         => 'switcher',
				'return_value' => 'yes',
				'description'  => __( 'Useful in a narrow column or a footer.', 'cafepresso' ),
			)
		);

		$this->add_control(
			'today_label',
			array(
				'label'       => __( 'Today badge', 'cafepresso' ),
				'type'        => 'text',
				'default'     => __( 'Today', 'cafepresso' ),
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
				'today_label' => isset( $settings['today_label'] ) ? (string) $settings['today_label'] : __( 'Today', 'cafepresso' ),
			)
		);
	}
}
