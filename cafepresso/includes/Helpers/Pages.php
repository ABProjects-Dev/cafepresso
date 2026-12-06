<?php
/**
 * Required page provisioning.
 *
 * Creates the pages the product needs (menu, reservations, gallery, contact,
 * order tracking) once. Never overwrites an existing page: if a page with the
 * target slug already exists it is adopted instead of duplicated.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

use CafePresso\CafeCore\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs and adopts the product's pages.
 */
final class Pages {

	/**
	 * Page definitions: key => [slug, option key, title, content, template, ready].
	 *
	 * `ready` is false while the module that renders the page has not shipped yet:
	 * a page is only created when something can actually fill it, so a visitor can
	 * never land on an empty page created by us.
	 *
	 * @return array<string,array{slug:string,option:string,title:string,content:string,template:string,ready:bool}>
	 */
	public static function definitions(): array {
		return array(
			'menu'         => array(
				'ready'    => true,
				'slug'     => 'menu',
				'option'   => 'cafecore_page_menu',
				'title'    => __( 'Menu', 'cafepresso' ),
				'content'  => '',
				'template' => 'templates/page-menu.php',
			),
			'reservations' => array(
				'ready'    => true,
				'slug'     => 'reservations',
				'option'   => 'cafecore_page_reservations',
				'title'    => __( 'Table reservation', 'cafepresso' ),
				'content'  => '',
				'template' => 'templates/page-reservations.php',
			),
			'checkout'     => array(
				'ready'    => true,
				'slug'     => 'order',
				'option'   => 'cafecore_page_checkout',
				'title'    => __( 'Your order', 'cafepresso' ),
				'content'  => '[cafecore_checkout]',
				'template' => 'templates/page-checkout.php',
			),
			'gallery'      => array(
				'ready'    => true,
				'slug'     => 'gallery',
				'option'   => 'cafecore_page_gallery',
				'title'    => __( 'Gallery', 'cafepresso' ),
				'content'  => '[cafecore_gallery]',
				'template' => '',
			),
			'contact'      => array(
				'ready'    => true,
				'slug'     => 'contact',
				'option'   => 'cafecore_page_contact',
				'title'    => __( 'Contact us', 'cafepresso' ),
				'content'  => '[cafecore_contact_form]',
				'template' => '',
			),
			'tracking'     => array(
				'ready'    => true,
				'slug'     => 'order-tracking',
				'option'   => 'cafecore_page_tracking',
				'title'    => __( 'Track your order', 'cafepresso' ),
				'content'  => '[cafecore_order_tracking]',
				'template' => '',
			),
		);
	}

	/**
	 * Whether anything is ready to be provisioned yet.
	 *
	 * Used to decide if an update has to re-run Pages::install(): once a page is
	 * created the stored ids are authoritative, and re-running on every request
	 * would be a query per visit for no gain.
	 *
	 * @return bool
	 */
	public static function has_ready_pages(): bool {
		foreach ( self::definitions() as $definition ) {
			if ( ! empty( $definition['ready'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a page should exist at all right now.
	 *
	 * Only the checkout depends on something outside the plugin. Keeping the rule
	 * here means install(), has_ready_pages() and the tests all agree.
	 *
	 * @param string $key Page key.
	 * @return bool
	 */
	public static function can_install( string $key ): bool {
		if ( 'checkout' === $key ) {
			return \CafePresso\CafeCore\Core\Requirements::has_woocommerce();
		}

		return true;
	}

	/**
	 * Installs only the pages whose module already shipped.
	 *
	 * Hooked on `init` while something is ready: cheap (one option read) and it
	 * makes a site that was installed before a page existed self-healing, without
	 * a manual "create page" step the owner would have to discover.
	 *
	 * @return void
	 */
	public static function install_ready(): void {
		self::install();
	}

	/**
	 * Creates/adopts every page. Idempotent; safe to call on each update.
	 *
	 * @return array<string,int> Page key => post id.
	 */
	public static function install(): array {
		$ids = array();

		foreach ( self::definitions() as $key => $definition ) {
			// The checkout page is only useful when a guest can actually check out:
			// creating an "order" page on a site without WooCommerce would be a
			// page that only says "not available".
			if ( empty( $definition['ready'] ) || ! self::can_install( $key ) ) {
				continue;
			}

			$existing = (int) get_option( $definition['option'], 0 );

			if ( $existing > 0 && 'page' === get_post_type( $existing ) && 'trash' !== get_post_status( $existing ) ) {
				$ids[ $key ] = $existing;
				continue;
			}

			$found = get_page_by_path( $definition['slug'], OBJECT, 'page' );

			if ( $found instanceof \WP_Post ) {
				update_option( $definition['option'], $found->ID, false );
				$ids[ $key ] = (int) $found->ID;
				continue;
			}

			$meta = array( '_cafecore_created_page' => $key );

			// The companion template ships in the plugin and is registered with the
			// theme (functions.php), so the page keeps its layout on any theme. An
			// empty template means "use the theme's page.php".
			if ( '' !== (string) $definition['template'] ) {
				$meta['_wp_page_template'] = $definition['template'];
			}

			$page_id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $definition['title'],
					'post_name'      => $definition['slug'],
					'post_content'   => $definition['content'],
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'meta_input'     => $meta,
				),
				true
			);

			if ( is_wp_error( $page_id ) ) {
				continue;
			}

			update_option( $definition['option'], (int) $page_id, false );
			$ids[ $key ] = (int) $page_id;
		}

		if ( isset( $ids['menu'] ) ) {
			Settings::update_value( 'menu.page_id', $ids['menu'] );
		}

		// The checkout page id lives in its own option (`cafecore_page_checkout`),
		// not in settings: the settings schema is a strict whitelist of owner-editable
		// values and a page id is neither editable nor a setting.

		return $ids;
	}

	/**
	 * URL of a provisioned page, or '' when it does not exist.
	 *
	 * @param string               $key  Page key from definitions().
	 * @param array<string,string> $args Query args to append (e.g. a booking token).
	 * @return string
	 */
	public static function url( string $key, array $args = array() ): string {
		$definitions = self::definitions();

		if ( ! isset( $definitions[ $key ] ) ) {
			return '';
		}

		$page_id = (int) get_option( $definitions[ $key ]['option'], 0 );

		if ( $page_id <= 0 ) {
			return '';
		}

		$permalink = get_permalink( $page_id );

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return '';
		}

		// Args are appended here rather than by each caller so every deep link —
		// a booking token, a QR source — goes through one place and cannot end up
		// with a hand-built query string on the wrong side of a pretty permalink.
		return $args ? (string) add_query_arg( array_map( 'strval', $args ), $permalink ) : $permalink;
	}
}
