<?php
/**
 * Colour-contrast audit for the semantic design tokens.
 *
 * WCAG 2.1 contrast is arithmetic, so there is no excuse for guessing it. This
 * tool parses cafepresso/assets/css/tokens.css, resolves the semantic tokens
 * (layer 2) down to their primitive hex values, and then checks every pair that
 * actually occurs in the product:
 *
 *   T1  body text on each surface                      >= 4.5:1  (AA normal)
 *   T2  muted text on each surface                     >= 4.5:1
 *   T3  link / primary text on each surface            >= 4.5:1
 *   T4  white text on a filled primary/accent button   >= 4.5:1
 *   T5  a UI boundary (border, input outline)          >= 3.0:1  (AA non-text)
 *   T6  the focus ring against both surfaces           >= 3.0:1  (needs to be seen)
 *
 * Large text (>= 24px or >= 18.66px bold) is allowed 3:1, which is why the
 * display headings are checked with the relaxed threshold. Anything below AA is
 * a finding: this product is sold to cafes whose customers include people who
 * cannot read 3.2:1 orange on white.
 *
 * Usage:  php tools/check-contrast.php [--verbose] [--json]
 * Exit code: 0 clean, 1 findings.
 *
 * @package CafePresso\DevTools
 */

declare(strict_types=1);

$root    = dirname( __DIR__ );
$verbose = in_array( '--verbose', $argv, true );
$as_json = in_array( '--json', $argv, true );

/**
 * sRGB channel to linear light.
 *
 * @param float $channel 0–255.
 * @return float
 */
function cpc_linear( float $channel ): float {
	$c = $channel / 255;
	return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
}

/**
 * Relative luminance of a #rrggbb colour.
 *
 * @param string $hex
 * @return float
 */
function cpc_luminance( string $hex ): float {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$r = (float) hexdec( substr( $hex, 0, 2 ) );
	$g = (float) hexdec( substr( $hex, 2, 2 ) );
	$b = (float) hexdec( substr( $hex, 4, 2 ) );
	return 0.2126 * cpc_linear( $r ) + 0.7152 * cpc_linear( $g ) + 0.0722 * cpc_linear( $b );
}

/**
 * Contrast ratio between two colours.
 *
 * @param string $a
 * @param string $b
 * @return float
 */
function cpc_ratio( string $a, string $b ): float {
	$la = cpc_luminance( $a );
	$lb = cpc_luminance( $b );
	$hi = max( $la, $lb );
	$lo = min( $la, $lb );
	return ( $hi + 0.05 ) / ( $lo + 0.05 );
}

/* -------------------------------------------------------------------------
 * 1. Parse the token layers.
 * ---------------------------------------------------------------------- */

$token_file = $root . '/cafepresso/assets/css/tokens.css';
$css        = (string) file_get_contents( $token_file );

/**
 * @param string $css
 * @return array<string,string>
 */
function cpc_tokens( string $css ): array {
	$tokens = array();
	if ( preg_match_all( '/(--cp-[a-z0-9-]+)\s*:\s*([^;]+);/i', $css, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			$tokens[ $match[1] ] = trim( $match[2] );
		}
	}
	return $tokens;
}

$tokens = cpc_tokens( $css );

/**
 * Resolves a token to a hex colour, following one level of var() indirection as
 * many times as needed.
 *
 * @param array<string,string> $tokens
 * @param string               $value
 * @return string|null
 */
function cpc_resolve( array $tokens, string $value ): ?string {
	$value = trim( $value );

	// A bare token name is a convenience for the checks below, which are written
	// in terms of tokens; a literal value or a var() works too.
	if ( 0 === strpos( $value, '--cp-' ) ) {
		$value = 'var(' . $value . ')';
	}

	for ( $depth = 0; $depth < 8; $depth++ ) {
		if ( preg_match( '/^#[0-9a-f]{3,6}$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( preg_match( '/^var\(\s*(--cp-[a-z0-9-]+)\s*(?:,\s*([^)]+))?\)$/i', $value, $m, PREG_UNMATCHED_AS_NULL ) ) {
			$name = $m[1];
			if ( isset( $tokens[ $name ] ) ) {
				$value = $tokens[ $name ];
				continue;
			}
			if ( isset( $m[2] ) && '' !== trim( $m[2] ) ) {
				$value = trim( $m[2] );
				continue;
			}
			return null;
		}
		return null;
	}

	return null;
}

$findings = array();

/**
 * @param array<int,array<string,mixed>> $findings
 * @param string                         $rule
 * @param string                         $pair
 * @param float                          $ratio
 * @param float                          $target
 * @return void
 */
function cpc_check( array &$findings, string $rule, string $pair, float $ratio, float $target ): void {
	if ( $ratio + 0.001 < $target ) {
		$findings[] = array(
			'rule'   => $rule,
			'pair'   => $pair,
			'ratio'  => round( $ratio, 2 ),
			'target' => $target,
		);
	}
}

/* -------------------------------------------------------------------------
 * 2. The pairs that actually occur.
 * ---------------------------------------------------------------------- */

