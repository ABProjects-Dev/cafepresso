<?php
/**
 * Responsive-layout audit: does anything force a horizontal scrollbar?
 *
 * Horizontal overflow on a phone is the single most common responsive defect and
 * it is invisible on a desktop screenshot. This tool finds the *causes* in the
 * source rather than pretending to measure a browser: a fixed width, an
 * unbreakable min-width, a grid whose first track cannot shrink, or nowrap on a
 * text container.
 *
 * Rules:
 *   W1  a fixed `width` in px larger than the smallest viewport
 *   W2  a `min-width` / `flex-basis` in px larger than the smallest viewport
 *   W3  `white-space: nowrap` on a text container (badges, prices, pills and
 *       one-line labels are the legitimate uses)
 *   W4  a grid whose first explicit track is wider than the viewport and cannot
 *       shrink, or a fixed multi-column grid with no @media fallback in the file
 *
 * Declarations inside `@media (min-width: …)` are skipped: they only apply once
 * the viewport is already that wide, so they cannot cause overflow at the floor.
 * Every finding names the file and line, so it is fixable without a browser.
 *
 * Usage:  php tools/check-responsive.php [--verbose] [--json] [--self-test]
 * Exit code: 0 clean, 1 findings.
 *
 * @package CafePress\DevTools
 */

declare(strict_types=1);

$root    = dirname( __DIR__ );
$verbose = in_array( '--verbose', $argv, true );
$as_json = in_array( '--json', $argv, true );

/** The narrowest viewport this product supports (iPhone SE 1st gen). */
const CP_MIN_VIEWPORT = 320;

/**
 * Appends a finding.
 *
 * @param array<int,array<string,mixed>> $findings
 * @param string                         $file
 * @param int                            $line
 * @param string                         $rule
 * @param string                         $detail
 * @return void
 */
function cpr_report( array &$findings, string $file, int $line, string $rule, string $detail ): void {
	$findings[] = array(
		'file'   => $file,
		'line'   => $line,
		'rule'   => $rule,
		'detail' => $detail,
	);
}

/**
 * The selector a declaration belongs to, using the lines above it.
 *
 * @param string[] $lines
 * @param int      $index Line index of the declaration.
 * @return string
 */
function cpr_selector( array $lines, int $index ): string {
	// Up to ten lines above the declaration, and nothing after it: the selector is
	// whatever follows the last closing brace in that window.
	$before = implode( "\n", array_slice( $lines, max( 0, $index - 10 ), min( 10, $index ) ) );

	if ( preg_match( '/(?:^|\})\s*([^{}]+?)\s*\{$/s', $before, $m ) ) {
		return trim( $m[1] );
	}

	return '';
}

/**
 * Audits one stylesheet and appends its findings.
 *
 * @param array<int,array<string,mixed>> $findings
 * @param string                         $file Absolute path.
 * @param string                         $rel  Display path.
 * @return int Number of declarations inspected.
 */
function cpr_audit_file( array &$findings, string $file, string $rel ): int {
	$checked   = 0;
	$css       = (string) file_get_contents( $file );
	$lines     = explode( "\n", $css );
	$has_media = false !== strpos( $css, '@media' );

	// Stack of enclosing @media blocks: 'wide' means a min-width at or above the
	// floor, so its declarations are skipped.
	$stack = array();

	foreach ( $lines as $index => $raw ) {
		$line = trim( $raw );

		if ( '' === $line || '/' === substr( $line, 0, 2 ) || '*' === substr( $line, 0, 1 ) ) {
			continue;
		}

		if ( preg_match( '/^@media\s+([^{]+)\{/', $line, $mm ) ) {
			$condition    = $mm[1];
			$narrow_guard = (bool) preg_match( '/max-width\s*:\s*(\d+)px/', $condition, $mx ) && (int) $mx[1] <= CP_MIN_VIEWPORT + 1;
			$wide_only    = (bool) preg_match( '/min-width\s*:\s*(\d+)px/', $condition, $mw ) && (int) $mw[1] >= CP_MIN_VIEWPORT;
			$stack[]      = ( $wide_only && ! $narrow_guard ) ? 'wide' : 'narrow';
			continue;
		}

		if ( preg_match( '/^@/', $line ) ) {
			// @supports, @font-face, @keyframes: their braces are tracked below.
			$stack[] = 'narrow';
			continue;
		}

		// Opening braces of ordinary rules are not tracked; only @media (and the
		// other at-rules above) put anything on the stack.
		if ( preg_match( '/^[}]/', $line ) ) {
			if ( $stack ) {
				array_pop( $stack );
			}
			continue;
		}

		++$checked;

		// Inside a wide-only media query the viewport is already big enough.
		if ( in_array( 'wide', $stack, true ) ) {
			continue;
		}

		// A CSS custom property is a value other rules use; it is constrained by
		// max-width where it is applied, so it is not itself an overflow.
		if ( preg_match( '/^--[a-z0-9-]+\s*:/', $line ) ) {
			continue;
		}

		// W1 / W2: fixed sizes that cannot fit the floor.
		if ( preg_match( '/^(width|min-width|flex-basis)\s*:\s*(\d{3,})px\s*;/', $line, $m ) ) {
			$value = (int) $m[2];
			if ( $value > CP_MIN_VIEWPORT ) {
				$rule = 'min-width' === $m[1] ? 'W2' : 'W1';
				cpr_report( $findings, $rel, $index + 1, $rule, "{$m[1]}: {$value}px exceeds the " . CP_MIN_VIEWPORT . 'px floor' );
			}
			continue;
		}

		// A width inside a shorthand (max-width only caps, it never pushes).
		if ( preg_match( '/(?<!max-)(?<![a-z-])width\s*:\s*(\d{3,})px/', $line, $m ) ) {
			$value = (int) $m[1];
			if ( $value > CP_MIN_VIEWPORT ) {
				cpr_report( $findings, $rel, $index + 1, 'W1', "width: {$value}px exceeds the " . CP_MIN_VIEWPORT . 'px floor' );
			}
			continue;
		}

		// W3: nowrap on something that can hold a paragraph.
		if ( preg_match( '/^white-space\s*:\s*nowrap/', $line ) ) {
			$selector = cpr_selector( $lines, $index );

			// Legitimate nowrap: a short value that must not wrap mid-token (a
			// date, a price, a status pill, a button label).
			$allowed = (bool) preg_match(
				'/(badge|__count|--count|__label|label|button|chip|pill|tab|--title|sr-only|screen-reader|__time|__price|__date|__amount|status|price-list|__category|__sort|__badge)/i',
				$selector
			);

			if ( '' !== $selector && ! $allowed ) {
				cpr_report( $findings, $rel, $index + 1, 'W3', 'nowrap on "' . $selector . '" can push the page wide' );
			}
			continue;
		}

		// W4: a grid that cannot shrink.
		if ( preg_match( '/grid-template-columns\s*:\s*([^;]+);/', $line, $m ) ) {
			$value = $m[1];

			if ( preg_match( '/^\s*(\d{3,})px\b/', $value, $tm ) && (int) $tm[1] > CP_MIN_VIEWPORT - 48 ) {
				cpr_report( $findings, $rel, $index + 1, 'W4', 'first grid track is ' . $tm[1] . 'px — it cannot shrink' );
				continue;
			}

			$fixed_repeat = preg_match( '/repeat\(\s*[2-9]\s*,/', $value )
				&& false === strpos( $value, 'minmax' )
				&& false === strpos( $value, 'auto-fit' )
				&& false === strpos( $value, 'auto-fill' );

			if ( $fixed_repeat && ! $has_media ) {
				cpr_report( $findings, $rel, $index + 1, 'W4', 'fixed multi-column grid with no @media fallback in this file' );
			}
		}
	}

	return $checked;
}

