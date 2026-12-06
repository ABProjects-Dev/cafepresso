<?php
/**
 * Plugin kernel.
 *
 * Owns the container, decides which modules load and in which order, and is the
 * single place where WordPress hooks are attached at the top level.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Core;

use CafePress\CafeCore\Admin\Admin;
use CafePress\CafeCore\Frontend\Frontend;
use CafePress\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the plugin exactly once.
 */
final class Plugin {

	/**
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var Container
	 */
	private $container;

	/**
	 * @var bool
	 */
	private $booted = false;

	/** @var bool Prevents recursion while reverting a blocked theme switch. */
	private $reverting_theme = false;

	/**
	 * Private constructor: use instance().
	 */
	private function __construct() {
		$this->container = new Container();
	}

	/**
	 * Singleton accessor.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Prevents cloning of the singleton.
	 *
	 * @return void
	 */
	private function __clone() {
	}

	/**
	 * Service container.
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Resolves a service, for module-to-module access and third-party code.
	 *
	 * @param string $id Service id.
	 * @return object|null
	 */
	public function get( string $id ): ?object {
		return $this->container->get( $id );
	}

	/**
	 * Wires everything up. Safe to call multiple times.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Translations have to be registered before the first __() call, because
		// WordPress 6.7+ resolves a text domain on first use and caches the
		// answer for the request. has_ready_pages() below translates page titles
		// while the plugin file is still loading, and that "not loaded" answer
		// used to stick: the site would stay English even with a valid
		// cafe-core-fa_IR.mo sitting in /languages.
		$this->load_textdomain();
		add_action( 'admin_notices', array( $this, 'render_theme_dependency_notice' ) );

		// A theme has no native dependency header equivalent. Revert a blocked
		// switch here as well as guarding the theme's own bootstrap below.
		add_action( 'switch_theme', array( $this, 'guard_theme_switch' ), 1, 3 );

		if ( ! Requirements::is_satisfied() ) {
			add_action( 'admin_notices', array( $this, 'render_requirement_notice' ) );

			if ( ! Requirements::has_woocommerce() ) {
				add_action( 'admin_init', array( $this, 'enforce_woocommerce_dependency' ), 1 );
			}

			return;
		}

		$this->register_services();

		// Later phases ship pages that are only created once something can fill
		// them. Activator runs Pages::install() too; this covers a site that was
		// installed while the page was still pending.
		if ( \CafePress\CafeCore\Helpers\Pages::has_ready_pages() ) {
			add_action( 'init', array( \CafePress\CafeCore\Helpers\Pages::class, 'install_ready' ), 25 );
		}

		// Custom post-type capabilities are translated into our own capabilities.
		\CafePress\CafeCore\Core\PostTypeCaps::register();

		Cron::register_hooks();
		add_action( 'init', array( Cron::class, 'schedule' ), 20 );

		add_action( 'plugins_loaded', array( $this, 'maybe_migrate' ), 6 );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 99 );
		add_action( 'admin_init', array( $this, 'maybe_redirect_to_wizard' ) );

		$this->boot_modules();
	}

	/**
	 * Blocks CafePress theme activation unless WooCommerce is installed and active.
	 *
	 * @param string   $new_name  New theme name.
	 * @param \WP_Theme $new_theme New theme.
	 * @param \WP_Theme $old_theme Previous theme.
	 * @return void
	 */
	public function guard_theme_switch( $new_name, $new_theme, $old_theme ): void {
		if ( $this->reverting_theme || ! is_object( $new_theme ) || ! method_exists( $new_theme, 'get_stylesheet' ) || 'cafepress' !== $new_theme->get_stylesheet() ) {
			return;
		}

		$previous = is_object( $old_theme ) && method_exists( $old_theme, 'get_stylesheet' )
			? (string) $old_theme->get_stylesheet()
			: '';

		if ( Requirements::has_woocommerce() ) {
			if ( '' !== $previous && 'cafepress' !== $previous ) {
				update_option( 'cafepress_previous_theme', $previous, false );
			}

			return;
		}

		set_transient( 'cafepress_woocommerce_required_notice', 1, MINUTE_IN_SECONDS );

		if ( '' !== $previous && 'cafepress' !== $previous ) {
			$this->reverting_theme = true;
			switch_theme( $previous );
			$this->reverting_theme = false;
		}
	}

