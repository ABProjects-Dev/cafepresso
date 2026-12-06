<?php
/**
 * Product option groups (size, milk, extras…).
 *
 * Two storage layers (see docs/database.md §2.3):
 *   1. a reusable *preset* post (`cp_option_group`) that the owner edits once;
 *   2. a *snapshot* copied into the product (`_cp_option_groups`) when the preset
 *      is assigned, so editing the preset later never rewrites sold products and
 *      historical orders keep resolving.
 *
 * This class owns the canonical data shape of a group and its sanitizer. The
 * money logic lives in PriceResolver.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Arr;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines, stores and validats option groups.
 */
final class OptionGroup {

	const POST_TYPE = 'cp_option_group';

	const SELECT_SINGLE = 'single';
	const SELECT_MULTIPLE = 'multiple';

	const META_SELECTION = '_cp_selection_type';
	const META_MIN       = '_cp_min_selected';
	const META_MAX       = '_cp_max_selected';
	const META_REQUIRED  = '_cp_required';
	const META_OPTIONS   = '_cp_options';
	const META_APPLIES   = '_cp_applies_to';

	const MAX_OPTIONS_PER_GROUP = 30;
	const MAX_GROUPS_PER_PRODUCT = 12;

	/**
	 * Selection type labels.
	 *
	 * @return array<string,string>
	 */
	public static function selection_choices(): array {
		return array(
			self::SELECT_SINGLE   => __( 'Choose one', 'cafepresso' ),
			self::SELECT_MULTIPLE => __( 'Choose several', 'cafepresso' ),
		);
	}

	/**
	 * Registers the preset post type.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
	}

	/**
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Option groups', 'cafepresso' ),
					'singular_name' => __( 'Option group', 'cafepresso' ),
					'add_new_item'  => __( 'Add option group', 'cafepresso' ),
					'edit_item'     => __( 'Edit option group', 'cafepresso' ),
					'all_items'     => __( 'Option groups', 'cafepresso' ),
					'not_found'     => __( 'No option groups yet.', 'cafepresso' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => array( 'cp_option_group', 'cp_option_groups' ),
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
			)
		);
	}

	/**
	 * Canonical empty option.
	 *
	 * @param int $index Position, used to build a stable id when none exists.
	 * @return array<string,mixed>
	 */
	public static function empty_option( int $index = 0 ): array {
		return array(
			'id'          => 'opt' . ( $index + 1 ),
			'label'       => '',
			'price_delta' => 0.0,
			'is_default'  => false,
			'is_active'   => true,
			'sku_suffix'  => '',
		);
	}

	/**
	 * Canonical empty group.
	 *
	 * @return array<string,mixed>
	 */
	public static function empty_group(): array {
		return array(
			'id'           => 'grp1',
			'title'        => '',
			'description'  => '',
			'selection'    => self::SELECT_SINGLE,
			'required'     => false,
			'min_selected' => 0,
			'max_selected' => 0,
			'options'      => array(),
		);
	}

	/**
	 * Builds a product group snapshot from a preset post.
	 *
	 * @param int $preset_id Preset post id.
	 * @return array<string,mixed>|null
	 */
	public static function snapshot_from_preset( int $preset_id ): ?array {
		$post = get_post( $preset_id );

		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return array(
			'id'           => 'grp-' . $preset_id,
			'preset_id'    => $preset_id,
			'title'        => (string) $post->post_title,
			'description'  => (string) $post->post_excerpt,
			'selection'    => (string) get_post_meta( $preset_id, self::META_SELECTION, true ) ?: self::SELECT_SINGLE,
			'required'     => (bool) get_post_meta( $preset_id, self::META_REQUIRED, true ),
			'min_selected' => (int) get_post_meta( $preset_id, self::META_MIN, true ),
			'max_selected' => (int) get_post_meta( $preset_id, self::META_MAX, true ),
			'options'      => (array) get_post_meta( $preset_id, self::META_OPTIONS, true ),
		);
	}

	/**
	 * Sanitizes a complete group list coming from a form or a preset copy.
	 *
	 * Rules enforced here (and re-checked in PriceResolver):
	 *  - at most MAX_GROUPS_PER_PRODUCT groups, MAX_OPTIONS_PER_GROUP options each;
	 *  - option ids unique inside a group, group ids unique in the product;
	 *  - price deltas are finite and bounded (a typo cannot produce 10^9);
	 *  - min/max selection are consistent with the selection type and the option
	 *    count, so a group can never be impossible to satisfy;
	 *  - exactly one default for a required single group (first active option wins).
	 *
	 * @param mixed $groups Raw value.
	 * @return array<int,array<string,mixed>>
	 */
	public static function sanitize_groups( $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$groups = array();
		$used_group_ids = array();

		foreach ( array_slice( array_values( $value ), 0, self::MAX_GROUPS_PER_PRODUCT ) as $index => $raw_group ) {
			if ( ! is_array( $raw_group ) ) {
				continue;
			}

			$group = self::sanitize_group( $raw_group, $index );

			if ( '' === $group['title'] || empty( $group['options'] ) ) {
				continue;
			}

			// Group ids must be unique inside the product.
			$id = $group['id'];
			$suffix = 2;
			while ( isset( $used_group_ids[ $id ] ) ) {
				$id = $group['id'] . '-' . $suffix;
				++$suffix;
			}
			$group['id']        = $id;
			$used_group_ids[ $id ] = true;

			$groups[] = $group;
		}

		return $groups;
	}

