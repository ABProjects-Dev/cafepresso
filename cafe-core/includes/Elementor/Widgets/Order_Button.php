<?php
/**
 * Order button widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Frontend\Checkout;
use CafePress\CafeCore\Frontend\Menu;
use CafePress\CafeCore\Helpers\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Order online" — the menu page, the cart, or nothing, in that order of honesty.
 */
final class Order_Button extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-order-button';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Order button', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-cart';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'order', 'cart', 'buy', 'button', 'checkout' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Button', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'label',
			array(
				'label'   => __( 'Label', 'cafe-core' ),
				'type'    => 'text',
				'default' => __( 'Order online', 'cafe-core' ),
			)
		);

		$this->add_control(
			'target',
			array(
				'label'   => __( 'Opens', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'menu',
				'options' => array(
					'menu'   => __( 'The menu', 'cafe-core' ),
					'cart'   => __( 'The current order', 'cafe-core' ),
					'custom' => __( 'A custom link', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'custom_url',
			array(
				'label'     => __( 'Custom link', 'cafe-core' ),
				'type'      => 'url',
				'condition' => array( 'target' => 'custom' ),
			)
		);

		$this->add_control(
			'note',
			array(
				'label'       => __( 'Line under the button', 'cafe-core' ),
				'type'        => 'text',
				'default'     => '',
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
		$label    = isset( $settings['label'] ) && '' !== (string) $settings['label']
			? (string) $settings['label']
			: __( 'Order online', 'cafe-core' );

		$target = isset( $settings['target'] ) ? (string) $settings['target'] : 'menu';
		$url    = '';
		$open   = Menu::ordering_available();

		if ( $open ) {
			if ( 'cart' === $target ) {
				$url = Checkout::page_url();
			} elseif ( 'custom' === $target ) {
				$url = isset( $settings['custom_url']['url'] ) ? (string) $settings['custom_url']['url'] : '';
			} else {
				$url = Pages::url( 'menu' );
			}
		}

		// Ordering off: point at the menu anyway, so the guest can still read it.
		if ( '' === $url ) {
			$url = Pages::url( 'menu' );
		}

		$buttons = array();

		if ( '' !== $url ) {
			$buttons[] = array(
				'label'    => $label,
				'url'      => $url,
				'style'    => 'primary',
				'external' => false,
			);
		}

		$this->render_template(
			'elementor/buttons.php',
			array(
				'buttons' => $buttons,
				'heading' => $this->heading_data( $settings ),
				'align'   => 'start',
				'note'    => isset( $settings['note'] ) ? (string) $settings['note'] : '',
			)
		);
	}
}
