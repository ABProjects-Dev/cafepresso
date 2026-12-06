<?php
/**
 * Product editor screens.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

use CafePresso\CafeCore\Admin\Fields\ImageField;
use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta boxes, saving, list columns and filters for menu products.
 */
final class ProductMetaBoxes {

	const NONCE = 'cafecore_product_save';

	/**
	 * @return void
	 */
	public function register(): void {
		add_action( 'add_meta_boxes_' . ProductPostType::POST_TYPE, array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . ProductPostType::POST_TYPE, array( $this, 'save' ), 10, 2 );

		add_filter( 'manage_' . ProductPostType::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . ProductPostType::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
		add_filter( 'manage_edit-' . ProductPostType::POST_TYPE . '_sortable_columns', array( $this, 'sortable_columns' ) );
		add_action( 'restrict_manage_posts', array( $this, 'category_filter' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_filters' ) );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
	}

	/**
	 * @return void
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'cafecore-product-price',
			__( 'Price & availability', 'cafepresso' ),
			array( $this, 'render_price_box' ),
			ProductPostType::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'cafecore-product-options',
			__( 'Options, sizes & add-ons', 'cafepresso' ),
			array( $this, 'render_options_box' ),
			ProductPostType::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'cafecore-product-details',
			__( 'Product details', 'cafepresso' ),
			array( $this, 'render_details_box' ),
			ProductPostType::POST_TYPE,
			'normal',
			'default'
		);

		add_meta_box(
			'cafecore-product-allergens',
			__( 'Allergens & ingredients', 'cafepresso' ),
			array( $this, 'render_allergens_box' ),
			ProductPostType::POST_TYPE,
			'normal',
			'default'
		);

		add_meta_box(
			'cafecore-product-gallery',
			__( 'Gallery', 'cafepresso' ),
			array( $this, 'render_gallery_box' ),
			ProductPostType::POST_TYPE,
			'side',
			'default'
		);

		add_meta_box(
			'cafecore-product-flags',
			__( 'Highlights', 'cafepresso' ),
			array( $this, 'render_flags_box' ),
			ProductPostType::POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * Price, sale price and stock.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_price_box( $post ): void {
		$id = (int) $post->ID;

		$price    = (float) ProductMeta::get( $id, ProductMeta::PRICE, 0.0 );
		$sale     = (float) ProductMeta::get( $id, ProductMeta::SALE_PRICE, 0.0 );
		$start    = (string) ProductMeta::get( $id, ProductMeta::SALE_START, '' );
		$end      = (string) ProductMeta::get( $id, ProductMeta::SALE_END, '' );
		$stock    = (string) ProductMeta::get( $id, ProductMeta::STOCK, ProductMeta::STOCK_IN );
		$prep     = (int) ProductMeta::get( $id, ProductMeta::PREP_TIME, 0 );
		$currency = PriceResolver::currency();

		wp_nonce_field( self::NONCE, 'cafecore_product_nonce' );
		?>
		<div class="cafecore-grid-2">
			<p>
				<label for="cp-price"><strong><?php esc_html_e( 'Price', 'cafepresso' ); ?></strong></label><br />
				<input type="number" step="0.01" min="0" id="cp-price" name="cp_price" value="<?php echo esc_attr( (string) $price ); ?>" class="regular-text" />
				<?php if ( '' !== $currency ) : ?>
					<span class="description"><?php echo esc_html( $currency ); ?></span>
				<?php endif; ?>
			</p>

			<p>
				<label for="cp-sale-price"><strong><?php esc_html_e( 'Sale price', 'cafepresso' ); ?></strong></label><br />
				<input type="number" step="0.01" min="0" id="cp-sale-price" name="cp_sale_price" value="<?php echo esc_attr( (string) $sale ); ?>" class="regular-text" />
				<span class="description"><?php esc_html_e( 'Leave 0 for no discount. Ignored when the window is closed.', 'cafepresso' ); ?></span>
			</p>

			<p>
				<label for="cp-sale-start"><strong><?php esc_html_e( 'Sale starts', 'cafepresso' ); ?></strong></label><br />
				<input type="datetime-local" id="cp-sale-start" name="cp_sale_start" value="<?php echo esc_attr( self::to_input_datetime( $start ) ); ?>" />
				<span class="description"><?php esc_html_e( 'Optional. Empty means "from now".', 'cafepresso' ); ?></span>
			</p>

			<p>
				<label for="cp-sale-end"><strong><?php esc_html_e( 'Sale ends', 'cafepresso' ); ?></strong></label><br />
				<input type="datetime-local" id="cp-sale-end" name="cp_sale_end" value="<?php echo esc_attr( self::to_input_datetime( $end ) ); ?>" />
				<span class="description"><?php esc_html_e( 'Optional. Empty means "no end".', 'cafepresso' ); ?></span>
			</p>

			<p>
				<label for="cp-stock"><strong><?php esc_html_e( 'Availability', 'cafepresso' ); ?></strong></label><br />
				<select id="cp-stock" name="cp_stock_status">
					<?php foreach ( ProductMeta::stock_choices() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $stock, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label for="cp-prep"><strong><?php esc_html_e( 'Preparation time (minutes)', 'cafepresso' ); ?></strong></label><br />
				<input type="number" min="0" max="600" step="1" id="cp-prep" name="cp_prep_time" value="<?php echo esc_attr( (string) $prep ); ?>" class="small-text" />
			</p>
		</div>

		<?php if ( $price > 0 && $sale > 0 && $sale < $price ) : ?>
			<p class="cafecore-hint">
				<?php
				printf(
					/* translators: 1: sale price, 2: regular price. */
					esc_html__( 'Preview: %1$s instead of %2$s (inside the sale window).', 'cafepresso' ),
					esc_html( PriceResolver::format( $sale ) ),
					esc_html( PriceResolver::format( $price ) )
				);
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Option group editor (presets + per-product custom groups).
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_options_box( $post ): void {
		$id     = (int) $post->ID;
		$groups = (array) ProductMeta::get( $id, ProductMeta::OPTION_GROUPS, array() );

		$presets     = OptionGroup::presets();
		$used_preset = OptionGroup::used_preset_ids( $groups );
		?>
		<p class="description">
			<?php esc_html_e( 'A group is a set of choices shown to the guest (size, milk, extras…). Presets are copied into this product: editing a preset later never changes products that already use it, nor past orders.', 'cafepresso' ); ?>
		</p>

		<div class="cafecore-preset-picker">
			<label for="cafecore-preset-select"><strong><?php esc_html_e( 'Add a preset group', 'cafepresso' ); ?></strong></label>
			<div class="cafecore-row">
				<select id="cafecore-preset-select">
					<option value=""><?php esc_html_e( '— choose a preset —', 'cafepresso' ); ?></option>
					<?php foreach ( $presets as $preset ) : ?>
						<?php
						$preset_id  = (int) $preset->ID;
						$in_use     = in_array( $preset_id, $used_preset, true );
						$option_cnt = count( (array) get_post_meta( $preset_id, OptionGroup::META_OPTIONS, true ) );
						?>
						<option value="<?php echo esc_attr( (string) $preset_id ); ?>" <?php disabled( $in_use, true ); ?>>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: preset name, 2: number of options, 3: suffix when already used. */
									__( '%1$s (%2$d options)%3$s', 'cafepresso' ),
									(string) $preset->post_title,
									$option_cnt,
									$in_use ? ' — ' . __( 'added', 'cafepresso' ) : ''
								)
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button" id="cafecore-add-preset"><?php esc_html_e( 'Add to product', 'cafepresso' ); ?></button>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=cafecore-options' ) ); ?>"><?php esc_html_e( 'Manage presets', 'cafepresso' ); ?></a>
			</div>
		</div>

		<div class="cafecore-groups" id="cafecore-groups" data-next-index="<?php echo esc_attr( (string) count( $groups ) ); ?>">
			<?php
			foreach ( $groups as $index => $group ) {
				$this->render_group_editor( $group, (int) $index );
			}
			?>
		</div>

		<p>
			<button type="button" class="button" id="cafecore-add-group"><?php esc_html_e( 'Add an empty group', 'cafepresso' ); ?></button>
		</p>

		<script type="text/html" id="tmpl-cafecore-group">
			<?php $this->render_group_editor( OptionGroup::empty_group(), 0, true ); ?>
		</script>
		<?php
	}

	/**
	 * One group editor block.
	 *
	 * @param array<string,mixed> $group   Group data.
	 * @param int                 $index   Index in the list.
	 * @param bool                $is_tmpl Whether this is the JS template.
	 * @return void
	 */
	private function render_group_editor( array $group, int $index, bool $is_tmpl = false ): void {
		$group = array_merge( OptionGroup::empty_group(), $group );
		$base  = 'cp_groups[' . $index . ']';
		$title = (string) $group['title'];
		$id    = (string) $group['id'];
		?>
		<fieldset class="cafecore-group" data-group-index="<?php echo esc_attr( (string) $index ); ?>">
			<legend>
				<span class="cafecore-group__title"><?php echo esc_html( '' !== $title ? $title : __( 'New group', 'cafepresso' ) ); ?></span>
				<button type="button" class="button-link cafecore-group__remove" aria-label="<?php esc_attr_e( 'Remove group', 'cafepresso' ); ?>">
					<?php esc_html_e( 'Remove group', 'cafepresso' ); ?>
				</button>
			</legend>

			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[id]" value="<?php echo esc_attr( $id ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[preset_id]" value="<?php echo esc_attr( isset( $group['preset_id'] ) ? (string) $group['preset_id'] : '' ); ?>" />

			<div class="cafecore-grid-2">
				<p>
					<label><?php esc_html_e( 'Group title', 'cafepresso' ); ?></label>
					<input type="text" name="<?php echo esc_attr( $base ); ?>[title]" value="<?php echo esc_attr( $title ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Size, Milk, Extras', 'cafepresso' ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Selection', 'cafepresso' ); ?></label>
					<select name="<?php echo esc_attr( $base ); ?>[selection]">
						<?php foreach ( OptionGroup::selection_choices() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $group['selection'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $base ); ?>[required]" value="1" <?php checked( ! empty( $group['required'] ) ); ?> />
						<?php esc_html_e( 'Required', 'cafepresso' ); ?>
					</label>
				</p>
				<p>
					<label><?php esc_html_e( 'Min / max choices', 'cafepresso' ); ?></label>
					<input type="number" min="0" max="30" name="<?php echo esc_attr( $base ); ?>[min_selected]" value="<?php echo esc_attr( (string) (int) $group['min_selected'] ); ?>" class="small-text" />
					<input type="number" min="0" max="30" name="<?php echo esc_attr( $base ); ?>[max_selected]" value="<?php echo esc_attr( (string) (int) $group['max_selected'] ); ?>" class="small-text" />
					<span class="description"><?php esc_html_e( '0 = no limit (multi-select only).', 'cafepresso' ); ?></span>
				</p>
				<p class="cafecore-grid-2__full">
					<label><?php esc_html_e( 'Group description', 'cafepresso' ); ?></label>
					<input type="text" name="<?php echo esc_attr( $base ); ?>[description]" value="<?php echo esc_attr( (string) $group['description'] ); ?>" class="large-text" />
				</p>
			</div>

			<table class="widefat cafecore-options-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Option', 'cafepresso' ); ?></th>
						<th><?php esc_html_e( 'Extra price', 'cafepresso' ); ?></th>
						<th><?php esc_html_e( 'Default', 'cafepresso' ); ?></th>
						<th><?php esc_html_e( 'Active', 'cafepresso' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php
				$options = ! empty( $group['options'] ) ? (array) $group['options'] : array( OptionGroup::empty_option( 0 ) );

				foreach ( array_values( $options ) as $option_index => $option ) :
					$option = array_merge( OptionGroup::empty_option( $option_index ), (array) $option );
					$opt_base = $base . '[options][' . $option_index . ']';
					?>
					<tr>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $opt_base ); ?>[id]" value="<?php echo esc_attr( (string) $option['id'] ); ?>" />
							<input type="text" name="<?php echo esc_attr( $opt_base ); ?>[label]" value="<?php echo esc_attr( (string) $option['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Large', 'cafepresso' ); ?>" />
						</td>
						<td>
							<input type="number" step="0.01" name="<?php echo esc_attr( $opt_base ); ?>[price_delta]" value="<?php echo esc_attr( (string) (float) $option['price_delta'] ); ?>" class="small-text" />
						</td>
						<td class="cafecore-center">
							<input type="radio" name="<?php echo esc_attr( $base ); ?>[default]" value="<?php echo esc_attr( (string) $option['id'] ); ?>" <?php checked( ! empty( $option['is_default'] ) ); ?> />
						</td>
						<td class="cafecore-center">
							<input type="hidden" name="<?php echo esc_attr( $opt_base ); ?>[is_active]" value="0" />
							<input type="checkbox" name="<?php echo esc_attr( $opt_base ); ?>[is_active]" value="1" <?php checked( ! empty( $option['is_active'] ) ); ?> />
						</td>
						<td class="cafecore-center">
							<button type="button" class="button-link cafecore-option__remove" aria-label="<?php esc_attr_e( 'Remove option', 'cafepresso' ); ?>">&times;</button>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<p>
				<button type="button" class="button-link cafecore-option__add"><?php esc_html_e( '+ Add option', 'cafepresso' ); ?></button>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Short description helper + badge + WC link.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_details_box( $post ): void {
		$id      = (int) $post->ID;
		$badge   = (string) ProductMeta::get( $id, ProductMeta::BADGE, '' );
		$sort    = (int) ProductMeta::get( $id, ProductMeta::SORT_ORDER, 0 );
		$custom  = (bool) ProductMeta::get( $id, ProductMeta::CUSTOMIZABLE, true );
		$wc_id   = (int) ProductMeta::get( $id, ProductMeta::WC_PRODUCT_ID, 0 );
		$linked_products = function_exists( 'wc_get_products' )
			? (array) wc_get_products(
				array(
					'type'    => 'simple',
					'status'  => 'publish',
					'limit'   => 200,
					'orderby' => 'name',
					'order'   => 'ASC',
				)
			)
			: array();
		$current_linked_product = ProductMeta::woocommerce_product_by_id( $wc_id );

		if ( null !== $current_linked_product ) {
			$current_linked_id = (int) $current_linked_product->get_id();
			$listed_ids        = array();

			foreach ( $linked_products as $listed_product ) {
				if ( is_object( $listed_product ) && method_exists( $listed_product, 'get_id' ) ) {
					$listed_ids[] = (int) $listed_product->get_id();
				}
			}

			if ( ! in_array( $current_linked_id, $listed_ids, true ) ) {
				array_unshift( $linked_products, $current_linked_product );
			}
		}

		$nutrition = (array) ProductMeta::get( $id, ProductMeta::NUTRITION, array() );
		?>
		<div class="cafecore-grid-2">
			<p>
				<label for="cp-badge"><?php esc_html_e( 'Badge', 'cafepresso' ); ?></label>
				<input type="text" id="cp-badge" name="cp_badge" value="<?php echo esc_attr( $badge ); ?>" placeholder="<?php esc_attr_e( 'New, Vegan, Seasonal…', 'cafepresso' ); ?>" class="regular-text" />
			</p>
			<p>
				<label for="cp-sort"><?php esc_html_e( 'Sort order', 'cafepresso' ); ?></label>
				<input type="number" id="cp-sort" name="cp_sort_order" value="<?php echo esc_attr( (string) $sort ); ?>" class="small-text" />
			</p>
			<p>
				<label>
					<input type="checkbox" name="cp_customizable" value="1" <?php checked( $custom ); ?> />
					<?php esc_html_e( 'Allow a note for the kitchen (sugar level, “less ice”…)', 'cafepresso' ); ?>
				</label>
			</p>
			<p>
				<label for="cp-wc-product"><?php esc_html_e( 'Linked WooCommerce product', 'cafepresso' ); ?></label>
				<select id="cp-wc-product" name="cp_wc_product_id">
					<option value="0"><?php esc_html_e( 'None', 'cafepresso' ); ?></option>
					<?php foreach ( $linked_products as $linked_product ) : ?>
						<?php
						if ( ! is_object( $linked_product ) || ! method_exists( $linked_product, 'get_id' ) || ! method_exists( $linked_product, 'get_name' ) ) {
							continue;
						}
						// The product is already loaded: decide on it, instead of
						// asking the shop for the same product two hundred times.
						if ( ! ProductMeta::is_linkable_product( $linked_product ) ) {
							continue;
						}

						$linked_id = (int) $linked_product->get_id();
						?>
						<option value="<?php echo esc_attr( (string) $linked_id ); ?>" <?php selected( $wc_id, $linked_id ); ?>><?php echo esc_html( '#' . $linked_id . ' — ' . $linked_product->get_name() ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="description"><?php esc_html_e( 'The linked published simple product provides the menu name, description, price, stock and image. CafePresso categories, options and allergen details stay here.', 'cafepresso' ); ?></span>
			</p>
		</div>

		<hr />
		<h3><?php esc_html_e( 'Nutrition (optional)', 'cafepresso' ); ?></h3>
		<div class="cafecore-grid-4">
			<?php
			$nutrients = array(
				'calories' => __( 'Calories (kcal)', 'cafepresso' ),
				'caffeine' => __( 'Caffeine (mg)', 'cafepresso' ),
				'sugar'    => __( 'Sugar (g)', 'cafepresso' ),
				'fat'      => __( 'Fat (g)', 'cafepresso' ),
			);
			foreach ( $nutrients as $key => $label ) :
				?>
				<p>
					<label for="cp-nutrition-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
					<input type="number" min="0" max="9999" id="cp-nutrition-<?php echo esc_attr( $key ); ?>" name="cp_nutrition[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) (int) ( isset( $nutrition[ $key ] ) ? $nutrition[ $key ] : 0 ) ); ?>" class="small-text" />
				</p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Allergens and ingredients.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_allergens_box( $post ): void {
		$id        = (int) $post->ID;
		$allergens = (array) ProductMeta::get( $id, ProductMeta::ALLERGENS, array() );
		$ingredients = (string) ProductMeta::get( $id, ProductMeta::INGREDIENTS, '' );
		?>
		<fieldset class="cafecore-checklist">
			<legend><strong><?php esc_html_e( 'Allergens', 'cafepresso' ); ?></strong></legend>
			<?php foreach ( ProductMeta::allergen_choices() as $value => $label ) : ?>
				<label>
					<input type="checkbox" name="cp_allergens[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $allergens, true ) ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>

		<p>
			<label for="cp-ingredients"><strong><?php esc_html_e( 'Ingredients', 'cafepresso' ); ?></strong></label>
			<?php
			wp_editor(
				$ingredients,
				'cp_ingredients',
				array(
					'textarea_name' => 'cp_ingredients',
					'textarea_rows' => 6,
					'media_buttons' => false,
					'teeny'         => true,
					'quicktags'     => false,
				)
			);
			?>
		</p>
		<?php
	}

	/**
	 * Extra images.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_gallery_box( $post ): void {
		$id      = (int) $post->ID;
		$gallery = (array) ProductMeta::get( $id, ProductMeta::GALLERY, array() );

		ImageField::render_gallery( 'cp_gallery', $gallery, __( 'Additional images', 'cafepresso' ) );
	}

	/**
	 * Popular / featured flags.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_flags_box( $post ): void {
		$id = (int) $post->ID;
		?>
		<p>
			<label>
				<input type="checkbox" name="cp_is_popular" value="1" <?php checked( (bool) ProductMeta::get( $id, ProductMeta::IS_POPULAR, false ) ); ?> />
				<?php esc_html_e( 'Popular', 'cafepresso' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="cp_is_featured" value="1" <?php checked( (bool) ProductMeta::get( $id, ProductMeta::IS_FEATURED, false ) ); ?> />
				<?php esc_html_e( 'Featured / special offer', 'cafepresso' ); ?>
			</label>
		</p>
		<p class="description">
			<?php esc_html_e( 'Popular and featured items power the “Popular right now” and “Special offers” sections.', 'cafepresso' ); ?>
		</p>
		<?php
	}

	/**
	 * Saves every field.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function save( $post_id, $post ): void {
		$post_id = (int) $post_id;

		if ( ! Input::has_post( 'cafecore_product_nonce' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( Input::post_raw( 'cafecore_product_nonce' ) ), self::NONCE ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_MENU ) ) {
			return;
		}

		$groups        = $this->read_groups();
		$wc_product_id = Input::post_int( 'cp_wc_product_id', 0, PHP_INT_MAX, 0 );

		if ( $wc_product_id > 0 && null === ProductMeta::woocommerce_product_by_id( $wc_product_id ) ) {
			$wc_product_id = 0;
		}

		$values = array(
			ProductMeta::PRICE         => Input::post_string( 'cp_price', '0' ),
			ProductMeta::SALE_PRICE    => Input::post_string( 'cp_sale_price', '0' ),
			// The inputs show the site's clock, so what comes back is the site's
			// clock; the stored value is UTC.
			ProductMeta::SALE_START    => ProductMeta::local_to_utc( Input::post_string( 'cp_sale_start' ) ),
			ProductMeta::SALE_END      => ProductMeta::local_to_utc( Input::post_string( 'cp_sale_end' ) ),
			ProductMeta::STOCK         => Input::post_key( 'cp_stock_status', ProductMeta::STOCK_IN ),
			ProductMeta::PREP_TIME     => Input::post_int( 'cp_prep_time', 0, 600, 0 ),
			ProductMeta::BADGE         => Input::post_string( 'cp_badge' ),
			ProductMeta::SORT_ORDER    => Input::post_int( 'cp_sort_order', -999999, 999999, 0 ),
			ProductMeta::CUSTOMIZABLE  => Input::post_bool( 'cp_customizable' ),
			ProductMeta::IS_POPULAR    => Input::post_bool( 'cp_is_popular' ),
			ProductMeta::IS_FEATURED   => Input::post_bool( 'cp_is_featured' ),
			ProductMeta::WC_PRODUCT_ID => $wc_product_id,
			ProductMeta::ALLERGENS     => (array) Input::post_array( 'cp_allergens' ),
			ProductMeta::INGREDIENTS   => Input::post_textarea( 'cp_ingredients' ),
			ProductMeta::NUTRITION     => (array) Input::post_array( 'cp_nutrition' ),
			ProductMeta::GALLERY       => ImageField::read_gallery( 'cp_gallery' ),
			ProductMeta::OPTION_GROUPS => $groups,
		);

		ProductMeta::save( $post_id, $values );

		/**
		 * Fires after a menu product was saved from the admin.
		 *
		 * @param int   $post_id Product id.
		 * @param array $values  Saved values.
		 */
		do_action( 'cafecore/product/saved', $post_id, $values );
	}

	/**
	 * Reads the group form into the canonical shape.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read_groups(): array {
		$raw = Input::post_array( 'cp_groups' );

		if ( ! $raw ) {
			return array();
		}

		$groups = array();

		foreach ( $raw as $group_raw ) {
			if ( ! is_array( $group_raw ) ) {
				continue;
			}

			$default_id = isset( $group_raw['default'] ) ? Sanitizer::key( (string) $group_raw['default'] ) : '';

			if ( isset( $group_raw['options'] ) && is_array( $group_raw['options'] ) ) {
				foreach ( $group_raw['options'] as $position => $option ) {
					if ( ! is_array( $option ) || ! isset( $option['id'] ) ) {
						continue;
					}
					$option_id = Sanitizer::key( (string) $option['id'] );

					// The radio column wins over the checkbox of a copied form.
					$group_raw['options'][ $position ]['is_default'] = ( '' !== $default_id && $default_id === $option_id );
				}
			}

			$groups[] = $group_raw;
		}

		return OptionGroup::sanitize_groups( $groups );
	}

	/**
	 * Draft timestamps are stored in UTC; the datetime-local input expects the
	 * site's local wall clock.
	 *
	 * @param string $utc "Y-m-d H:i:s" in UTC.
	 * @return string "Y-m-dTH:i" or ''.
	 */
	public static function to_input_datetime( string $utc ): string {
		if ( '' === $utc ) {
			return '';
		}

		$timestamp = strtotime( $utc . ' UTC' );

		if ( false === $timestamp ) {
			return '';
		}

		return wp_date( 'Y-m-d\TH:i', $timestamp );
	}

	/**
	 * List table columns.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public function columns( array $columns ): array {
		$out = array();

		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;

			if ( 'title' === $key ) {
				$out['cp_price']    = __( 'Price', 'cafepresso' );
				$out['cp_stock']    = __( 'Availability', 'cafepresso' );
				$out['cp_flags']    = __( 'Highlights', 'cafepresso' );
				$out['cp_options_col'] = __( 'Options', 'cafepresso' );
			}
		}

		unset( $out['comments'] );

		return $out;
	}

	/**
	 * @param string $column  Column.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public function column_content( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'cp_price':
				$pricing = PriceResolver::base_price( $post_id );

				if ( $pricing['on_sale'] ) {
					printf(
						'<del>%1$s</del> <strong>%2$s</strong>',
						esc_html( PriceResolver::format( $pricing['regular'] ) ),
						esc_html( PriceResolver::format( $pricing['price'] ) )
					);
					return;
				}

				if ( $pricing['price'] > 0 ) {
					echo esc_html( PriceResolver::format( $pricing['price'] ) );
				} else {
					echo '&mdash;'; // phpcs:ignore audit literal entity.
				}

				return;

			case 'cp_stock':
				$stock   = (string) ProductMeta::get( $post_id, ProductMeta::STOCK, ProductMeta::STOCK_IN );
				$choices = ProductMeta::stock_choices();
				$class   = ProductMeta::STOCK_IN === $stock ? 'ok' : ( ProductMeta::STOCK_OUT === $stock ? 'bad' : 'warn' );

				printf(
					'<span class="cafecore-pill cafecore-pill--%1$s">%2$s</span>',
					esc_attr( $class ),
					esc_html( isset( $choices[ $stock ] ) ? $choices[ $stock ] : $stock )
				);
				return;

			case 'cp_flags':
				$flags = array();

				if ( ProductMeta::get( $post_id, ProductMeta::IS_POPULAR ) ) {
					$flags[] = '<span class="cafecore-pill">' . esc_html__( 'Popular', 'cafepresso' ) . '</span>';
				}

				if ( ProductMeta::get( $post_id, ProductMeta::IS_FEATURED ) ) {
					$flags[] = '<span class="cafecore-pill">' . esc_html__( 'Featured', 'cafepresso' ) . '</span>';
				}

				echo $flags ? implode( ' ', $flags ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				return;

			case 'cp_options_col':
				$groups = (array) ProductMeta::get( $post_id, ProductMeta::OPTION_GROUPS, array() );
				$count  = 0;

				foreach ( $groups as $group ) {
					$count += isset( $group['options'] ) ? count( (array) $group['options'] ) : 0;
				}

				if ( $groups ) {
					echo esc_html( sprintf( /* translators: %d: number of options. */ __( '%d options', 'cafepresso' ), $count ) );
				} else {
					echo '&mdash;'; // phpcs:ignore audit literal entity.
				}

				return;
		}
	}

