<?php
/**
 * Notice widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Elementor\Assets;
use CafePresso\CafeCore\Elementor\BaseWidget;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A one-line announcement: "closed for the holidays", "new beans in".
 *
 * Dismissal is stored in `sessionStorage` in the browser and the close button is only
 * rendered when the script is present, so a dismissed notice cannot come back for a
 * guest with scripting off, and a guest who never scripts still reads the message.
 */
final class Notice extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-notice';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Notice', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-info-circle';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'notice', 'announcement', 'alert', 'banner', 'message' );
	}

	/**
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( Assets::SCRIPT_HANDLE );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Message', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'text',
			array(
				'label'       => __( 'Message', 'cafepresso' ),
				'type'        => 'textarea',
				'default'     => '',
				'label_block' => true,
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => __( 'Lead-in', 'cafepresso' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Optional, short and bold, e.g. "Holiday hours".', 'cafepresso' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'type',
			array(
				'label'   => __( 'Tone', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'info',
				'options' => array(
					'info'    => __( 'Information', 'cafepresso' ),
					'success' => __( 'Good news', 'cafepresso' ),
					'warning' => __( 'Warning', 'cafepresso' ),
					'error'   => __( 'Urgent', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'dismissible',
			array(
				'label'        => __( 'Let guests dismiss it', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'action_label',
			array(
				'label' => __( 'Link label', 'cafepresso' ),
				'type'  => 'text',
			)
		);

		$this->add_control(
			'action_url',
			array(
				'label'     => __( 'Link', 'cafepresso' ),
				'type'      => 'url',
				'condition' => array( 'action_label!' => '' ),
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
		$text     = isset( $settings['text'] ) ? trim( (string) $settings['text'] ) : '';

		if ( '' === $text ) {
			$this->render_empty( __( 'Write the message in the widget settings.', 'cafepresso' ) );

			return;
		}

		$dismissible = isset( $settings['dismissible'] ) && 'yes' === $settings['dismissible'];

		$this->render_template(
			'elementor/notice.php',
			array(
				'text'         => $text,
				'title'        => isset( $settings['title'] ) ? (string) $settings['title'] : '',
				'type'         => isset( $settings['type'] ) ? (string) $settings['type'] : 'info',
				'dismissible'  => $dismissible,
				'icon'         => '',
				'action_label' => isset( $settings['action_label'] ) ? (string) $settings['action_label'] : '',
				'action_url'   => isset( $settings['action_url']['url'] ) ? (string) $settings['action_url']['url'] : '',
			)
		);
	}
}
