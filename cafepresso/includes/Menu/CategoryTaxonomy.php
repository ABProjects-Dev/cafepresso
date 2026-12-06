<?php
/**
 * Menu categories taxonomy.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Menu;

use CafePresso\CafeCore\Core\PostTypeCaps;
use CafePresso\CafeCore\Helpers\Arr;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers cp_menu_category and its term meta.
 */
final class CategoryTaxonomy {

	const TAXONOMY = 'cp_menu_category';

	const META_IMAGE     = '_cp_image_id';
	const META_ICON      = '_cp_icon';
	const META_COLOR     = '_cp_color';
	const META_SORT      = '_cp_sort_order';
	const META_ACTIVE    = '_cp_is_active';
	const META_WC_CAT_ID = '_cp_wc_category_id';

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomy' ), 5 );
		add_action( 'init', array( $this, 'register_meta' ), 6 );

		add_action( self::TAXONOMY . '_add_form_fields', array( $this, 'render_add_fields' ) );
		add_action( self::TAXONOMY . '_edit_form_fields', array( $this, 'render_edit_fields' ), 10, 1 );
		add_action( 'created_' . self::TAXONOMY, array( $this, 'save_fields' ) );
		add_action( 'edited_' . self::TAXONOMY, array( $this, 'save_fields' ) );

