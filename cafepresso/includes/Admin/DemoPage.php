<?php
/**
 * Demo content screen.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Demo\Installer;
use CafePresso\CafeCore\Demo\Presets;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets the owner load one of the three demo cafes, and shows what it will do
 * before it does it.
 *
 * The screen exists because the wizard's last step is not where a returning
 * owner looks, and because "install demo content" is exactly the button that
 * deserves a preview: it writes dozens of rows.
 */
final class DemoPage {

	const NONCE = 'cafecore_demo_install';

	/**
	 * @return void
	 */
	public function register(): void {
		// The handler guards the capability and the nonce first.
		add_action( 'admin_post_cafecore_demo_install', array( $this, 'handle_install' ) ); // phpcs:ignore audit verified in handle_install().
	}

	/**
	 * Installs the chosen preset and sends the owner back with the report.
	 *
	 * @return void
	 */
	public function handle_install(): void {
		Admin::guard( Capabilities::MANAGE_MENU );
		check_admin_referer( self::NONCE );

		$key    = Sanitizer::key( Input::post_string( 'preset' ) );
		$report = Installer::install( $key );

		if ( is_wp_error( $report ) ) {
			Admin::finish( $this->url( array( 'cafecore_error' => urlencode( $report->get_error_message() ) ) ) );
		}

		update_option( 'cafecore_demo_report', $report, false );

		Admin::finish( $this->url( array( 'cafecore_done' => $key ) ) );
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_MENU );

		$presets = Presets::all();
		$plans   = array();

		foreach ( $presets as $key => $preset ) {
			// A dry run is cheap and honest: it counts exactly what the installer
			// would create, using the same code path, so the numbers on the screen
			// cannot drift from what the button does.
			$plan               = Installer::install( $key, true );
			$plans[ $key ]      = is_wp_error( $plan ) ? array() : $plan;
			$presets[ $key ]['plan'] = $plans[ $key ];
		}

		$report = get_option( 'cafecore_demo_report', array() );

		View::output(
			'admin/demo.php',
			array(
				'presets'    => $presets,
				'installed'  => Installer::installed(),
				'report'     => is_array( $report ) ? $report : array(),
				'nonce'      => self::NONCE,
				'action_url' => admin_url( 'admin-post.php' ),
				'done'       => Sanitizer::key( Input::get_string( 'cafecore_done' ) ),
				'error'      => Sanitizer::text( Input::get_string( 'cafecore_error' ) ),
				'wizard_url' => add_query_arg( array( 'page' => 'cafecore-wizard' ), admin_url( 'admin.php' ) ),
			)
		);
	}

	/**
	 * @param array<string,string> $args Query args.
	 * @return string
	 */
	private function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => 'cafecore-demo' ), $args ), admin_url( 'admin.php' ) );
	}
}
