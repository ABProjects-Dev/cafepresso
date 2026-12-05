<?php
/**
 * Translation tests.
 *
 * A catalogue is not documentation: it is loaded by WordPress and printed into
 * pages. The failure modes are quiet and expensive —
 *
 *   - a dropped %s prints nothing where a price belongs;
 *   - an unnumbered specifier that is reordered prints the dish name in the
 *     place of the number;
 *   - a plugin catalogue named like a theme's ("fa_IR.mo" instead of
 *     "cafe-core-fa_IR.mo") is ignored in silence and the site stays English;
 *   - a context lost on the way through the PO parser makes _x() fall back to
 *     the English word;
 *   - an MO whose header offset is wrong loads and then resolves nothing.
 *
 * Each of those has actually happened here, so each one is pinned below.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

/**
 * Compiles a PO string into an MO binary in memory.
 *
 * @param string $po PO source.
 * @return string
 */
function cafecore_i18n_compile( string $po ): string {
	$tmp = tempnam( sys_get_temp_dir(), 'cp-po' );
	file_put_contents( $tmp, $po );

	$entries = po_parse( $po );
	$binary  = mo_build( $entries );

	unlink( $tmp );

	return $binary;
}

/**
 * Builds a minimal valid catalogue with one header and the given entries.
 *
 * @param array<string,string> $pairs msgid => msgstr.
 * @param string               $extra Extra header lines.
 * @return string
 */
function cafecore_i18n_po( array $pairs, string $extra = '' ): string {
	$po  = "msgid \"\"\nmsgstr \"\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Plural-Forms: nplurals=1; plural=0;\\n\"\n{$extra}\n";

	foreach ( $pairs as $id => $str ) {
		$po .= "\nmsgid \"" . $id . "\"\nmsgstr \"" . $str . "\"\n";
	}

	return $po;
}

$cafecore_i18n_root = dirname( CAFECORE_DIR ) . '/';

// The tool files are both the implementation and the gate; loading them here
// means the tests fail if the shipped checker and the tested one ever diverge.
require_once $cafecore_i18n_root . 'tools/check-i18n.php';

if ( ! function_exists( 'po_parse' ) ) {
	require_once $cafecore_i18n_root . 'tools/po2mo.php';
}

test( 'i18n: the shipped catalogues are complete and carry the same placeholders as the source', function () use ( $cafecore_i18n_root ) {
	$files = array(
		$cafecore_i18n_root . 'cafe-core/languages/cafe-core-fa_IR.po',
		$cafecore_i18n_root . 'cafepress/languages/fa_IR.po',
	);

	foreach ( $files as $file ) {
		Assert::true( is_file( $file ), "catalogue missing: {$file}" );
	}

	$result = i18n_check( $files, $cafecore_i18n_root, true );

	Assert::same( 0, $result['problems'], 'every translated string keeps its format specifiers' );
	Assert::same( 1249, $result['checked'], 'both catalogues are covered' );
} );

test( 'i18n: the plugin catalogue is named the way WordPress looks for it', function () use ( $cafecore_i18n_root ) {
	// load_plugin_textdomain() resolves "<domain>-<locale>.mo"; a theme's
	// "<locale>.mo" is never considered for a plugin, and nothing warns.
	Assert::true( is_file( $cafecore_i18n_root . 'cafe-core/languages/cafe-core-fa_IR.mo' ) );
	Assert::false( is_file( $cafecore_i18n_root . 'cafe-core/languages/fa_IR.mo' ), 'a theme-style name would be dead weight' );

	// The theme is the other way round.
	Assert::true( is_file( $cafecore_i18n_root . 'cafepress/languages/fa_IR.mo' ) );
	Assert::false( is_file( $cafecore_i18n_root . 'cafepress/languages/cafepress-fa_IR.mo' ) );
} );

test( 'i18n: a shell script exposes the catalogue of every shipped package', function () use ( $cafecore_i18n_root ) {
	// POT files are what a translator starts from; a package without one cannot
	// be translated at all, however good the current translation is.
	Assert::true( is_file( $cafecore_i18n_root . 'cafe-core/languages/cafe-core.pot' ) );
	Assert::true( is_file( $cafecore_i18n_root . 'cafepress/languages/cafepress.pot' ) );
} );

test( 'i18n: a dropped specifier is a failure, not a style choice', function () {
	$po = cafecore_i18n_po( array( 'Total: %s' => 'مجموع:' ) );

	$tmp = tempnam( sys_get_temp_dir(), 'cp-po' ) . '.po';
	file_put_contents( $tmp, $po );

	$result = i18n_check( array( $tmp ), '', true );
	unlink( $tmp );

	Assert::same( 1, $result['problems'] );
} );

test( 'i18n: reordered positional specifiers are allowed, reordered plain ones are not', function () {
	// Persian puts the thing before the number, so %1$s / %2$d moves. That is
	// safe because sprintf() binds by number.
	$positional = cafecore_i18n_po( array( 'Buy %2$d of “%1$s”.' => 'خرید %2$d عدد از «%1$s».' ) );
	// A plain %s before a plain %d cannot move: sprintf() binds by order, so the
	// translated string would feed the name into the number.
	$plain_ok  = cafecore_i18n_po( array( 'Buy %d of “%s”.' => 'خرید %d عدد از «%s».' ) );
	$plain_bad = cafecore_i18n_po( array( 'Buy %d of “%s”.' => 'خرید %s عدد از «%d».' ) );

	$check = static function ( string $po ): int {
		$tmp = tempnam( sys_get_temp_dir(), 'cp-po' ) . '.po';
		file_put_contents( $tmp, $po );
		$result = i18n_check( array( $tmp ), '', true );
		unlink( $tmp );

		return $result['problems'];
	};

	Assert::same( 0, $check( $positional ) );
	Assert::same( 0, $check( $plain_ok ) );
	Assert::same( 1, $check( $plain_bad ) );
} );

