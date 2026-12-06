<?php
/**
 * Reservations module.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Reservations;

use CafePress\CafeCore\Admin\ReservationsPage;
use CafePress\CafeCore\Admin\TablesPage;
use CafePress\CafeCore\Frontend\Reservations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the reservation flow.
 *
 * Unlike orders, nothing here depends on an outside plugin: booking a table only
 * needs the cafe's own hours and tables. The public form and the admin screens are
 * registered separately so a front-end request never boots the admin handlers.
 */
final class ReservationsModule {

	/**
	 * @return void
	 */
	public function register(): void {
		( new Reservations() )->register();

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			( new ReservationsPage() )->register();
			( new TablesPage() )->register();
		}
	}
}
