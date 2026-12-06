<?php
/**
 * A small, honest stand-in for Elementor.
 *
 * Loaded by `tests/bootstrap.php` before the plugin code, so the suite always
 * exercises the "Elementor is present" branch of `BaseWidget` and `BaseTag` —
 * the branch a site with the builder actually runs.
 *
 * It is deliberately not a reimplementation. It records what a widget declares
 * (controls, sections, defaults) and answers the four questions the integration
 * asks: which widget classes are registered, what a widget would render with a
 * given set of settings, whether we are in the editor preview, and what a dynamic
 * tag returns. Everything else throws or does nothing, so a test that accidentally
 * depends on real Elementor behaviour fails instead of quietly passing.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace Elementor {

	/**
	 * Minimal control stack: sections, controls, groups, settings.
	 */
	abstract class Controls_Stack {

		/** @var string */
		protected $id = '';

		/** @var array<string,mixed> */
		protected $settings = array();

		/** @var array<int,array{type:string,id:string,args:array<string,mixed>}> */
		public $controls = array();

		/** @var string[] */
		public $sections = array();

		/** @var string|null */
		private $open_section = null;

		/**
		 * @return string
		 */
		abstract public function get_name();

		/**
		 * @param array<string,mixed> $settings Settings.
		 */
		public function __construct( array $settings = array() ) {
			$this->settings = $settings;
			$this->register_controls();
		}

		/**
		 * @return void
		 */
		protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		}

		/**
		 * @param string              $id   Control id.
		 * @param array<string,mixed> $args Control args.
		 * @param array<string,mixed> $options Extra options.
		 * @return void
		 */
		public function add_control( $id, array $args = array(), $options = array() ) {
			$this->controls[] = array(
				'type'      => 'control',
				'id'        => (string) $id,
				'args'      => $args,
				'section'   => $this->open_section,
				'options'   => $options,
			);
		}

		/**
		 * @param string              $id   Control id.
		 * @param array<string,mixed> $args Control args.
		 * @return void
		 */
		public function add_responsive_control( $id, array $args = array() ) {
			$this->controls[] = array(
				'type'    => 'responsive',
				'id'      => (string) $id,
				'args'    => $args,
				'section' => $this->open_section,
			);
		}

		/**
		 * @param string              $type Group type.
		 * @param array<string,mixed> $args Group args.
		 * @return void
		 */
		public function add_group_control( $type, array $args = array() ) {
			$this->controls[] = array(
				'type'    => 'group',
				'id'      => (string) $type,
				'args'    => $args,
				'section' => $this->open_section,
			);
		}

		/**
		 * @param string              $id   Section id.
		 * @param array<string,mixed> $args Section args.
		 * @return void
		 */
		public function start_controls_section( $id, array $args = array() ) {
			$this->sections[]   = (string) $id;
			$this->open_section = (string) $id;
		}

		/**
		 * @return void
		 */
		public function end_controls_section() {
			$this->open_section = null;
		}

		/**
		 * @param string $id Control id.
		 * @return array<string,mixed>|null
		 */
		public function get_control( string $id ): ?array {
			foreach ( $this->controls as $control ) {
				if ( $control['id'] === $id ) {
					return $control;
				}
			}

			return null;
		}

		/**
		 * @return string[]
		 */
		public function control_ids(): array {
			return array_map(
				static function ( array $control ): string {
					return $control['id'];
				},
				$this->controls
			);
		}

		/**
		 * Settings with the declared defaults applied, like Elementor does.
		 *
		 * @return array<string,mixed>
		 */
		public function get_settings_for_display() {
			$out = array();

			foreach ( $this->controls as $control ) {
				if ( isset( $control['args']['default'] ) ) {
					$out[ $control['id'] ] = $control['args']['default'];
				}
			}

			return array_merge( $out, $this->settings );
		}

		/**
		 * @param string $key Setting key.
		 * @return mixed
		 */
		public function get_settings( $key = '' ) {
			$all = $this->get_settings_for_display();

			return '' === $key ? $all : ( $all[ $key ] ?? null );
		}
	}

	/**
	 * The widget base class, with the abstract surface a widget must fill.
	 */
	abstract class Widget_Base extends Controls_Stack {

		/**
		 * @return string
		 */
		abstract public function get_title();

		/**
		 * @return string
		 */
		abstract public function get_icon();

		/**
		 * @return string[]
		 */
		abstract public function get_categories();

		/**
		 * @return string[]
		 */
		public function get_keywords() {
			return array();
		}

		/**
		 * @return string[]
		 */
		public function get_style_depends() {
			return array();
		}

		/**
		 * @return string[]
		 */
		public function get_script_depends() {
			return array();
		}

		/**
		 * @return string
		 */
		public function get_custom_help_url() {
			return '';
		}

		/**
		 * Renders the widget to a string, which is how the tests see the output.
		 *
		 * @return string
		 */
		public function render_to_string(): string {
			ob_start();
			$this->render();
			$html = (string) ob_get_clean();

			return $html;
		}

		/**
		 * @return void
		 */
		protected function render() {
		}
	}

	/**
	 * Repeater control factory.
	 */
	class Repeater {

		/** @var array<int,array<string,mixed>> */
		private $fields = array();

		/**
		 * @param string              $id   Field id.
		 * @param array<string,mixed> $args Field args.
		 * @return void
		 */
		public function add_control( $id, array $args = array() ) {
			$args['_id'] = (string) $id;
			$this->fields[] = $args;
		}

		/**
		 * @return array<int,array<string,mixed>>
		 */
		public function get_controls() {
			return $this->fields;
		}
	}

	/**
	 * Editor accessor.
	 */
	final class Editor_Stub {

		/**
		 * @return bool
		 */
		public function is_edit_mode(): bool {
			return ! empty( $GLOBALS['cafecore_test_elementor_edit'] );
		}
	}

	/**
	 * Plugin singleton, only as far as the integration looks at it.
	 */
	final class Plugin {

		/** @var Plugin|null */
		public static $instance = null;

		/** @var Editor_Stub */
		public $editor;

		/**
		 * @return Plugin
		 */
		public static function instance(): Plugin {
			if ( null === self::$instance ) {
				self::$instance       = new self();
				self::$instance->editor = new Editor_Stub();
			}

			return self::$instance;
		}
	}

	/**
	 * The elements manager, as far as categories go.
	 */
	final class Elements_Manager_Stub {

		/** @var array<string,array<string,mixed>> */
		public $categories = array();

		/**
		 * @param string              $name  Slug.
		 * @param array<string,mixed> $props Props.
		 * @return void
		 */
		public function add_category( $name, array $props = array() ) {
			if ( isset( $this->categories[ $name ] ) ) {
				return;
			}

			$this->categories[ (string) $name ] = $props;
		}
	}

	/**
	 * The widgets manager, as far as registration goes.
	 */
	final class Widgets_Manager_Stub {

		/** @var array<string,\Elementor\Widget_Base> */
		public $registered = array();

		/**
		 * @param Widget_Base $widget Widget.
		 * @return void
		 */
		public function register( $widget ) {
			if ( ! $widget instanceof Widget_Base ) {
				throw new \InvalidArgumentException( 'register() only accepts a Widget_Base' );
			}

			$this->registered[ $widget->get_name() ] = $widget;
		}
	}
}

