<?php
/**
 * What every CafePresso widget shares.
 *
 * This file is loaded **without** Elementor present. The class it declares is only
 * defined when `\Elementor\Widget_Base` exists, because `extends` is evaluated at
 * declaration time: a file that unconditionally extended it would be a fatal error
 * on every site without Elementor.
 *
 * What it adds is the part that is easy to get wrong 18 times over:
 *  - the category and the two dependency handles,
 *  - a heading/colour/typography block every widget gets for free,
 *  - `render()` that renders a template through the theme-overridable loader,
 *  - the "nothing to show" path, which explains itself to the owner and stays quiet
 *    for a guest.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( '\Elementor\Widget_Base' ) ) {
	/**
	 * Common base for the CafePresso widgets.
	 */
	abstract class BaseWidget extends \Elementor\Widget_Base {

		/**
		 * Panel category.
		 *
		 * @return string[]
		 */
		public function get_categories() {
			return array( ElementorSupport::CATEGORY );
		}

		/**
		 * The two handles the widget files point at.
		 *
		 * @return string[]
		 */
		public function get_style_depends() {
			return array( Assets::STYLE_HANDLE );
		}

		/**
		 * @return string[]
		 */
		public function get_script_depends() {
			return array( Assets::SCRIPT_HANDLE );
		}

		/**
		 * @return string
		 */
		public function get_icon() {
			return 'eicon-coffee';
		}

		/**
		 * @return string
		 */
		public function get_custom_help_url() {
			return 'https://cafepresso.example/docs/widgets/';
		}

		/**
		 * Adds the heading controls most widgets need.
		 *
		 * @param string $default_title Default heading, '' to leave it out.
		 * @return void
		 */
		public function add_heading_controls( string $default_title = '' ): void {
			$this->start_controls_section(
				'section_heading',
				array(
					'label' => __( 'Heading', 'cafepresso' ),
					'tab'   => 'content',
				)
			);

			$this->add_control(
				'show_heading',
				array(
					'label'        => __( 'Show a heading', 'cafepresso' ),
					'type'         => 'switcher',
					'default'      => '' !== $default_title ? 'yes' : '',
					'return_value' => 'yes',
				)
			);

			$this->add_control(
				'heading',
				array(
					'label'       => __( 'Heading', 'cafepresso' ),
					'type'        => 'text',
					'default'     => $default_title,
					'label_block' => true,
					'condition'   => array( 'show_heading' => 'yes' ),
				)
			);

			$this->add_control(
				'subheading',
				array(
					'label'       => __( 'Sub-heading', 'cafepresso' ),
					'type'        => 'text',
					'default'     => '',
					'label_block' => true,
					'condition'   => array( 'show_heading' => 'yes' ),
				)
			);

			$this->add_control(
				'heading_tag',
				array(
					'label'     => __( 'Heading level', 'cafepresso' ),
					'type'      => 'select',
					'default'   => 'h2',
					'options'   => array(
						'h1' => 'H1',
						'h2' => 'H2',
						'h3' => 'H3',
						'h4' => 'H4',
						'p'  => __( 'Paragraph', 'cafepresso' ),
					),
					'condition' => array( 'show_heading' => 'yes' ),
				)
			);

			$this->end_controls_section();
		}

		/**
		 * Adds the style tab every widget gets: text colour, accent colour and
		 * typography. Deliberately not a full design system — the theme owns that.
		 *
		 * @return void
		 */
		public function add_shared_style_controls(): void {
			$this->start_controls_section(
				'section_style_shared',
				array(
					'label' => __( 'Text & colours', 'cafepresso' ),
					'tab'   => 'style',
				)
			);

			$this->add_control(
				'accent_color',
				array(
					'label'     => __( 'Accent colour', 'cafepresso' ),
					'type'      => 'color',
					'selectors' => array(
						'{{WRAPPER}}' => '--cp-widget-accent: {{VALUE}};',
					),
				)
			);

			$this->add_control(
				'text_color',
				array(
					'label'     => __( 'Text colour', 'cafepresso' ),
					'type'      => 'color',
					'selectors' => array(
						'{{WRAPPER}}' => '--cp-widget-ink: {{VALUE}};',
					),
				)
			);

			$this->add_group_control(
				'typography',
				array(
					'name'     => 'widget_typography',
					'label'    => __( 'Typography', 'cafepresso' ),
					'selector' => '{{WRAPPER}}',
				)
			);

			$this->end_controls_section();
		}

		/**
		 * Shared spacing control.
		 *
		 * @return void
		 */
		public function add_spacing_controls(): void {
			$this->start_controls_section(
				'section_style_spacing',
				array(
					'label' => __( 'Spacing', 'cafepresso' ),
					'tab'   => 'style',
				)
			);

			$this->add_responsive_control(
				'gap',
				array(
					'label'      => __( 'Gap between items', 'cafepresso' ),
					'type'       => 'slider',
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min'  => 0,
							'max'  => 64,
							'step' => 4,
						),
					),
					'default'    => array(
						'unit' => 'px',
						'size' => 16,
					),
					'selectors'  => array(
						'{{WRAPPER}}' => '--cp-widget-gap: {{SIZE}}{{UNIT}};',
					),
				)
			);

			$this->end_controls_section();
		}

		/**
		 * Renders a plugin template with the theme-overridable loader.
		 *
		 * @param string              $template Template path relative to `templates/`.
		 * @param array<string,mixed> $data     Template data.
		 * @return void
		 */
		protected function render_template( string $template, array $data ): void {
			$data['widget']      = $this;
			$data['attributes']  = array(
				'class' => 'cafecore cafecore-widget cafecore-widget--' . $this->get_name(),
			);

			echo \CafePresso\CafeCore\Helpers\View::render( $template, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes its own values.
		}

		/**
		 * The "there is nothing here yet" path.
		 *
		 * A guest sees nothing: an empty menu widget on a live page is a bug in the
		 * cafe's setup, not something to apologise for. The owner, in the editor,
		 * sees exactly what is missing and how to fix it — which is the difference
		 * between a five-minute fix and a support ticket.
		 *
		 * @param string $message What the owner needs to do.
		 * @return void
		 */
		public function render_empty( string $message ): void {
			if ( ! $this->is_edit_mode() ) {
				return;
			}

			echo '<div class="cafecore-widget__empty cafecore-notice">';
			echo '<strong>' . esc_html__( 'Nothing to show yet', 'cafepresso' ) . '</strong> ';
			echo '' === $message ? esc_html__( 'Add some content in CafePresso, then come back.', 'cafepresso' ) : esc_html( $message );
			echo '</div>';
		}

		/**
		 * Whether the current render is the editor preview.
		 *
		 * @return bool
		 */
		protected function is_edit_mode(): bool {
			if ( ! class_exists( '\Elementor\Plugin' ) || ! method_exists( '\Elementor\Plugin', 'instance' ) ) {
				return false;
			}

			$plugin = \Elementor\Plugin::instance();

			// Both the plugin and its editor module are checked: `editor` is null
			// during a front-end request on some builds, and is_edit_mode() exists
			// only from 3.5. Either gap means "not editing", never a fatal.
			if ( ! is_object( $plugin ) || ! isset( $plugin->editor ) || ! is_object( $plugin->editor ) ) {
				return false;
			}

			if ( ! method_exists( $plugin->editor, 'is_edit_mode' ) ) {
				return false;
			}

			return (bool) $plugin->editor->is_edit_mode();
		}

		/**
		 * Heading data for a template, from the shared controls.
		 *
		 * @param array<string,mixed> $settings Widget settings.
		 * @return array<string,mixed>
		 */
		protected function heading_data( array $settings ): array {
			$tag   = isset( $settings['heading_tag'] ) ? (string) $settings['heading_tag'] : 'h2';
			$tag   = in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'p' ), true ) ? $tag : 'h2';

			return array(
				'show'       => isset( $settings['show_heading'] ) && 'yes' === $settings['show_heading'],
				'title'      => isset( $settings['heading'] ) ? (string) $settings['heading'] : '',
				'subheading' => isset( $settings['subheading'] ) ? (string) $settings['subheading'] : '',
				'tag'        => $tag,
			);
		}
	}
} else {
	/**
	 * Stand-in used only outside Elementor, so `widget_map()` can be inspected and
	 * the class list checked without the plugin. It can never be instantiated as a
	 * widget because Elementor's manager checks `instanceof Widget_Base` first.
	 */
	abstract class BaseWidget {

		/**
		 * @return string[]
		 */
		public function get_categories() {
			return array( ElementorSupport::CATEGORY );
		}

		/**
		 * @return string[]
		 */
		public function get_style_depends() {
			return array( Assets::STYLE_HANDLE );
		}

		/**
		 * @return string[]
		 */
		public function get_script_depends() {
			return array( Assets::SCRIPT_HANDLE );
		}

		/**
		 * Templates call this through the widget object they are handed, so it has
		 * to exist in both branches even though only the real one prints anything.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public function render_empty( string $message ): void {
		}
	}
}

// The widget files `extends BaseWidget` (this namespace's class), not Elementor's
// directly, so the same file works in both modes above.
