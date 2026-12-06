<?php
/**
 * Normalises a hand-written translation dictionary.
 *
 * The dictionaries are written in single-quoted PHP so that a stray $ in an
 * English string cannot interpolate. The cost is that "\n" and "\"" stay as two
 * characters, while the msgid they must match contains a real newline or quote.
 * This turns those escape sequences into the characters the source actually has.
 *
 * Only the escapes gettext itself understands are decoded; a literal backslash
 * is written as "\\" and survives.
 *
 * @package CafePresso\Tools
 */

declare(strict_types=1);

/**
 * Decodes \\, \n and \t in one string.
 *
 * A trailing lone backslash is left untouched rather than swallowing the next
 * character, so a typo shows up as a stale key instead of corrupting a msgid.
 *
 * @param string $value Raw value.
 * @return string
 */
function fa_unescape( string $value ): string {
	$out      = '';
	$length   = strlen( $value );
	$escapes  = array(
		'\\' => '\\',
		'n'  => "\n",
		't'  => "\t",
		'"'  => '"',
	);

	for ( $i = 0; $i < $length; $i++ ) {
		$char = $value[ $i ];

		if ( '\\' === $char && $i + 1 < $length && isset( $escapes[ $value[ $i + 1 ] ] ) ) {
			$out .= $escapes[ $value[ $i + 1 ] ];
			$i++;
			continue;
		}

		$out .= $char;
	}

	return $out;
}

/**
 * Decodes a whole dictionary, keys and values.
 *
 * @param array<string,string> $dictionary Raw dictionary.
 * @return array<string,string>
 */
function fa_normalize( array $dictionary ): array {
	$out = array();

	foreach ( $dictionary as $key => $value ) {
		$out[ fa_unescape( (string) $key ) ] = fa_unescape( (string) $value );
	}

	return $out;
}
