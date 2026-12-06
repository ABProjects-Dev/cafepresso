<?php
/**
 * Product meta registration and accessors.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Products;

use CafePresso\CafeCore\Helpers\Arr;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One place that knows every product meta key, its type and its sanitizer.
 */
final class ProductMeta {

	const PRICE           = '_cp_price';
	const SALE_PRICE      = '_cp_sale_price';
	const SALE_START      = '_cp_sale_starts_at';
	const SALE_END        = '_cp_sale_ends_at';
	const STOCK           = '_cp_stock_status';
	const PREP_TIME       = '_cp_prep_time';
	const IS_POPULAR      = '_cp_is_popular';
	const IS_FEATURED     = '_cp_is_featured';
	const BADGE           = '_cp_badge';
	const GALLERY         = '_cp_gallery';
	const ALLERGENS       = '_cp_allergens';
	const INGREDIENTS     = '_cp_ingredients';
	const NUTRITION       = '_cp_nutrition';
	const OPTION_GROUPS   = '_cp_option_groups';
	const WC_PRODUCT_ID   = '_cp_wc_product_id';
	const SORT_ORDER      = '_cp_sort_order';

	/**
	 * Shop products already read this request, by id.
	 *
	 * @var array<int,mixed>
	 */
	private static $shop_products = array();
	const CUSTOMIZABLE    = '_cp_customizable';

	/**
	 * Upper bound for any single amount. Far above a realistic menu price, far
	 * below the point where float arithmetic or a typo becomes dangerous.
	 */
	const MAX_PRICE = 1000000000.0;

	/** Longest preparation time accepted, in minutes. */
	const MAX_PREP_TIME = 600;

	const STOCK_IN     = 'instock';
	const STOCK_OUT    = 'outofstock';
	const STOCK_BACKORDER = 'onbackorder';

	/**
	 * Allergen vocabulary. Stored as slugs, displayed translated.
	 *
	 * @return array<string,string>
	 */
	public static function allergen_choices(): array {
		return array(
			'gluten'      => __( 'Gluten', 'cafepresso' ),
			'milk'        => __( 'Milk', 'cafepresso' ),
			'eggs'        => __( 'Eggs', 'cafepresso' ),
			'nuts'        => __( 'Tree nuts', 'cafepresso' ),
			'peanuts'     => __( 'Peanuts', 'cafepresso' ),
			'soy'         => __( 'Soy', 'cafepresso' ),
			'sesame'      => __( 'Sesame', 'cafepresso' ),
			'sulphites'   => __( 'Sulphites', 'cafepresso' ),
			'caffeine'    => __( 'Caffeine', 'cafepresso' ),
			'gelatin'     => __( 'Gelatin', 'cafepresso' ),
		);
	}

	/**
	 * Stock status labels.
	 *
	 * @return array<string,string>
	 */
	public static function stock_choices(): array {
		return array(
			self::STOCK_IN        => __( 'In stock', 'cafepresso' ),
			self::STOCK_OUT       => __( 'Out of stock', 'cafepresso' ),
			self::STOCK_BACKORDER => __( 'Available to pre-order', 'cafepresso' ),
		);
	}

