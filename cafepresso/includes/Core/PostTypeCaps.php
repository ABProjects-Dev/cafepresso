<?php
/**
 * Maps the plugin's custom post-type capabilities onto the plugin's own
 * capabilities.
 *
 * WordPress generates "edit_cp_menu_items", "delete_others_cp_menu_item", … for a
 * custom post type. Granting those to roles would duplicate our permission model,
 * so they are translated here into the six capabilities declared in
 * Capabilities. Result: an administrator or shop manager with
 * `cafecore_manage_menu` can edit products, and nothing else is implied.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translates cp_* post type capabilities.
 */
final class PostTypeCaps {

	/**
	 * Post type => required plugin capability.
	 *
	 * @return array<string,string>
	 */
	public static function map(): array {
		$map = array(
			'cp_menu_item'    => Capabilities::MANAGE_MENU,
			'cp_option_group' => Capabilities::MANAGE_MENU,
			'cp_gallery_item' => Capabilities::MANAGE_MENU,
			'cp_message'      => Capabilities::MANAGE_SETTINGS,
		);

		/**
		 * Filters the post type capability map.
		 *
		 * @param array<string,string> $map Post type => capability.
		 */
		return (array) apply_filters( 'cafecore/capabilities/post_type_map', $map );
	}

	/**
	 * Resolves a WordPress capability list for one of our post types.
	 *
	 * @param string[] $caps    Primitive capabilities required.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User id.
	 * @param array    $args    Extra args (post id, etc).
	 * @return string[]
	 */
	public static function translate( array $caps, string $cap, int $user_id, array $args ): array {
		$post_type = self::detect_post_type( $cap, $args );

		if ( '' === $post_type ) {
			return $caps;
		}

		$map = self::map();

		if ( ! isset( $map[ $post_type ] ) ) {
			return $caps;
		}

		// "read" must stay "read": every logged-in user needs it for the admin bar
		// and the media modal to behave, and it grants no write access. Every
		// read_*_cp_menu_items variant (read_private_…) is covered by the prefix
		// check, so a new core capability name cannot accidentally require the
		// management cap.
		if ( 0 === strpos( $cap, 'read' ) ) {
			return array( 'read' );
		}

		return array( $map[ $post_type ] );
	}

	/**
	 * Finds the post type a capability belongs to.
	 *
	 * @param string $cap  Capability.
	 * @param array  $args Args.
	 * @return string Post type or '' when the capability is not ours.
	 */
	public static function detect_post_type( string $cap, array $args = array() ): string {
		foreach ( array_keys( self::map() ) as $post_type ) {
			$singular = $post_type;
			$plural   = $post_type . 's';

			// edit_post, delete_post, publish_post … with a post id in $args[0].
			if ( in_array( $cap, array( 'edit_post', 'delete_post', 'read_post', 'publish_post' ), true ) ) {
				$post_id = isset( $args[0] ) ? (int) $args[0] : 0;
				if ( $post_id > 0 && get_post_type( $post_id ) === $post_type ) {
					return $post_type;
				}
				continue;
			}

			if ( false !== strpos( $cap, $singular ) || false !== strpos( $cap, $plural ) ) {
				return $post_type;
			}
		}

		return '';
	}

	/**
	 * Registers the filter. Called once from the kernel.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'map_meta_cap', array( __CLASS__, 'filter' ), 10, 4 );
	}

	/**
	 * @param string[] $caps    Caps.
	 * @param string   $cap     Cap.
	 * @param int      $user_id User id.
	 * @param array    $args    Args.
	 * @return string[]
	 */
	public static function filter( array $caps, string $cap, int $user_id, array $args ): array {
		return self::translate( $caps, $cap, $user_id, $args );
	}

	/**
	 * Capability array for register_post_type(), so WordPress asks for our own
	 * capability names instead of generating a new set.
	 *
	 * @return array<string,string>
	 */
	public static function capabilities(): array {
		$cap = Capabilities::MANAGE_MENU;

		return array(
			'edit_post'              => $cap,
			'read_post'              => 'read',
			'delete_post'            => $cap,
			'edit_posts'             => $cap,
			'edit_others_posts'      => $cap,
			'delete_posts'           => $cap,
			'publish_posts'          => $cap,
			'read_private_posts'     => $cap,
			'delete_private_posts'   => $cap,
			'edit_private_posts'     => $cap,
			'delete_published_posts' => $cap,
			'edit_published_posts'   => $cap,
			'delete_others_posts'    => $cap,
			'edit_others_posts'      => $cap,
			'create_posts'           => $cap,
		);
	}

	/**
	 * Capabilities for the category taxonomy.
	 *
	 * @return array<string,string>
	 */
	public static function term_capabilities(): array {
		$cap = Capabilities::MANAGE_MENU;

		return array(
			'manage_terms' => $cap,
			'edit_terms'   => $cap,
			'delete_terms' => $cap,
			'assign_terms' => $cap,
		);
	}
}
