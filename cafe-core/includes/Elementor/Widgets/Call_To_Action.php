<?php
/**
 * Call-to-action widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Helpers\Pages;
use CafePress\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A sentence and a button, with the link optional.
 *
 * The difference from the booking/order buttons is that this one is generic: it exists
 * so the owner does not reach for Elementor's own button and type a phone number by
 * hand, which is the usual way a dead `tel:` link ends up on a cafe site.
 */
final class Call_To_Action extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-cta';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Call to action', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-call-to-action';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'cta', 'call to action', 'button', 'banner', 'promo' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls();

		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Call to action', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'text',
			array(
				'label'       => __( 'Text', 'cafe-core' ),
				'type'        => 'textarea',
				'default'     => '',
				'label_block' => true,
			)
		);

		$this->add_control(
			'label',
			array(
				'label'   => __( 'Button label', 'cafe-core' ),
				'type'    => 'text',
				'default' => __( 'Book a table', 'cafe-core' ),
			)
		);

		$this->add_control(
			'link_type',
			array(
				'label'   => __( 'Links to', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'reservations',
				'options' => array(
					'reservations' => __( 'The booking page', 'cafe-core' ),
					'menu'         => __( 'The menu page', 'cafe-core' ),
					'phone'        => __( 'A phone call', 'cafe-core' ),
					'whatsapp'     => __( 'WhatsApp', 'cafe-core' ),
					'email'        => __( 'An email', 'cafe-core' ),
					'custom'       => __( 'A custom link', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'custom_url',
			array(
				'label'     => __( 'Custom link', 'cafe-core' ),
				'type'      => 'url',
				'condition' => array( 'link_type' => 'custom' ),
			)
		);

		$this->add_control(
			'align',
			array(
				'label'   => __( 'Alignment', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'center',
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
	 * @param string $type Link kind.
	 * @param array<string,mixed> $settings Settings.
	 * @return array{url:string,external:bool}
	 */
	private function link( string $type, array $settings ): array {
		$external = true;

		switch ( $type ) {
			case 'menu':
				return array(
					'url'      => Pages::url( 'menu' ),
					'external' => false,
				);

			case 'phone':
				$digits = Sanitizer::phone( \CafePress\CafeCore\Core\Settings::get( 'contact.phone', '' ) );

				return array(
					'url'      => '' === $digits ? '' : 'tel:' . $digits,
					'external' => false,
				);

			case 'whatsapp':
				return array(
					'url'      => Sanitizer::whatsapp( \CafePress\CafeCore\Core\Settings::get( 'contact.whatsapp', '' ) ),
					'external' => true,
				);

			case 'email':
				$email = (string) Sanitizer::email( \CafePress\CafeCore\Core\Settings::get( 'contact.email', '' ) );

				return array(
					'url'      => '' === $email ? '' : 'mailto:' . $email,
					'external' => false,
				);

			case 'custom':
				return array(
					'url'      => isset( $settings['custom_url']['url'] ) ? Sanitizer::url( $settings['custom_url']['url'] ) : '',
					'external' => $external,
				);

			default:
				return array(
					'url'      => Pages::url( 'reservations' ),
					'external' => false,
				);
		}
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$type     = isset( $settings['link_type'] ) ? (string) $settings['link_type'] : 'reservations';
		$link     = $this->link( $type, $settings );

		$buttons = array();

		if ( '' !== $link['url'] ) {
			$buttons[] = array(
				'label'    => isset( $settings['label'] ) && '' !== (string) $settings['label'] ? (string) $settings['label'] : __( 'Book a table', 'cafe-core' ),
				'url'      => $link['url'],
				'style'    => 'primary',
				'external' => $link['external'],
			);
		} else {
			// A chosen link with no value configured: say so, do not print a dead button.
			$this->render_empty( __( 'That contact detail is empty in CafePress → Business info.', 'cafe-core' ) );
		}

		$this->render_template(
			'elementor/buttons.php',
			array(
				'buttons' => $buttons,
				'heading' => $this->heading_data( $settings ),
				'align'   => isset( $settings['align'] ) ? (string) $settings['align'] : 'center',
				'note'    => isset( $settings['text'] ) ? (string) $settings['text'] : '',
			)
		);
	}
}
