<?php
/**
 * Elementor, when it is there.
 *
 * Every question about Elementor is asked here and nowhere else. The rest of the
 * plugin — and the rest of this directory — only ever calls these helpers, so a
 * site without Elementor, an Elementor 3.4 site, or an Elementor that is active but
 * half-loaded cannot produce a fatal in a widget file: the widget files are not
 * even loaded.
 *
 * Two rules that matter more than they look:
 *
 *  1. **Widgets are registered on `elementor/widgets/register`**, the 3.5+ hook.
 *     The older `elementor/widgets/widgets_registered` is gone from recent majors,
 *     and registering on `init` (a common copy-paste) means the widget never shows
 *     up in the panel at all.
 *  2. **The category is added on `elementor/elements/categories_registered`**, which
 *     fires before the panel asks for its category list. Adding it later hides the
 *     whole category instead of showing an empty one.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor;

use CafePresso\CafeCore\Frontend\Assets as FrontendAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guarded access to Elementor.
 */
final class ElementorSupport {

	/** Oldest Elementor whose hooks and controls this integration uses. */
	const MIN_VERSION = '3.5.0';

	/** Elementor category the widgets live in. */
	const CATEGORY = 'cafecore';

	/**
	 * Whether Elementor is loaded and new enough.
	 *
	 * Checked on `elementor/loaded`, not on `plugins_loaded`: `Elementor\Plugin`
	 * exists as soon as the file is autoloaded, which happens before the plugin has
	 * finished booting.
	 *
	 * @return bool
	 */
	public static function loaded(): bool {
		if ( ! did_action( 'elementor/loaded' ) && ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		return version_compare( self::version(), self::MIN_VERSION, '>=' );
	}

	/**
	 * Version string, '' when unknown.
	 *
	 * @return string
	 */
	public static function version(): string {
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			return (string) ELEMENTOR_VERSION;
		}

		return '';
	}

	/**
	 * Whether the widget base class really is available.
	 *
	 * Registering a `Widget_Base` subclass on a site where the class is missing is
	 * a fatal error, not a warning — so the class is checked separately from the
	 * plugin, right before it is used.
	 *
	 * @return bool
	 */
	public static function has_widget_base(): bool {
		return class_exists( '\Elementor\Widget_Base' );
	}

	/**
	 * Registers the category, the widgets and the assets.
	 *
	 * Called once, from the module, and only when `loaded()` is true.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'elementor/elements/categories_registered', array( self::class, 'add_category' ) );
		add_action( 'elementor/widgets/register', array( self::class, 'register_widgets' ) );
		add_action( 'elementor/frontend/after_register_styles', array( self::class, 'register_assets' ) );
	}

	/**
	 * Adds the "CafePresso" panel category.
	 *
	 * Deferred to the hook so we add to the category list Elementor just built
	 * rather than to a copy of it.
	 *
	 * @param object $elements_manager Elementor elements manager.
	 * @return void
	 */
	public static function add_category( $elements_manager ): void {
		if ( ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
			return;
		}

		$elements_manager->add_category(
			self::CATEGORY,
			array(
				'title' => __( 'CafePresso', 'cafepresso' ),
				'icon'  => 'eicon-coffee',
			)
		);
	}

	/**
	 * Widget class names, in the order they appear in the panel.
	 *
	 * Kept as one list so the registry, the tests and the docs cannot drift apart.
	 *
	 * @return string[] Fully qualified class names.
	 */
	public static function widget_classes(): array {
		$classes = array();

		foreach ( self::widget_map() as $class ) {
			$classes[] = __NAMESPACE__ . '\\Widgets\\' . $class;
		}

		return $classes;
	}

	/**
	 * Short name => file name inside `Elementor/Widgets/`.
	 *
	 * @return array<string,string>
	 */
	public static function widget_map(): array {
		return array(
			'Menu_Widget'          => 'Menu_Widget',
			'Featured_Items'       => 'Featured_Items',
			'Categories'           => 'Categories',
			'Opening_Hours'        => 'Opening_Hours',
			'Business_Card'        => 'Business_Card',
			'Contact_Form'         => 'Contact_Form',
			'Map'                  => 'Map',
			'Reservation_Form'     => 'Reservation_Form',
			'Booking_Button'       => 'Booking_Button',
			'Order_Button'         => 'Order_Button',
			'Qr_Code'              => 'Qr_Code',
			'Gallery'              => 'Gallery',
			'Testimonials'         => 'Testimonials',
			'Price_List'           => 'Price_List',
			'Hero'                 => 'Hero',
			'Call_To_Action'       => 'Call_To_Action',
			'Notice'               => 'Notice',
			'Social_Links'         => 'Social_Links',
		);
	}

	/**
	 * Instantiates and registers every widget.
	 *
	 * @param object $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ): void {
		if ( ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) || ! self::has_widget_base() ) {
			return;
		}

		foreach ( self::widget_classes() as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}

			$widget = new $class();

			// A widget whose abstract methods are incomplete throws a fatal on
			// instantiation; one bad file must not take the whole panel down.
			if ( ! $widget instanceof \Elementor\Widget_Base ) {
				continue;
			}

			$widgets_manager->register( $widget );
		}
	}

	/**
	 * Registers the handles widgets point at with `get_style_depends()` and
	 * `get_script_depends()`.
	 *
	 * Registered rather than enqueued: Elementor enqueues a handle only on a page
	 * that actually contains a widget that asks for it, which is the whole reason
	 * to use dependencies instead of `wp_enqueue_scripts`.
	 *
	 * The widget stylesheet depends on the shortcode bundle and registers that
	 * bundle itself when nothing else has. The dependency cannot be assumed: a
	 * page built entirely in Elementor has no shortcode in its content, so
	 * `Frontend\Assets` correctly skips it — and a style whose dependency was
	 * never registered is a style WordPress silently does not print.
	 *
	 * @return void
	 */
	public static function register_assets(): void {
		if ( ! function_exists( 'wp_register_style' ) ) {
			return;
		}

		self::register_base_styles();

		wp_register_script(
			Assets::SCRIPT_HANDLE,
			CAFECORE_URL . 'assets/js/elementor.js',
			array(),
			CAFECORE_VERSION,
			true
		);

		wp_script_add_data( Assets::SCRIPT_HANDLE, 'strategy', 'defer' );
	}

	/**
	 * The public stylesheet, shared with the shortcodes.
	 *
	 * Two handles, one design: `elementor.css` holds only widget layout and
	 * depends on `frontend.css` for buttons, pills, forms and notices.
	 *
	 * @return void
	 */
	private static function register_base_styles(): void {
		$base   = FrontendAssets::HANDLE;
		$tokens = FrontendAssets::TOKENS_HANDLE;

		if ( ! wp_style_is( $tokens, 'registered' ) ) {
			wp_register_style(
				$tokens,
				CAFECORE_URL . 'assets/css/tokens.css',
				array(),
				CAFECORE_VERSION
			);
		}

		if ( ! wp_style_is( $base, 'registered' ) ) {
			wp_register_style(
				$base,
				CAFECORE_URL . 'assets/css/frontend.css',
				array( $tokens ),
				CAFECORE_VERSION
			);
		}

		wp_register_style(
			Assets::STYLE_HANDLE,
			CAFECORE_URL . 'assets/css/elementor.css',
			array( $base ),
			CAFECORE_VERSION
		);
	}
}
