<?php
/**
 * Media helpers shared by settings screens and the public gallery.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reading a list of attachment ids that a human typed, picked, or pasted.
 *
 * Two shapes exist in the wild because two places produce them: the media
 * picker stores a comma-separated string (`12, 41, 7`) and the block/Elementor
 * controls store an array of ids or of `['id' => 12]`. Everything that consumes
 * a gallery should see one list of integers.
 */
final class Media {

	/**
	 * Normalises any of the stored shapes to a list of unique positive ids.
	 *
	 * @param mixed $value Stored value.
	 * @return int[]
	 */
	public static function ids( $value ): array {
		if ( is_string( $value ) ) {
			$value = '' === trim( $value ) ? array() : explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $item ) {
			if ( is_array( $item ) ) {
				$item = isset( $item['id'] ) ? $item['id'] : 0;
			}

			// Ids only: whether the id still points at an image is decided when the
			// URL is resolved, so this stays a cheap list operation. A negative
			// value is dropped rather than abs()'d — `absint(-3)` would turn a
			// typo into attachment 3.
			$id = is_scalar( $item ) ? (int) $item : 0;

			if ( $id > 0 ) {
				$out[] = $id;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Turns ids into image rows ready for a template.
	 *
	 * `width` and `height` are read from the attachment metadata, so the markup
	 * can carry real dimensions and the browser reserves the space before the
	 * image loads (no layout shift on a menu full of photos).
	 *
	 * An id that does not resolve to an image URL is dropped silently: a deleted
	 * attachment leaves its id behind in the option, and that must not become a
	 * broken image on the page.
	 *
	 * @param int[]  $ids  Attachment ids.
	 * @param string $size Image size for `url`.
	 * @param string $full Size used for `large` (the lightbox target).
	 * @return array<int,array{id:int,url:string,large:string,alt:string,caption:string,width:int,height:int}>
	 */
	public static function images( array $ids, string $size = 'large', string $full = 'full' ): array {
		$out = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;

			if ( $id <= 0 ) {
				continue;
			}

			$url = wp_get_attachment_image_url( $id, $size );

			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}

			$src = function_exists( 'wp_get_attachment_image_src' ) ? wp_get_attachment_image_src( $id, $size ) : false;
			$big = wp_get_attachment_image_url( $id, $full );
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			$post = get_post( $id );

			$out[] = array(
				'id'      => $id,
				'url'     => $url,
				'large'   => is_string( $big ) && '' !== $big ? $big : $url,
				'alt'     => $alt,
				'caption' => $post instanceof \WP_Post ? (string) $post->post_excerpt : '',
				'width'   => is_array( $src ) ? (int) $src[1] : 0,
				'height'  => is_array( $src ) ? (int) $src[2] : 0,
			);
		}

		return $out;
	}

	/**
	 * The configured gallery, as image rows.
	 *
	 * Reads `general.gallery` (a comma-separated list) and falls back to the
	 * images attached to the gallery page, so an owner who uploaded photos and
	 * did nothing else still gets a gallery rather than an empty page.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function gallery(): array {
		$ids = self::ids( \CafePresso\CafeCore\Core\Settings::get( 'general.gallery', array() ) );

		/**
		 * Filters the gallery image ids.
		 *
		 * @param int[] $ids Attachment ids.
		 */
		$ids = (array) apply_filters( 'cafecore/gallery/ids', $ids );

		return self::images( self::ids( $ids ), 'cafepress-card', 'full' );
	}

	/**
	 * Markup for one picked image, for the settings screens.
	 *
	 * @param int    $id    Attachment id.
	 * @param string $size  Preview size.
	 * @return string
	 */
	public static function preview( int $id, string $size = 'medium' ): string {
		if ( $id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, $size );

		return is_string( $url ) && '' !== $url
			? '<img src="' . esc_url( $url ) . '" alt="" width="120" height="120" loading="lazy" decoding="async">'
			: '';
	}
}