		add_filter( 'manage_edit-' . self::TAXONOMY . '_columns', array( $this, 'columns' ) );
		add_filter( 'manage_' . self::TAXONOMY . '_custom_column', array( $this, 'column_content' ), 10, 3 );
	}

	/**
	 * @return void
	 */
	public function register_taxonomy(): void {
		$labels = array(
			'name'                       => _x( 'Menu categories', 'taxonomy general name', 'cafepresso' ),
			'singular_name'              => _x( 'Menu category', 'taxonomy singular name', 'cafepresso' ),
			'search_items'               => __( 'Search categories', 'cafepresso' ),
			'all_items'                  => __( 'All categories', 'cafepresso' ),
			'parent_item'                => __( 'Parent category', 'cafepresso' ),
			'parent_item_colon'          => __( 'Parent category:', 'cafepresso' ),
			'edit_item'                  => __( 'Edit category', 'cafepresso' ),
			'update_item'                => __( 'Update category', 'cafepresso' ),
			'add_new_item'               => __( 'Add new category', 'cafepresso' ),
			'new_item_name'              => __( 'New category name', 'cafepresso' ),
			'not_found'                  => __( 'No categories yet.', 'cafepresso' ),
			'no_terms'                   => __( 'No categories', 'cafepresso' ),
			'items_list_navigation'      => __( 'Categories navigation', 'cafepresso' ),
			'items_list'                 => __( 'Categories list', 'cafepresso' ),
			'back_to_items'              => __( 'Back to categories', 'cafepresso' ),
			'menu_name'                  => __( 'Categories', 'cafepresso' ),
		);

		register_taxonomy(
			self::TAXONOMY,
			array( 'cp_menu_item' ),
			array(
				'labels'            => $labels,
				'description'       => __( 'Groups menu products (coffee, cold drinks, cakes…).', 'cafepresso' ),
				'public'            => true,
				'publicly_queryable' => true,
				'hierarchical'      => true,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array(
					'slug'         => (string) apply_filters( 'cafecore/menu/category_slug', 'menu-category' ),
					'with_front'   => false,
					'hierarchical' => true,
				),
				'capabilities'      => PostTypeCaps::term_capabilities(),
			)
		);
	}

	/**
	 * @return void
	 */
	public function register_meta(): void {
		$fields = array(
			self::META_IMAGE     => 'integer',
			self::META_ICON      => 'string',
			self::META_COLOR     => 'string',
			self::META_SORT      => 'integer',
			self::META_ACTIVE    => 'boolean',
			self::META_WC_CAT_ID => 'integer',
		);

		foreach ( $fields as $key => $type ) {
			register_term_meta(
				self::TAXONOMY,
				$key,
				array(
					'type'              => $type,
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => static function ( $value ) use ( $key ) {
						return self::sanitize_field( $key, $value );
					},
					'auth_callback'     => static function () {
						return current_user_can( 'cafecore_manage_menu' );
					},
				)
			);
		}
	}

	/**
	 * @param string $key   Meta key.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public static function sanitize_field( string $key, $value ) {
		switch ( $key ) {
			case self::META_IMAGE:
			case self::META_WC_CAT_ID:
				return absint( $value );

			case self::META_COLOR:
				return Sanitizer::color( $value, '' );

			case self::META_ICON:
				return Sanitizer::key( $value );

			case self::META_SORT:
				return Sanitizer::int_range( $value, -9999, 9999, 0 );

			case self::META_ACTIVE:
				return Sanitizer::bool( $value );

			default:
				return Sanitizer::text( $value );
		}
	}

	/**
	 * Reads a category field with a default.
	 *
	 * @param int    $term_id Term id.
	 * @param string $key     Meta key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( int $term_id, string $key, $default = null ) {
		$value = get_term_meta( $term_id, $key, true );

		if ( '' === $value || null === $value ) {
			return $default;
		}

		return $value;
	}

	/**
	 * Ordered, active categories.
	 *
	 * @param bool $only_active Skip inactive categories.
	 * @return array<int,\WP_Term>
	 */
	public static function ordered( bool $only_active = true ): array {
		// Every term is read and then ordered here. Asking WordPress to order by
		// the sort meta joins the meta table from the inside, which drops every
		// category that has no sort value yet — a category added by an import,
		// by WP-CLI or by an older version simply vanished from the menu.
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		usort(
			$terms,
			static function ( $a, $b ) {
				$left  = (int) self::get( (int) $a->term_id, self::META_SORT, 0 );
				$right = (int) self::get( (int) $b->term_id, self::META_SORT, 0 );

				if ( $left !== $right ) {
					return $left <=> $right;
				}

				// Equal order is not a reason to shuffle the list between loads.
				return strcmp( (string) $a->name, (string) $b->name );
			}
		);

		if ( ! $only_active ) {
			return $terms;
		}

		return array_values(
			array_filter(
				$terms,
				static function ( $term ) {
					return (bool) self::get( (int) $term->term_id, self::META_ACTIVE, true );
				}
			)
		);
	}

	/**
	 * Icon choices (dashicons are already loaded in the admin; the front end uses
	 * inline SVG built from these keys in Phase 3).
	 *
	 * @return array<string,string>
	 */
	public static function icon_choices(): array {
		return array(
			''            => __( 'None', 'cafepresso' ),
			'coffee'      => __( 'Coffee cup', 'cafepresso' ),
			'cafe'        => __( 'Cafe', 'cafepresso' ),
			'food'        => __( 'Food', 'cafepresso' ),
			'cake'        => __( 'Cake', 'cafepresso' ),
			'carrot'      => __( 'Vegetables', 'cafepresso' ),
			'lemon'       => __( 'Fruit', 'cafepresso' ),
			'ice-cream'   => __( 'Ice cream', 'cafepresso' ),
			'hot-beverage' => __( 'Hot drink', 'cafepresso' ),
			'glass'       => __( 'Glass', 'cafepresso' ),
			'leaf'        => __( 'Herbal tea', 'cafepresso' ),
			'star-filled' => __( 'Star', 'cafepresso' ),
			'marker'      => __( 'Location', 'cafepresso' ),
		);
	}

	/**
	 * Add-form fields (the taxonomy has no meta box there by default).
	 *
	 * @return void
	 */
	public function render_add_fields(): void {
		wp_nonce_field( 'cafecore_category_fields', 'cafecore_category_nonce' );
		?>
		<div class="form-field">
			<label for="cp-sort-order"><?php esc_html_e( 'Display order', 'cafepresso' ); ?></label>
			<input type="number" name="cp_sort_order" id="cp-sort-order" value="0" step="1" />
			<p><?php esc_html_e( 'Lower numbers appear first.', 'cafepresso' ); ?></p>
		</div>

		<div class="form-field">
			<label for="cp-icon"><?php esc_html_e( 'Icon', 'cafepresso' ); ?></label>
			<select name="cp_icon" id="cp-icon">
				<?php foreach ( self::icon_choices() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="form-field">
			<label for="cp-color"><?php esc_html_e( 'Accent colour', 'cafepresso' ); ?></label>
			<input type="color" name="cp_color" id="cp-color" value="#A3592B" />
		</div>

		<div class="form-field">
			<label>
				<input type="checkbox" name="cp_is_active" value="1" checked="checked" />
				<?php esc_html_e( 'Active (show in the digital menu)', 'cafepresso' ); ?>
			</label>
		</div>
		<?php
	}

	/**
	 * Edit-form fields.
	 *
	 * @param \WP_Term $term Term being edited.
	 * @return void
	 */
	public function render_edit_fields( $term ): void {
		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		$term_id = (int) $term->term_id;
		$image   = (int) self::get( $term_id, self::META_IMAGE, 0 );
		$icon    = (string) self::get( $term_id, self::META_ICON, '' );
		$color   = (string) self::get( $term_id, self::META_COLOR, '#A3592B' );
		$sort    = (int) self::get( $term_id, self::META_SORT, 0 );
		$active  = (bool) self::get( $term_id, self::META_ACTIVE, true );
		$wc_id   = (int) self::get( $term_id, self::META_WC_CAT_ID, 0 );
		$preview = $image > 0 ? wp_get_attachment_image_url( $image, 'thumbnail' ) : '';

		wp_nonce_field( 'cafecore_category_fields', 'cafecore_category_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="cp-image"><?php esc_html_e( 'Category image', 'cafepresso' ); ?></label></th>
			<td>
				<div class="cafecore-media" data-target="cp-image">
					<input type="hidden" name="cp_image_id" id="cp-image" value="<?php echo esc_attr( (string) $image ); ?>" />
					<div class="cafecore-media__preview">
						<?php if ( $preview ) : ?>
							<img src="<?php echo esc_url( $preview ); ?>" alt="" />
						<?php endif; ?>
					</div>
					<button type="button" class="button cafecore-media__select"><?php esc_html_e( 'Choose image', 'cafepresso' ); ?></button>
					<button type="button" class="button-link cafecore-media__clear"><?php esc_html_e( 'Remove', 'cafepresso' ); ?></button>
				</div>
				<p class="description"><?php esc_html_e( 'Square images look best. Used in the menu category bar.', 'cafepresso' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="cp-icon"><?php esc_html_e( 'Icon', 'cafepresso' ); ?></label></th>
			<td>
				<select name="cp_icon" id="cp-icon">
					<?php foreach ( self::icon_choices() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $icon, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="cp-color"><?php esc_html_e( 'Accent colour', 'cafepresso' ); ?></label></th>
			<td><input type="color" name="cp_color" id="cp-color" value="<?php echo esc_attr( $color ); ?>" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="cp-sort-order"><?php esc_html_e( 'Display order', 'cafepresso' ); ?></label></th>
			<td>
				<input type="number" name="cp_sort_order" id="cp-sort-order" value="<?php echo esc_attr( (string) $sort ); ?>" step="1" />
				<p class="description"><?php esc_html_e( 'Lower numbers appear first.', 'cafepresso' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Visibility', 'cafepresso' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="cp_is_active" value="1" <?php checked( $active, true ); ?> />
					<?php esc_html_e( 'Active — shown in the digital menu', 'cafepresso' ); ?>
				</label>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="cp-wc-category"><?php esc_html_e( 'WooCommerce category', 'cafepresso' ); ?></label></th>
			<td>
				<input type="number" name="cp_wc_category_id" id="cp-wc-category" value="<?php echo esc_attr( (string) $wc_id ); ?>" step="1" min="0" />
				<p class="description"><?php esc_html_e( 'Optional product category id to mirror this menu category in the shop.', 'cafepresso' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Persists the term fields.
	 *
	 * @param int $term_id Term id.
	 * @return void
	 */
	public function save_fields( $term_id ): void {
		$term_id = (int) $term_id;

		if ( ! Input::has_post( 'cafecore_category_nonce' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( Input::post_raw( 'cafecore_category_nonce' ) ), 'cafecore_category_fields' ) ) {
			return;
		}

		if ( ! current_user_can( 'cafecore_manage_menu' ) ) {
			return;
		}

		$values = array(
			self::META_IMAGE     => Input::post_int( 'cp_image_id', 0, PHP_INT_MAX, 0 ),
			self::META_ICON      => Input::post_key( 'cp_icon' ),
			self::META_COLOR     => Sanitizer::color( Input::post_string( 'cp_color' ), '' ),
			self::META_SORT      => Input::post_int( 'cp_sort_order', -9999, 9999, 0 ),
			self::META_ACTIVE    => Input::post_bool( 'cp_is_active' ),
			self::META_WC_CAT_ID => Input::post_int( 'cp_wc_category_id', 0, PHP_INT_MAX, 0 ),
		);

		foreach ( $values as $key => $value ) {
			update_term_meta( $term_id, $key, self::sanitize_field( $key, $value ) );
		}
	}

	/**
	 * Admin columns.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public function columns( array $columns ): array {
		$out = array();

		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;

			if ( 'name' === $key ) {
				$out['cp_order'] = __( 'Order', 'cafepresso' );
				$out['cp_icon']  = __( 'Icon', 'cafepresso' );
				$out['cp_active'] = __( 'Status', 'cafepresso' );
			}
		}

		return $out;
	}

	/**
	 * @param string $content Existing content.
	 * @param string $column  Column key.
	 * @param int    $term_id Term id.
	 * @return string
	 */
	public function column_content( string $content, string $column, int $term_id ): string {
		switch ( $column ) {
			case 'cp_order':
				return esc_html( (string) (int) self::get( $term_id, self::META_SORT, 0 ) );

			case 'cp_icon':
				$icon = (string) self::get( $term_id, self::META_ICON, '' );
				return '' === $icon ? '—' : '<span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span>';

			case 'cp_active':
				return (bool) self::get( $term_id, self::META_ACTIVE, true )
					? '<span class="cafecore-pill cafecore-pill--ok">' . esc_html__( 'Active', 'cafepresso' ) . '</span>'
					: '<span class="cafecore-pill">' . esc_html__( 'Hidden', 'cafepresso' ) . '</span>';
		}

		return $content;
	}

	/**
	 * Convenience for later phases: ids of the active categories in order.
	 *
	 * @return int[]
	 */
	public static function active_ids(): array {
		return array_map(
			static function ( $term ) {
				return (int) $term->term_id;
			},
			self::ordered( true )
		);
	}

	/**
	 * Term ids for the selected categories, sanitized. Used by product saving.
	 *
	 * @param mixed $value Raw input.
	 * @return int[]
	 */
	public static function normalize_ids( $value ): array {
		return Arr::ids( $value );
	}
}
