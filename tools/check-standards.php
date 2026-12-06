<?php
/**
 * Static standards audit for the CafePresso product.
 *
 * This is a heuristic grep-with-a-brain, not a replacement for PHPCS. It catches
 * the mistakes that actually break commercial themes: unescaped output, missing
 * nonce, unprepared SQL, raw superglobals, and PHP 8-only syntax that would
 * fatal on the declared PHP 7.4 floor.
 *
 * Usage: php tools/check-standards.php [--verbose]
 * Exit code: 0 clean, 1 findings.
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root    = dirname(__DIR__);
$verbose = in_array( '--verbose', $argv, true );

/**
 * Collect PHP files of the shipped product (tools/ and dev/ excluded from the
 * product checks but linted separately).
 *
 * @param string $root
 * @return string[]
 */
function cp_collect_php( string $root ): array {
	$files = array();
	foreach ( array( 'cafepresso' ) as $dir ) {
		$base = $root . '/' . $dir;
		if ( ! is_dir( $base ) ) {
			continue;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}

			// Test code legitimately manipulates $_POST to drive a handler, and the
			// fake WordPress bootstrap has no Input helper to route through.
			if ( false !== strpos( $file->getPathname(), '/tests/' ) ) {
				continue;
			}

			$files[] = $file->getPathname();
		}
	}
	sort( $files );
	return $files;
}

$files = cp_collect_php( $root );

// The product files are audited as shipped, but the PHP 7.4 floor applies to the
// test suite too: the suite runs on the 7.4 matrix job, and a PHP 8-only call in a
// test fails the build just as hard as one in `includes/`. `cp_collect_php()`
// deliberately skips `/tests/` (the fake WordPress bootstrap has no Input helper),
// so the compatibility rule is re-run over the test files here rather than
// loosening the exclusion for every rule.
$test_files = array();

foreach ( array( 'cafepresso/tests', 'tools/run-tests.php' ) as $dir ) {
	$base = $root . '/' . $dir;

	if ( ! is_dir( $base ) ) {
		continue;
	}

	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $it as $file ) {
		if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
			continue;
		}

		$test_files[] = $file->getPathname();
	}
}

sort( $test_files );

if ( ! $files ) {
	echo "No product PHP files yet — Phase 0 ships documentation only.\n";
	echo "Static audit is wired up and will run as soon as Phase 1 adds code.\n";
	exit( 0 );
}

$findings = array();

/**
 * @param array  $findings
 * @param string $file
 * @param int    $line
 * @param string $rule
 * @param string $detail
 * @return void
 */
function cp_report( array &$findings, string $file, int $line, string $rule, string $detail ): void {
	$findings[] = array(
		'file'   => $file,
		'line'   => $line,
		'rule'   => $rule,
		'detail' => $detail,
	);
}

$php8_patterns = array(
	'readonly modifier (PHP 8.1)'      => '/\breadonly\s+(public|protected|private|\$)/',
	'enum declaration (PHP 8.1)'       => '/^\s*(final\s+)?enum\s+\w+/m',
	'match expression (PHP 8.0)'       => '/\bmatch\s*\(/',
	'nullsafe operator (PHP 8.0)'      => '/\?->/',
	'str_contains (PHP 8.0)'           => '/\bstr_contains\s*\(/',
	'str_starts_with (PHP 8.0)'        => '/\bstr_starts_with\s*\(/',
	'str_ends_with (PHP 8.0)'          => '/\bstr_ends_with\s*\(/',
	'constructor promotion (PHP 8.0)'  => '/function\s+__construct\s*\([^)]*\b(public|protected|private)\s+\??[A-Za-z\\\\]/s',
	'first-class callable (PHP 8.1)'   => '/\(\s*\.\.\.\s*\)\s*[;,)]/',
	'named argument (PHP 8.0)'         => '/[,(]\s*[a-z_][a-z0-9_]*\s*:\s*(\$|[\'"\d])/i',
	'never return type (PHP 8.1)'      => '/\)\s*:\s*never\b/',
);

$superglobals = array( '$_POST', '$_GET', '$_REQUEST', '$_COOKIE', '$_FILES', '$_SERVER' );

