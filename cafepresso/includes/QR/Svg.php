<?php
/**
 * QR matrix → SVG.
 *
 * The SVG is a string, not a file: the admin screen can embed it inline, and the
 * download endpoint can send the same string with the right headers.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\QR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vector renderer. One <path> for all dark modules keeps the markup small: a
 * version 40 symbol would otherwise be 3706 <rect> elements.
 */
final class Svg {

	/** @var int Pixels per module when the caller does not choose a scale. */
	const DEFAULT_SCALE = 8;

	/**
	 * Renders a matrix.
	 *
	 * @param array<int,array<int,bool>> $matrix  Square matrix, quiet zone included.
	 * @param array<string,mixed>        $options {
	 *     @type string $fg    Dark colour, CSS colour string.
	 *     @type string $bg    Light colour.
	 *     @type int    $scale Pixels per module (the SVG viewBox uses modules).
	 *     @type string $title Accessible name; an empty string renders no <title>.
	 *     @type string $class Root class names.
	 * }
	 * @return string
	 */
	public static function render( array $matrix, array $options = array() ): string {
		$size = count( $matrix );

		if ( $size < 1 ) {
			return '';
		}

		$fg    = isset( $options['fg'] ) && is_string( $options['fg'] ) ? $options['fg'] : '#000000';
		$bg    = isset( $options['bg'] ) && is_string( $options['bg'] ) ? $options['bg'] : '#FFFFFF';
		$scale = isset( $options['scale'] ) ? (int) $options['scale'] : self::DEFAULT_SCALE;
		$title = isset( $options['title'] ) && is_string( $options['title'] ) ? $options['title'] : '';
		$class = isset( $options['class'] ) && is_string( $options['class'] ) ? $options['class'] : '';

		$scale = max( 1, min( 64, $scale ) );

		$paths = '';

		foreach ( $matrix as $y => $row ) {
			$x = 0;

			while ( $x < $size ) {
				if ( empty( $row[ $x ] ) ) {
					++$x;
					continue;
				}

				// Merge a horizontal run into one sub-path: "M x y h n v 1 h -n z".
				$start = $x;

				while ( $x < $size && ! empty( $row[ $x ] ) ) {
					++$x;
				}

				$run   = $x - $start;
				$paths .= 'M' . $start . ' ' . $y . 'h' . $run . 'v1h-' . $run . 'z';
			}
		}

		$attributes = '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '';
		$label      = '' !== $title ? ' role="img" aria-label="' . esc_attr( $title ) . '"' : ' aria-hidden="true"';
		$title_tag  = '' !== $title ? '<title>' . esc_html( $title ) . '</title>' : '';

		return '<svg xmlns="http://www.w3.org/2000/svg"'
			. ' width="' . ( $size * $scale ) . '" height="' . ( $size * $scale ) . '"'
			. ' viewBox="0 0 ' . $size . ' ' . $size . '"'
			. ' shape-rendering="crispEdges"'
			. $attributes . $label . '>'
			. $title_tag
			. '<rect width="' . $size . '" height="' . $size . '" fill="' . esc_attr( $bg ) . '"/>'
			. '<path fill="' . esc_attr( $fg ) . '" d="' . $paths . '"/>'
			. '</svg>';
	}
}
