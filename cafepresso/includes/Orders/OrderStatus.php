<?php
/**
 * Cafe order statuses.
 *
 * A cafe does not think in "processing"/"on-hold". It thinks: received, being
 * made, ready at the counter, done. These statuses are registered on WooCommerce
 * when it is active and are *always* available as a pure data map, so the rest of
 * the plugin can label an order without WooCommerce loaded (tests, CLI, emails).
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status definitions, transitions and the WooCommerce registration.
 */
final class OrderStatus {

	const RECEIVED   = 'cp-received';
	const PREPARING  = 'cp-preparing';
	const READY      = 'cp-ready';
	const COMPLETED  = 'cp-completed';
	const CANCELLED  = 'cp-cancelled';

	/**
	 * Every status this plugin introduces, keyed by the *unprefixed* slug used in
	 * settings and REST payloads.
	 *
	 * @return array<string,array{label:string,internal:bool,color:string}>
	 */
	public static function definitions(): array {
		return array(
			'received'  => array(
				'label'    => _x( 'Received', 'order status', 'cafepresso' ),
				'internal' => false,
				'color'    => '#2271b1',
			),
			'preparing' => array(
				'label'    => _x( 'Preparing', 'order status', 'cafepresso' ),
				'internal' => false,
				'color'    => '#dba617',
			),
			'ready'     => array(
				'label'    => _x( 'Ready', 'order status', 'cafepresso' ),
				'internal' => false,
				'color'    => '#00a32a',
			),
			'completed' => array(
				'label'    => _x( 'Completed', 'order status', 'cafepresso' ),
				'internal' => false,
				'color'    => '#2c3338',
			),
			'cancelled' => array(
				'label'    => _x( 'Cancelled', 'order status', 'cafepresso' ),
				'internal' => false,
				'color'    => '#b32d2e',
			),
		);
	}

	/**
	 * Full WooCommerce status key (`wc-…`) for a short slug.
	 *
	 * @param string $slug received|preparing|ready|completed|cancelled.
	 * @return string '' when unknown.
	 */
	public static function key( string $slug ): string {
		$slug = self::normalize( $slug );

		// `wc-cp-…` is the registered post status; WooCommerce stores and compares
		// exactly this string, so `wc-ready` would be a status nobody registered.
		return '' === $slug ? '' : 'wc-cp-' . $slug;
	}

	/**
	 * Accepts "preparing", "cp-preparing" or "wc-cp-preparing" and returns the
	 * short slug. Anything else returns ''.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize( string $value ): string {
		$value = strtolower( trim( $value ) );
		$value = (string) preg_replace( '/^(wc-)?cp-/', '', $value );

		return isset( self::definitions()[ $value ] ) ? $value : '';
	}

	/**
	 * Human label of any status, our own or a WooCommerce one.
	 *
	 * @param string $status WooCommerce status with or without the `wc-` prefix.
	 * @return string
	 */
	public static function label( string $status ): string {
		$slug = self::normalize( $status );

		if ( '' !== $slug ) {
			return (string) self::definitions()[ $slug ]['label'];
		}

		$map = array(
			'pending'    => __( 'Pending payment', 'cafepresso' ),
			'processing' => __( 'Processing', 'cafepresso' ),
			'on-hold'    => __( 'On hold', 'cafepresso' ),
			'refunded'   => __( 'Refunded', 'cafepresso' ),
			'failed'     => __( 'Failed', 'cafepresso' ),
			'trash'      => __( 'Trashed', 'cafepresso' ),
		);

		$bare = (string) preg_replace( '/^wc-/', '', strtolower( trim( $status ) ) );

		return isset( $map[ $bare ] ) ? $map[ $bare ] : $bare;
	}

	/**
	 * Whether a move from one status to another is allowed.
	 *
	 * The rules are deliberately narrow: the kitchen moves one step at a time
	 * (received never jumps to completed), one step back is an allowed undo
	 * (preparing to received), a completed order can be reopened to ready (a
	 * mistake at the counter), and a cancelled order cannot be revived into the
	 * flow directly — only back to received, explicitly.
	 *
	 * @param string $from Current status.
	 * @param string $to   Target status.
	 * @return bool
	 */
	public static function can_transition( string $from, string $to ): bool {
		$from = self::normalize( $from );
		$to   = self::normalize( $to );

		if ( '' === $to ) {
			return false;
		}

		if ( '' === $from ) {
			// An order that is still pending/processing may enter the flow anywhere
			// except backwards into "received".
			return 'received' !== $to;
		}

		if ( $from === $to ) {
			return false;
		}

		$allowed = array(
			'received'  => array( 'preparing', 'ready', 'cancelled' ),
			'preparing' => array( 'ready', 'received', 'cancelled' ),
			'ready'     => array( 'completed', 'preparing', 'cancelled' ),
			'completed' => array( 'ready' ),
			'cancelled' => array( 'received' ),
		);

		return in_array( $to, $allowed[ $from ], true );
	}

	/**
	 * Next statuses offered in the admin UI for a given order.
	 *
	 * @param string $from Current status.
	 * @return array<string,string> slug => label.
	 */
	public static function next_choices( string $from ): array {
		$choices = array();
		$labels  = self::definitions();

		foreach ( array_keys( $labels ) as $slug ) {
			if ( self::can_transition( $from, $slug ) ) {
				$choices[ $slug ] = (string) $labels[ $slug ]['label'];
			}
		}

		return $choices;
	}

	/**
	 * Registers the statuses with WooCommerce. No-op when WooCommerce is absent,
	 * so the plugin keeps working (and testing) without it.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wc_order_statuses', array( $this, 'add_to_dropdown' ) );
		add_action( 'init', array( $this, 'register_post_statuses' ), 12 );
	}

	/**
	 * Adds our statuses to the WooCommerce order-status dropdown, keeping the
	 * core ones and their order.
	 *
	 * @param array<string,string> $statuses Existing statuses.
	 * @return array<string,string>
	 */
	public function add_to_dropdown( array $statuses ): array {
		$out = $statuses;

		foreach ( self::definitions() as $slug => $definition ) {
			$out[ 'wc-cp-' . $slug ] = (string) $definition['label'];
		}

		return $out;
	}

	/**
	 * Registers the post statuses WooCommerce needs to store the values.
	 *
	 * @return void
	 */
	public function register_post_statuses(): void {
		if ( ! function_exists( 'register_post_status' ) ) {
			return;
		}

		foreach ( self::definitions() as $slug => $definition ) {
			register_post_status(
				'wc-cp-' . $slug,
				array(
					'label'                     => (string) $definition['label'],
					'public'                    => false,
					'internal'                  => (bool) $definition['internal'],
					'protected'                 => true,
					'exclude_from_search'       => true,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					'label_count'               => array(
						'singular' => (string) $definition['label'] . ' <span class="count">(%s)</span>',
						'plural'   => (string) $definition['label'] . ' <span class="count">(%s)</span>',
						'context'  => null,
						'domain'   => 'cafepresso',
					),
				)
			);
		}
	}
}
