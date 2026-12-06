<?php
/**
 * Checks translation catalogues for the mistakes that break a page at runtime.
 *
 * A translation is not text; it is a format string with the same holes as the
 * source. If a translator drops a %s, PHP's sprintf() prints nothing where a
 * price should be; if they invent a second %s, it prints "Array" or throws a
 * ValueError on PHP 8. Neither shows up in a lint or a unit test, so it is
 * checked here instead.
 *
 * Checks, per entry:
 *   - every %-specifier in the msgid appears in the translation, and none extra;
 *   - positional specifiers are not mixed with unnumbered ones;
 *   - the number of newlines matches (a lost blank line turns two paragraphs
 *     into one);
 *   - the translation is not empty;
 *   - plural entries have a form for every index the plural rule allows;
 *   - the translation does not accidentally keep a sentence of English source
 *     only as long as it differs at all (checked by the coverage report, not
 *     here — a proper noun may legitimately be identical).
 *
 * Usage:
 *   php tools/check-i18n.php [file.po ...]   # default: every PO under a languages dir
 *
 * @package CafePresso\Tools
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

/**
 * Parses a PO file into entries.
 *
 * @param string $po File contents.
 * @return array<int,array<string,mixed>>
 */
function i18n_parse_po( string $po ): array {
	$entries = array();
	$field   = '';
	$entry   = array();

	$unquote = static function ( string $line ) use ( &$field ): ?string {
		$line = trim( $line );

		if ( '' === $line || '"' !== $line[0] ) {
			return null;
		}

		return str_replace(
			array( '\\\\', '\\"', '\\n', '\\t', '\\r' ),
			array( '\\', '"', "\n", "\t", "\r" ),
			substr( $line, 1, -1 )
		);
	};

	$flush = static function () use ( &$entry, &$entries ): void {
		if ( isset( $entry['msgid'] ) && '' !== $entry['msgid'] ) {
			$entries[] = $entry;
		}

		$entry = array();
	};

	foreach ( explode( "\n", $po ) as $line ) {
		if ( '' === trim( $line ) ) {
			$flush();
			$field = '';
			continue;
		}

		if ( '#' === substr( ltrim( $line ), 0, 1 ) ) {
			continue;
		}

		if ( preg_match( '/^msgctxt\s+(".*")$/', $line, $m ) ) {
			$field         = 'msgctxt';
			$entry['ctx']  = $unquote( $m[1] );

			continue;
		}

		if ( preg_match( '/^msgid_plural\s+(".*")$/', $line, $m ) ) {
			$field          = 'plural';
			$entry['plural'] = $unquote( $m[1] );

			continue;
		}

		if ( preg_match( '/^msgid\s+(".*")$/', $line, $m ) ) {
			$field         = 'msgid';
			$entry['msgid'] = $unquote( $m[1] );

			continue;
		}

		if ( preg_match( '/^msgstr\[(\d+)\]\s+(".*")$/', $line, $m ) ) {
			$field = 'msgstr';

			$entry['msgstr'][ (int) $m[1] ] = $unquote( $m[2] );

			continue;
		}

		if ( preg_match( '/^msgstr\s+(".*")$/', $line, $m ) ) {
			$field         = 'msgstr';
			$entry['msgstr'] = array( 0 => $unquote( $m[1] ) );

			continue;
		}

		if ( '"' === substr( ltrim( $line ), 0, 1 ) ) {
			$value = $unquote( $line );

			if ( 'msgid' === $field ) {
				$entry['msgid'] .= $value;
			} elseif ( 'plural' === $field ) {
				$entry['plural'] .= $value;
			} elseif ( 'msgstr' === $field ) {
				$index = array_key_last( $entry['msgstr'] );
				$entry['msgstr'][ $index ] .= $value;
			}
		}
	}

	$flush();

	return $entries;
}

/**
 * Lists the %-specifiers in a string as "index:type" tokens.
 *
 * For a positional source the index is the argument number, so "%%2$d … %%1$s"
 * and "%%1$s … %%2$d" carry the same holes in a different order — which is
 * exactly what translators are allowed to do in Persian. For a plain source it
 * is the 1-based position, so reordering there is a real bug: sprintf() binds
 * arguments by order, and a swapped %%s/%%d prints the dish name where the price
 * belongs.
 *
 * %% is a literal per cent sign and not a hole, but its count matters too: a
 * translation that turns "50%%%%" into "50%%" changes what the page prints.
 *
 * @param string $text Format string.
 * @return array<int,string>
 */
function i18n_specifiers( string $text ): array {
	// "%%" is a literal per cent sign. It has to be removed before the scan
	// below, or "50%% off" reads as "50% o" — the space is a valid printf flag
	// and "o" is a valid conversion — and the checker reports a hole that is
	// not there, in a string that is perfectly fine.
	$text = str_replace( '%%', '', $text );

	preg_match_all( '/%(?:(\d+)\$)?[-+ 0\'#]*\d*(?:\.\d+)?([bcdeEfFgGosuxX])/', $text, $matches, PREG_SET_ORDER );

	$found = array();
	$seen  = 0;

	foreach ( $matches as $match ) {
		$seen++;
		$index    = '' !== ( $match[1] ?? '' ) ? (int) $match[1] : $seen;
		$found[]  = $index . ':' . $match[2];
	}

	sort( $found );

	return $found;
}

