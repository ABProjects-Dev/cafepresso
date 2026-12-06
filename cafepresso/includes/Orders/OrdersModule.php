<?php
/**
 * Orders module.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Core\Requirements;
use CafePresso\CafeCore\Integrations\WooCommerce;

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
