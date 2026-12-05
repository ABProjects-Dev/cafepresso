<?php
/**
 * QR code widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Helpers\Pages;
use CafePress\CafeCore\QR\Encoder;
use CafePress\CafeCore\QR\QrCode;
use CafePress\CafeCore\QR\Svg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders one of the cafe's stored QR codes, or a code for any URL.
 */
final class Qr_Code extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-qr';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'QR code', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-qrcode';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'qr', 'code', 'menu', 'scan', 'table', 'print' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Code', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'source',
			array(
				'label'   => __( 'Points at', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'menu',
				'options' => array(
					'menu'     => __( 'The menu page', 'cafe-core' ),
					'booking'  => __( 'The booking page', 'cafe-core' ),
					'custom'   => __( 'A custom link', 'cafe-core' ),
					'stored'   => __( 'A code from CafePress → QR codes', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'custom_url',
			array(
				'label'     => __( 'Custom link', 'cafe-core' ),
				'type'      => 'url',
				'condition' => array( 'source' => 'custom' ),
			)
		);

		$this->add_control(
			'token_qr',
			array(
				'label'       => __( 'Code token', 'cafe-core' ),
				'type'        => 'text',
				'description' => __( 'The short token shown in the QR codes screen.', 'cafe-core' ),
				'condition'   => array( 'source' => 'stored' ),
			)
		);

		$this->add_control(
			'caption',
			array(
				'label'       => __( 'Caption', 'cafe-core' ),
				'type'        => 'text',
				'default'     => __( 'Scan for our menu', 'cafe-core' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'show_url',
			array(
				'label'        => __( 'Show the link as text', 'cafe-core' ),
				'type'         => 'switcher',
				'return_value' => 'yes',
				'description'  => __( 'Helps anyone whose camera will not scan, and proves where the code goes.', 'cafe-core' ),
			)
		);

		$this->add_control(
			'size',
			array(
				'label'   => __( 'Size', 'cafe-core' ),
				'type'    => 'slider',
				'range'   => array(
					'px' => array(
						'min' => 64,
						'max' => 480,
					),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 200,
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => __( 'Colours', 'cafe-core' ),
				'tab'   => 'style',
			)
		);

		$this->add_control(
			'fg',
			array(
				'label'   => __( 'Modules', 'cafe-core' ),
				'type'    => 'color',
				'default' => '#000000',
			)
		);

		$this->add_control(
			'bg',
			array(
				'label'   => __( 'Background', 'cafe-core' ),
				'type'    => 'color',
				'default' => '#FFFFFF',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$source   = isset( $settings['source'] ) ? (string) $settings['source'] : 'menu';
		$url      = '';

		if ( 'custom' === $source ) {
			$url = isset( $settings['custom_url']['url'] ) ? (string) $settings['custom_url']['url'] : '';
		} elseif ( 'booking' === $source ) {
			$url = Pages::url( 'reservations' );
		} elseif ( 'stored' === $source ) {
			$token = isset( $settings['token_qr'] ) ? (string) $settings['token_qr'] : '';
			$row   = QrCode::by_token( $token );

			if ( null !== $row ) {
				$url = QrCode::public_url( (string) $row['token'] );
			}
		} else {
			$url = Pages::url( 'menu' );
		}

		if ( '' === $url ) {
			$this->render_empty( __( 'Choose a page, or paste a link in the widget settings.', 'cafe-core' ) );

			return;
		}

		$level  = (string) \CafePress\CafeCore\Core\Settings::get( 'qr.error_level', 'M' );
		$level  = in_array( $level, array( 'L', 'M', 'Q', 'H' ), true ) ? $level : 'M';
		$matrix = Encoder::encode( $url, $level, 1, 4 );

		$svg = Svg::render(
			is_array( $matrix ) ? $matrix : array(),
			array(
				'fg'    => isset( $settings['fg'] ) && '' !== (string) $settings['fg'] ? (string) $settings['fg'] : '#000000',
				'bg'    => isset( $settings['bg'] ) && '' !== (string) $settings['bg'] ? (string) $settings['bg'] : '#FFFFFF',
				'title' => isset( $settings['caption'] ) ? (string) $settings['caption'] : '',
				'class' => 'cafecore-qr-widget__svg',
			)
		);

		$this->render_template(
			'elementor/qr.php',
			array(
				'svg'      => $svg,
				'caption'  => isset( $settings['caption'] ) ? (string) $settings['caption'] : '',
				'url'      => $url,
				'size'     => isset( $settings['size']['size'] ) ? (int) $settings['size']['size'] : 200,
				'show_url' => isset( $settings['show_url'] ) && 'yes' === $settings['show_url'],
			)
		);
	}
}
