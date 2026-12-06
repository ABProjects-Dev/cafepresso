<?php
/**
 * Dine-in / pickup / delivery rules.
 *
 * All three are one setting each, but each carries its own validation and its own
 * money. Centralising them keeps a single answer to the questions that actually
 * cost money: may this order be placed at all, and what is the delivery fee?
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Service types and their order rules.
 */
final class ServiceType {

	const DINE_IN  = 'dine_in';
	const PICKUP   = 'pickup';
	const DELIVERY = 'delivery';

	/**
	 * Every service type.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array( self::DINE_IN, self::PICKUP, self::DELIVERY );
	}

	/**
	 * Labels for the checkout radio group.
	 *
	 * @return array<string,string>
	 */
	public static function choices(): array {
		return array(
			self::DINE_IN  => __( 'Dine in', 'cafepresso' ),
			self::PICKUP   => __( 'Pickup', 'cafepresso' ),
			self::DELIVERY => __( 'Delivery', 'cafepresso' ),
		);
	}

	/**
	 * Service types the owner enabled. Dine-in is the fallback so the checkout can
	 * never end up with no option at all.
	 *
	 * @return string[]
	 */
	public static function enabled(): array {
		$map = array(
			self::DINE_IN  => 'orders.service_dine_in',
			self::PICKUP   => 'orders.service_pickup',
			self::DELIVERY => 'orders.service_delivery',
		);

		$enabled = array();

		foreach ( $map as $type => $path ) {
			if ( (bool) Settings::get( $path, true ) ) {
				$enabled[] = $type;
			}
		}

		return $enabled ? $enabled : array( self::DINE_IN );
	}

	/**
	 * Sanitizes a submitted service type. Unknown or disabled types collapse to
	 * the first enabled one rather than failing — a stale cart must not block a
	 * checkout because the owner turned delivery off five minutes ago.
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	public static function sanitize( $value ): string {
		$type    = Sanitizer::choice( $value, self::all(), '' );
		$enabled = self::enabled();

		return in_array( $type, $enabled, true ) ? $type : $enabled[0];
	}

	/**
	 * Human label of a stored type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function label( string $type ): string {
		$choices = self::choices();

		return isset( $choices[ $type ] ) ? $choices[ $type ] : (string) $type;
	}

	/**
	 * Fee for the chosen type. Only delivery can carry one.
	 *
	 * @param string $type Type.
	 * @return float
	 */
	public static function fee( string $type ): float {
		if ( self::DELIVERY !== $type ) {
			return 0.0;
		}

		return Numbers::round_money( max( 0.0, (float) Settings::get( 'orders.delivery_fee', 0.0 ) ) );
	}

	/**
	 * Minimum subtotal required for the chosen type, 0 when none.
	 *
	 * The minimum applies to delivery and pickup, never to dine-in: a guest
	 * sitting at a table must be able to order one espresso.
	 *
	 * @param string $type Type.
	 * @return float
	 */
	public static function minimum( string $type ): float {
		if ( self::DINE_IN === $type ) {
			return 0.0;
		}

		return Numbers::round_money( max( 0.0, (float) Settings::get( 'orders.min_order', 0.0 ) ) );
	}

	/**
	 * Validates a subtotal against the rules of a service type.
	 *
	 * @param string $type     Type.
	 * @param float  $subtotal Items subtotal, fees excluded.
	 * @return array{ok:bool,code:string,message:string,minimum:float}
	 */
	public static function validate( string $type, float $subtotal ): array {
		$type    = self::sanitize( $type );
		$minimum = self::minimum( $type );

		if ( $minimum <= 0 || $subtotal + 0.0001 >= $minimum ) {
			return array(
				'ok'      => true,
				'code'    => '',
				'message' => '',
				'minimum' => $minimum,
			);
		}

		return array(
			'ok'      => false,
			'code'    => 'min_order',
			'message' => sprintf(
				/* translators: 1: formatted minimum amount, 2: service type label. */
				__( 'The minimum order for %2$s is %1$s.', 'cafepresso' ),
				Numbers::money( $minimum ),
				self::label( $type )
			),
			'minimum' => $minimum,
		);
	}

	/**
	 * Whether ordering is turned on at all. The setting is independent of
	 * WooCommerce being active (an owner may plan ahead), so callers that need
	 * a working checkout must check `Requirements::has_woocommerce()` too.
	 *
	 * @return bool
	 */
	public static function ordering_enabled(): bool {
		return (bool) Settings::get( 'orders.enabled', true );
	}
}
