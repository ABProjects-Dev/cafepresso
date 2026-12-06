<?php
/**
 * Extracts translatable strings into a POT template.
 *
 * The project's build box has neither wp-cli nor gettext, so `wp i18n make-pot`
 * and `xgettext` are unavailable. This is the subset that matters for this
 * codebase: the WordPress translation functions with a literal string first
 * argument and a literal text domain.
 *
 * Deliberately literal-only. A string built by concatenation cannot be
 * translated safely — the translator would see half a sentence — so it is
 * reported as a problem and skipped rather than silently shipped as an
 * untranslatable fragment.
 *
 * Usage:
 *   php tools/make-pot.php                     # write cafepresso/languages/cafepresso.pot
 *   php tools/make-pot.php --check             # fail if a POT is out of date
 *   php tools/make-pot.php --problems          # list non-literal calls
 *
 * @package CafePresso\Tools
 */

declare(strict_types=1);

const POT_FUNCTIONS = array(
	// name => [arg index of msgid, arg index of msgid_plural, arg index of context, arg index of domain]
	'__'         => array( 0, null, null, 1 ),
	'_e'         => array( 0, null, null, 1 ),
	'_x'         => array( 0, null, 1, 2 ),
	'_ex'        => array( 0, null, 1, 2 ),
	'_n'         => array( 0, 1, null, 3 ),
	'_nx'        => array( 0, 1, 2, 4 ),
	'esc_html__' => array( 0, null, null, 1 ),
	'esc_html_e' => array( 0, null, null, 1 ),
	'esc_attr__' => array( 0, null, null, 1 ),
	'esc_attr_e' => array( 0, null, null, 1 ),
	'esc_html_x' => array( 0, null, 1, 2 ),
	'esc_attr_x' => array( 0, null, 1, 2 ),
	'_n_noop'    => array( 0, 1, null, 2 ),
	'_nx_noop'   => array( 0, 1, 2, 3 ),
);

$root = dirname( __DIR__ );

// The header names the plugin version it was generated from, so a catalogue
// never claims to belong to a release that no longer exists.
$plugin_version = preg_match( '/^ \* Version:\s*(\S+)/m', (string) file_get_contents( $root . '/cafepresso/cafepresso.php' ), $version_match )
	? $version_match[1]
	: '0.0.0';

$check    = in_array( '--check', $argv, true );
$problems = in_array( '--problems', $argv, true );

/**
 * Collects PHP files for a package.
 *
 * @param string $root Repository root.
 * @param string $dir  Package directory.
 * @return string[]
 */
function pot_files( string $root, string $dir ): array {
	$out = array();
	$base = $root . '/' . $dir;

	if ( ! is_dir( $base ) ) {
		return $out;
	}

	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $it as $file ) {
		if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
			continue;
		}

		// The test harness has its own expectations, not product copy.
		if ( false !== strpos( $file->getPathname(), '/tests/' ) ) {
			continue;
		}

		$out[] = $file->getPathname();
	}

	sort( $out );

	return $out;
}

/**
 * Splits source into tokens, which is the only reliable way to look inside a
 * function call: a regex over raw text breaks on a parenthesis inside a string.
 *
 * @param string $code PHP source.
 * @return array<int,array{0:int,1:string,2:int}> [token id, text, line]
 */
function pot_tokens( string $code ): array {
	$raw = token_get_all( $code );
	$out = array();
	$line = 1;

	foreach ( $raw as $token ) {
		if ( is_array( $token ) ) {
			$out[] = array( $token[0], $token[1], $token[2] );
			$line   = $token[2] + substr_count( $token[1], "\n" );
		} else {
			$out[] = array( 0, $token, $line );
		}
	}

	return $out;
}

/**
 * Reads a PHP string literal token back into its value.
 *
 * @param string $raw Literal as it appears in the source, quotes included.
 * @return string|null Value, or null when the quoting is not understood.
 */
function pot_literal( string $raw ): ?string {
	$quote = $raw[0] ?? '';

	if ( "'" !== $quote && '"' !== $quote ) {
		return null;
	}

	$body = substr( $raw, 1, -1 );

	if ( "'" === $quote ) {
		// Single quotes: only \\ and \' are escapes in PHP.
		return str_replace( array( "\\\\", "\\'" ), array( '\\', "'" ), $body );
	}

	return stripcslashes( $body );
}

$catalogues = array();

