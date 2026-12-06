<?php
/**
 * Setup wizard.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Schema;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Five-step guided setup. Each step saves through Settings::update() so the same
 * validation that protects the settings screen protects the wizard.
 */
final class Wizard {

	const NONCE         = 'cafecore_wizard_step';
	const TOTAL_STEPS   = 5;
	const COMPLETED_KEY = 'cafecore_wizard_completed';

	/**
	 * @return void
	 */
	public function register(): void {
		// Both handlers call Admin::guard() + check_admin_referer() as their first
		// two statements; the nonce action is self::NONCE.
		add_action( 'admin_post_cafecore_wizard_save', array( $this, 'handle_save' ) ); // phpcs:ignore audit verified in handle_save().
		add_action( 'admin_post_cafecore_wizard_finish', array( $this, 'handle_finish' ) ); // phpcs:ignore audit verified in handle_finish().
	}

	/**
	 * Handles "Next" on any step.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$step = Input::post_int( 'step', 1, self::TOTAL_STEPS, 1 );
		$data = $this->collect( $step );

		if ( $data ) {
			Settings::update( $data );
		}

		$next = min( self::TOTAL_STEPS, $step + 1 );

		wp_safe_redirect( add_query_arg( array( 'page' => 'cafecore-wizard', 'step' => $next ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handles "Finish".
	 *
	 * @return void
	 */
	public function handle_finish(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$data = $this->collect( self::TOTAL_STEPS );
		if ( $data ) {
			Settings::update( $data );
		}

		update_option( self::COMPLETED_KEY, time(), false );

		// The last step asks which demo cafe to start from. "none" is a real
		// answer: the wizard must not install coffee on a site that already has a
		// menu, and it must not install anything at all unless asked.
		$preset = Sanitizer::key( Input::post_string( 'demo_preset' ) );

		if ( '' !== $preset && 'none' !== $preset ) {
			$report = \CafePresso\CafeCore\Demo\Installer::install( $preset );

			if ( is_array( $report ) ) {
				update_option( 'cafecore_demo_report', $report, false );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cafecore-dashboard&cafecore_wizard=done' ) );
		exit;
	}

	/**
	 * Maps the posted step fields to a partial settings tree.
	 *
	 * Only whitelisted fields are read; everything is sanitized again by the
	 * schema, so this method cannot introduce a value the settings screen rejects.
	 *
	 * @param int $step Step number.
	 * @return array<string,mixed>
	 */
	private function collect( int $step ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
		switch ( $step ) {
			case 1:
				return array(
					'general' => array(
						'business_name'  => Input::post_string( 'business_name' ),
						'tagline'        => Input::post_string( 'tagline' ),
						'numeral_system' => Sanitizer::choice( Input::post_string( 'numeral_system' ), Schema::NUMERAL_SYSTEMS, 'latin' ),
						'date_format'    => Sanitizer::choice( Input::post_string( 'date_format' ), Schema::DATE_FORMATS, 'jalali' ),
					),
					'contact' => array(
						'phone'    => Sanitizer::phone( Input::post_string( 'phone' ) ),
						'whatsapp' => Sanitizer::whatsapp( Input::post_string( 'whatsapp' ) ),
						'email'    => Sanitizer::email( Input::post_string( 'email' ) ),
						'address'  => Input::post_string( 'address' ),
					),
				);

			case 2:
				return array(
					'general' => array(
						'logo_id'    => Sanitizer::attachment_id( Input::post_int( 'logo_id', 0, PHP_INT_MAX, 0 ) ),
						'favicon_id' => Sanitizer::attachment_id( Input::post_int( 'favicon_id', 0, PHP_INT_MAX, 0 ) ),
					),
				);

			case 3:
				return array(
					'hours' => array(
						'weekly' => Schema::sanitize_week( Input::post_array( 'weekly' ) ),
					),
				);

			case 4:
				return array(
					'menu'     => array(
						'enable_ordering' => Input::post_bool( 'enable_ordering' ),
						'enable_whatsapp' => Input::post_bool( 'enable_whatsapp' ),
						'per_page'        => Input::post_int( 'per_page', 4, 96, 24 ),
					),
					'orders'   => array(
						'enabled' => Input::post_bool( 'enable_ordering' ),
					),
					'reservations' => array(
						'enabled'            => Input::post_bool( 'enable_reservations' ),
						'require_approval'   => Input::post_bool( 'require_approval' ),
						'max_party_size'     => Input::post_int( 'max_party_size', 1, 50, 10 ),
					),
				);

			case 5:
			default:
				return array();
		}
		// phpcs:enable
	}


	/**
	 * Renders the wizard.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );

		$step = Input::get_int( 'step', 1, self::TOTAL_STEPS, 1 );

		View::output(
			'admin/wizard.php',
			array(
				'step'       => $step,
				'total'      => self::TOTAL_STEPS,
				'nonce'      => self::NONCE,
				'settings'   => Settings::all(),
				'weekdays'   => Schema::weekday_choices(),
				'action_url' => admin_url( 'admin-post.php' ),
				'is_last'    => self::TOTAL_STEPS === $step,
				'presets'    => \CafePresso\CafeCore\Demo\Presets::choices(),
				'demo_url'   => add_query_arg( array( 'page' => 'cafecore-demo' ), admin_url( 'admin.php' ) ),
			)
		);
	}
}
