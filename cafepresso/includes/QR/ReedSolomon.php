<?php
/**
 * Reed–Solomon tables (GF(256), primitive polynomial 0x11D).
 *
 * Pure integer arithmetic, no ext-gmp, no bcmath: every shared host has neither,
 * and QR only needs a 256-entry log/antilog pair plus polynomial helpers.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\QR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Galois field arithmetic and RS encoding.
 *
 * This class is stateless and side-effect free so it can be unit-tested against
 * published test vectors instead of "it renders something".
 */
final class ReedSolomon {

	/**
	 * Log table: value => exponent.
	 *
	 * @var int[]
	 */
	private static $log = array();

	/**
	 * Antilog table: exponent => value.
	 *
	 * @var int[]
	 */
	private static $exp = array();

	/**
	 * Built once per request.
	 *
	 * @return void
	 */
	private static function boot(): void {
		if ( self::$exp ) {
			return;
		}

		self::$exp = array_fill( 0, 512, 0 );
		self::$log = array_fill( 0, 256, 0 );

		$value = 1;

		for ( $i = 0; $i < 255; $i++ ) {
			self::$exp[ $i ]     = $value;
			self::$log[ $value ] = $i;

			$value <<= 1;

			if ( $value & 0x100 ) {
				$value ^= 0x11D;
			}
		}

		// Mirror the table so multiplication can skip a modulo.
		for ( $i = 255; $i < 512; $i++ ) {
			self::$exp[ $i ] = self::$exp[ $i - 255 ];
		}
	}

	/**
	 * Multiplies two field elements.
	 *
	 * @param int $a Element.
	 * @param int $b Element.
	 * @return int
	 */
	public static function multiply( int $a, int $b ): int {
		if ( 0 === $a || 0 === $b ) {
			return 0;
		}

		self::boot();

		return self::$exp[ self::$log[ $a ] + self::$log[ $b ] ];
	}

	/**
	 * Generator polynomial of the given degree: product of (x - 2^i).
	 *
	 * Coefficient of x^degree comes first, constant term last.
	 *
	 * @param int $degree Degree (number of error-correction codewords).
	 * @return int[]
	 */
	public static function generator( int $degree ): array {
		self::boot();

		$poly = array( 1 );

		for ( $i = 0; $i < $degree; $i++ ) {
			$next = array_fill( 0, count( $poly ) + 1, 0 );

			foreach ( $poly as $index => $coefficient ) {
				$next[ $index ]     ^= $coefficient;                              // ×x
				$next[ $index + 1 ] ^= self::multiply( $coefficient, self::$exp[ $i ] ); // ×2^i
			}

			$poly = $next;
		}

		return $poly;
	}

	/**
	 * Error-correction codewords for one block.
	 *
	 * The standard long division: the data polynomial is shifted left by the
	 * number of EC codewords and the remainder of the division by the generator
	 * is the EC payload.
	 *
	 * @param int[] $data        Data codewords.
	 * @param int   $degree      Number of EC codewords to produce.
	 * @return int[]
	 */
	public static function encode( array $data, int $degree ): array {
		$generator = self::generator( $degree );
		$remainder = array_fill( 0, $degree, 0 );

		foreach ( $data as $byte ) {
			$factor = ( $byte ^ $remainder[0] ) & 0xFF;

			array_shift( $remainder );
			$remainder[] = 0;

			if ( 0 === $factor ) {
				continue;
			}

			foreach ( $generator as $index => $coefficient ) {
				if ( 0 === $index ) {
					continue; // The leading term only defines the shift.
				}

				$remainder[ $index - 1 ] ^= self::multiply( $coefficient, $factor );
			}
		}

		return $remainder;
	}
}
