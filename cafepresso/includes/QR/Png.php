<?php
/**
 * QR matrix → PNG, without GD.
 *
 * Shared hosts disable GD often enough that depending on it would make the
 * download button unreliable. A 1-bit indexed PNG is small and simple enough to
 * write by hand: IHDR + PLTE + IDAT (one zlib stream) + IEND.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\QR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal PNG writer for two-colour images.
 */
final class Png {

	/** PNG signature. */
	const SIGNATURE = "\x89PNG\r\n\x1a\n";

	/**
	 * Renders the matrix as PNG bytes.
	 *
	 * @param array<int,array<int,bool>> $matrix  Square matrix, quiet zone included.
	 * @param array<string,mixed>        $options { fg: array{0:int,1:int,2:int}, bg: array{0:int,1:int,2:int}, scale: int }
	 * @return string Raw PNG bytes, '' when the matrix is empty or zlib is missing.
	 */
	public static function render( array $matrix, array $options = array() ): string {
		$size = count( $matrix );

		if ( $size < 1 || ! function_exists( 'gzcompress' ) ) {
			return '';
		}

		$scale = isset( $options['scale'] ) ? (int) $options['scale'] : 8;
		$scale = max( 1, min( 64, $scale ) );

		$dark  = self::rgb( isset( $options['fg'] ) ? $options['fg'] : array( 0, 0, 0 ) );
		$light = self::rgb( isset( $options['bg'] ) ? $options['bg'] : array( 255, 255, 255 ) );

		$width  = $size * $scale;
		$height = $size * $scale;

		// One bit per pixel, rows padded to whole bytes.
		$stride = (int) ceil( $width / 8 );
		$raw    = '';

		for ( $y = 0; $y < $height; $y++ ) {
			$module_row = $matrix[ intdiv( $y, $scale ) ];

			// Byte 0 is the scanline filter type (0 = None); pixel data starts at 1.
			$row = str_repeat( "\x00", $stride + 1 );

			for ( $x = 0; $x < $width; $x++ ) {
				if ( empty( $module_row[ intdiv( $x, $scale ) ] ) ) {
					continue;
				}

				// Palette index 1 = foreground, index 0 = background.
				$byte = 1 + ( $x >> 3 );
				$bit  = 7 - ( $x & 7 );
				$row[ $byte ] = chr( ord( $row[ $byte ] ) | ( 1 << $bit ) );
			}

			$raw .= $row;
		}

		$compressed = gzcompress( $raw, 9 );

		if ( ! is_string( $compressed ) || '' === $compressed ) {
			return '';
		}

		$png  = self::SIGNATURE;
		$png .= self::chunk( 'IHDR', pack( 'NNCCCCC', $width, $height, 1, 3, 0, 0, 0 ) );
		$png .= self::chunk( 'PLTE', chr( $light[0] ) . chr( $light[1] ) . chr( $light[2] ) . chr( $dark[0] ) . chr( $dark[1] ) . chr( $dark[2] ) );
		$png .= self::chunk( 'IDAT', $compressed );
		$png .= self::chunk( 'IEND', '' );

		return $png;
	}

	/**
	 * Normalises a colour to three 0–255 integers.
	 *
	 * Accepts `[r, g, b]` and `#rgb` / `#rrggbb` strings, because the two callers
	 * (matrix download and inline preview) naturally have different shapes.
	 *
	 * @param mixed $value Colour.
	 * @return int[]
	 */
	public static function rgb( $value ): array {
		if ( is_array( $value ) && 3 === count( $value ) ) {
			return array(
				max( 0, min( 255, (int) $value[0] ) ),
				max( 0, min( 255, (int) $value[1] ) ),
				max( 0, min( 255, (int) $value[2] ) ),
			);
		}

		$hex = is_string( $value ) ? ltrim( trim( $value ), '#' ) : '';

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 === strlen( $hex ) && false !== strspn( $hex, '0123456789abcdefABCDEF' ) ) {
			return array(
				(int) hexdec( substr( $hex, 0, 2 ) ),
				(int) hexdec( substr( $hex, 2, 2 ) ),
				(int) hexdec( substr( $hex, 4, 2 ) ),
			);
		}

		return array( 0, 0, 0 );
	}

	/**
	 * Wraps a payload in a PNG chunk with its CRC.
	 *
	 * @param string $type  Four-letter chunk type.
	 * @param string $data  Payload.
	 * @return string
	 */
	private static function chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}
}