namespace Elementor\Core\DynamicTags {

	/**
	 * Dynamic tag base, with `get_content` implemented the way Elementor does it.
	 */
	abstract class Tag extends \Elementor\Controls_Stack {

		/**
		 * @return string[]
		 */
		abstract public function get_group();

		/**
		 * @return string[]
		 */
		abstract public function get_categories();

		/**
		 * @param array<string,mixed> $options Options.
		 * @return string
		 */
		public function get_content( array $options = array() ) {
			ob_start();
			$this->render();

			return (string) ob_get_clean();
		}

		/**
		 * @return string
		 */
		final public function get_content_type() {
			return 'ui';
		}

		/**
		 * @return void
		 */
		protected function render() {
		}
	}

	/**
	 * Manager stub used by the dynamic-tag registration tests.
	 */
	final class Manager_Stub {

		/** @var array<string,mixed> */
		public $registered = array();

		/** @var array<string,array<string,mixed>> */
		public $groups = array();

		/**
		 * @param string              $name    Group name.
		 * @param array<string,mixed> $settings Settings.
		 * @return void
		 */
		public function register_group( $name, array $settings = array() ) {
			$this->groups[ (string) $name ] = $settings;
		}

		/**
		 * @param Tag $tag Tag.
		 * @return void
		 */
		public function register( $tag ) {
			$this->registered[ $tag->get_name() ] = $tag;
		}
	}
}

namespace Elementor\Modules\DynamicTags {

	/**
	 * The category constants the tags point at.
	 */
	final class Module {

		const TEXT_CATEGORY = 'text';

		const URL_CATEGORY = 'url';
	}
}