foreach ( array( 'cafepresso' => 'cafepresso' ) as $domain => $dir ) {
	$entries = array();
	$missing = array();

	foreach ( pot_files( $root, $dir ) as $file ) {
		$rel      = str_replace( $root . '/', '', $file );
		$tokens   = pot_tokens( (string) file_get_contents( $file ) );
		$count    = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			// Only a real function name, not a method call or a string.
			if ( ! is_array( $tokens[ $i ] ) && 0 !== $tokens[ $i ][0] ) {
				continue;
			}

			if ( T_STRING !== $tokens[ $i ][0] ) {
				continue;
			}

			$name = $tokens[ $i ][1];

			if ( ! isset( POT_FUNCTIONS[ $name ] ) ) {
				continue;
			}

			// Not preceded by ->, ::, function, or a namespace separator.
			$prev = $tokens[ $i - 1 ] ?? null;
			if ( null !== $prev && in_array( $prev[1], array( '->', '::', '\\', 'function' ), true ) ) {
				continue;
			}

			// Next non-whitespace/comment token must open the call.
			$j = $i + 1;
			while ( $j < $count && in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$j++;
			}

			if ( ! isset( $tokens[ $j ] ) || '(' !== $tokens[ $j ][1] ) {
				continue;
			}

			// Walk to the matching close paren, collecting top-level arguments.
			$depth = 0;
			$args  = array();
			$cur   = array();
			$line  = $tokens[ $i ][2];

			for ( $k = $j; $k < $count; $k++ ) {
				$tok = $tokens[ $k ];

				if ( '(' === $tok[1] || '[' === $tok[1] || '{' === $tok[1] ) {
					$depth++;
					if ( 1 === $depth ) {
						continue;
					}
				} elseif ( ')' === $tok[1] || ']' === $tok[1] || '}' === $tok[1] ) {
					$depth--;
					if ( 0 === $depth ) {
						$args[] = $cur;
						break;
					}
				} elseif ( ',' === $tok[1] && 1 === $depth ) {
					$args[] = $cur;
					$cur    = array();
					continue;
				}

				$cur[] = $tok;
			}

			$spec = POT_FUNCTIONS[ $name ];

			/**
			 * Value of one argument position, when it is a plain string literal.
			 *
			 * @param array $args  Call arguments.
			 * @param int   $index Position.
			 * @return string|null
			 */
			$value_at = static function ( array $args, int $index ): ?string {
				if ( ! isset( $args[ $index ] ) ) {
					return null;
				}

				$significant = array_values(
					array_filter(
						$args[ $index ],
						static function ( $t ) {
							return ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
						}
					)
				);

				if ( 1 !== count( $significant ) ) {
					return null;
				}

				$token = $significant[0];

				if ( T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
					return null;
				}

				return pot_literal( $token[1] );
			};

			$msgid  = $value_at( $args, $spec[0] );
			$plural = null === $spec[1] ? null : $value_at( $args, $spec[1] );
			$ctx    = null === $spec[2] ? null : $value_at( $args, $spec[2] );
			$got    = $value_at( $args, $spec[3] );

			if ( null === $msgid || null === $got ) {
				$missing[] = $rel . ':' . $line . '  ' . $name . '()';
				continue;
			}

			if ( $got !== $domain ) {
				continue;
			}

			// A leading or trailing space is a defect waiting to be translated
			// into a layout bug.
			$warn = '';

			if ( '' === trim( $msgid ) ) {
				$missing[] = $rel . ':' . $line . '  empty string';
				continue;
			}

			$key = ( null !== $ctx ? $ctx . "\4" : '' ) . $msgid;

			if ( ! isset( $entries[ $key ] ) ) {
				$entries[ $key ] = array(
					'msgid'    => $msgid,
					'plural'   => $plural,
					'context'  => $ctx,
					'refs'     => array(),
					'comments' => array(),
				);
			}

			$entries[ $key ]['refs'][ $rel . ':' . $line ] = true;

			if ( null !== $plural ) {
				$entries[ $key ]['plural'] = $plural;
			}
		}
	}

	ksort( $entries );
	$catalogues[ $domain ] = array( 'entries' => $entries, 'missing' => $missing );
}

/**
 * Escapes a string for a PO file.
 *
 * @param string $value Value.
 * @return string
 */
function pot_escape( string $value ): string {
	return str_replace(
		array( '\\', '"', "\t", "\r", "\n" ),
		array( '\\\\', '\\"', '\\t', '\\r', '\\n' ),
		$value
	);
}

