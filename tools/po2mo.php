<?php
/**
 * Compiles PO files to the binary MO format WordPress reads.
 *
 * `msgfmt` is not available on this project's build box, so this replaces it.
 * The MO format is small and stable: a header, a hash table size, two directory
 * tables of (length, offset) pairs sorted by msgid, and then the strings.
 *
 * Usage:
 *   php tools/po2mo.php <input.po> [output.mo]
 *
 * Without an output path it writes alongside the input with a .mo extension.
 *
 * @package CafePresso\Tools
 */

declare(strict_types=1);

/**
 * Makes sure there is an entry to write into.
 *
 * po_parse() opens a new entry on msgid, but a translated PO may put msgctxt
 * first. Starting from msgid alone would leave a contextual entry's lines
 * attached to the previous entry, silently losing the context (and with it
 * every _x() string in the catalogue).
 *
 * @param array|null $cur Current entry, if any.
 * @return array
 */
function po_ensure_entry( ?array $cur ): array {
	if ( is_array( $cur ) ) {
		return $cur;
	}

	return array( 'ctx' => null, 'msgid' => '', 'plural' => null, 'msgstr' => array() );
}

/**
 * Parses a PO file into entries.
 *
 * @param string $source PO contents.
 * @return array<int,array{ctx:?string,msgid:string,plural:?string,msgstr:array<int,string>}>
 */
function po_parse( string $source ): array {
	$entries    = array();
	$cur        = null;
	$field      = '';
	$index      = 0;
	$seen_msgid = false;

	$flush = static function () use ( &$cur, &$entries, &$seen_msgid ) {
		if ( null === $cur ) {
			return;
		}

		// An empty msgid is only meaningful as the header entry, which carries the
		// charset and the plural rule. Dropping it produces a MO that WordPress
		// loads and then cannot decode, so it is kept — but an entry with neither
		// an id nor a translation is a stray blank and is discarded.
		$has_body = '' !== $cur['msgid'] || '' !== ( $cur['msgstr'][0] ?? '' );

		// The header is the first entry and carries the charset and the plural
		// rule. It must survive even though its msgid is empty — a MO without it
		// is loaded by WordPress and then fails to decode.
		if ( '' === $cur['msgid'] && 0 === count( $entries ) ) {
			$has_body = true;
		}

		if ( $has_body ) {
			$entries[] = $cur;
		}

		$cur        = null;
		$seen_msgid = false;
	};

	$unquote = static function ( string $line ): ?string {
		$line = trim( $line );

		if ( '' === $line || '"' !== $line[0] ) {
			return null;
		}

		// Strip the surrounding quotes and unescape exactly what the writer escaped.
		$body = substr( $line, 1, -1 );

		return str_replace(
			array( '\\\\', '\\"', '\\n', '\\t', '\\r' ),
			array( '\\', '"', "\n", "\t", "\r" ),
			$body
		);
	};

	foreach ( preg_split( '/\r\n|\n|\r/', $source ) as $raw ) {
		$line = trim( $raw );

		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}

		if ( 0 === strpos( $line, 'msgctxt ' ) ) {
			if ( $seen_msgid ) {
				$flush();
			}

			$cur = array( 'ctx' => '', 'msgid' => '', 'plural' => null, 'msgstr' => array() );
			$field = 'ctx';
			$value = $unquote( substr( $line, 8 ) );
			$cur['ctx'] = $value ?? '';
			continue;
		}

		if ( 0 === strpos( $line, 'msgid_plural ' ) ) {
			$field = 'plural';
			$value = $unquote( substr( $line, 13 ) );

			$cur = po_ensure_entry( $cur );

			$cur['plural'] = $value ?? '';

			continue;
		}

		if ( 0 === strpos( $line, 'msgid ' ) ) {
			// msgctxt comes first in a contextual entry, so only start a new
			// entry when the current one already has an id — otherwise the
			// context just read, or the header just read, would be thrown away.
			if ( $seen_msgid ) {
				$flush();
				$cur = array( 'ctx' => null, 'msgid' => '', 'plural' => null, 'msgstr' => array() );
			}

			$seen_msgid = true;
			$field      = 'msgid';
			$value = $unquote( substr( $line, 6 ) );
			$cur['msgid'] = $value ?? '';
			continue;
		}

		if ( preg_match( '/^msgstr\[(\d+)\]\s/', $line, $m ) ) {
			$index = (int) $m[1];

			$cur = po_ensure_entry( $cur );

			$field = 'msgstr';
			$value = $unquote( substr( $line, strlen( $m[0] ) ) );

			$cur['msgstr'][ $index ] = $value ?? '';

			continue;
		}

		if ( 0 === strpos( $line, 'msgstr ' ) ) {
			$cur = po_ensure_entry( $cur );

			$index = 0;
			$field = 'msgstr';
			$value = $unquote( substr( $line, 7 ) );

			$cur['msgstr'][0] = $value ?? '';

			continue;
		}

		if ( '"' === $line[0] ) {
			$value = $unquote( $line );

			if ( null === $cur || null === $value ) {
				continue;
			}

			// A continuation line appends wherever the previous keyword pointed.
			if ( 'ctx' === $field ) {
				$cur['ctx'] .= $value;
			} elseif ( 'msgid' === $field ) {
				$cur['msgid'] .= $value;
			} elseif ( 'plural' === $field ) {
				$cur['plural'] .= $value;
			} elseif ( 'msgstr' === $field ) {
				$cur['msgstr'][ $index ] .= $value;
			}
		}
	}

	$flush();

	return $entries;
}