	/**
	 * @param array<string,string> $columns Sortable columns.
	 * @return array<string,string>
	 */
	public function sortable_columns( array $columns ): array {
		$columns['cp_price'] = 'cp_price';
		$columns['menu_order'] = 'menu_order';

		return $columns;
	}

	/**
	 * Category dropdown above the list table.
	 *
	 * @return void
	 */
	public function category_filter(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ProductPostType::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$selected = Input::get_int( 'cp_menu_category', 0, PHP_INT_MAX, 0 );

		wp_dropdown_categories(
			array(
				'show_option_all' => __( 'All categories', 'cafepresso' ),
				'taxonomy'        => \CafePresso\CafeCore\Menu\CategoryTaxonomy::TAXONOMY,
				'name'            => 'cp_menu_category',
				'orderby'         => 'name',
				'selected'        => $selected,
				'hierarchical'    => true,
				'hide_empty'      => false,
				'value_field'     => 'term_id',
			)
		);

		$stock = Input::get_key( 'cp_stock_status' );
		printf(
			'<select name="cp_stock_status"><option value="">%1$s</option>',
			esc_html__( 'All availability', 'cafepresso' )
		);
		foreach ( ProductMeta::stock_choices() as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $stock, $value, false ), esc_html( $label ) );
		}
		echo '</select>';

		printf(
			'<select name="cp_flag"><option value="">%1$s</option>',
			esc_html__( 'All highlights', 'cafepresso' )
		);
		$flags = array(
			'popular'  => __( 'Popular', 'cafepresso' ),
			'featured' => __( 'Featured', 'cafepresso' ),
			'sale'     => __( 'On sale', 'cafepresso' ),
		);
		$current_flag = Input::get_key( 'cp_flag' );
		foreach ( $flags as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $current_flag, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Applies the admin filters.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function apply_filters( $query ): void {
		if ( ! $query instanceof \WP_Query || ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( ProductPostType::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$meta_query = (array) $query->get( 'meta_query' );

		$stock = Input::get_key( 'cp_stock_status' );
		if ( '' !== $stock && array_key_exists( $stock, ProductMeta::stock_choices() ) ) {
			$meta_query[] = array(
				'key'   => ProductMeta::STOCK,
				'value' => $stock,
			);
		}

		$flag = Input::get_key( 'cp_flag' );

		if ( 'popular' === $flag ) {
			$meta_query[] = array(
				'key'     => ProductMeta::IS_POPULAR,
				'value'   => '1',
				'compare' => '=',
			);
		} elseif ( 'featured' === $flag ) {
			$meta_query[] = array(
				'key'     => ProductMeta::IS_FEATURED,
				'value'   => '1',
				'compare' => '=',
			);
		} elseif ( 'sale' === $flag ) {
			$meta_query[] = array(
				'key'     => ProductMeta::SALE_PRICE,
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
		}

		if ( $meta_query ) {
			$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		if ( 'cp_price' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', ProductMeta::PRICE ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/**
	 * Row actions: duplicate a product (useful for size variants).
	 *
	 * @param array<string,string> $actions Actions.
	 * @param \WP_Post             $post    Post.
	 * @return array<string,string>
	 */
	public function row_actions( array $actions, $post ): array {
		if ( ! $post instanceof \WP_Post || ProductPostType::POST_TYPE !== $post->post_type ) {
			return $actions;
		}

		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_MENU ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			admin_url( 'post-new.php?post_type=' . ProductPostType::POST_TYPE . '&cafecore_duplicate=' . (int) $post->ID ),
			'cafecore_duplicate_product_' . (int) $post->ID
		);

		$actions['cafecore_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'cafepresso' ) . '</a>';

		return $actions;
	}
}
