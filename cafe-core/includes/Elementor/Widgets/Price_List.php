<?php
/**
 * Price list widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Elementor\Data;
use CafePress\CafeCore\Products\PriceResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A hand-typed two-column price list.
 *
 * Not a substitute for the menu: this is for the things that are not products — a
 * "today's specials" board, a cake pre-order card, a list the owner prints. Using the
 * repeater instead of products keeps it out of stock checks and out of the cart, which
 * is exactly right for a card that says "ask at the counter".
 */
final class Price_List extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-price-list';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Price list', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-price-list';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'price', 'list', 'specials', 'card', 'menu', 'prices' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Rows', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'title',
			array(
				'label'       => __( 'Name', 'cafe-core' ),
				'type'        => 'text',
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'       => __( 'Description', 'cafe-core' ),
				'type'        => 'textarea',
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'price',
			array(
				'label'   => __( 'Price', 'cafe-core' ),
				'type'    => 'number',
				'default' => 0,
				'min'     => 0,
				'step'    => 0.5,
			)
		);

		$repeater->add_control(
			'note',
			array(
				'label'       => __( 'Note', 'cafe-core' ),
				'type'        => 'text',
				'description' => __( 'Optional, e.g. "vegan" or "for two".', 'cafe-core' ),
			)
		);

		$this->add_control(
			'rows',
			array(
				'label'       => __( 'Rows', 'cafe-core' ),
				'type'        => 'repeater',
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ title }}}',
			)
		);

		$this->add_control(
			'show_description',
			array(
				'label'        => __( 'Show descriptions', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_note',
			array(
				'label'        => __( 'Show notes', 'cafe-core' ),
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
		$rows     = isset( $settings['rows'] ) && is_array( $settings['rows'] ) ? $settings['rows'] : array();
		$rows     = Data::price_rows( $rows );

		$this->render_template(
			'elementor/price-list.php',
			array(
				'rows'             => $rows,
				'heading'          => $this->heading_data( $settings ),
				'show_description' => ! isset( $settings['show_description'] ) || 'yes' === $settings['show_description'],
				'show_note'        => ! isset( $settings['show_note'] ) || 'yes' === $settings['show_note'],
				'currency'         => PriceResolver::currency(),
			)
		);
	}
}
