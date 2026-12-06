<?php
/**
 * QR code matrix builder.
 *
 * A complete, original implementation of ISO/IEC 18004 model 2 (versions 1–40,
 * byte mode, all four error-correction levels). No external library, no API, no
 * CDN: a printed menu QR must keep working when the site has no outbound
 * connection.
 *
 * Output is a plain boolean matrix; rendering to SVG/PNG is a separate, dumb
 * concern (QR\Svg, QR\Png).
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\QR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds QR matrices.
 *
 * @phpstan-type Matrix array<int,array<int,bool>>
 */
final class Encoder {

	/** Level => the two-bit value written into the format information. */
	const LEVEL_BITS = array(
		'L' => 1,
		'M' => 0,
		'Q' => 3,
		'H' => 2,
	);

	/** Level => the row offset inside QrTables::BLOCKS. */
	const LEVEL_ORDER = array(
		'L' => 0,
		'M' => 1,
		'Q' => 2,
		'H' => 3,
	);

	/**
	 * Encodes text and returns a matrix with quiet zone.
	 *
	 * @param string $text          Text (UTF-8 allowed; encoded as UTF-8 bytes).
	 * @param string $level         L, M, Q or H.
	 * @param int    $min_version   Do not go below this version.
	 * @param int    $quiet_zone    Modules of border, 4 is the standard.
	 * @param int    $mask          Force a mask 0–7, or -1 to pick the best one.
	 * @return array<int,array<int,bool>>|null Null when the text is too long.
	 */
	public static function encode( string $text, string $level = 'M', int $min_version = 1, int $quiet_zone = 4, int $mask = -1 ): ?array {
		$level = isset( self::LEVEL_BITS[ $level ] ) ? $level : 'M';

		$plan = self::plan( $text, $level, $min_version );

		if ( null === $plan ) {
			return null;
		}

		$matrix = self::build( $plan['codewords'], $plan['version'], $level, $mask );

		if ( null === $matrix ) {
			return null;
		}

		return self::with_quiet_zone( $matrix, max( 0, $quiet_zone ) );
	}

	/**
	 * Picks the smallest version that fits and returns its codewords.
	 *
	 * @param string $text        Text.
	 * @param string $level       Level.
	 * @param int    $min_version Minimum version.
	 * @return array{version:int,bitstream:string,codewords:int[]}|null
	 */
	public static function plan( string $text, string $level, int $min_version = 1 ): ?array {
		$length = strlen( $text );

		// A character count that does not fit the count field cannot be encoded at
		// any version, so fail before the loop instead of silently truncating.
		if ( $length > 0xFFFF ) {
			return null;
		}

		for ( $version = max( 1, min( 40, $min_version ) ); $version <= 40; $version++ ) {
			$capacity_bits = QrTables::data_codewords( $version, $level ) * 8;
			$header_bits   = 4 + ( $version < 10 ? 8 : 16 );

			if ( $header_bits + $length * 8 > $capacity_bits ) {
				continue;
			}

			$bits = self::bitstream( $text, $version, $capacity_bits );

			return array(
				'version'   => $version,
				'bitstream' => $bits,
				'codewords' => self::to_codewords( $bits ),
			);
		}

		return null;
	}

	/**
	 * Byte-mode bitstream: mode indicator, character count, payload, terminator,
	 * then zero padding to a codeword boundary and the standard 0xEC/0x11 pad.
	 *
	 * @param string $text          Text.
	 * @param int    $version       Version (decides the character-count width).
	 * @param int    $capacity_bits Data capacity in bits.
	 * @return string "0101…"
	 */
	private static function bitstream( string $text, int $version, int $capacity_bits ): string {
		$bits = '0100'; // Byte mode.

		$count_bits = $version < 10 ? 8 : 16;
		$bits      .= str_pad( decbin( strlen( $text ) ), $count_bits, '0', STR_PAD_LEFT );

		$length = strlen( $text );

		for ( $i = 0; $i < $length; $i++ ) {
			$bits .= str_pad( decbin( ord( $text[ $i ] ) ), 8, '0', STR_PAD_LEFT );
		}

		$remaining = $capacity_bits - strlen( $bits );

		// The terminator is at most four zero bits, but it must never push the
		// stream past the capacity (it shrinks for the very last version/level
		// combinations that fit exactly).
		if ( $remaining > 0 ) {
			$bits .= str_repeat( '0', min( 4, min( $remaining, $capacity_bits - strlen( $bits ) ) ) );
		}

		// Pad to a byte boundary, then alternate the two standard pad codewords.
		if ( strlen( $bits ) % 8 > 0 ) {
			$bits .= str_repeat( '0', 8 - ( strlen( $bits ) % 8 ) );
		}

		$pads  = array( '11101100', '00010001' );
		$index = 0;

		while ( strlen( $bits ) < $capacity_bits ) {
			$bits .= $pads[ $index % 2 ];
			$index++;
		}

		return $bits;
	}

