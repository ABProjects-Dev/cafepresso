<?php
/**
 * Orders module.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Orders;

use CafePress\CafeCore\Core\Requirements;
use CafePress\CafeCore\Integrations\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the order flow: the public endpoint always, the shop bridge only when a
 * shop exists. A site without WooCommerce keeps working — the menu renders, the
 * QR codes resolve, and ordering is simply not offered.
 */
final class OrdersModule {

	/**
	 * @return void
	 */
	public function register(): void {
		( new CartEndpoint() )->register();
		( new PlaceOrder() )->register();

		if ( Requirements::has_woocommerce() ) {
			( new WooCommerce() )->register();
		}
	}
}
