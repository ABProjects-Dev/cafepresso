<?php
/**
 * Category tiles widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Elementor\BaseWidget;
use CafePresso\CafeCore\Elementor\Data;
use CafePresso\CafeCore\Helpers\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The categories as a grid of links into the menu.
 */
final class Categories extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-categories';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Menu categories', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-product-categories';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'categories', 'menu', 'tiles', 'links', 'coffee' );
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
			'layout',
			array(
				'label'   => __( 'Layout', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'grid',
				'options' => array(
					'grid'  => __( 'Tiles', 'cafepresso' ),
					'chips' => __( 'Chips', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'show_count',
			array(
				'label'        => __( 'Show the item count', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_empty',
			array(
				'label'        => __( 'Include empty categories', 'cafepresso' ),
				'type'         => 'switcher',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'link_menu',
			array(
				'label'        => __( 'Link to the menu page', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();

		$this->add_shared_style_controls();
		$this->add_spacing_controls();
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();

		$link = isset( $settings['link_menu'] ) && 'yes' === $settings['link_menu'] ? Pages::url( 'menu' ) : '';

		$this->render_template(
			'elementor/categories.php',
			array(
				'categories' => Data::categories( isset( $settings['show_empty'] ) && 'yes' === $settings['show_empty'] ),
				'heading'    => $this->heading_data( $settings ),
				'layout'     => isset( $settings['layout'] ) && 'chips' === $settings['layout'] ? 'chips' : 'grid',
				'show_count' => ! isset( $settings['show_count'] ) || 'yes' === $settings['show_count'],
				'link_base'  => (string) $link,
			)
		);
	}
}