/**
 * Builds the binary MO.
 *
 * @param array $entries Parsed entries, header included.
 * @return string
 */
function mo_build( array $entries ): string {
	$pairs = array();

	foreach ( $entries as $entry ) {
		// The header entry (empty msgid) carries the metadata and must be kept.
		$key = null !== ( $entry['ctx'] ?? null ) && '' !== $entry['ctx']
			? $entry['ctx'] . "\4" . $entry['msgid']
			: $entry['msgid'];

		if ( null !== ( $entry['plural'] ?? null ) ) {
			$value = $entry['msgstr'][0] . "\0" . ( $entry['msgstr'][1] ?? '' );
		} else {
			$value = $entry['msgstr'][0] ?? '';
		}

		// An untranslated entry is left out entirely: WordPress then falls back to
		// the original string, which is what "not translated yet" should look like.
		if ( '' === $value && '' !== $entry['msgid'] ) {
			continue;
		}

		$pairs[ $key ] = $value;
	}

	ksort( $pairs, SORT_STRING );

	$count = count( $pairs );
	$keys  = array_keys( $pairs );
	$oids  = array_keys( $pairs ); // offsets into the string table, filled below

	$strings = '';
	$original_table = '';
	$translation_table = '';

	// The string table starts after the header (28 bytes) and the two directory
	// tables; every entry is a length + a terminating NUL.
	$offset = 28 + ( $count * 8 * 2 );

	$orig_offsets = array();
	$trans_offsets = array();

	foreach ( $pairs as $key => $value ) {
		$orig_offsets[ $key ] = $offset;
		$blob = $key . "\0";
		$strings .= $blob;
		$offset  += strlen( $blob );
	}

	foreach ( $pairs as $key => $value ) {
		$trans_offsets[ $key ] = $offset;
		$blob = $value . "\0";
		$strings .= $blob;
		$offset  += strlen( $blob );
	}

	foreach ( $keys as $key ) {
		$original_table .= pack( 'VV', strlen( $key ), $orig_offsets[ $key ] );
	}

	foreach ( $keys as $key ) {
		$translation_table .= pack( 'VV', strlen( $pairs[ $key ] ), $trans_offsets[ $key ] );
	}

	// The hash table is optional, but its two header fields are not: WordPress
	// derives the length of the two directory tables from the *difference*
	// between their offsets, so a hash address of 0 makes it read a negative
	// length, refuse the whole file, and fall back to English with no error. An
	// empty table (size 0) placed straight after the translations keeps the
	// arithmetic honest, and the strings then start exactly there.
	$trans_end = 28 + ( $count * 8 * 2 );

	$header = pack( 'V7', 0x950412de, 0, $count, 28, 28 + ( $count * 8 ), 0, $trans_end );

	return $header . $original_table . $translation_table . $strings;
}

// CLI only: the unit suite includes this file for po_parse()/mo_build(), and
// must not be met with a usage error and an exit.
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === realpath( __FILE__ ) ) {
if ( $argc < 2 ) {
	fwrite( STDERR, "Usage: php tools/po2mo.php <input.po> [output.mo]\n" );
	exit( 2 );
}

$input = $argv[1];

if ( ! is_readable( $input ) ) {
	fwrite( STDERR, "Cannot read {$input}\n" );
	exit( 1 );
}

$output = $argv[2] ?? preg_replace( '/\.po$/', '.mo', $input );

$entries = po_parse( (string) file_get_contents( $input ) );

if ( ! $entries || '' !== $entries[0]['msgid'] || '' === trim( (string) ( $entries[0]['msgstr'][0] ?? '' ) ) ) {
	fwrite( STDERR, "The PO file has no header entry (empty msgid); refusing to write a MO WordPress cannot read.\n" );
	exit( 1 );
}

$binary = mo_build( $entries );

if ( false === file_put_contents( $output, $binary ) ) {
	fwrite( STDERR, "Cannot write {$output}\n" );
	exit( 1 );
}

$translated = 0;

foreach ( $entries as $entry ) {
	if ( '' !== $entry['msgid'] && '' !== ( $entry['msgstr'][0] ?? '' ) ) {
		$translated++;
	}
}

printf( "  %s: %d entries, %d translated, %d bytes\n", basename( $output ), count( $entries ) - 1, $translated, strlen( $binary ) );
}