	/**
	 * Field definitions: key => [type, default, meta type for REST].
	 *
	 * @return array<string,array{type:string,default:mixed,rest:string}>
	 */
	public static function fields(): array {
		return array(
			self::PRICE         => array( 'type' => 'money', 'default' => 0.0, 'rest' => 'number' ),
			self::SALE_PRICE    => array( 'type' => 'money', 'default' => 0.0, 'rest' => 'number' ),
			self::SALE_START    => array( 'type' => 'datetime', 'default' => '', 'rest' => 'string' ),
			self::SALE_END      => array( 'type' => 'datetime', 'default' => '', 'rest' => 'string' ),
			self::STOCK         => array( 'type' => 'stock', 'default' => self::STOCK_IN, 'rest' => 'string' ),
			self::PREP_TIME     => array( 'type' => 'minutes', 'default' => 0, 'rest' => 'integer' ),
			self::IS_POPULAR    => array( 'type' => 'bool', 'default' => false, 'rest' => 'boolean' ),
			self::IS_FEATURED   => array( 'type' => 'bool', 'default' => false, 'rest' => 'boolean' ),
			self::BADGE         => array( 'type' => 'text', 'default' => '', 'rest' => 'string' ),
			self::GALLERY       => array( 'type' => 'ids', 'default' => array(), 'rest' => 'array' ),
			self::ALLERGENS     => array( 'type' => 'allergens', 'default' => array(), 'rest' => 'array' ),
			self::INGREDIENTS   => array( 'type' => 'html', 'default' => '', 'rest' => 'string' ),
			self::NUTRITION     => array( 'type' => 'nutrition', 'default' => array(), 'rest' => 'object' ),
			self::OPTION_GROUPS => array( 'type' => 'groups', 'default' => array(), 'rest' => 'array' ),
			self::WC_PRODUCT_ID => array( 'type' => 'int', 'default' => 0, 'rest' => 'integer' ),
			self::SORT_ORDER    => array( 'type' => 'int', 'default' => 0, 'rest' => 'integer' ),
			self::CUSTOMIZABLE  => array( 'type' => 'bool', 'default' => true, 'rest' => 'boolean' ),
		);
	}

	/**
	 * Registers post meta for REST + sanitization.
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( self::fields() as $key => $definition ) {
			register_post_meta(
				ProductPostType::POST_TYPE,
				$key,
				array(
					'type'              => $definition['rest'],
					'single'            => true,
					'show_in_rest'      => false, // The public REST surface is our own controller (Phase 3).
					'sanitize_callback' => static function ( $value ) use ( $key ) {
						return self::sanitize( $key, $value );
					},
					'auth_callback'     => static function () {
						return current_user_can( 'cafecore_manage_menu' );
					},
				)
			);
		}
	}

	/**
	 * Sanitizes one field.
	 *
	 * @param string $key   Meta key.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public static function sanitize( string $key, $value ) {
		$fields = self::fields();

		if ( ! isset( $fields[ $key ] ) ) {
			return $value;
		}

		switch ( $fields[ $key ]['type'] ) {
			case 'money':
				$number = Numbers::to_float( is_scalar( $value ) ? $value : null );
				$number = null === $number ? 0.0 : max( 0.0, min( self::MAX_PRICE, $number ) );
				return Numbers::round_money( $number );

			case 'datetime':
				return self::sanitize_datetime( $value );

			case 'stock':
				return Sanitizer::choice( $value, array_keys( self::stock_choices() ), self::STOCK_IN );

			case 'minutes':
				return Sanitizer::int_range( $value, 0, self::MAX_PREP_TIME, 0 );

			case 'bool':
				// Stored as 1/0 because WordPress returns "0" as a non-empty
				// string; a real false would make `(bool) get_post_meta()` true.
				return Sanitizer::bool( $value ) ? 1 : 0;

			case 'int':
				if ( self::WC_PRODUCT_ID === $key ) {
					return Sanitizer::int_range( $value, 0, PHP_INT_MAX, 0 );
				}

				return Sanitizer::int_range( $value, -999999, 999999, 0 );

			case 'ids':
				return Arr::ids( is_array( $value ) ? $value : explode( ',', (string) $value ) );

			case 'allergens':
				return Sanitizer::choice_list( (array) $value, array_keys( self::allergen_choices() ) );

			case 'html':
				return Sanitizer::html( $value );

			case 'nutrition':
				return self::sanitize_nutrition( $value );

			case 'groups':
				return OptionGroup::sanitize_groups( $value );

			case 'text':
			default:
				return Sanitizer::text( $value );
		}
	}

	/**
	 * Accepts "YYYY-MM-DD HH:MM", "YYYY-MM-DDTHH:MM" or a Unix timestamp and
	 * returns that *same wall-clock reading* as "Y-m-d H:i:s", or '' when the
	 * value is not a date.
	 *
	 * No timezone is applied: a string in is the same string out. Callers that
	 * store the value as an instant must convert it — `local_to_utc()` for what
	 * an owner typed into a `datetime-local` field, which is always the site's
	 * wall clock.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_datetime( $value ): string {
		if ( is_numeric( $value ) ) {
			$timestamp = (int) $value;
			return $timestamp > 0 ? gmdate( 'Y-m-d H:i:s', $timestamp ) : '';
		}

		if ( ! is_string( $value ) ) {
			return '';
		}

		$raw = trim( str_replace( 'T', ' ', $value ) );

		if ( '' === $raw ) {
			return '';
		}

		if ( 10 === strlen( $raw ) ) {
			$raw .= ' 00:00:00';
		} elseif ( 16 === strlen( $raw ) ) {
			$raw .= ':00';
		}

		$format = 'Y-m-d H:i:s';
		$date   = \DateTime::createFromFormat( $format, $raw, new \DateTimeZone( 'UTC' ) );

		if ( ! $date instanceof \DateTime ) {
			return '';
		}

		// Reject impossible dates like 2026-02-31 that DateTime silently rolls over.
		if ( $date->format( $format ) !== $raw ) {
			return '';
		}

		return $raw;
	}

	/**
	 * A `datetime-local` value from the admin form, in the site's wall clock, as
	 * the UTC string that is stored.
	 *
	 * The input shows the site's clock (`to_input_datetime()` converts on the way
	 * out), so it has to be converted on the way back in. Without this a sale
	 * typed as 09:00 in Tehran was stored as 09:00 UTC and started at 12:30.
	 *
	 * @param mixed $value Raw value, as typed.
	 * @return string "Y-m-d H:i:s" in UTC, or ''.
	 */
	public static function local_to_utc( $value ): string {
		$local = self::sanitize_datetime( $value );

		if ( '' === $local || ! function_exists( 'get_gmt_from_date' ) ) {
			return $local;
		}

		return (string) get_gmt_from_date( $local, 'Y-m-d H:i:s' );
	}

