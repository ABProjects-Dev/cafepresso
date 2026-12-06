<?php
/**
 * Admin module.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Plugin;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the admin screens, assets and notices.
 */
final class Admin {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( new Menu(), 'register' ) );
		add_action( 'admin_enqueue_scripts', array( new Assets(), 'enqueue' ) );
		add_action( 'admin_notices', array( Plugin::class, 'render_db_error_notice' ) );
		add_action( 'admin_notices', array( Plugin::class, 'render_boot_problem_notice' ) );
		add_action( 'admin_head', array( $this, 'print_rtl_styles' ) );
		add_action( 'admin_footer', array( $this, 'print_copy_helper' ) );
		add_filter( 'plugin_action_links_' . CAFECORE_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );

		$settings_page = new SettingsPage();
		$settings_page->register();

		$dashboard = new Dashboard();
		$dashboard->register();

		$wizard = new Wizard();
		$wizard->register();

		$hours = new HoursPage();
		$hours->register();

		$option_groups = new OptionGroupsPage();
		$option_groups->register();

		$qr = new QrPage();
		$qr->register();

		$orders = new OrdersPage();
		$orders->register();

		$demo = new DemoPage();
		$demo->register();

		$notifications = new NotificationsPage();
		$notifications->register();
	}

	/**
	 * Ends an admin request after sending the browser somewhere.
	 *
	 * Production: redirect then exit. Tests: a RedirectSignal, because exit()
	 * would kill the whole test run (see Core\RedirectSignal).
	 *
	 * @param string $url Target URL.
	 * @return void
	 */
	public static function finish( string $url ): void {
		wp_safe_redirect( $url );

		if ( defined( 'CAFECORE_TESTS' ) && CAFECORE_TESTS ) {
			throw new \CafePresso\CafeCore\Core\RedirectSignal( $url );
		}

		exit;
	}

	/**
	 * Bails out when the current request is not for an admin screen the user may
	 * see. Keeps every screen's render method free of permission checks.
	 *
	 * @param string $capability Capability constant.
	 * @return bool
	 */
	public static function guard( string $capability ): bool {
		if ( ! Capabilities::current_user_can( $capability ) ) {
			wp_die(
				esc_html__( 'You are not allowed to access this page.', 'cafepresso' ),
				esc_html__( 'Access denied', 'cafepresso' ),
				array( 'response' => 403 )
			);
		}

		return true;
	}

	/**
	 * Adds a "copy" link next to fields flagged with data-cafecore-copyable.
	 *
	 * Implemented as an admin_footer script printed once, so it works on every
	 * screen (settings, hours, option groups) without duplicating markup.
	 *
	 * @return void
	 */
	public function print_copy_helper(): void {
		if ( ! self::is_cafecore_screen() ) {
			return;
		}
		?>
		<script>
		document.addEventListener('DOMContentLoaded', function () {
			document.querySelectorAll('.cafecore-admin input[readonly], .cafecore-admin code').forEach(function (node) {
				node.addEventListener('dblclick', function () {
					if (!navigator.clipboard) { return; }
					navigator.clipboard.writeText(node.value || node.textContent || '');
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * Forces RTL on CafePresso screens when the setting says so, even if the site
	 * language is English (a very common setup for Iranian shops).
	 *
	 * @return void
	 */
	public function print_rtl_styles(): void {
		if ( ! self::is_cafecore_screen() ) {
			return;
		}

		// The setting defaults to true (Iranian shops are the main audience) but
		// must actually be honoured, otherwise an English site can never opt out.
		if ( (bool) Settings::get( 'general.admin_rtl', true ) && ! is_rtl() ) {
			echo '<style id="cafecore-force-rtl">#wpcontent,#wpbody,#wpbody-content,.cafecore-admin{direction:rtl;text-align:right}.cafecore-admin .form-table th{text-align:right}</style>';
		}
	}

	/**
	 * Adds a marker class so our CSS is scoped.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function body_class( string $classes ): string {
		if ( self::is_cafecore_screen() ) {
			$classes .= ' cafecore-admin';
		}

		return $classes;
	}

	/**
	 * Whether the current admin page belongs to the plugin.
	 *
	 * @return bool
	 */
	public static function is_cafecore_screen(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		return 0 === strpos( Input::get_key( 'page' ), 'cafecore' );
	}

	/**
	 * Adds quick links on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return $links;
		}

		$extra = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=cafecore-settings' ) ) . '">' . esc_html__( 'Settings', 'cafepresso' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=cafecore-dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'cafepresso' ) . '</a>',
		);

		return array_merge( $extra, $links );
	}
}