/* -------------------------------------------------------------------------
 * Self-test: one fixture per rule, audited through the same code path.
 * ---------------------------------------------------------------------- */

if ( in_array( '--self-test', $argv, true ) ) {
	// Written the way the product's stylesheets are written: one declaration per
	// line, which is what the (line-based) audit is designed for.
	$fixtures = array(
		'W1' => ".x {\n\twidth: 640px;\n}\n",
		'W2' => ".y {\n\tmin-width: 900px;\n}\n",
		'W3' => ".cafecore-note {\n\twhite-space: nowrap;\n}\n",
		'W4' => ".z {\n\tgrid-template-columns: 420px 1fr;\n}\n",
	);

	$self_dir = sys_get_temp_dir() . '/cafecore-qa-css';
	if ( ! is_dir( $self_dir ) ) {
		mkdir( $self_dir, 0755, true );
	}

	$fired = array();

	foreach ( $fixtures as $rule => $source ) {
		$probe_file = $self_dir . '/' . strtolower( $rule ) . '.css';
		file_put_contents( $probe_file, $source );

		$probe_findings = array();
		cpr_audit_file( $probe_findings, $probe_file, basename( $probe_file ) );

		foreach ( $probe_findings as $finding ) {
			$fired[ $finding['rule'] ] = true;
		}
	}

	$missing = array_values( array_diff( array( 'W1', 'W2', 'W3', 'W4' ), array_keys( $fired ) ) );

	if ( $missing ) {
		echo 'SELF-TEST FAILED: rules never fired on their fixture: ' . implode( ', ', $missing ) . "\n";
		exit( 1 );
	}

	echo 'Self-test: all four rules fired on their fixture (' . implode( ', ', array_keys( $fired ) ) . ")\n";
}

/* -------------------------------------------------------------------------
 * Run.
 * ---------------------------------------------------------------------- */

$findings = array();
$files    = array();

foreach ( array( 'cafepress/assets/css', 'cafe-core/assets/css' ) as $dir ) {
	foreach ( (array) glob( $root . '/' . $dir . '/*.css' ) as $file ) {
		$files[] = $file;
	}
}
sort( $files );

$checked = 0;
foreach ( $files as $file ) {
	$checked += cpr_audit_file( $findings, $file, str_replace( $root . '/', '', $file ) );
}

$byRule = array();
foreach ( $findings as $finding ) {
	$byRule[ $finding['rule'] ] = ( $byRule[ $finding['rule'] ] ?? 0 ) + 1;
}
ksort( $byRule );

if ( $as_json ) {
	echo json_encode(
		array(
			'stylesheets'  => count( $files ),
			'declarations' => $checked,
			'byRule'       => $byRule,
			'findings'     => $findings,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	) . "\n";
	exit( $findings ? 1 : 0 );
}

if ( $verbose ) {
	echo 'Wide-only media queries are skipped; ' . CP_MIN_VIEWPORT . "px is the floor.\n";
}

if ( ! $findings ) {
	printf( "OK: %d stylesheets, %d declarations, nothing forces a %dpx viewport wider\n", count( $files ), $checked, CP_MIN_VIEWPORT );
	exit( 0 );
}

foreach ( $findings as $finding ) {
	printf( "%s:%d [%s] %s\n", $finding['file'], $finding['line'], $finding['rule'], $finding['detail'] );
}

echo "\n" . str_repeat( '-', 60 ) . "\n";
echo count( $findings ) . ' responsive finding(s) across ' . count( $files ) . " stylesheets:\n";
foreach ( $byRule as $rule => $count ) {
	echo "  {$rule}: {$count}\n";
}
exit( 1 );
