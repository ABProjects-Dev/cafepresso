<?php
/**
 * Contact widget.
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
 * The contact page's message form, inside a widget.
 *
 * The widget checks whether the `cafecore_contact_message` handler is actually
 * registered before rendering a form. Shipping the form early would mean a widget
 * that posts into nothing and thanks the guest for a message nobody receives —
 * worse than no form at all.
 */
final class Contact_Form extends BaseWidget {

	/** The admin-post action the message handler registers. */
	const ACTION = 'cafecore_contact_message';

	/**
	 * Nonce action the handler verifies.
	 *
	 * It is deliberately *not* self::ACTION: the handler has always verified
	 * `cafecore_contact`, so a widget that signed its form with the action name
	 * could only ever be rejected.
	 */
	const NONCE = \CafePresso\CafeCore\Frontend\Contact::NONCE;

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-contact';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Contact', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'contact', 'form', 'message', 'phone' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls( __( 'Get in touch', 'cafepresso' ) );

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Content', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'form',
			array(
				'label'        => __( 'Show the message form', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'note',
			array(
				'label'       => __( 'Line under the form', 'cafepresso' ),
				'type'        => 'text',
				'default'     => __( 'We usually answer the same day.', 'cafepresso' ),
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
		$settings  = $this->get_settings_for_display();
		$available = $this->handler_exists();

		$this->render_template(
			'elementor/contact.php',
			array(
				'business'  => Data::business(),
				'heading'   => $this->heading_data( $settings ),
				'form'      => ! isset( $settings['form'] ) || 'yes' === $settings['form'],
				'available' => $available,
				'action'    => $available ? admin_url( 'admin-post.php' ) : '',
				'nonce'     => self::NONCE,
				'note'      => isset( $settings['note'] ) ? (string) $settings['note'] : '',
				'labels'    => array(
					'phone' => __( 'Phone', 'cafepresso' ),
					'email' => __( 'Email', 'cafepresso' ),
				),
			)
		);
	}

	/**
	 * Whether something actually listens to the form.
	 *
	 * @return bool
	 */
	private function handler_exists(): bool {
		if ( ! function_exists( 'has_action' ) ) {
			return false;
		}

		return false !== has_action( 'admin_post_' . self::ACTION ) || false !== has_action( 'admin_post_nopriv_' . self::ACTION );
	}
}