	/**
	 * @param mixed $value Raw value.
	 * @return array<string,mixed>
	 */
	public static function sanitize_nutrition( $value ): array {
		$input = is_array( $value ) ? $value : array();

		return array(
			'calories' => Sanitizer::int_range( Arr::get( $input, 'calories', 0 ), 0, 9999, 0 ),
			'caffeine' => Sanitizer::int_range( Arr::get( $input, 'caffeine', 0 ), 0, 9999, 0 ),
			'sugar'    => Sanitizer::int_range( Arr::get( $input, 'sugar', 0 ), 0, 9999, 0 ),
			'fat'      => Sanitizer::int_range( Arr::get( $input, 'fat', 0 ), 0, 9999, 0 ),
			'notes'    => Sanitizer::text( Arr::get( $input, 'notes', '' ) ),
		);
	}

	/**
	 * Reads one field.
	 *
	 * @param int    $post_id Product id.
	 * @param string $key     Meta key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( int $post_id, string $key, $default = null ) {
		$fields = self::fields();

		if ( null === $default && isset( $fields[ $key ] ) ) {
			$default = $fields[ $key ]['default'];
		}

		$value = get_post_meta( $post_id, $key, true );

		if ( '' === $value || null === $value ) {
			return $default;
		}

		return $value;
	}

	/**
	 * Reads every field of a product.
	 *
	 * @param int $post_id Product id.
	 * @return array<string,mixed>
	 */
	public static function all( int $post_id ): array {
		$out = array();

		foreach ( array_keys( self::fields() ) as $key ) {
			$out[ $key ] = self::get( $post_id, $key );
		}

		return $out;
	}

	/**
	 * Writes every field. Values are sanitized even if the caller already did,
	 * because this method is the last gate before the database.
	 *
	 * @param int                 $post_id Product id.
	 * @param array<string,mixed> $values  Key => value.
	 * @return void
	 */
	public static function save( int $post_id, array $values ): void {
		foreach ( $values as $key => $value ) {
			if ( ! array_key_exists( $key, self::fields() ) ) {
				continue;
			}

			update_post_meta( $post_id, $key, self::sanitize( $key, $value ) );
		}
	}

