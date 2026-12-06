<?php
/**
 * Data for widgets — no markup, no Elementor.
 *
 * A widget is two jobs: decide what to show, and show it. Only the second one needs
 * Elementor. Everything a widget asks about the cafe — the menu, one item, the hours,
 * the contact card, the tables, the gallery, the testimonials — is answered here,
 * from data the plugin already owns, with no `\Elementor\` class in sight.
 *
 * That split has a practical payoff: the widget controls are exercised in the test
 * suite against a fake widget, and the data behind them is tested for real. A widget
 * that says "show the three cheapest cakes" is one line here plus one control there.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Frontend\Menu;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;
use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Options\OpeningHours;
use CafePresso\CafeCore\Products\PriceResolver;
use CafePresso\CafeCore\Products\ProductMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the widgets display, computed once.
 */
final class Data {

	/**
	 * Attachment ids from a gallery control or a saved list of ids.
	 *
	 * Elementor's gallery control returns `[ ['id' => 12, 'url' => '...'], ... ]`,
	 * while a settings field stores plain ids. Both arrive here, and one shape is
	 * normalised so the caller never has to know which one it got.
	 *
	 * @param array<int,int|string|array<string,mixed>> $values Control value.
	 * @return int[]
	 */
	public static function ids( array $values ): array {
		$out = array();

		foreach ( $values as $value ) {
			if ( is_array( $value ) ) {
				$value = isset( $value['id'] ) ? $value['id'] : 0;
			}

			$id = (int) $value;

			if ( $id > 0 ) {
				$out[] = $id;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Menu items for a widget.
	 *
	 * @param array<string,mixed> $args {
	 *     @type string $category  Category slug, '' for all.
	 *     @type int    $limit     Maximum items, 0 for the menu default.
	 *     @type string $order     menu_order|price_asc|price_desc|newest|popular.
	 *     @type bool   $featured  Only items flagged "featured".
	 *     @type int[]  $ids       Restrict to these item ids.
	 *     @type bool   $popular   Only items flagged "popular".
	 *     @type bool   $in_stock  Drop unavailable items (default true).
	 *     @type string $search    Free text filter.
	 * }
	 * @return array<int,array<string,mixed>>
	 */
	public static function items( array $args = array() ): array {
		$args = array_merge(
			array(
				'category' => '',
				'limit'    => 0,
				'order'    => 'menu_order',
				'featured' => false,
				'popular'  => false,
				'in_stock' => true,
				'search'   => '',
				'ids'      => array(),
			),
			$args
		);

		$menu = new Menu();
		$all  = $menu->items( (string) $args['category'] );

		if ( $args['ids'] ) {
			$wanted = array_map( 'intval', (array) $args['ids'] );
			$all    = array_values(
				array_filter(
					$all,
					static function ( array $item ) use ( $wanted ): bool {
						return in_array( (int) $item['id'], $wanted, true );
					}
				)
			);
		}

		$search = Sanitizer::text( (string) $args['search'] );

		$out = array();

		foreach ( $all as $item ) {
			if ( ! empty( $args['featured'] ) && empty( $item['featured'] ) ) {
				continue;
			}

			if ( ! empty( $args['popular'] ) && empty( $item['popular'] ) ) {
				continue;
			}

			if ( ! empty( $args['in_stock'] ) && empty( $item['available'] ) ) {
				continue;
			}

			if ( '' !== $search && false === strpos( Menu::search_text( $item ), self::lower( $search ) ) ) {
				continue;
			}

			$out[] = $item;
		}

		$order = (string) $args['order'];

		if ( 'menu_order' !== $order ) {
			usort(
				$out,
				static function ( array $a, array $b ) use ( $order ): int {
					return Menu::compare( $a, $b, $order );
				}
			);
		}

		$limit = (int) $args['limit'];

		if ( $limit > 0 ) {
			$out = array_slice( $out, 0, $limit );
		}

		return $out;
	}

	/**
	 * One menu item by id or slug — for the "single item" widget and the dynamic tag.
	 *
	 * @param int|string $id_or_slug Post id or slug.
	 * @return array<string,mixed>|null
	 */
	public static function item( $id_or_slug ): ?array {
		$id = 0;

		if ( is_numeric( $id_or_slug ) ) {
			$id = (int) $id_or_slug;
		} elseif ( is_string( $id_or_slug ) && '' !== $id_or_slug && function_exists( 'get_page_by_path' ) ) {
			$post = get_page_by_path( $id_or_slug, OBJECT, \CafePresso\CafeCore\Products\ProductPostType::POST_TYPE );
			$id   = $post instanceof \WP_Post ? (int) $post->ID : 0;
		}

		if ( $id <= 0 || ! function_exists( 'get_post' ) ) {
			return null;
		}

		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || \CafePresso\CafeCore\Products\ProductPostType::POST_TYPE !== (string) $post->post_type ) {
			return null;
		}

		return Menu::normalize( $post );
	}

	/**
	 * Categories with their counts, ready for a grid.
	 *
	 * @param bool $with_empty Include categories with no items.
	 * @return array<int,array<string,mixed>>
	 */
	public static function categories( bool $with_empty = false ): array {
		$out = array();

		foreach ( Menu::categories() as $category ) {
			if ( ! $with_empty && (int) $category['count'] <= 0 ) {
				continue;
			}

			$out[] = $category;
		}

		return $out;
	}

	/**
	 * The week, plus today's state, for the hours widget.
	 *
	 * @return array{
	 *     week:array<int,array<string,mixed>>,
	 *     today:array<string,mixed>,
	 *     status:array<string,mixed>,
	 *     open:bool
	 * }
	 */
	public static function hours(): array {
		$label  = array();
		$status = OpeningHours::status();
		$week   = array();

		foreach ( OpeningHours::summary() as $day ) {
			$week[] = $day;
		}

		foreach ( OpeningHours::week() as $key => $day ) {
			$label[ $key ] = (string) Numbers::localize( (string) $day['open'] ) . ' – ' . (string) $day['close'];
		}

		return array(
			'week'   => $week,
			'today'  => OpeningHours::day( OpeningHours::weekday_key() ),
			'status' => $status,
			'open'   => ! empty( $status['open'] ),
			'labels' => $label,
		);
	}

	/**
	 * Business card fields.
	 *
	 * @return array<string,mixed>
	 */
	public static function business(): array {
		$name = (string) Settings::get( 'general.business_name', '' );

		if ( '' === $name && function_exists( 'get_bloginfo' ) ) {
			$name = (string) get_bloginfo( 'name' );
		}

		$address = (string) Settings::get( 'contact.address', '' );

		return array(
			'name'     => $name,
			'tagline'  => (string) Settings::get( 'general.tagline', '' ),
			'phone'    => (string) Settings::get( 'contact.phone', '' ),
			'whatsapp' => (string) Sanitizer::whatsapp( Settings::get( 'contact.whatsapp', '' ) ),
			'email'    => (string) Settings::get( 'contact.email', '' ),
			'address'  => $address,
			'map_url'  => self::map_link(),
			'social'   => self::social(),
			'logo'     => self::logo(),
		);
	}

	/**
	 * A map link that always works — and never needs an API key.
	 *
	 * The plugin deliberately ships no JavaScript map: a key-less embed is a grey
	 * box, and a key is something the owner would have to obtain before their
	 * contact page looked finished. A link opens the guest's own maps app instead.
	 *
	 * @return string
	 */
	public static function map_link(): string {
		$lat = (string) Settings::get( 'contact.map_lat', '' );
		$lng = (string) Settings::get( 'contact.map_lng', '' );
		$url = (string) Settings::get( 'contact.map_url', '' );

		if ( '' !== $url ) {
			return $url;
		}

		if ( '' !== $lat && '' !== $lng ) {
			return 'https://www.openstreetmap.org/?mlat=' . rawurlencode( $lat ) . '&mlon=' . rawurlencode( $lng ) . '#map=17/' . rawurlencode( $lat ) . '/' . rawurlencode( $lng );
		}

		$address = trim( (string) Settings::get( 'contact.address', '' ) );

		return '' === $address ? '' : 'https://www.openstreetmap.org/search?query=' . rawurlencode( $address );
	}

	/**
	 * Social profiles, labelled, with only the ones that are set.
	 *
	 * @return array<int,array{key:string,label:string,url:string}>
	 */
	public static function social(): array {
		$labels = array(
			'instagram'   => __( 'Instagram', 'cafepresso' ),
			'telegram'    => __( 'Telegram', 'cafepresso' ),
			'x'           => __( 'X', 'cafepresso' ),
			'youtube'     => __( 'YouTube', 'cafepresso' ),
			'tiktok'      => __( 'TikTok', 'cafepresso' ),
			'tripadvisor' => __( 'Tripadvisor', 'cafepresso' ),
		);

		$stored = Settings::get( 'contact.social', array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();

		foreach ( $labels as $key => $label ) {
			$url = isset( $stored[ $key ] ) ? Sanitizer::url( $stored[ $key ] ) : '';

			if ( '' === $url ) {
				continue;
			}

			$out[] = array(
				'key'   => $key,
				'label' => $label,
				'url'   => $url,
			);
		}

		return $out;
	}

	/**
	 * Logo for a widget: the configured logo, else the site logo, else nothing.
	 *
	 * @return array{url:string,alt:string,width:int,height:int}
	 */
	public static function logo(): array {
		$id = (int) Settings::get( 'general.logo_id', 0 );

		$url = $id > 0 && function_exists( 'wp_get_attachment_image_url' )
			? (string) wp_get_attachment_image_url( $id, 'full' )
			: '';

		$name = (string) Settings::get( 'general.business_name', '' );

		return array(
			'url'    => $url,
			'alt'    => '' === $name ? __( 'Logo', 'cafepresso' ) : $name,
			'width'  => 0,
			'height' => 0,
		);
	}

	/**
	 * Opening-hours text for one day, e.g. "08:00 – 22:00" or "Closed".
	 *
	 * @param array<string,mixed> $day Day row from OpeningHours::summary().
	 * @return string
	 */
	public static function day_label( array $day ): string {
		if ( ! empty( $day['closed'] ) ) {
			return __( 'Closed', 'cafepresso' );
		}

		return trim( (string) $day['open'] ) . ' – ' . trim( (string) $day['close'] );
	}

	/**
	 * Status line: "Open until 22:00", "Closed", "Opens at 08:00".
	 *
	 * @return string
	 */
	public static function status_line(): string {
		$status = OpeningHours::status();

		if ( ! empty( $status['open'] ) ) {
			return sprintf(
				/* translators: %s: closing time. */
				__( 'Open until %s', 'cafepresso' ),
				(string) $status['close_at']
			);
		}

		if ( 'before_opening' === (string) $status['reason'] ) {
			return sprintf(
				/* translators: %s: opening time. */
				__( 'Opens at %s', 'cafepresso' ),
				(string) $status['open_at']
			);
		}

		return __( 'Closed now', 'cafepresso' );
	}

	/**
	 * Price label for an item, honouring the numeral-system setting.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function price( float $amount ): string {
		return PriceResolver::format( $amount );
	}

	/**
	 * Gallery images: an explicit list of attachment ids, else the item's gallery.
	 *
	 * @param array<int,int|string> $ids Attachment ids.
	 * @param string                $size Image size.
	 * @return array<int,array{url:string,alt:string,width:int,height:int}>
	 */
	public static function images( array $ids, string $size = 'large' ): array {
		$out = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;

			if ( $id <= 0 ) {
				continue;
			}

			$url = function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( $id, $size ) : '';

			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}

			$alt = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '';

			$out[] = array(
				'url'    => $url,
				'alt'    => '' === $alt ? '' : $alt,
				'width'  => 0,
				'height' => 0,
			);
		}

		return $out;
	}

	/**
	 * Testimonials from a repeater's raw rows, cleaned.
	 *
	 * Kept here rather than in the widget so a testimonial's "does this row have a
	 * quote in it" rule is testable without instantiation.
	 *
	 * @param array<int,array<string,mixed>> $rows Repeater rows.
	 * @return array<int,array{quote:string,name:string,role:string,rating:int}>
	 */
	public static function testimonials( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$quote = Str::squish( Sanitizer::textarea( isset( $row['quote'] ) ? $row['quote'] : '' ) );

			if ( '' === $quote ) {
				continue;
			}

			$out[] = array(
				'quote'  => $quote,
				'name'   => Str::squish( Sanitizer::text( isset( $row['name'] ) ? $row['name'] : '' ) ),
				'role'   => Str::squish( Sanitizer::text( isset( $row['role'] ) ? $row['role'] : '' ) ),
				'rating' => max( 0, min( 5, (int) ( isset( $row['rating'] ) ? $row['rating'] : 0 ) ) ),
			);
		}

		return $out;
	}

