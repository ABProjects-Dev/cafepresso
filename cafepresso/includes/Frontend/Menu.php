<?php
/**
 * Public digital menu.
 *
 * Everything on the menu page is rendered on the server: a guest with no
 * JavaScript, a broken bundle or a text browser still sees every dish, its price
 * and its categories. The bundle in `assets/js/frontend.js` only *narrows* what is
 * already there (category tabs, live search, sort, pagination, detail modal).
 *
 * That is a deliberate trade: no REST round-trip for the first paint, no layout
 * shift, no empty state while "loading", and nothing to break on a shared host
 * whose opcache disagrees with the REST layer.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Products\PriceResolver;
use CafePresso\CafeCore\Products\ProductMeta;
use CafePresso\CafeCore\Products\ProductPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode `[cafecore_menu]` and its data model.
 */
final class Menu {

	const SHORTCODE = 'cafecore_menu';

	/** Query args used by the no-JS fallbacks. */
	const ARG_CATEGORY = 'cafecore_cat';
	const ARG_SEARCH   = 'cafecore_q';
	const ARG_SORT     = 'cafecore_sort';

	/**
	 * Hard safety cap. A cafe menu with more than 300 published items is not a
	 * menu, it is a data-entry accident; loading an unbounded query would let one
	 * mistake take the site down.
	 */
	const MAX_ITEMS = 300;

	/**
	 * Sort keys accepted from the URL and the settings screen.
	 *
	 * @return string[]
	 */
	public static function sort_keys(): array {
		return array( 'menu_order', 'newest', 'price_asc', 'price_desc', 'popular' );
	}

	/**
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_filter( 'template_include', array( $this, 'template' ), 20 );

		// A page using our page template gets the menu even without a shortcode.
		add_filter( 'the_content', array( $this, 'append_to_menu_page' ), 20 );

		// The menu bundle needs our styles even when the theme dropped wp_head.
		add_filter( 'cafecore/frontend/assets/needed', array( $this, 'needs_assets' ) );
	}

	/**
	 * Renders the shortcode.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'category' => '',
				'per_page' => 0,
				'layout'   => '',
				'search'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$layout = Sanitizer::choice( (string) $atts['layout'], array( 'grid', 'list' ), '' );

		if ( '' === $layout ) {
			$layout = (string) Settings::get( 'menu.layout', 'grid' );
		}

		return $this->render(
			array(
				'category' => Sanitizer::slug( (string) $atts['category'] ),
				'layout'   => $layout,
				'search'   => '' === (string) $atts['search'] ? null : Sanitizer::bool( $atts['search'] ),
			)
		);
	}

	/**
	 * Adds the menu to the provisioned menu page when its content is empty.
	 *
	 * The page is created with empty content on purpose (so the owner can type
	 * their own intro text), which would otherwise leave a blank page.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_to_menu_page( string $content ): string {
		if ( ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$page_id = (int) Settings::get( 'menu.page_id', 0 );

		if ( $page_id <= 0 || get_the_ID() !== $page_id ) {
			return $content;
		}

		if ( false !== strpos( $content, '[cafecore_menu' ) ) {
			return $content;
		}

		return $content . $this->render( array() );
	}

	/**
	 * Uses CafePresso's own menu wrapper with any active theme.
	 *
	 * @param string $theme_template Theme-selected template.
	 * @return string
	 */
	public function template( $theme_template ): string {
		$theme_template = (string) $theme_template;
		$page_id        = (int) Settings::get( 'menu.page_id', 0 );

		if ( $page_id <= 0 || ! function_exists( 'is_page' ) || ! is_page( $page_id ) ) {
			return $theme_template;
		}

		$plugin_template = CAFECORE_DIR . 'templates/page-menu.php';

		return is_readable( $plugin_template ) ? $plugin_template : $theme_template;
	}

	/**
	 * Whether "add to order" may be shown.
	 *
	 * Three independent switches: the menu setting, the orders setting, and a live
	 * shop. The shop check is what changes when WooCommerce is deactivated, so a
	 * guest never gets a button that posts to a checkout that cannot exist.
	 *
	 * @return bool
	 */
	public static function ordering_available(): bool {
		if ( ! (bool) Settings::get( 'menu.enable_ordering', true ) ) {
			return false;
		}

		if ( ! \CafePresso\CafeCore\Orders\ServiceType::ordering_enabled() ) {
			return false;
		}

		return function_exists( 'wc_get_product' ) && \CafePresso\CafeCore\Core\Requirements::has_woocommerce();
	}