	/**
	 * Sanitizes a single group.
	 *
	 * @param array<string,mixed> $raw   Raw group.
	 * @param int                 $index Group position.
	 * @return array<string,mixed>
	 */
	private static function sanitize_group( array $raw, int $index ): array {
		$selection = Sanitizer::choice(
			Arr::get( $raw, 'selection', self::SELECT_SINGLE ),
			array( self::SELECT_SINGLE, self::SELECT_MULTIPLE ),
			self::SELECT_SINGLE
		);

		$group = array(
			'id'           => Sanitizer::key( Arr::get( $raw, 'id', 'grp' . ( $index + 1 ) ) ),
			'title'        => Str::limit( Sanitizer::text( Arr::get( $raw, 'title', '' ) ), 80, '' ),
			'description'  => Str::limit( Sanitizer::textarea( Arr::get( $raw, 'description', '' ) ), 240, '' ),
			'selection'    => $selection,
			'required'     => Sanitizer::bool( Arr::get( $raw, 'required', false ) ),
			'min_selected' => Sanitizer::int_range( Arr::get( $raw, 'min_selected', 0 ), 0, self::MAX_OPTIONS_PER_GROUP, 0 ),
			'max_selected' => Sanitizer::int_range( Arr::get( $raw, 'max_selected', 0 ), 0, self::MAX_OPTIONS_PER_GROUP, 0 ),
			'options'      => array(),
			// Which preset this group was copied from. It used to be dropped
			// here, so after one save the editor offered every preset again and
			// let the owner attach the same group twice.
			'preset_id'    => Sanitizer::int_range( Arr::get( $raw, 'preset_id', 0 ), 0, PHP_INT_MAX, 0 ),
		);

		if ( '' === $group['id'] ) {
			$group['id'] = 'grp' . ( $index + 1 );
		}

		$used_option_ids = array();
		$raw_options     = Arr::get( $raw, 'options', array() );

		foreach ( array_slice( (array) $raw_options, 0, self::MAX_OPTIONS_PER_GROUP ) as $option_index => $raw_option ) {
			if ( ! is_array( $raw_option ) ) {
				continue;
			}

			$label = Str::limit( Sanitizer::text( Arr::get( $raw_option, 'label', '' ) ), 60, '' );

			if ( '' === $label ) {
				continue;
			}

			$option_id = Sanitizer::key( Arr::get( $raw_option, 'id', 'opt' . ( $option_index + 1 ) ) );
			if ( '' === $option_id ) {
				$option_id = 'opt' . ( $option_index + 1 );
			}

			$suffix = 2;
			$base   = $option_id;
			while ( isset( $used_option_ids[ $option_id ] ) ) {
				$option_id = $base . '-' . $suffix;
				++$suffix;
			}
			$used_option_ids[ $option_id ] = true;

			$delta = Numbers::to_float( Arr::get( $raw_option, 'price_delta', 0 ) );
			$delta = null === $delta ? 0.0 : $delta;

			// Bounded: a mistyped price must not create a million-toman extra.
			$delta = max( -100000000.0, min( 100000000.0, $delta ) );

			$group['options'][] = array(
				'id'          => $option_id,
				'label'       => $label,
				'price_delta' => Numbers::round_money( $delta ),
				'is_default'  => Sanitizer::bool( Arr::get( $raw_option, 'is_default', false ) ),
				'is_active'   => Sanitizer::bool( Arr::get( $raw_option, 'is_active', true ) ),
				'sku_suffix'  => Str::limit( Sanitizer::key( Arr::get( $raw_option, 'sku_suffix', '' ) ), 20, '' ),
			);
		}

		$active_count = 0;
		foreach ( $group['options'] as $option ) {
			if ( $option['is_active'] ) {
				++$active_count;
			}
		}

		// A group with no usable option is dropped by the caller.
		if ( $active_count < 1 ) {
			$group['options'] = array();
			return $group;
		}

		if ( self::SELECT_SINGLE === $selection ) {
			$group['min_selected'] = 0;
			$group['max_selected'] = 1;
		} else {
			// min/max are consistent with the number of active options and with
			// each other; required implies at least one selection.
			$min = $group['required'] ? max( 1, $group['min_selected'] ) : $group['min_selected'];
			$min = min( $min, $active_count );

			$max = $group['max_selected'] > 0 ? min( $group['max_selected'], $active_count ) : $active_count;
			$max = max( $max, $min );

			$group['min_selected'] = $min;
			$group['max_selected'] = $max;
		}

		// Keep exactly one default on selectable groups.
		$defaults = array_values(
			array_filter(
				$group['options'],
				static function ( $option ) {
					return $option['is_default'] && $option['is_active'];
				}
			)
		);

		if ( count( $defaults ) > 1 ) {
			$first = $defaults[0]['id'];
			foreach ( $group['options'] as $position => $option ) {
				$group['options'][ $position ]['is_default'] = ( $option['id'] === $first );
			}
		}

		if ( 0 === count( $defaults ) && self::SELECT_SINGLE === $selection && $group['required'] ) {
			foreach ( $group['options'] as $position => $option ) {
				$group['options'][ $position ]['is_default'] = ( 0 === $position && $option['is_active'] );
			}
		}

		return $group;
	}

