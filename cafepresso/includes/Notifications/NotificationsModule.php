<?php
/**
 * Notifications module.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the notification layer.
 *
 * Everything is lazy: registering the module attaches action handlers and nothing
 * else. A site that never takes a booking pays for a handful of `add_action()`
 * calls and nothing more.
 */
final class NotificationsModule {

	/**
	 * @return void
	 */
	public function register(): void {
		// Handlers only: the admin screen is registered by Admin\Admin, like
		// every other screen, so there is one place that lists them.
		( new Notifier() )->register();

		// The admin-notice channel is only drawn inside wp-admin, so the drawing
		// half is registered there and nowhere else.
		if ( is_admin() ) {
			( new AdminNotices() )->register();
		}
	}
}