	/**
	 * Assets are needed on the menu page even without a shortcode.
	 *
	 * @param bool $needed Current decision.
	 * @return bool
	 */
	public function needs_assets( bool $needed ): bool {
		if ( $needed ) {
			return true;
		}

		$page_id = (int) Settings::get( 'menu.page_id', 0 );

		return $page_id > 0 && is_singular( 'page' ) && get_queried_object_id() === $page_id;
	}

	/**
	 * Builds the data and renders the template.
	 *
	 * @param array<string,mixed> $args {
	 *     @type string    $category Category slug, '' for all.
	 *     @type bool|null $search   Force the search box on/off, null uses settings.
	 *     @type string    $layout   grid|list.
	 * }
	 * @return string
	 */
	public function render( array $args = array() ): string {
		$category = isset( $args['category'] ) ? (string) $args['category'] : '';
		$layout   = isset( $args['layout'] ) ? (string) $args['layout'] : '';

		if ( '' === $layout ) {
			$layout = (string) Settings::get( 'menu.layout', 'grid' );
		}

		$layout = in_array( $layout, array( 'grid', 'list' ), true ) ? $layout : 'grid';

		$search_enabled = isset( $args['search'] ) && is_bool( $args['search'] )
			? $args['search']
			: (bool) Settings::get( 'menu.show_search', true );

		$categories = self::categories();

		if ( '' === $category ) {
			$category = Sanitizer::slug( Input::get_string( self::ARG_CATEGORY ) );
		}

		$data = array(
			// The template must not call the network or build query strings itself,
			// so the two pieces of behaviour it needs arrive as closures.
			'whatsapp_link'  => array( self::class, 'whatsapp_link' ),
			'cart_count'     => \CafePresso\CafeCore\Orders\Cart::totals()['quantity'],
			'search_text'    => static function ( array $item ): string {
				return self::search_text( $item );
			},
			'categories'     => $categories,
			'active_category' => self::known_category( $category, $categories ) ? $category : '',
			'items'          => $this->items( $category ),
			'layout'         => $layout,
			'search_enabled' => $search_enabled,
			'search_value'   => Sanitizer::text( Input::get_string( self::ARG_SEARCH ) ),
			'sort'           => self::current_sort(),
			'sort_choices'   => self::sort_choices(),
			'per_page'       => self::per_page(),
			'show_category_bar' => (bool) Settings::get( 'menu.show_category_bar', true ),
			'base_url'       => self::base_url(),
			'currency'       => PriceResolver::currency(),
			'ordering'       => self::ordering_available(),
			'order_action'   => self::ordering_available() ? admin_url( 'admin-post.php' ) : '',
			'whatsapp'       => (bool) Settings::get( 'menu.enable_whatsapp', true ),
			'empty_message'  => __( 'No items match your choice yet.', 'cafepresso' ),
		);

		/**
		 * Filters the data handed to the menu template.
		 *
		 * @param array<string,mixed> $data Template data.
		 * @param array<string,mixed> $args Caller arguments.
		 */
		$data = (array) apply_filters( 'cafecore/frontend/menu/data', $data, $args );

		return View::render( 'menu.php', $data );
	}

	/**
	 * Published products, already sorted and normalised for the template.
	 *
	 * @param string $category Category slug filter, '' for all.
	 * @return array<int,array<string,mixed>>
	 */
	public function items( string $category = '' ): array {
		$posts = get_posts(
			array(
				'post_type'        => ProductPostType::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => self::MAX_ITEMS,
				'suppress_filters' => false,
			)
		);

		if ( ! is_array( $posts ) ) {
			return array();
		}

		$show_out_of_stock = (bool) Settings::get( 'menu.show_out_of_stock', true );
		$category_ids      = self::category_ids( $category );
		$sort              = self::current_sort();
		$search            = Sanitizer::text( Input::get_string( self::ARG_SEARCH ) );
		$terms             = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			if ( ProductMeta::has_external_woocommerce_product( (int) $post->ID ) && null === ProductMeta::linked_woocommerce_product( (int) $post->ID ) ) {
				continue;
			}

			$item = self::normalize( $post );

			if ( ! $show_out_of_stock && ! $item['available'] ) {
				continue;
			}

			if ( $category_ids && ! array_intersect( $category_ids, $item['category_ids'] ) ) {
				continue;
			}

			if ( '' !== $search && ! self::matches( $item, $search ) ) {
				continue;
			}

			$terms[ $post->ID ] = $item;
		}