	/**
	 * All preset groups, for the product editor's assignment list.
	 *
	 * @return array<int,\WP_Post>
	 */
	public static function presets(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		return is_array( $posts ) ? $posts : array();
	}

	/**
	 * Loads a preset into the canonical group shape with a fresh id, ready to be
	 * appended to a product's snapshot list.
	 *
	 * @param int $preset_id Preset id.
	 * @return array<string,mixed>|null
	 */
	public static function from_preset( int $preset_id ): ?array {
		$snapshot = self::snapshot_from_preset( $preset_id );

		if ( null === $snapshot || empty( $snapshot['options'] ) ) {
			return null;
		}

		$sanitized = self::sanitize_groups( array( $snapshot ) );

		return $sanitized ? $sanitized[0] : null;
	}

	/**
	 * Groups that the admin UI should offer for a product, plus a marker telling
	 * whether the product has custom (non-preset) groups.
	 *
	 * @param array<int,array<string,mixed>> $groups Product groups.
	 * @return array<int,int> Preset ids already used.
	 */
	public static function used_preset_ids( array $groups ): array {
		$ids = array();

		foreach ( $groups as $group ) {
			// The stored `preset_id` and nothing else. It used to be guessed from
			// an id shaped like `grp-12`, which marked a hand-made group called
			// "grp-12" as a copy of preset 12 and disabled the wrong preset.
			$preset_id = isset( $group['preset_id'] ) ? absint( $group['preset_id'] ) : 0;

			if ( $preset_id > 0 ) {
				$ids[] = $preset_id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Saves a preset post from the option-group editor.
	 *
	 * @param int                 $preset_id Existing id or 0 to create.
	 * @param array<string,mixed> $data      Title, excerpt, selection, min, max, required, options.
	 * @return int|\WP_Error
	 */
	public static function save_preset( int $preset_id, array $data ) {
		if ( ! current_user_can( Capabilities::MANAGE_MENU ) ) {
			return new \WP_Error( 'cafecore_forbidden', __( 'You are not allowed to edit option groups.', 'cafepresso' ), array( 'status' => 403 ) );
		}

		$title = Sanitizer::text( Arr::get( $data, 'title', '' ) );

		if ( '' === $title ) {
			return new \WP_Error( 'cafecore_missing_title', __( 'The option group needs a name.', 'cafepresso' ), array( 'status' => 400 ) );
		}

		$options = self::sanitize_groups(
			array(
				array(
					'id'           => 'grp-preset',
					'title'        => $title,
					'selection'    => Arr::get( $data, 'selection', self::SELECT_SINGLE ),
					'required'     => Arr::get( $data, 'required', false ),
					'min_selected' => Arr::get( $data, 'min_selected', 0 ),
					'max_selected' => Arr::get( $data, 'max_selected', 0 ),
					'options'      => Arr::get( $data, 'options', array() ),
				),
			)
		);

		if ( ! $options ) {
			return new \WP_Error( 'cafecore_no_options', __( 'Add at least one option.', 'cafepresso' ), array( 'status' => 400 ) );
		}

		$group = $options[0];

		$post_id = wp_insert_post(
			array(
				'ID'           => $preset_id > 0 ? $preset_id : 0,
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $group['title'],
				'post_excerpt' => $group['description'],
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( (int) $post_id, self::META_SELECTION, $group['selection'] );
		update_post_meta( (int) $post_id, self::META_REQUIRED, $group['required'] ? 1 : 0 );
		update_post_meta( (int) $post_id, self::META_MIN, $group['min_selected'] );
		update_post_meta( (int) $post_id, self::META_MAX, $group['max_selected'] );
		update_post_meta( (int) $post_id, self::META_OPTIONS, $group['options'] );

		return (int) $post_id;
	}
}