	/**
	 * Splits a bitstream into bytes.
	 *
	 * @param string $bits Bitstream.
	 * @return int[]
	 */
	private static function to_codewords( string $bits ): array {
		$bytes = array();

		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$bytes[] = bindec( $byte );
			}
		}

		return $bytes;
	}

	/**
	 * Interleaves data blocks with their Reed–Solomon codewords and appends the
	 * remainder bits.
	 *
	 * @param int[]  $codewords Data codewords.
	 * @param int    $version   Version.
	 * @param string $level     Level.
	 * @return int[]
	 */
	public static function interleave( array $codewords, int $version, string $level ): array {
		$blocks = QrTables::blocks( $version, $level );

		if ( ! $blocks ) {
			return $codewords;
		}

		$data_blocks = array();
		$ec_blocks   = array();
		$offset      = 0;

		foreach ( $blocks as $block ) {
			$total   = $block[0];
			$data    = $block[1];
			$ec      = $total - $data;
			$chunk   = array_slice( $codewords, $offset, $data );
			$offset += $data;

			$data_blocks[] = $chunk;
			$ec_blocks[]   = ReedSolomon::encode( $chunk, $ec );
		}

		$result = array();
		$max    = 0;

		foreach ( $data_blocks as $block ) {
			$max = max( $max, count( $block ) );
		}

		for ( $i = 0; $i < $max; $i++ ) {
			foreach ( $data_blocks as $block ) {
				if ( isset( $block[ $i ] ) ) {
					$result[] = $block[ $i ];
				}
			}
		}

		$max = 0;

		foreach ( $ec_blocks as $block ) {
			$max = max( $max, count( $block ) );
		}

		for ( $i = 0; $i < $max; $i++ ) {
			foreach ( $ec_blocks as $block ) {
				if ( isset( $block[ $i ] ) ) {
					$result[] = $block[ $i ];
				}
			}
		}

		// Remainder bits of the version (0, 3, 4 or 7) stay zero and are placed
		// as part of the module stream, not as codewords.
		return $result;
	}

	/**
	 * Builds the final matrix (without quiet zone).
	 *
	 * @param int[]  $codewords Data codewords.
	 * @param int    $version   Version.
	 * @param string $level     Level.
	 * @param int    $mask      Forced mask or -1.
	 * @return array<int,array<int,bool>>|null
	 */
	public static function build( array $codewords, int $version, string $level, int $mask = -1 ): ?array {
		$size   = $version * 4 + 17;
		$stream = self::interleave( $codewords, $version, $level );
		$bits   = '';

		foreach ( $stream as $byte ) {
			$bits .= str_pad( decbin( $byte ), 8, '0', STR_PAD_LEFT );
		}

		$bits .= str_repeat( '0', self::remainder_bits( $version ) );

		$candidates = ( $mask >= 0 && $mask <= 7 ) ? array( $mask ) : array( 0, 1, 2, 3, 4, 5, 6, 7 );
		$best       = null;
		$best_score = null;

		foreach ( $candidates as $candidate ) {
			$matrix = self::skeleton( $version );

			self::place_data( $matrix, $bits, $version );
			self::apply_mask( $matrix, $candidate, $version );
			self::place_format( $matrix, $level, $candidate, $version );
			self::place_version( $matrix, $version );

			// A forced mask is used as-is; a scored mask keeps the best candidate.
			if ( count( $candidates ) === 1 ) {
				return $matrix;
			}

			$score = self::penalty( $matrix );

			if ( null === $best_score || $score < $best_score ) {
				$best       = $matrix;
				$best_score = $score;
			}
		}

		return $best;
	}

	/**
	 * Remainder bits appended after the last codeword.
	 *
	 * @param int $version Version.
	 * @return int
	 */
	public static function remainder_bits( int $version ): int {
		if ( $version < 2 ) {
			return 0;
		}

		if ( $version < 7 ) {
			return 7;
		}

		if ( $version < 14 ) {
			return 0;
		}

		if ( $version < 21 ) {
			return 3;
		}

		if ( $version < 28 ) {
			return 4;
		}

		if ( $version < 35 ) {
			return 3;
		}

		// Versions 35–40 have no remainder bits: their blocks fill every module.
		return 0;
	}

	/**
	 * Empty matrix with function patterns drawn and a reserved-module map.
	 *
	 * @param int $version Version.
	 * @return array<int,array<int,bool>>
	 */
	private static function skeleton( int $version ): array {
		$size   = $version * 4 + 17;
		$matrix = array();

		for ( $y = 0; $y < $size; $y++ ) {
			$matrix[ $y ] = array_fill( 0, $size, false );
		}

		// Finder patterns + separators.
		foreach ( array( array( 0, 0 ), array( $size - 7, 0 ), array( 0, $size - 7 ) ) as $corner ) {
			self::finder( $matrix, $corner[0], $corner[1] );
		}

		// Timing patterns.
		for ( $i = 8; $i < $size - 8; $i++ ) {
			$dark = ( 0 === $i % 2 );
			$matrix[6][ $i ] = $dark;
			$matrix[ $i ][6] = $dark;
		}

		// Alignment patterns.
		$positions = QrTables::alignment( $version );

		foreach ( $positions as $x ) {
			foreach ( $positions as $y ) {
				// Do not overwrite a finder pattern.
				if ( ( 6 === $x && 6 === $y ) || ( 6 === $x && $y >= $size - 8 ) || ( 6 === $y && $x >= $size - 8 ) ) {
					continue;
				}

				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$matrix[ $y + $dy ][ $x + $dx ] = ( max( abs( $dx ), abs( $dy ) ) !== 1 );
					}
				}
			}
		}

		// Reserve the format area (drawn later, once the mask is known).
		for ( $i = 0; $i < 9; $i++ ) {
			if ( $i !== 6 ) {
				$matrix[8][ $i ] = false;
				$matrix[ $i ][8] = false;
			}
		}

		for ( $i = 0; $i < 8; $i++ ) {
			$matrix[8][ $size - 1 - $i ] = false;
			$matrix[ $size - 1 - $i ][8] = false;
		}

		$matrix[ $size - 8 ][8] = true; // The dark module is always set.

		// Reserve version information (versions 7+).
		if ( $version >= 7 ) {
			for ( $i = 0; $i < 6; $i++ ) {
				for ( $j = 0; $j < 3; $j++ ) {
					$matrix[ $size - 11 + $j ][ $i ] = false;
					$matrix[ $i ][ $size - 11 + $j ] = false;
				}
			}
		}

		return $matrix;
	}

	/**
	 * Draws one finder pattern with its separator.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix (by reference).
	 * @param int                        $x      Left.
	 * @param int                        $y      Top.
	 * @return void
	 */
	private static function finder( array &$matrix, int $x, int $y ): void {
		$size = count( $matrix );

		// The ring is the Chebyshev distance from the centre of the 7×7 pattern;
		// outside the pattern it is light (separator, and off-canvas for the two
		// corners that touch the symbol edge).
		for ( $dy = -1; $dy <= 7; $dy++ ) {
			for ( $dx = -1; $dx <= 7; $dx++ ) {
				$px = $x + $dx;
				$py = $y + $dy;

				if ( $px < 0 || $py < 0 || $px >= $size || $py >= $size ) {
					continue;
				}

				if ( $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6 ) {
					// 7×7 finder: dark 7×7 ring (3) and dark 3×3 centre (0–1),
					// light ring (2) in between.
					$ring = max( abs( $dx - 3 ), abs( $dy - 3 ) );

					$matrix[ $py ][ $px ] = in_array( $ring, array( 0, 1, 3 ), true );
					continue;
				}

				$matrix[ $py ][ $px ] = false; // Separator.
			}
		}
	}

	/**
	 * Whether a module belongs to a function pattern (and must not be masked).
	 *
	 * @param int $version Version.
	 * @param int $x       Column.
	 * @param int $y       Row.
	 * @return bool
	 */
	public static function is_function( int $version, int $x, int $y ): bool {
		$size = $version * 4 + 17;

		// Finder + separator + format.
		if ( $x < 9 && $y < 9 ) {
			return true;
		}

		if ( $x >= $size - 8 && $y < 9 ) {
			return true;
		}

		if ( $x < 9 && $y >= $size - 8 ) {
			return true;
		}

		// Timing.
		if ( 6 === $x || 6 === $y ) {
			return true;
		}

		// Alignment.
		$positions = QrTables::alignment( $version );

		foreach ( $positions as $cx ) {
			foreach ( $positions as $cy ) {
				if ( ( 6 === $cx && 6 === $cy ) || ( 6 === $cx && $cy >= $size - 8 ) || ( 6 === $cy && $cx >= $size - 8 ) ) {
					continue;
				}

				if ( abs( $x - $cx ) <= 2 && abs( $y - $cy ) <= 2 ) {
					return true;
				}
			}
		}

		// Version information.
		if ( $version >= 7 ) {
			if ( $y < 6 && $x >= $size - 11 && $x < $size - 8 ) {
				return true;
			}

			if ( $x < 6 && $y >= $size - 11 && $y < $size - 8 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Places the codeword bit stream in the zigzag order, skipping function
	 * modules.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix (by reference).
	 * @param string                     $bits   Bit stream.
	 * @param int                        $version Version.
	 * @return void
	 */
	private static function place_data( array &$matrix, string $bits, int $version ): void {
		$size    = $version * 4 + 17;
		$length  = strlen( $bits );
		$index   = 0;
		$upwards = true;

		for ( $right = $size - 1; $right > 0; $right -= 2 ) {
			if ( 6 === $right ) {
				$right--; // Skip the vertical timing column entirely.
			}

			for ( $step = 0; $step < $size; $step++ ) {
				$y = $upwards ? $size - 1 - $step : $step;

				for ( $pair = 0; $pair < 2; $pair++ ) {
					$x = $right - $pair;

					if ( self::is_function( $version, $x, $y ) ) {
						continue;
					}

					if ( $index < $length ) {
						$matrix[ $y ][ $x ] = ( '1' === $bits[ $index ] );
						$index++;
					}
				}
			}

			$upwards = ! $upwards;
		}
	}

	/**
	 * XORs a mask pattern over the data modules.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix (by reference).
	 * @param int                        $mask   Mask 0–7.
	 * @param int                        $version Version.
	 * @return void
	 */
	private static function apply_mask( array &$matrix, int $mask, int $version ): void {
		$size = count( $matrix );

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( self::is_function( $version, $x, $y ) ) {
					continue;
				}

				if ( self::mask_bit( $mask, $x, $y ) ) {
					$matrix[ $y ][ $x ] = ! $matrix[ $y ][ $x ];
				}
			}
		}
	}

	/**
	 * The eight mask predicates of ISO 18004 table 10.
	 *
	 * @param int $mask Mask index.
	 * @param int $x    Column.
	 * @param int $y    Row.
	 * @return bool
	 */
	public static function mask_bit( int $mask, int $x, int $y ): bool {
		switch ( $mask ) {
			case 0:
				return 0 === ( $x + $y ) % 2;

			case 1:
				return 0 === $y % 2;

			case 2:
				return 0 === $x % 3;

			case 3:
				return 0 === ( $x + $y ) % 3;

			case 4:
				return 0 === ( intdiv( $y, 2 ) + intdiv( $x, 3 ) ) % 2;

			case 5:
				return 0 === ( $x * $y ) % 2 + ( $x * $y ) % 3;

			case 6:
				return 0 === ( ( $x * $y ) % 2 + ( $x * $y ) % 3 ) % 2;

			case 7:
				return 0 === ( ( $x + $y ) % 2 + ( $x * $y ) % 3 ) % 2;
		}

		return false;
	}

	/**
	 * Writes both copies of the format information.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix (by reference).
	 * @param string                     $level  Level.
	 * @param int                        $mask   Mask.
	 * @param int                        $version Version.
	 * @return void
	 */
	private static function place_format( array &$matrix, string $level, int $mask, int $version ): void {
		$bits = self::format_bits( $level, $mask );
		$size = count( $matrix );

		// The specification numbers the 15 format bits from the least significant
		// one, while format_bits() returns them most-significant first.
		$bit = static function ( int $index ) use ( $bits ): bool {
			return '1' === $bits[ 14 - $index ];
		};

		$count = $size;

		for ( $i = 0; $i < 15; $i++ ) {
			// Vertical run: column 8 from the top-left finder down, then the run
			// beside the bottom-left finder.
			if ( $i < 6 ) {
				$matrix[ $i ][8] = $bit( $i );
			} elseif ( $i < 8 ) {
				$matrix[ $i + 1 ][8] = $bit( $i );
			} else {
				$matrix[ $count - 15 + $i ][8] = $bit( $i );
			}

			// Horizontal run: row 8 from the right edge leftwards.
			if ( $i < 8 ) {
				$matrix[8][ $count - 1 - $i ] = $bit( $i );
			} elseif ( 8 === $i ) {
				$matrix[8][7] = $bit( $i );
			} else {
				$matrix[8][ 14 - $i ] = $bit( $i );
			}
		}

		// The dark module, always on.
		$matrix[ $count - 8 ][8] = true;
	}

	/**
	 * Format information: 5 data bits, BCH(15,5) with mask 0x5412.
	 *
	 * @param string $level Level.
	 * @param int    $mask  Mask.
	 * @return string 15 characters.
	 */
	public static function format_bits( string $level, int $mask ): string {
		$data = ( ( self::LEVEL_BITS[ $level ] ?? 0 ) << 3 ) | ( $mask & 0x7 );
		$rem  = $data;

		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 );
		}

		$value = ( ( $data << 10 ) | ( $rem & 0x3FF ) ) ^ 0x5412;

		return str_pad( decbin( $value ), 15, '0', STR_PAD_LEFT );
	}

	/**
	 * Version information (versions 7 and up): 6 data bits, BCH(18,6) 0x1F25.
	 *
	 * @param string                     $bits    Six bits.
	 * @param array<int,array<int,bool>> $matrix  Matrix (by reference).
	 * @param int                        $version Version.
	 * @return void
	 */
	private static function place_version( array &$matrix, int $version ): void {
		if ( $version < 7 ) {
			return;
		}

		$bits = self::version_bits( $version );
		$size = count( $matrix );

		for ( $i = 0; $i < 18; $i++ ) {
			// Bit 0 is the least significant bit of the 18-bit value.
			$dark = ( '1' === $bits[ 17 - $i ] );
			$x    = $size - 11 + ( $i % 3 );
			$y    = intdiv( $i, 3 );

			$matrix[ $y ][ $x ] = $dark;
			$matrix[ $x ][ $y ] = $dark;
		}
	}

	/**
	 * @param int $version Version.
	 * @return string 18 characters.
	 */
	public static function version_bits( int $version ): string {
		$rem = $version;

		for ( $i = 0; $i < 12; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
		}

		$value = ( $version << 12 ) | ( $rem & 0xFFF );

		return str_pad( decbin( $value ), 18, '0', STR_PAD_LEFT );
	}

	/**
	 * Mask penalty score (ISO 18004 §8.8.2), used to choose the best mask.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix.
	 * @return int
	 */
	public static function penalty( array $matrix ): int {
		$size = count( $matrix );
		$sum  = 0;
		$dark = 0;

		// Rule 1: runs of five or more same-coloured modules, rows and columns.
		for ( $i = 0; $i < $size; $i++ ) {
			$run_row = 1;
			$run_col = 1;

			for ( $j = 1; $j < $size; $j++ ) {
				if ( $matrix[ $i ][ $j ] === $matrix[ $i ][ $j - 1 ] ) {
					$run_row++;
				} else {
					if ( $run_row >= 5 ) {
						$sum += 3 + ( $run_row - 5 );
					}
					$run_row = 1;
				}

				if ( $matrix[ $j ][ $i ] === $matrix[ $j - 1 ][ $i ] ) {
					$run_col++;
				} else {
					if ( $run_col >= 5 ) {
						$sum += 3 + ( $run_col - 5 );
					}
					$run_col = 1;
				}
			}

			if ( $run_row >= 5 ) {
				$sum += 3 + ( $run_row - 5 );
			}

			if ( $run_col >= 5 ) {
				$sum += 3 + ( $run_col - 5 );
			}
		}

		// Rule 2: 2×2 blocks of one colour.
		for ( $y = 0; $y < $size - 1; $y++ ) {
			for ( $x = 0; $x < $size - 1; $x++ ) {
				$value = $matrix[ $y ][ $x ];

				if ( $value === $matrix[ $y ][ $x + 1 ] && $value === $matrix[ $y + 1 ][ $x ] && $value === $matrix[ $y + 1 ][ $x + 1 ] ) {
					$sum += 3;
				}
			}
		}

		// Rule 3: 1:1:3:1:1 patterns with four light modules on one side.
		$pattern_a = array( true, false, true, true, true, false, true, false, false, false, false );
		$pattern_b = array_reverse( $pattern_a );

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size - 10; $x++ ) {
				$a = true;
				$b = true;

				for ( $k = 0; $k < 11; $k++ ) {
					if ( $matrix[ $y ][ $x + $k ] !== $pattern_a[ $k ] ) {
						$a = false;
					}

					if ( $matrix[ $y ][ $x + $k ] !== $pattern_b[ $k ] ) {
						$b = false;
					}
				}

				if ( $a ) {
					$sum += 40;
				}

				if ( $b ) {
					$sum += 40;
				}
			}
		}

		for ( $x = 0; $x < $size; $x++ ) {
			for ( $y = 0; $y < $size - 10; $y++ ) {
				$a = true;
				$b = true;

				for ( $k = 0; $k < 11; $k++ ) {
					if ( $matrix[ $y + $k ][ $x ] !== $pattern_a[ $k ] ) {
						$a = false;
					}

					if ( $matrix[ $y + $k ][ $x ] !== $pattern_b[ $k ] ) {
						$b = false;
					}
				}

				if ( $a ) {
					$sum += 40;
				}

				if ( $b ) {
					$sum += 40;
				}
			}
		}

		// Rule 4: deviation of the dark-module ratio from 50 %.
		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( $matrix[ $y ][ $x ] ) {
					$dark++;
				}
			}
		}

		$percent = ( $dark * 100 ) / ( $size * $size );
		$sum    += 10 * (int) floor( abs( $percent - 50 ) / 5 );

		return $sum;
	}

	/**
	 * Adds the quiet zone.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix.
	 * @param int                        $quiet  Border width.
	 * @return array<int,array<int,bool>>
	 */
	public static function with_quiet_zone( array $matrix, int $quiet ): array {
		if ( $quiet <= 0 ) {
			return $matrix;
		}

		$size   = count( $matrix ) + 2 * $quiet;
		$result = array();

		for ( $y = 0; $y < $size; $y++ ) {
			$result[ $y ] = array_fill( 0, $size, false );
		}

		foreach ( $matrix as $y => $row ) {
			foreach ( $row as $x => $dark ) {
				$result[ $y + $quiet ][ $x + $quiet ] = $dark;
			}
		}

		return $result;
	}

	/**
	 * Text form, handy in tests and for debugging: "##" = dark, "  " = light.
	 *
	 * @param array<int,array<int,bool>> $matrix Matrix.
	 * @return string
	 */
	public static function to_ascii( array $matrix ): string {
		$out = '';

		foreach ( $matrix as $row ) {
			foreach ( $row as $dark ) {
				$out .= $dark ? '##' : '..';
			}

			$out .= "\n";
		}

		return $out;
	}
}