		$items = array_values( $terms );

		usort(
			$items,
			static function ( array $a, array $b ) use ( $sort ) {
				return self::compare( $a, $b, $sort );
			}
		);

		/**
		 * Filters the rendered menu items.
		 *
		 * @param array<int,array<string,mixed>> $items Items.
		 * @param string                         $category Active category slug.
		 */
		return (array) apply_filters( 'cafecore/frontend/menu/items', $items, $category );
	}

	/**
	 * Turns a post into the flat array the template and the JS read.
	 *
	 * @param \WP_Post $post Product.
	 * @return array<string,mixed>
	 */
	public static function normalize( \WP_Post $post ): array {
		$id     = (int) $post->ID;
		$meta   = ProductMeta::all( $id );
		$priced = PriceResolver::base_price( $id );
		$terms  = self::post_categories( $id );

		$groups         = self::public_groups( (array) $meta[ ProductMeta::OPTION_GROUPS ] );
		$linked_product = ProductMeta::linked_woocommerce_product( $id );
		$name           = null !== $linked_product && method_exists( $linked_product, 'get_name' )
			? (string) $linked_product->get_name()
			: (string) $post->post_title;
		$description    = null !== $linked_product && method_exists( $linked_product, 'get_short_description' )
			? (string) $linked_product->get_short_description()
			: (string) $post->post_excerpt;

		if ( '' === trim( $description ) && null !== $linked_product && method_exists( $linked_product, 'get_description' ) ) {
			$description = (string) $linked_product->get_description();
		} elseif ( '' === trim( $description ) ) {
			$description = (string) $post->post_content;
		}

		$excerpt = Str::limit( Str::squish( wp_strip_all_tags( $description ) ), 140 );

		return array(
			'id'            => $id,
			'name'          => $name,
			'slug'          => (string) $post->post_name,
			'excerpt'       => $excerpt,
			'price'         => (float) $priced['price'],
			'price_label'   => PriceResolver::format( (float) $priced['price'] ),
			'regular'       => (float) $priced['regular'],
			'regular_label' => $priced['on_sale'] ? PriceResolver::format( (float) $priced['regular'] ) : '',
			'on_sale'       => (bool) $priced['on_sale'],
			'available'     => ProductMeta::is_available( $id ),
			'badge'         => (string) $meta[ ProductMeta::BADGE ],
			'popular'       => (bool) $meta[ ProductMeta::IS_POPULAR ],
			'featured'      => (bool) $meta[ ProductMeta::IS_FEATURED ],
			'prep_time'     => (int) $meta[ ProductMeta::PREP_TIME ],
			'image'         => self::image( $id, (array) $meta[ ProductMeta::GALLERY ] ),
			'allergens'     => self::allergen_labels( (array) $meta[ ProductMeta::ALLERGENS ] ),
			'ingredients'   => (string) $meta[ ProductMeta::INGREDIENTS ],
			'nutrition'     => (array) $meta[ ProductMeta::NUTRITION ],
			'groups'        => $groups,
			'category_ids'  => array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ),
			'category_slugs' => wp_list_pluck( $terms, 'slug' ),
			'categories'    => wp_list_pluck( $terms, 'name' ),
			'order'         => (int) $post->menu_order,
			'position'      => (int) $post->menu_order,
			'created'       => (string) $post->post_date,
		);
	}

	/**
	 * Option groups reduced to what a guest may see (inactive options dropped).
	 *
	 * @param array $groups Stored groups.
	 * @return array<int,array<string,mixed>>
	 */
	public static function public_groups( array $groups ): array {
		$out = array();

		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) || empty( $group['options'] ) || ! is_array( $group['options'] ) ) {
				continue;
			}

			$options = array();

			foreach ( $group['options'] as $option ) {
				if ( ! is_array( $option ) || empty( $option['is_active'] ) ) {
					continue;
				}

				$options[] = array(
					'id'          => isset( $option['id'] ) ? (string) $option['id'] : '',
					'label'       => isset( $option['label'] ) ? (string) $option['label'] : '',
					'delta'       => isset( $option['price_delta'] ) ? (float) $option['price_delta'] : 0.0,
					'delta_label' => isset( $option['price_delta'] ) && (float) $option['price_delta'] > 0
						? '+' . PriceResolver::format( (float) $option['price_delta'] )
						: '',
					'default'     => ! empty( $option['is_default'] ),
				);
			}

			if ( ! $options ) {
				continue;
			}

			$out[] = array(
				'id'        => isset( $group['id'] ) ? (string) $group['id'] : '',
				'title'     => isset( $group['title'] ) ? (string) $group['title'] : '',
				'selection' => isset( $group['selection'] ) && 'multiple' === $group['selection'] ? 'multiple' : 'single',
				'required'  => ! empty( $group['required'] ),
				'options'   => $options,
			);
		}

		return $out;
	}

	/**
	 * Allergen slugs translated for display.
	 *
	 * @param string[] $slugs Slugs.
	 * @return string[]
	 */
	public static function allergen_labels( array $slugs ): array {
		$choices = ProductMeta::allergen_choices();
		$labels  = array();

		foreach ( $slugs as $slug ) {
			$slug = (string) $slug;

			if ( isset( $choices[ $slug ] ) ) {
				$labels[] = (string) $choices[ $slug ];
			}
		}

		return $labels;
	}

	/**
	 * First available image of a product (thumbnail, then gallery).
	 *
	 * @param int   $id      Product id.
	 * @param int[] $gallery Gallery ids.
	 * @return array{url:string,alt:string}|null
	 */
	private static function image( int $id, array $gallery ): ?array {
		$attachment = (int) get_post_thumbnail_id( $id );

		if ( $attachment <= 0 && $gallery ) {
			$attachment = (int) reset( $gallery );
		}

		if ( $attachment <= 0 ) {
			return null;
		}

		$url = wp_get_attachment_image_url( $attachment, 'medium_large' );

		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}

		return array(
			'url' => $url,
			'alt' => (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * Active categories in their configured order.
	 *
	 * @return array<int,array{id:int,slug:string,name:string,color:string,description:string,count:int}>
	 */
	public static function categories(): array {
		if ( ! function_exists( 'get_terms' ) ) {
			return array();
		}

		$terms = CategoryTaxonomy::ordered( true );
		$out   = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$out[] = array(
				'id'          => (int) $term->term_id,
				'slug'        => (string) $term->slug,
				'name'        => (string) $term->name,
				'color'       => (string) CategoryTaxonomy::get( (int) $term->term_id, CategoryTaxonomy::META_COLOR, '' ),
				'description' => (string) $term->description,
				'count'       => (int) $term->count,
			);
		}

		/**
		 * Filters the categories shown on the menu page.
		 *
		 * @param array $out Categories.
		 */
		return (array) apply_filters( 'cafecore/frontend/menu/categories', $out );
	}

	/**
	 * Whether a slug belongs to a known category.
	 *
	 * @param string $slug       Candidate slug.
	 * @param array  $categories Known categories.
	 * @return bool
	 */
	private static function known_category( string $slug, array $categories ): bool {
		if ( '' === $slug ) {
			return false;
		}

		foreach ( $categories as $category ) {
			if ( isset( $category['slug'] ) && $category['slug'] === $slug ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Term ids of one category slug (children included).
	 *
	 * @param string $slug Slug.
	 * @return int[]
	 */
	private static function category_ids( string $slug ): array {
		if ( '' === $slug || ! function_exists( 'get_term_by' ) ) {
			return array();
		}

		$term = get_term_by( 'slug', $slug, CategoryTaxonomy::TAXONOMY );

		if ( ! $term instanceof \WP_Term ) {
			return array();
		}

		$ids = array( (int) $term->term_id );

		if ( function_exists( 'get_term_children' ) ) {
			foreach ( (array) get_term_children( (int) $term->term_id, CategoryTaxonomy::TAXONOMY ) as $child ) {
				$ids[] = (int) $child;
			}
		}

		return $ids;
	}

	/**
	 * @param int $post_id Product id.
	 * @return array<int,object>
	 */
	private static function post_categories( int $post_id ): array {
		if ( ! function_exists( 'get_the_terms' ) ) {
			return array();
		}

		$terms = get_the_terms( $post_id, CategoryTaxonomy::TAXONOMY );

		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Search across the name, the summary and the category names. Uses
	 * `mb_stripos` when available so Persian text matches case-insensitively.
	 *
	 * @param array  $item   Normalised item.
	 * @param string $needle Search term.
	 * @return bool
	 */
	private static function matches( array $item, string $needle ): bool {
		$haystack = implode(
			' ',
			array_merge(
				array( (string) $item['name'], (string) $item['excerpt'] ),
				(array) $item['categories'],
				(array) $item['allergens']
			)
		);

		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle, 0, 'UTF-8' );
		}

		return false !== stripos( $haystack, $needle );
	}

	/**
	 * Comparator for the five supported sorts.
	 *
	 * @param array  $a    Left item.
	 * @param array  $b    Right item.
	 * @param string $sort Sort key.
	 * @return int
	 */
	public static function compare( array $a, array $b, string $sort ): int {
		switch ( $sort ) {
			case 'price_asc':
				return $a['price'] <=> $b['price'];
			case 'price_desc':
				return $b['price'] <=> $a['price'];
			case 'newest':
				return strcmp( (string) $b['created'], (string) $a['created'] );
			case 'popular':
				$popular = (int) $b['popular'] <=> (int) $a['popular'];

				if ( 0 !== $popular ) {
					return $popular;
				}

				return $a['order'] <=> $b['order'];
			default:
				$order = $a['order'] <=> $b['order'];

				if ( 0 !== $order ) {
					return $order;
				}

				return strcmp( (string) $a['name'], (string) $b['name'] );
		}
	}

	/**
	 * Sort requested in the URL, falling back to the setting.
	 *
	 * @return string
	 */
	public static function current_sort(): string {
		$requested = Sanitizer::key( Input::get_string( self::ARG_SORT ) );

		if ( in_array( $requested, self::sort_keys(), true ) ) {
			return $requested;
		}

		$default = (string) Settings::get( 'menu.default_sort', 'menu_order' );

		return in_array( $default, self::sort_keys(), true ) ? $default : 'menu_order';
	}

	/**
	 * Lower-cased haystack for the client-side search.
	 *
	 * @param array<string,mixed> $item Normalised item.
	 * @return string
	 */
	public static function search_text( array $item ): string {
		$haystack = implode(
			' ',
			array_merge(
				array( (string) $item['name'], (string) $item['excerpt'] ),
				(array) $item['categories'],
				(array) $item['allergens']
			)
		);

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack, 'UTF-8' ) : strtolower( $haystack );
	}

	/**
	 * Pre-filled WhatsApp link for one product, '' when no number is configured.
	 *
	 * @param string $product_name Product name.
	 * @return string
	 */
	public static function whatsapp_link( string $product_name ): string {
		$number = preg_replace( '/\D+/', '', (string) Settings::get( 'contact.whatsapp', '' ) );

		if ( ! is_string( $number ) || '' === $number ) {
			return '';
		}

		$message = sprintf(
			/* translators: %s: product name. */
			__( 'Hello! I would like to ask about “%s” from your menu.', 'cafepresso' ),
			$product_name
		);

		return 'https://wa.me/' . $number . '?text=' . rawurlencode( $message );
	}

	/**
	 * @return array<string,string>
	 */
	public static function sort_choices(): array {
		return array(
			'menu_order' => __( 'Recommended order', 'cafepresso' ),
			'newest'     => __( 'Newest first', 'cafepresso' ),
			'price_asc'  => __( 'Price: low to high', 'cafepresso' ),
			'price_desc' => __( 'Price: high to low', 'cafepresso' ),
			'popular'    => __( 'Most popular', 'cafepresso' ),
		);
	}

	/**
	 * Items per page for the client-side pagination.
	 *
	 * @return int
	 */
	public static function per_page(): int {
		return Sanitizer::int_range( Settings::get( 'menu.per_page', 24 ), 4, 96, 24 );
	}

	/**
	 * Current page URL without our own query args, for links that add them back.
	 *
	 * @return string
	 */
	public static function base_url(): string {
		$page_id = (int) Settings::get( 'menu.page_id', 0 );

		if ( $page_id > 0 && function_exists( 'get_permalink' ) ) {
			$url = get_permalink( $page_id );

			if ( is_string( $url ) && '' !== $url ) {
				return remove_query_arg( array( self::ARG_CATEGORY, self::ARG_SEARCH, self::ARG_SORT ), $url );
			}
		}

		return home_url( '/' );
	}

	/**
	 * Formats a price for display in the template.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( float $amount ): string {
		return Numbers::money( $amount );
	}
}