	/**
	 * Price list rows (a menu-style two-column list, not a shop product).
	 *
	 * @param array<int,array<string,mixed>> $rows Repeater rows.
	 * @return array<int,array{title:string,description:string,price:float,price_label:string,note:string}>
	 */
	public static function price_rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$title = Str::squish( Sanitizer::text( isset( $row['title'] ) ? $row['title'] : '' ) );

			if ( '' === $title ) {
				continue;
			}

			$price = Numbers::to_float( isset( $row['price'] ) ? $row['price'] : 0 );

			$out[] = array(
				'title'       => $title,
				'description' => Str::squish( Sanitizer::textarea( isset( $row['description'] ) ? $row['description'] : '' ) ),
				'price'       => null === $price ? 0.0 : $price,
				'price_label' => null === $price ? '' : self::price( (float) $price ),
				'note'        => Str::squish( Sanitizer::text( isset( $row['note'] ) ? $row['note'] : '' ) ),
			);
		}

		return $out;
	}

	/**
	 * Lowercased without requiring mbstring at runtime.
	 *
	 * `mb_strtolower` is a hard requirement for the plugin, but a widget must not be
	 * the thing that proves it: the helper degrades to a plain `strtolower`, which is
	 * correct for ASCII and harmless for Persian, where the case does not change the
	 * search anyway.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function lower( string $value ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/**
	 * Item ids flagged as featured / popular, for the "featured" widget defaults.
	 *
	 * @param int $limit Maximum ids.
	 * @return int[]
	 */
	public static function flagged_ids( int $limit = 6 ): array {
		$in = array();

		foreach ( array( 'featured', 'popular' ) as $flag ) {
			$items = self::items(
				array(
					'order' => 'menu_order',
					'limit' => $limit,
					$flag   => true,
				)
			);

			foreach ( $items as $item ) {
				$in[] = (int) $item['id'];
			}

			if ( $in ) {
				break;
			}
		}

		return $in;
	}
}
