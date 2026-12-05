<?php
/**
 * Opening hours screen.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Admin;

use CafePress\CafeCore\Core\Capabilities;
use CafePress\CafeCore\Core\Schema;
use CafePress\CafeCore\Core\Settings;
use CafePress\CafeCore\Helpers\Input;
use CafePress\CafeCore\Helpers\Sanitizer;
use CafePress\CafeCore\Helpers\View;
use CafePress\CafeCore\Options\OpeningHours;
use CafePress\CafeCore\Options\SpecialHours;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weekly hours plus date exceptions.
 *
 * Uses admin-post.php instead of the Settings API because the weekly schedule and
 * the exceptions are two different stores (option + table) that must be saved in
 * one request with one nonce.
 */
final class HoursPage {

	const NONCE = 'cafecore_save_hours';

	/**
	 * @return void
	 */
	public function register(): void {
		// Every callback below starts with Admin::guard() + check_admin_referer().
		add_action( 'admin_post_cafecore_save_hours', array( $this, 'handle_save' ) ); // phpcs:ignore audit verified in handle_save().
		add_action( 'admin_post_cafecore_save_exception', array( $this, 'handle_exception' ) ); // phpcs:ignore audit verified in handle_exception().
		add_action( 'admin_post_cafecore_delete_exception', array( $this, 'handle_delete_exception' ) ); // phpcs:ignore audit verified in handle_delete_exception().
	}

	/**
	 * Saves the weekly schedule and slot settings.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$week = Schema::sanitize_week( Input::post_array( 'weekly' ) );

		Settings::update(
			array(
				'hours' => array(
					'weekly'           => $week,
					'slot_resolution'  => Input::post_int( 'slot_resolution', 5, 120, 30 ),
					'last_reservation' => Input::post_int( 'last_reservation', 0, 240, 30 ),
				),
			)
		);

		Admin::finish(
			add_query_arg( array( 'page' => 'cafecore-hours', 'cafecore_saved' => '1' ), admin_url( 'admin.php' ) )
		);
	}

	/**
	 * Adds or replaces one date exception.
	 *
	 * @return void
	 */
	public function handle_exception(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$date = Sanitizer::text( Input::post_string( 'exception_date' ) );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			Admin::finish( add_query_arg( array( 'page' => 'cafecore-hours', 'cafecore_error' => 'date' ), admin_url( 'admin.php' ) ) );
		}

		$saved = SpecialHours::save(
			$date,
			Input::post_bool( 'exception_closed' ),
			Input::post_string( 'exception_open' ),
			Input::post_string( 'exception_close' ),
			Input::post_string( 'exception_note' )
		);

		if ( ! $saved ) {
			// Silently redirecting would look like success; the screen must say so.
			Admin::finish( add_query_arg( array( 'page' => 'cafecore-hours', 'cafecore_error' => 'time' ), admin_url( 'admin.php' ) ) );
		}

		Admin::finish(
			add_query_arg( array( 'page' => 'cafecore-hours', 'cafecore_saved' => '1' ), admin_url( 'admin.php' ) )
		);
	}

	/**
	 * Removes one date exception.
	 *
	 * @return void
	 */
	public function handle_delete_exception(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$date = Sanitizer::text( Input::post_string( 'exception_date' ) );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			SpecialHours::delete( $date );
		}

		Admin::finish(
			add_query_arg( array( 'page' => 'cafecore-hours', 'cafecore_saved' => '1' ), admin_url( 'admin.php' ) )
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );

		$status = OpeningHours::status();

		$labels = array(
			'open'            => __( 'Open now', 'cafe-core' ),
			'before_opening'  => __( 'Closed — opens later today', 'cafe-core' ),
			'after_closing'   => __( 'Closed — already closed today', 'cafe-core' ),
			'closed_day'      => __( 'Closed today', 'cafe-core' ),
			'special_closed'  => __( 'Closed today (special date)', 'cafe-core' ),
		);

		View::output(
			'admin/hours.php',
			array(
				'week'         => OpeningHours::week(),
				'weekdays'     => Schema::weekday_choices(),
				'exceptions'   => SpecialHours::upcoming( 20 ),
				'status'       => $status,
				'status_label' => isset( $labels[ $status['reason'] ] ) ? $labels[ $status['reason'] ] : __( 'Closed', 'cafe-core' ),
				'action_url'   => admin_url( 'admin-post.php' ),
				'slot_resolution' => (int) Settings::get( 'hours.slot_resolution', 30 ),
				'last_reservation' => (int) Settings::get( 'hours.last_reservation', 30 ),
			)
		);
	}
}
