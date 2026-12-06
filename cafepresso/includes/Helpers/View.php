<?php
/**
 * Template renderer.
 *
 * Lookup order lets a child theme or a plugin override any CafePresso template
 * without forking the plugin:
 *   1. {child theme}/cafecore/{path}
 *   2. {parent theme}/cafecore/{path}
 *   3. {plugin}/templates/{path}
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders PHP templates with escaped, extracted data.
 */
final class View {

	/**
	 * Renders a template and returns its markup.
	 *
	 * @param string               $relative Path relative to a templates directory, e.g. "admin/dashboard.php".
	 * @param array<string,mixed>  $data     Variables exposed to the template as $data plus extracted keys.
	 * @return string
	 */
	public static function render( string $relative, array $data = array() ): string {
		$file = self::locate( $relative );

		if ( '' === $file ) {
			return '';
		}

		/**
		 * Filters the data right before a template is rendered.
		 *
		 * @param array  $data     Template data.
		 * @param string $relative Template path.
		 */
		$data = (array) apply_filters( 'cafecore/view/data', $data, $relative );

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- deliberate, documented template API.
		extract( $data, EXTR_SKIP );
		$data = $data;

		ob_start();
		include $file;

		return (string) ob_get_clean();
	}

	/**
	 * Echoes a template.
	 *
	 * @param string              $relative Template path.
	 * @param array<string,mixed> $data     Template data.
	 * @return void
	 */
	public static function output( string $relative, array $data = array() ): void {
		echo self::render( $relative, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template output is escaped inside the template.
	}

	/**
	 * Resolves a template path.
	 *
	 * @param string $relative Template path.
	 * @return string Absolute path or '' when missing.
	 */
	public static function locate( string $relative ): string {
		$relative = ltrim( str_replace( array( '..', "\0" ), '', $relative ), '/' );

		$candidates = array(
			trailingslashit( get_stylesheet_directory() ) . 'cafecore/' . $relative,
			trailingslashit( get_template_directory() ) . 'cafecore/' . $relative,
			CAFECORE_DIR . 'templates/' . $relative,
		);

		/**
		 * Filters the candidate template paths, highest priority first.
		 *
		 * @param string[] $candidates Absolute paths.
		 * @param string   $relative   Template path.
		 */
		$candidates = (array) apply_filters( 'cafecore/view/locate', $candidates, $relative );

		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && is_readable( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}
}
