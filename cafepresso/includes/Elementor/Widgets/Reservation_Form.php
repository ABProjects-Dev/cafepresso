<?php
/**
 * Reservation form widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Elementor\BaseWidget;
use CafePresso\CafeCore\Frontend\Reservations;
use CafePresso\CafeCore\Reservations\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The real booking form, embedded in a page built with Elementor.
 *
 * Deliberately the *same* renderer as `[cafecore_reservation_form]`: the widget has
 * no copy of the engine, so a change to the reservation rules cannot make the widget
 * offer a slot the handler would refuse. The widget's only job is to decide whether
 * anything should render at all.
 */
final class Reservation_Form extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-reservation-form';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Reservation form', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'reservation', 'booking', 'table', 'book', 'calendar' );
	}

	/**
	 * Booking needs the same stylesheet as the checkout, plus the controller.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( 'cafecore-frontend', 'cafecore-reservations', \CafePresso\CafeCore\Elementor\Assets::SCRIPT_HANDLE );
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
			'notice',
			array(
				'label'       => __( 'Note above the form', 'cafepresso' ),
				'type'        => 'textarea',
				'default'     => '',
				'label_block' => true,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * @return void
	 */
	protected function render() {
		if ( ! Rules::enabled() ) {
			$this->render_empty( __( 'Reservations are switched off in CafePresso → Reservations settings.', 'cafepresso' ) );

			return;
		}

		$settings = $this->get_settings_for_display();
		$notice   = isset( $settings['notice'] ) ? trim( (string) $settings['notice'] ) : '';

		if ( '' !== $notice ) {
			echo '<p class="cafecore-widget__note">' . esc_html( $notice ) . '</p>';
		}

		// The renderer returns the whole booking UI; it escapes everything it prints.
		echo ( new Reservations() )->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its own values.
	}
}
