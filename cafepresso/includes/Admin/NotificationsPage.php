<?php
/**
 * Notification log screen.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Notifications\Channels\AdminChannel;
use CafePresso\CafeCore\Notifications\Dispatcher;
use CafePresso\CafeCore\Notifications\Event;
use CafePresso\CafeCore\Notifications\Log;
use CafePresso\CafeCore\Notifications\Retry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "did it go out?" screen.
 *
 * Three things live here, in the order an owner needs them:
 *
 *  1. **The channels and what is wrong with them** — "SMS is on but has no API key"
 *     is a sentence this screen can say before the owner wonders why no SMS came.
 *  2. **The last sends**, with the recipient masked and the error, if any.
 *  3. **A test send**, because the only way to trust an email channel is to press a
 *     button and look at your inbox.
 *
 * The settings form itself is the generic schema-driven one (`SettingsPage` with
 * the `notifications` section); this page never edits settings, it only reports.
 */
final class NotificationsPage {

	const NONCE = 'cafecore_notifications';

	/**
	 * @return void
	 */
	public function register(): void {
		// The handlers guard the capability and the nonce first.
		add_action( 'admin_post_cafecore_notification_test', array( $this, 'handle_test' ) ); // phpcs:ignore audit verified in handle_test().
		add_action( 'admin_post_cafecore_notification_retry', array( $this, 'handle_retry' ) ); // phpcs:ignore audit verified in handle_retry().
		add_action( 'admin_post_cafecore_notification_dismiss', array( $this, 'handle_dismiss' ) ); // phpcs:ignore audit verified in handle_dismiss().
		add_action( 'admin_post_cafecore_notification_delete', array( $this, 'handle_delete' ) ); // phpcs:ignore audit verified in handle_delete().
	}

	/**
	 * Sends one test message through the channels that are on.
	 *
	 * Deliberately bypasses the "is this event enabled" gate — the owner pressed a
	 * button, so the event setting is not the question they are asking — but not
	 * the channel configuration gates, because those are exactly what a test is
	 * for discovering.
	 *
	 * @return void
	 */
	public function handle_test(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$email = Sanitizer::email( Input::post_string( 'test_email' ) );

		$event = new Event(
			'contact_message',
			Event::AUDIENCE_ADMIN,
			sprintf(
				/* translators: %s: site name. */
				__( 'Test message from %s', 'cafepresso' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			),
			__( "This is a test from the CafePresso notifications screen.\n\nIf you are reading it, the channel works.", 'cafepresso' ),
			array( 'email' => $email )
		);

		$results = ( new Dispatcher() )->dispatch( $event );
		$sent    = 0;
		$failed  = array();

		foreach ( $results as $result ) {
			if ( Log::STATUS_SENT === $result['status'] ) {
				++$sent;
				continue;
			}

			if ( Log::STATUS_SKIPPED === $result['status'] ) {
				continue;
			}

			$failed[] = $result['channel'] . ': ' . $result['error'];
		}

		update_option(
			'cafecore_notification_test',
			array(
				'sent'   => $sent,
				'failed' => $failed,
				'at'     => time(),
			),
			false
		);

		Admin::finish( $this->url( array( 'cafecore_tested' => '1' ) ) );
	}

	/**
	 * Runs one retry pass now.
	 *
	 * @return void
	 */
	public function handle_retry(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		$summary = Retry::run();

		update_option( 'cafecore_notification_retry_result', $summary, false );

		Admin::finish( $this->url( array( 'cafecore_retried' => '1' ) ) );
	}

	/**
	 * Dismisses one in-admin notice.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		Admin::guard( Capabilities::MANAGE_ORDERS );
		check_admin_referer( self::NONCE );

		AdminChannel::dismiss( Input::post_string( 'notice_id' ) );

		Admin::finish( $this->url() );
	}

	/**
	 * Deletes one log row.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( self::NONCE );

		Log::delete( Input::post_int( 'log_id', 0, PHP_INT_MAX, 0 ) );

		Admin::finish( $this->url( array( 'cafecore_deleted' => '1' ) ) );
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );

		$dispatcher = new Dispatcher();
		$channels   = array();

		foreach ( $dispatcher->channels() as $slug => $channel ) {
			$channels[ $slug ] = array(
				'label'   => $channel->label(),
				'enabled' => in_array( $slug, $dispatcher->enabled_channels(), true ),
				'ready'   => '' === $channel->skip_reason(
					new Event( 'contact_message', Event::AUDIENCE_ADMIN, '', '', array( 'email' => (string) Settings::get( 'contact.email', '' ) ) )
				),
				'reason'  => $channel->skip_reason(
					new Event( 'contact_message', Event::AUDIENCE_ADMIN, '', '', array( 'email' => (string) Settings::get( 'contact.email', '' ) ) )
				),
			);
		}

		View::output(
			'admin/notifications.php',
			array(
				'channels'   => $channels,
				'log'        => Log::recent( Log::PAGE_SIZE ),
				'counts'     => Log::counts(),
				'notices'    => AdminChannel::pending(),
				'pending'    => count( Retry::queue() ),
				'test'       => get_option( 'cafecore_notification_test', array() ),
				'retry'      => get_option( 'cafecore_notification_retry_result', array() ),
				'nonce'      => self::NONCE,
				'action_url' => admin_url( 'admin-post.php' ),
				// The settings that drive all of this live on the generic settings
				// screen; this page reports and tests, it never edits.
				'settings_url' => add_query_arg(
					array(
						'page'    => 'cafecore-settings',
						'section' => 'notifications',
					),
					admin_url( 'admin.php' )
				),
				'tested'     => '1' === Input::get_key( 'cafecore_tested' ),
				'retried'    => '1' === Input::get_key( 'cafecore_retried' ),
				'deleted'    => '1' === Input::get_key( 'cafecore_deleted' ),
			)
		);
	}

	/**
	 * @param array<string,string> $args Query args.
	 * @return string
	 */
	private function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => 'cafecore-notifications' ), $args ), admin_url( 'admin.php' ) );
	}
}