	/**
	 * Linked simple WooCommerce product, when a menu item uses one as its source.
	 *
	 * CafePresso-generated mirror products point back to their menu item and are
	 * deliberately excluded, so a menu item cannot link to its own mirror.
	 *
	 * @param int $post_id Menu item id.
	 * @return object|null
	 */
	public static function linked_woocommerce_product( int $post_id ) {
		if ( ! self::has_external_woocommerce_product( $post_id ) ) {
			return null;
		}

		$product_id = (int) self::get( $post_id, self::WC_PRODUCT_ID, 0 );

		return self::woocommerce_product_by_id( $product_id );
	}

	/**
	 * `wc_get_product()`, once per product per request.
	 *
	 * The menu asks three questions about every item — is the link external, is
	 * it usable, what does it cost — and each of them used to load the product
	 * again, so a menu of thirty linked dishes made a hundred shop lookups.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return object|null
	 */
	private static function shop_product( int $product_id ) {
		if ( ! array_key_exists( $product_id, self::$shop_products ) ) {
			self::$shop_products[ $product_id ] = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		}

		return is_object( self::$shop_products[ $product_id ] ) ? self::$shop_products[ $product_id ] : null;
	}

	/**
	 * Forgets the shop products read so far.
	 *
	 * For the code that has just changed one: a product saved or unpublished in
	 * this request must not be answered from what was read before the save.
	 *
	 * @return void
	 */
	public static function flush_shop_cache(): void {
		self::$shop_products = array();
	}

	/**
	 * Whether a loaded WooCommerce product may be linked to a menu item.
	 *
	 * @param object $product WooCommerce product.
	 * @return bool
	 */
	public static function is_linkable_product( $product ): bool {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || 'simple' !== $product->get_type() ) {
			return false;
		}

		if ( method_exists( $product, 'get_status' ) && 'publish' !== $product->get_status() ) {
			return false;
		}

		// A mirror points back at a menu item; linking to one would be circular.
		return ! ( method_exists( $product, 'get_meta' ) && (int) $product->get_meta( '_cp_menu_item_id', true ) > 0 );
	}

	/**
	 * Whether the menu item points to an external WooCommerce product, rather
	 * than the hidden mirror CafePresso created for its own checkout.
	 *
	 * @param int $post_id Menu item id.
	 * @return bool
	 */
	public static function has_external_woocommerce_product( int $post_id ): bool {
		$product_id = (int) self::get( $post_id, self::WC_PRODUCT_ID, 0 );

		if ( $product_id <= 0 ) {
			return false;
		}

		$product = self::shop_product( $product_id );

		if ( null !== $product && method_exists( $product, 'get_meta' ) && (int) $product->get_meta( '_cp_menu_item_id', true ) === $post_id ) {
			return false;
		}

		return true;
	}

	/**
	 * Published, simple WooCommerce product eligible for linking to the menu.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return object|null
	 */
	public static function woocommerce_product_by_id( int $product_id ) {
		if ( $product_id <= 0 ) {
			return null;
		}

		$product = self::shop_product( $product_id );

		return self::is_linkable_product( $product ) ? $product : null;
	}

	/**
	 * Whether a menu item is currently available, honoring linked shop stock.
	 *
	 * @param int $post_id Product id.
	 * @return bool
	 */
	public static function is_available( int $post_id ): bool {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post || ProductPostType::POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( self::has_external_woocommerce_product( $post_id ) ) {
			$product = self::linked_woocommerce_product( $post_id );

			return null !== $product && ( ! method_exists( $product, 'is_in_stock' ) || $product->is_in_stock() );
		}

		$status = (string) self::get( $post_id, self::STOCK );

		return self::STOCK_OUT !== $status;
	}
}