	/**
	 * Deactivates Cafe Core and restores the previous theme if WooCommerce is removed.
	 *
	 * @return void
	 */
	public function enforce_woocommerce_dependency(): void {
		if ( Requirements::has_woocommerce() ) {
			return;
		}

		if ( 'cafepress' === (string) get_option( 'stylesheet', '' ) ) {
			$previous = (string) get_option( 'cafepress_previous_theme', '' );
			$themes   = function_exists( 'wp_get_themes' ) ? wp_get_themes() : array();

			if ( '' === $previous || 'cafepress' === $previous || ! isset( $themes[ $previous ] ) ) {
				$previous = '';
				foreach ( $themes as $slug => $theme ) {
					if ( 'cafepress' !== $slug ) {
						$previous = (string) $slug;
						break;
					}
				}
			}

			if ( '' !== $previous ) {
				switch_theme( $previous );
			}
		}

		if ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( CAFECORE_BASENAME );
		}
	}

	/**
	 * Registers lazily built shared services.
	 *
	 * @return void
	 */
	private function register_services(): void {
		$this->container->set( Container::class, $this->container );
	}

	/**
	 * Instantiates and registers every module. A missing optional integration
	 * simply does not add itself to the list, so nothing here can fatal.
	 *
	 * @return void
	 */
	private function boot_modules(): void {
		$modules = array(
			\CafePress\CafeCore\Menu\MenuModule::class,
			\CafePress\CafeCore\Products\ProductsModule::class,
			\CafePress\CafeCore\Orders\OrdersModule::class,
			\CafePress\CafeCore\Reservations\ReservationsModule::class,
			\CafePress\CafeCore\Elementor\ElementorModule::class,
			\CafePress\CafeCore\Notifications\NotificationsModule::class,
			\CafePress\CafeCore\Admin\Admin::class,
			\CafePress\CafeCore\Frontend\Frontend::class,
		);

		/**
		 * Filters the module list, so add-ons can inject their own boot class.
		 *
		 * @param string[] $modules Fully qualified class names implementing register().
		 */
		$modules = (array) apply_filters( 'cafecore/modules', $modules );

		foreach ( $modules as $module ) {
			if ( ! is_string( $module ) || ! class_exists( $module ) ) {
				// A module that cannot be resolved disables a whole feature area
				// (no admin screens, no shortcodes) while every other module keeps
				// working, so it used to look like a green boot. Say it out loud
				// instead: this is the difference between "quiet" and "silent".
				\CafePress\CafeCore\Core\Diagnostics::missing_module( (string) $module );
				continue;
			}

			$instance = new $module();
			$this->container->set( $module, $instance );

			if ( method_exists( $instance, 'register' ) ) {
				$instance->register();
			}
		}
	}

	/**
	 * Registers the plugin's language directory and loads the catalogue.
	 *
	 * Called during boot, not on init: load_plugin_textdomain() only records a
	 * path, and WordPress loads the file itself on the first translation of the
	 * domain. Registering during boot means that first lookup finds the file
	 * instead of caching an empty result. The domain must be named
	 * "cafe-core-{locale}.mo" — a theme-style "{locale}.mo" is ignored in
	 * silence.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'cafe-core', false, dirname( CAFECORE_BASENAME ) . '/languages' );

		$locale = determine_locale();
		$file   = CAFECORE_DIR . 'languages/cafe-core-' . $locale . '.mo';

		if ( 'en_US' !== $locale && is_readable( $file ) ) {
			load_textdomain( 'cafe-core', $file, $locale );
		}
	}

	/**
	 * Runs pending migrations when the plugin was updated by file copy rather
	 * than by re-activation.
	 *
	 * @return void
	 */
	public function maybe_migrate(): void {
		if ( ! Migrator::needs_migration() ) {
			return;
		}

		if ( ! current_user_can( 'activate_plugins' ) && ! is_admin() ) {
			return;
		}

		Migrator::migrate();
		Capabilities::install();
		Settings::install_defaults();
	}

	/**
	 * Flushes rewrite rules once after activation (deferred, because the post
	 * types are not registered during the activation hook itself).
	 *
	 * @return void
	 */
	public function maybe_flush_rewrites(): void {
		if ( ! get_option( 'cafecore_flush_rewrite' ) ) {
			return;
		}

		delete_option( 'cafecore_flush_rewrite' );
		flush_rewrite_rules( false );
	}

	/**
	 * Sends the shop owner to the setup wizard right after activation.
	 *
	 * @return void
	 */
	public function maybe_redirect_to_wizard(): void {
		if ( ! get_transient( 'cafecore_activation_redirect' ) ) {
			return;
		}

		delete_transient( 'cafecore_activation_redirect' );

		if ( wp_doing_ajax() || '1' === Input::get_key( 'activate-multi' ) ) {
			return;
		}

		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		if ( get_option( 'cafecore_wizard_completed' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cafecore-wizard' ) );
		exit;
	}

	/**
	 * Shows the hard requirement problems.
	 *
	 * @return void
	 */
	public function render_requirement_notice(): void {
		$problems = Requirements::problems();
		if ( ! $problems ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'Cafe Core is inactive:', 'cafe-core' );
		echo '</strong> ';
		echo esc_html( implode( ' ', $problems ) );
		echo '</p></div>';
	}

	/**
	 * Explains a blocked theme activation once.
	 *
	 * @return void
	 */
	public function render_theme_dependency_notice(): void {
		if ( ! get_transient( 'cafepress_woocommerce_required_notice' ) ) {
			return;
		}

		delete_transient( 'cafepress_woocommerce_required_notice' );
		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'CafePress theme was not activated.', 'cafe-core' );
		echo '</strong> ' . esc_html__( 'Requires WooCommerce to be active.', 'cafe-core' );
		echo '</p></div>';
	}

	/**
	 * Tells the owner when part of the plugin did not load.
	 *
	 * Boot is deliberately fault-tolerant, but a skipped module means a missing
	 * feature (no booking form, no admin page). Silently shipping that is worse
	 * than a red notice.
	 *
	 * @return void
	 */
	public static function render_boot_problem_notice(): void {
		if ( ! Diagnostics::has_problems() || ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'Cafe Core is incomplete:', 'cafe-core' );
		echo '</strong> ' . esc_html( Diagnostics::summary() );
		echo '</p></div>';
	}

	/**
	 * Surfaces a migration error instead of hiding it.
	 *
	 * @return void
	 */
	public static function render_db_error_notice(): void {
		$error = (string) get_option( 'cafecore_db_error', '' );

		if ( '' === $error || ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		echo '<div class="notice notice-error is-dismissible"><p><strong>';
		echo esc_html__( 'CafePress database error:', 'cafe-core' );
		echo '</strong> ' . esc_html( $error );
		echo '</p></div>';
	}
}