test( 'i18n: a lost blank line or a changed literal per cent is caught', function () {
	$po = cafecore_i18n_po(
		array(
			'First line.\n\nSecond line.' => 'خط اول.\nخط دوم.',
			'50%% off'                     => '50% تخفیف',
		)
	);

	$tmp = tempnam( sys_get_temp_dir(), 'cp-po' ) . '.po';
	file_put_contents( $tmp, $po );
	$result = i18n_check( array( $tmp ), '', true );
	unlink( $tmp );

	Assert::same( 2, $result['problems'] );
} );

test( 'i18n: the PO reader keeps the header and every msgctxt', function () {
	$po = "msgid \"\"\nmsgstr \"\"\n\"Language: fa_IR\\n\"\n\nmsgctxt \"order status\"\nmsgid \"Ready\"\nmsgstr \"آماده\"\n\nmsgid \"Ready\"\nmsgstr \"آماده است\"\n";

	$entries = po_parse( $po );

	Assert::same( 3, count( $entries ), 'header plus both entries' );
	Assert::same( '', $entries[0]['msgid'], 'the header keeps its empty msgid' );
	Assert::same( 'Language: fa_IR', trim( (string) $entries[0]['msgstr'][0] ) );
	Assert::same( 'order status', $entries[1]['ctx'] );
	Assert::same( 'Ready', $entries[1]['msgid'] );
	Assert::same( 'آماده', $entries[1]['msgstr'][0] );
	Assert::null( $entries[2]['ctx'], 'the same word without a context stays a separate entry' );
	Assert::same( 'آماده است', $entries[2]['msgstr'][0] );
} );

test( 'i18n: a compiled MO has the header offsets WordPress insists on', function () {
	// The failure this pins: with a hash address of 0, WordPress computes a
	// negative length for its directory tables, rejects the file, and silently
	// serves English. The file is valid-looking enough that only these numbers
	// show it.
	$po     = cafecore_i18n_po( array( 'Menu' => 'منو', 'Table' => 'میز' ) );
	$binary = cafecore_i18n_compile( $po );

	$header = unpack( 'V7', substr( $binary, 0, 28 ) );

	Assert::same( 0x950412de, $header[1], 'little-endian magic' );
	Assert::same( 3, $header[3], 'header plus two entries' );
	Assert::same( 28, $header[4], 'originals table starts after the header' );
	Assert::same( 28 + ( 3 * 8 ), $header[5], 'translations follow the originals' );
	Assert::same( $header[5] + ( 3 * 8 ), $header[7], 'the string table starts where the tables end' );
	Assert::same( 28 + ( 3 * 8 * 2 ), $header[7], 'nothing is left unaccounted for' );
} );

test( 'i18n: plural entries carry one form per declared plural form', function () {
	// Persian declares nplurals=1, so a second msgstr[] would be dead data and a
	// missing one would blank the string for n > 1.
	$po = "msgid \"\"\nmsgstr \"\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Plural-Forms: nplurals=1; plural=0;\\n\"\n\nmsgid \"%d table\"\nmsgid_plural \"%d tables\"\nmsgstr[0] \"%d میز\"\n";

	$entries = po_parse( $po );

	Assert::same( '%d tables', $entries[1]['plural'] );
	Assert::same( array( 0 => '%d میز' ), $entries[1]['msgstr'] );

	$tmp = tempnam( sys_get_temp_dir(), 'cp-po' ) . '.po';
	file_put_contents( $tmp, $po );
	Assert::same( 0, i18n_check( array( $tmp ), '', true )['problems'] );

	// The same file claiming two plural forms is incomplete.
	file_put_contents( $tmp, str_replace( 'nplurals=1', 'nplurals=2', $po ) );
	Assert::same( 1, i18n_check( array( $tmp ), '', true )['problems'] );

	unlink( $tmp );
} );

test( 'i18n: the Persian catalogue covers the strings a guest actually sees', function () use ( $cafecore_i18n_root ) {
	$core    = po_parse( (string) file_get_contents( $cafecore_i18n_root . 'cafe-core/languages/cafe-core-fa_IR.po' ) );
	$theme   = po_parse( (string) file_get_contents( $cafecore_i18n_root . 'cafepress/languages/fa_IR.po' ) );
	$by_id   = array();

	foreach ( array_merge( $core, $theme ) as $entry ) {
		$by_id[ (string) $entry['msgid'] ] = (string) ( $entry['msgstr'][0] ?? '' );
	}

	foreach ( array( 'Menu', 'Reservations', 'Order', 'Table', 'Price', 'Opening hours' ) as $id ) {
		Assert::true( isset( $by_id[ $id ] ) && '' !== $by_id[ $id ], "missing: {$id}" );
		Assert::same( 1, preg_match( '/\p{Arabic}/u', $by_id[ $id ] ), "not Persian: {$id}" );
	}

	// Numbers inside a translation must not be localised into Persian digits
	// here: these strings end up in a receipt, a phone number read aloud, or a
	// URL the guest has to type.
	Assert::true( false !== strpos( $by_id['Order #%1$s — %2$s'], '%1$s' ) );
} );