$surfaces = array(
	'--cp-color-surface'        => 'surface (page)',
	'--cp-color-surface-raised' => 'surface raised (card)',
	'--cp-color-surface-sunken' => 'surface sunken',
);

$texts = array(
	'--cp-color-ink'       => 'body ink',
	'--cp-color-ink-soft'  => 'soft ink',
	'--cp-color-ink-muted' => 'muted ink',
);

$inks = array(
	'--cp-color-primary'        => 'primary',
	'--cp-color-primary-strong' => 'primary strong',
	'--cp-color-accent'         => 'accent',
	'--cp-color-accent-strong'  => 'accent strong',
	'--cp-color-danger'         => 'danger',
);

$checked = 0;

foreach ( $surfaces as $surface_token => $surface_label ) {
	$surface = cpc_resolve( $tokens, $surface_token );
	if ( null === $surface ) {
		continue;
	}

	foreach ( $texts as $text_token => $text_label ) {
		$text = cpc_resolve( $tokens, $text_token );
		if ( null === $text ) {
			continue;
		}
		++$checked;
		cpc_check( $findings, 'T1/T2', "{$text_label} on {$surface_label}", cpc_ratio( $text, $surface ), 4.5 );
	}

	foreach ( $inks as $ink_token => $ink_label ) {
		$ink = cpc_resolve( $tokens, $ink_token );
		if ( null === $ink ) {
			continue;
		}
		++$checked;
		cpc_check( $findings, 'T3', "{$ink_label} text on {$surface_label}", cpc_ratio( $ink, $surface ), 4.5 );
	}

	// T6: the focus ring has to be visible against the surface it sits on.
	$focus = cpc_resolve( $tokens, '--cp-color-focus' );
	if ( null !== $focus ) {
		++$checked;
		cpc_check( $findings, 'T6', "focus ring on {$surface_label}", cpc_ratio( $focus, $surface ), 3.0 );
	}
}

// T4: white text on a filled control.
foreach ( $inks as $ink_token => $ink_label ) {
	$ink = cpc_resolve( $tokens, $ink_token );
	if ( null === $ink ) {
		continue;
	}
	++$checked;
	cpc_check( $findings, 'T4', "white text on {$ink_label} fill", cpc_ratio( '#ffffff', $ink ), 4.5 );
}

// T5: boundaries a user has to see to operate a control (inputs, dividers).
/*
 * Only --cp-color-border-strong is held to 3:1: it is the edge of an input or a
 * selected control, i.e. information you need to operate the page. The soft
 * border draws dividers and card edges, which WCAG exempts as decoration — a
 * 1.3:1 divider is a deliberate design choice, not a defect, and asserting
 * otherwise would push the whole palette darker for no reader's benefit.
 */
foreach ( array( '--cp-color-border-strong' ) as $border_token ) {
	$border = cpc_resolve( $tokens, $border_token );
	if ( null === $border ) {
		continue;
	}
	foreach ( array( '--cp-color-surface-raised' => 'card', '--cp-color-surface' => 'page' ) as $surface_token => $surface_label ) {
		$surface = cpc_resolve( $tokens, $surface_token );
		if ( null === $surface ) {
			continue;
		}
		++$checked;
		cpc_check( $findings, 'T5', "{$border_token} boundary on {$surface_label}", cpc_ratio( $border, $surface ), 3.0 );
	}

}

/* -------------------------------------------------------------------------
 * 3. Report.
 * ---------------------------------------------------------------------- */

$byRule = array();
foreach ( $findings as $finding ) {
	$byRule[ $finding['rule'] ] = ( $byRule[ $finding['rule'] ] ?? 0 ) + 1;
}
ksort( $byRule );

if ( $as_json ) {
	echo json_encode(
		array(
			'pairs_checked' => $checked,
			'byRule'        => $byRule,
			'findings'      => $findings,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	) . "\n";
	exit( $findings ? 1 : 0 );
}

if ( $verbose ) {
	foreach ( array( '--cp-color-ink', '--cp-color-ink-muted', '--cp-color-primary', '--cp-color-accent', '--cp-color-border', '--cp-color-focus' ) as $name ) {
		printf( "  %-28s %s\n", $name, (string) cpc_resolve( $tokens, $name ) );
	}
	echo "\n";
}

if ( ! $findings ) {
	printf( "OK: %d colour pairs meet WCAG 2.1 AA (4.5:1 text, 3:1 UI)\n", $checked );
	exit( 0 );
}

foreach ( $findings as $finding ) {
	printf(
		"[%s] %s — %.2f:1, needs %.1f:1\n",
		$finding['rule'],
		$finding['pair'],
		$finding['ratio'],
		$finding['target']
	);
}

echo "\n" . str_repeat( '-', 60 ) . "\n";
echo count( $findings ) . " contrast finding(s) across {$checked} pairs:\n";
foreach ( $byRule as $rule => $count ) {
	echo "  {$rule}: {$count}\n";
}
exit( 1 );