$wrote = 0;
$errors = 0;

foreach ( $catalogues as $domain => $data ) {
	$entries = $data['entries'];
	$missing = $data['missing'];

	$now = gmdate( 'Y-m-d H:i+0000' );

	$pot  = "# Translation template for {$domain}.\n";
	$pot .= "# This file is distributed under the same licence as the project, GPL-2.0-or-later.\n";
	$pot .= "#\n";
	$pot .= "# Generated by tools/make-pot.php — do not edit by hand.\n";
	$pot .= "msgid \"\"\n";
	$pot .= "msgstr \"\"\n";
	$pot .= "\"Project-Id-Version: CafePresso {$plugin_version}\\n\"\n";
	$pot .= "\"Report-Msgid-Bugs-To: https://github.com/ABProjects-Dev/cafepresso/issues\\n\"\n";
	$pot .= "\"POT-Creation-Date: {$now}\\n\"\n";
	$pot .= "\"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n\"\n";
	$pot .= "\"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n\"\n";
	$pot .= "\"Language-Team: LANGUAGE <LL@li.org>\\n\"\n";
	$pot .= "\"MIME-Version: 1.0\\n\"\n";
	$pot .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
	$pot .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
	$pot .= "\"X-Domain: {$domain}\\n\"\n";
	$pot .= "\"X-Generator: tools/make-pot.php\\n\"\n";

	foreach ( $entries as $entry ) {
		$pot .= "\n";

		foreach ( array_keys( $entry['refs'] ) as $ref ) {
			$pot .= "#: {$ref}\n";
		}

		if ( null !== $entry['context'] ) {
			$pot .= 'msgctxt "' . pot_escape( $entry['context'] ) . "\"\n";
		}

		$pot .= 'msgid "' . pot_escape( $entry['msgid'] ) . "\"\n";

		if ( null !== $entry['plural'] && '' !== $entry['plural'] ) {
			$pot .= 'msgid_plural "' . pot_escape( $entry['plural'] ) . "\"\n";
			$pot .= "msgstr[0] \"\"\n";
			$pot .= "msgstr[1] \"\"\n";
		} else {
			$pot .= "msgstr \"\"\n";
		}
	}

	$target = $root . '/' . $domain . '/languages/' . $domain . '.pot';

	if ( ! is_dir( dirname( $target ) ) ) {
		mkdir( dirname( $target ), 0755, true );
	}

	if ( $check ) {
		$existing = is_file( $target ) ? (string) file_get_contents( $target ) : '';

		// Compare only the entry blocks: the timestamps change every run.
		$strip = static function ( string $po ): string {
			return (string) preg_replace( '/^"(POT-Creation-Date|PO-Revision-Date)[^\n]*\n/m', '', $po );
		};

		if ( $strip( $existing ) === $strip( $pot ) ) {
			echo "  ok   {$domain}.pot is up to date (" . count( $entries ) . " strings)\n";
		} else {
			echo "  FAIL {$domain}.pot is out of date — run: php tools/make-pot.php\n";
			$errors++;
		}

		continue;
	}

	file_put_contents( $target, $pot );
	$wrote++;

	echo "  wrote {$domain}.pot: " . count( $entries ) . " strings";

	if ( $missing ) {
		echo ', ' . count( $missing ) . ' non-literal call(s)';
	}

	echo "\n";
}

if ( $problems ) {
	foreach ( $catalogues as $domain => $data ) {
		if ( ! $data['missing'] ) {
			continue;
		}

		echo "\n{$domain}:\n";

		foreach ( $data['missing'] as $line ) {
			echo "  {$line}\n";
		}
	}

	exit( 0 );
}

echo "\n";

if ( $check ) {
	if ( $errors > 0 ) {
		echo "POT check failed: {$errors} catalogue(s) out of date.\n";
		exit( 1 );
	}

	echo "POT check: templates are current.\n";
	exit( 0 );
}

echo "Wrote {$wrote} template(s).\n";

foreach ( $catalogues as $domain => $data ) {
	if ( $data['missing'] ) {
		echo "\n{$domain}: " . count( $data['missing'] ) . " call(s) not extracted because the argument is not a literal:\n";

		foreach ( array_slice( $data['missing'], 0, 20 ) as $line ) {
			echo "  {$line}\n";
		}
	}
}

exit( 0 );
