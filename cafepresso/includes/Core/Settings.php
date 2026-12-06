<?php
/**
 * Settings repository.
 *
 * A single validated array in one autoloaded option. Reads are cached in memory
 * per request; writes always run through Schema::sanitize(), which is a strict
 * whitelist, so no arbitrary key can ever be persisted.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

use CafePresso\CafeCore\Helpers\Arr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read/write access to cafecore_settings.
 */
final class Settings {

	const OPTION = 'cafecore_settings';

	/**
	 * Per-request cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $cache = null;

	/**
	 * Defaults (from the schema).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return Schema::defaults();
	}

	/**
	 * Entire settings tree, defaults merged.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		self::$cache = Schema::sanitize( $stored );

		return self::$cache;
	}

	/**
	 * One section ("menu"), or one value with a dot path ("menu.per_page").
	 *
	 * @param string $path    Section name or dot path.
	 * @param mixed  $default Fallback when the key is missing.
	 * @return mixed
	 */
	public static function get( string $path, $default = null ) {
		$all = self::all();

		if ( '' === $path ) {
			return $all;
		}

		return Arr::get( $all, $path, $default );
	}

	/**
	 * Shorthand for a boolean setting.
	 *
	 * @param string $path Dot path.
	 * @return bool
	 */
	public static function is_enabled( string $path ): bool {
		return (bool) self::get( $path, false );
	}

	/**
	 * Persists a partial tree. Only schema keys survive.
	 *
	 * @param array<string,mixed> $values Partial values, deep-merged over the current tree.
	 * @return bool Whether the option changed.
	 */
	public static function update( array $values ): bool {
		$current = self::all();
		$merged  = self::deep_merge( $current, $values );
		$clean   = Schema::sanitize( $merged );

		self::$cache = $clean;

		/**
		 * Filters settings right before they are stored.
		 *
		 * @param array $clean   Sanitized settings.
		 * @param array $current Settings before the update.
		 */
		$clean = (array) apply_filters( 'cafecore/settings/before_save', $clean, $current );

		$changed = update_option( self::OPTION, $clean, true );

		/**
		 * Fires after settings were saved.
		 *
		 * @param array $clean   New settings.
		 * @param array $current Previous settings.
		 */
		do_action( 'cafecore/settings/saved', $clean, $current );

		return (bool) $changed;
	}

	/**
	 * Merges a *partial* submitted tree (one settings tab) over the stored tree
	 * and returns the complete sanitized result.
	 *
	 * Used as the `sanitize_callback` of register_setting(): WordPress then stores
	 * the returned array itself, which keeps a single writer and avoids the classic
	 * "saving one tab wipes the others" bug.
	 *
	 * Empty secret fields keep the stored value so the masked field does not erase
	 * a key the user never saw.
	 *
	 * @param array<string,mixed> $input Submitted values.
	 * @return array<string,mixed>
	 */
	public static function merge_submitted( array $input ): array {
		$current = self::all();

		foreach ( self::secret_paths() as $path ) {
			$submitted = Arr::get( $input, $path, null );
			if ( null === $submitted || '' === trim( (string) $submitted ) ) {
				$existing = Arr::get( $current, $path, '' );
				Arr::set( $input, $path, $existing );
			}
		}

		$merged = self::deep_merge( $current, $input );
		$clean  = Schema::sanitize( $merged );

		self::$cache = $clean;

		do_action( 'cafecore/settings/saved', $clean, $current );

		return $clean;
	}

	/**
	 * Dot paths of every field typed "secret".
	 *
	 * @return string[]
	 */
	public static function secret_paths(): array {
		$paths = array();

		foreach ( Schema::sections() as $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( isset( $field['type'] ) && 'secret' === $field['type'] && isset( $field['path'] ) ) {
					$paths[] = (string) $field['path'];
				}
			}
		}

		return $paths;
	}

	/**
	 * Updates a single dot-path value.
	 *
	 * @param string $path  Dot path.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public static function update_value( string $path, $value ): bool {
		return self::update( self::expand_path( $path, $value ) );
	}

	/**
	 * Turns "menu.per_page" + 12 into ['menu' => ['per_page' => 12]].
	 *
	 * @param string $path  Dot path.
	 * @param mixed  $value Value.
	 * @return array<string,mixed>
	 */
	public static function expand_path( string $path, $value ): array {
		$tree = array();
		Arr::set( $tree, $path, $value );
		return $tree;
	}

	/**
	 * Resets everything to defaults.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$cache = Schema::sanitize( array() );
		update_option( self::OPTION, self::$cache, true );
		do_action( 'cafecore/settings/reset' );
	}

	/**
	 * Resets one section to its schema defaults, leaving other sections intact.
	 *
	 * @param string $section Section key from Schema::tree().
	 * @return bool False when the section is unknown.
	 */
	public static function reset_section( string $section ): bool {
		$defaults = self::defaults();

		if ( ! array_key_exists( $section, $defaults ) ) {
			return false;
		}

		$current = self::all();
		$current[ $section ] = $defaults[ $section ];

		self::$cache = Schema::sanitize( $current );
		update_option( self::OPTION, self::$cache, true );

		/**
		 * Fires after a single section was reset.
		 *
		 * @param string $section Section key.
		 */
		do_action( 'cafecore/settings/section_reset', $section );

		return true;
	}

	/**
	 * Writes defaults for keys that do not exist yet, without touching user
	 * values. Used on activation and after an update that adds new settings.
	 *
	 * @return void
	 */
	public static function install_defaults(): void {
		$stored = get_option( self::OPTION, null );

		if ( null === $stored ) {
			self::$cache = Schema::sanitize( array() );
			add_option( self::OPTION, self::$cache, '', true );
			return;
		}

		self::$cache = null;
		$clean       = self::all();
		update_option( self::OPTION, $clean, true );
	}

	/**
	 * Clears the per-request cache (used by tests and after a direct DB write).
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Recursive merge: maps merge key-by-key, lists are replaced.
	 *
	 * @param array $base    Base array.
	 * @param array $overlay Overlay array.
	 * @return array
	 */
	private static function deep_merge( array $base, array $overlay ): array {
		foreach ( $overlay as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && Arr::is_assoc( $value ) ) {
				$base[ $key ] = self::deep_merge( $base[ $key ], $value );
				continue;
			}

			$base[ $key ] = $value;
		}

		return $base;
	}

	/**
	 * Business identity shortcut used by the theme integration.
	 *
	 * @return array<string,string>
	 */
	public static function business(): array {
		$general = (array) self::get( 'general', array() );
		$contact = (array) self::get( 'contact', array() );

		return array(
			'name'     => (string) ( isset( $general['business_name'] ) ? $general['business_name'] : '' ),
			'tagline'  => (string) ( isset( $general['tagline'] ) ? $general['tagline'] : '' ),
			'phone'    => (string) ( isset( $contact['phone'] ) ? $contact['phone'] : '' ),
			'whatsapp' => (string) ( isset( $contact['whatsapp'] ) ? $contact['whatsapp'] : '' ),
			'email'    => (string) ( isset( $contact['email'] ) ? $contact['email'] : '' ),
			'address'  => (string) ( isset( $contact['address'] ) ? $contact['address'] : '' ),
		);
	}
}