foreach ( array_merge( $files, $test_files ) as $file ) {
	$rel   = str_replace( $root . '/', '', $file );
	$code  = (string) file_get_contents( $file );
	$lines = explode( "\n", $code );

	// 1) PHP 7.4 compatibility. Docblocks legitimately mention the 8.0 function
	// names (Str::contains polyfill), so only real code lines are inspected.
	foreach ( $php8_patterns as $label => $regex ) {
		foreach ( $lines as $index => $code_line ) {
			$code_trim = ltrim( $code_line );
			if ( 0 === strpos( $code_trim, '*' ) || 0 === strpos( $code_trim, '//' ) || 0 === strpos( $code_trim, '/*' ) ) {
				continue;
			}
			if ( preg_match( $regex, $code_line ) ) {
				cp_report( $findings, $rel, $index + 1, 'php74', $label . ' is not allowed (min PHP 7.4)' );
			}
		}
	}

	$is_test_file = 0 === strpos( $rel, 'cafepresso/tests/' ) || 0 === strpos( $rel, 'tools/run-tests.php' );

	foreach ( $lines as $i => $line ) {
		$n     = $i + 1;

		if ( $is_test_file ) {
			// Only the interpreter floor applies here; the remaining rules describe
			// how product code must be written, not how a test drives it.
			continue;
		}
		$trim  = ltrim( $line );
		$isComment = 0 === strpos( $trim, '*' ) || 0 === strpos( $trim, '//' ) || 0 === strpos( $trim, '/*' );

		// A line that carries an explicit phpcs:ignore is a reviewed exception.
		// The previous line may also carry the annotation for multi-line
		// statements — but only when that line is a comment. An annotation
		// written at the end of the previous *statement* says nothing about
		// this one, and used to switch off every rule here for it.
		$prev_line   = $i > 0 ? $lines[ $i - 1 ] : '';
		$prev_trim   = ltrim( $prev_line );
		$prev_is_doc = 0 === strpos( $prev_trim, '*' ) || 0 === strpos( $prev_trim, '//' ) || 0 === strpos( $prev_trim, '/*' );
		$audited     = false !== strpos( $line, 'phpcs:ignore' ) || ( $prev_is_doc && false !== strpos( $prev_line, 'phpcs:ignore' ) );

		// 2) Raw superglobal access outside Helpers/Input.php.
		if ( ! $isComment && ! $audited && false === strpos( $rel, 'Helpers/Input.php' ) ) {
			foreach ( $superglobals as $sg ) {
				if ( false !== strpos( $line, $sg ) ) {
					cp_report( $findings, $rel, $n, 'superglobal', "direct {$sg} access — use Helpers\\Input" );
				}
			}
		}

		// 3) Unprepared SQL.
		if ( ! $isComment && ! $audited && preg_match('/->(query|get_var|get_row|get_col|get_results)\s*\(\s*(["\'])/', $line ) ) {
			cp_report( $findings, $rel, $n, 'sql', 'query with a literal string — use $wpdb->prepare()' );
		}
		if ( ! $isComment && ! $audited && preg_match( '/->(query|get_var|get_row|get_col|get_results)\s*\(\s*"[^"]*\$/', $line ) ) {
			cp_report( $findings, $rel, $n, 'sql', 'interpolated SQL — use $wpdb->prepare()' );
		}

		// 4) Output without escaping: a raw variable, a string with a variable
		// interpolated into it, or the short echo tag — each of which the bare
		// `echo $var` test used to miss.
		if ( ! $isComment && ! $audited ) {
			if ( preg_match( '/\b(echo|print)\s+\$/', $line ) ) {
				cp_report( $findings, $rel, $n, 'escape', 'echo of a raw variable — escape at output' );
			} elseif ( preg_match( '/\b(echo|print)\s+(["\'])(?:(?!\2).)*\$/', $line ) ) {
				cp_report( $findings, $rel, $n, 'escape', 'echo of a string with a variable in it — escape at output' );
			} elseif ( preg_match( '/<\?=\s*\$/', $line ) ) {
				cp_report( $findings, $rel, $n, 'escape', 'short echo of a raw variable — escape at output' );
			}
		}

		// 5) Admin/AJAX handlers must verify a nonce.
		if ( ! $isComment && ! $audited && preg_match( '/^add_action\(\s*[\'"](admin_post|wp_ajax)_/', $trim ) ) {
			cp_report( $findings, $rel, $n, 'nonce', 'admin_post/wp_ajax handler — ensure check_admin_referer/check_ajax_referer in the callback' );
		}

		// 6) Text domain mistakes.
		if ( preg_match_all( '/__\(\s*([\'"]).*?\1\s*,\s*([\'"])([^\'"]+)\2/', $line, $tm ) ) {
			foreach ( $tm[3] as $domain ) {
				$expected = 'cafepresso';
				if ( $domain !== $expected && 'default' !== $domain ) {
					cp_report( $findings, $rel, $n, 'i18n', "text domain '{$domain}' should be '{$expected}'" );
				}
			}
		}

		// 7) Silently ignoring a failed write. This is the one rule that previously
		// ignored phpcs:ignore, which made a reviewed `return 1 === $wpdb->insert()`
		// impossible to express.
		if ( ! $isComment && ! $audited && preg_match( '/\$wpdb->insert\(\s*[^)]*\)\s*;/', $line ) ) {
			cp_report( $findings, $rel, $n, 'db', 'unchecked $wpdb->insert result' );
		}
	}
}

$byRule = array();
foreach ( $findings as $f ) {
	$byRule[ $f['rule'] ] = ( $byRule[ $f['rule'] ] ?? 0 ) + 1;
}

// The rules, so the summary cannot drift from what is actually checked.
$rules = array( 'php74', 'superglobal', 'sql', 'escape', 'nonce', 'i18n', 'db' );

if ( ! $findings ) {
	printf( "OK: %d files, %d rule groups, 0 findings\n", count( array_merge( $files, $test_files ) ), count( $rules ) );
	exit( 0 );
}

foreach ( $findings as $f ) {
	printf( "%s:%d [%s] %s\n", $f['file'], $f['line'], $f['rule'], $f['detail'] );
}

echo "\n" . str_repeat( '-', 60 ) . "\n";
echo count( $findings ) . " finding(s) across " . count( $files ) . " files:\n";
foreach ( $byRule as $rule => $count ) {
	echo "  {$rule}: {$count}\n";
}
if ( ! $verbose ) {
	echo "\nRe-run with --verbose for context; see docs/testing.md §3 for the rule set.\n";
}
exit( 1 );
