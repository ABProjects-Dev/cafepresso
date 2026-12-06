<?php
/**
 * Array helpers.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tiny array utilities with dot notation.
 */
final class Arr {

	/**
	 * Reads a nested value using "a.b.c" notation.
	 *
	 * @param array  $source  Source array.
	 * @param string $key     Dot path.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( array $source, string $key, $default = null ) {
		if ( '' === $key ) {
			return $source;
		}

		$cursor = $source;
		foreach ( explode( '.', $key ) as $segment ) {
			if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
				return $default;
			}
			$cursor = $cursor[ $segment ];
		}

		return $cursor;
	}

	/**
	 * Writes a nested value using dot notation, creating intermediate arrays.
	 *
	 * @param array  $target Target array (by reference).
	 * @param string $key    Dot path.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	public static function set( array &$target, string $key, $value ): void {
		$segments = explode( '.', $key );
		$cursor   = &$target;

		foreach ( $segments as $index => $segment ) {
			$last = ( count( $segments ) - 1 ) === $index;
			if ( $last ) {
				$cursor[ $segment ] = $value;
				return;
			}
			if ( ! isset( $cursor[ $segment ] ) || ! is_array( $cursor[ $segment ] ) ) {
				$cursor[ $segment ] = array();
			}
			$cursor = &$cursor[ $segment ];
		}
	}

	/**
	 * Whether the dot path exists.
	 *
	 * @param array  $source Source array.
	 * @param string $key    Dot path.
	 * @return bool
	 */
	public static function has( array $source, string $key ): bool {
		$sentinel = new \stdClass();
		return $sentinel !== self::get( $source, $key, $sentinel );
	}

	/**
	 * Recursively merges user input over defaults, keeping only known keys.
	 *
	 * @param array $defaults Defaults.
	 * @param array $input    User input.
	 * @return array
	 */
	public static function merge_known( array $defaults, array $input ): array {
		$result = $defaults;

		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			if ( is_array( $default ) && self::is_assoc( $default ) ) {
				$result[ $key ] = self::merge_known( $default, is_array( $input[ $key ] ) ? $input[ $key ] : array() );
				continue;
			}

			$result[ $key ] = $input[ $key ];
		}

		return $result;
	}

	/**
	 * @param array $value Array to inspect.
	 * @return bool
	 */
	public static function is_assoc( array $value ): bool {
		if ( array() === $value ) {
			return false;
		}
		return array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Casts a value to a list of positive integers (attachment ids etc).
	 * Negative and non-numeric values are dropped, never made positive.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public static function ids( $value ): array {
		$ids = array();

		foreach ( (array) $value as $candidate ) {
			if ( is_int( $candidate ) ) {
				$number = $candidate;
			} elseif ( is_string( $candidate ) && is_numeric( trim( $candidate ) ) ) {
				$number = (int) trim( $candidate );
			} else {
				continue;
			}

			if ( $number < 1 ) {
				continue;
			}

			$ids[] = $number;
		}

		return array_values( array_unique( $ids ) );
	}
}
