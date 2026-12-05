<?php
/**
 * Booking button widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Helpers\Pages;
use CafePress\CafeCore\Helpers\Sanitizer;
use CafePress\CafeCore\Reservations\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A link to the booking page — or, when there is none or booking is closed, a
 * phone/WhatsApp link instead of a dead end.
 */
final class Booking_Button extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-booking-button';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Booking button', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-button';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'booking', 'reserve', 'button', 'call to action', 'table' );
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
				'default' => __( 'Book a table', 'cafe-core' ),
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

		$this->add_control(
			'align',
			array(
				'label'   => __( 'Alignment', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'start',
				'options' => array(
					'start'  => __( 'Start', 'cafe-core' ),
					'center' => __( 'Center', 'cafe-core' ),
					'end'    => __( 'End', 'cafe-core' ),
				),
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
			: __( 'Book a table', 'cafe-core' );

		$buttons = array();
		$page    = Pages::url( 'reservations' );

		if ( Rules::enabled() && '' !== $page ) {
			$buttons[] = array(
				'label'    => $label,
				'url'      => $page,
				'style'    => 'primary',
				'external' => false,
			);
		} else {
			// Booking closed, or no page: a phone is the only honest answer.
			$phone    = (string) \CafePress\CafeCore\Core\Settings::get( 'contact.phone', '' );
			$dialable = Sanitizer::phone( $phone );
			$whatsapp = Sanitizer::whatsapp( \CafePress\CafeCore\Core\Settings::get( 'contact.whatsapp', '' ) );

			if ( '' !== $dialable ) {
				$buttons[] = array(
					'label'    => sprintf(
						/* translators: %s: phone number. */
						__( 'Call %s', 'cafe-core' ),
						$phone
					),
					'url'      => 'tel:' . $dialable,
					'style'    => 'primary',
					'external' => false,
				);
			} elseif ( '' !== $whatsapp ) {
				$buttons[] = array(
					'label'    => __( 'Message us', 'cafe-core' ),
					'url'      => $whatsapp,
					'style'    => 'primary',
					'external' => true,
				);
			}
		}

		$this->render_template(
			'elementor/buttons.php',
			array(
				'buttons' => $buttons,
				'heading' => $this->heading_data( $settings ),
				'align'   => isset( $settings['align'] ) ? (string) $settings['align'] : 'start',
				'note'    => isset( $settings['note'] ) ? (string) $settings['note'] : '',
			)
		);
	}
}