/**
 * Describes the positional style of a string: none, positional, or mixed.
 *
 * @param string $text Format string.
 * @return string
 */
function i18n_positional_style( string $text ): string {
	$text = str_replace( '%%', '', $text );

	preg_match_all( '/%(?:(\d+)\$)?[-+ 0\'#]*\d*(?:\.\d+)?[bcdeEfFgGosuxX]/', $text, $matches, PREG_SET_ORDER );

	$numbered = 0;
	$plain    = 0;

	foreach ( $matches as $match ) {
		if ( '' !== ( $match[1] ?? '' ) ) {
			$numbered++;
		} else {
			$plain++;
		}
	}

	if ( $numbered && $plain ) {
		return 'mixed';
	}

	return $numbered ? 'positional' : 'plain';
}

/**
 * Runs the checks over a list of files and returns the number of problems.
 *
 * Split out from the CLI block so the unit suite can reuse the parser and the
 * specifier rules instead of keeping a second copy that drifts.
 *
 * @param string[] $files Absolute paths.
 * @param string   $root  Repository root, for relative paths.
 * @param bool     $quiet Print nothing but failures.
 * @return array{problems:int,checked:int}
 */
function i18n_check( array $files, string $root, bool $quiet = false ): array {
	$problems = 0;
	$checked  = 0;

	foreach ( $files as $file ) {
		$path = is_file( $file ) ? $file : $root . '/' . $file;

		if ( ! is_file( $path ) ) {
			if ( ! $quiet ) {
				echo "  FAIL missing: {$file}\n";
			}

			$problems++;

			continue;
		}

		$contents = (string) file_get_contents( $path );
		$entries  = i18n_parse_po( $contents );
		$label    = basename( dirname( dirname( $path ) ) ) . '/' . basename( $path );

		$nplurals = 2;

		if ( preg_match( '/nplurals=(\d+)/', $contents, $m ) ) {
			$nplurals = (int) $m[1];
		}

		$empty   = 0;
		$file_ok = 0;

		foreach ( $entries as $entry ) {
			$msgid = (string) $entry['msgid'];
			$ctx   = (string) ( $entry['ctx'] ?? '' );
			$forms = $entry['msgstr'] ?? array();
			$where = ( '' !== $ctx ? '[' . $ctx . '] ' : '' ) . $msgid;
			$checked++;

			if ( ! $forms || '' === trim( (string) $forms[0] ) ) {
				$empty++;
				continue;
			}

			if ( isset( $entry['plural'] ) ) {
				for ( $i = 0; $i < max( 1, $nplurals ); $i++ ) {
					if ( ! isset( $forms[ $i ] ) || '' === trim( (string) $forms[ $i ] ) ) {
						if ( ! $quiet ) {
							echo "  FAIL {$label}: plural form {$i} missing — {$where}\n";
						}

						$problems++;
					}
				}
			}

			$source_specs = i18n_specifiers( $msgid );
			$source_style = i18n_positional_style( $msgid );

			foreach ( $forms as $form ) {
				$form = (string) $form;

				if ( '' === trim( $form ) ) {
					continue;
				}

				$specs = i18n_specifiers( $form );

				if ( $source_specs !== $specs ) {
					if ( ! $quiet ) {
						echo "  FAIL {$label}: placeholders differ — {$where}\n";
						echo '        source: ' . implode( ',', $source_specs ) . "\n";
						echo '        trans : ' . implode( ',', $specs ) . "\n";
					}

					$problems++;

					break;
				}

				if ( i18n_positional_style( $form ) !== $source_style ) {
					if ( ! $quiet ) {
						echo "  FAIL {$label}: positional style changed — {$where}\n";
					}

					$problems++;

					break;
				}

				if ( substr_count( $msgid, "\n" ) !== substr_count( $form, "\n" ) ) {
					if ( ! $quiet ) {
						echo "  FAIL {$label}: newline count changed (" . substr_count( $msgid, "\n" ) . ' -> ' . substr_count( $form, "\n" ) . ") — {$where}\n";
					}

					$problems++;

					break;
				}

				if ( substr_count( $msgid, '%%' ) !== substr_count( $form, '%%' ) ) {
					if ( ! $quiet ) {
						echo "  FAIL {$label}: literal % changed — {$where}\n";
					}

					$problems++;

					break;
				}

				$file_ok++;
			}
		}

		if ( ! $quiet ) {
			printf(
				"  %s %s: %d entries, %d empty, %d verified\n",
				$empty ? 'WARN' : 'ok  ',
				$label,
				count( $entries ),
				$empty,
				$file_ok
			);
		}

		if ( $empty ) {
			$problems++;
		}
	}

	return array( 'problems' => $problems, 'checked' => $checked );
}

// The CLI entry point. Guarded so the unit suite can include this file for the
// parser and the specifier rules without running the checks or exiting.
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === realpath( __FILE__ ) ) {
	$cli_files = array_slice( $argv, 1 );

	if ( ! $cli_files ) {
		foreach ( glob( $root . '/*/languages/*.po' ) ?: array() as $file ) {
			$cli_files[] = $file;
		}
	}

	$result = i18n_check( $cli_files, $root );

	echo "\n";

	if ( $result['problems'] > 0 ) {
		echo "Translation check failed: {$result['problems']} problem(s) across {$result['checked']} strings.\n";
		exit( 1 );
	}

	echo "Translation check passed: {$result['checked']} strings.\n";
	exit( 0 );
}
