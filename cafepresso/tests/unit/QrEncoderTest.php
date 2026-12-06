<?php
/**
 * QR encoder, renderers and the stable print link.
 *
 * The golden matrices in tests/fixtures/qr-golden.php were produced by the
 * reference Python `qrcode` implementation (byte mode, quiet zone 4). If the
 * encoder drifts by a single module, these tests fail — which is the only thing
 * standing between a released theme and a QR that no phone can read.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\QR\Encoder;
use CafePresso\CafeCore\QR\Png;
use CafePresso\CafeCore\QR\QrCode;
use CafePresso\CafeCore\QR\QrTables;
use CafePresso\CafeCore\QR\ReedSolomon;
use CafePresso\CafeCore\QR\Svg;
use CafePresso\CafeCore\Reservations\TableRepository;

/**
 * @param array<int,array<int,bool>> $matrix Matrix.
 * @return string[]
 */
function cafecore_qr_rows( array $matrix ): array {
	$rows = array();

	foreach ( $matrix as $row ) {
		$line = '';

		foreach ( $row as $dark ) {
			$line .= $dark ? '1' : '0';
		}

		$rows[] = $line;
	}

	return $rows;
}

test( 'QR: the golden matrices match module for module', function () {
	$golden = require dirname( __DIR__ ) . '/fixtures/qr-golden.php';

	Assert::true( count( $golden ) >= 4, 'the fixture file must carry the golden cases' );

	foreach ( $golden as $case ) {
		$matrix = Encoder::encode( $case['text'], $case['level'], 1, 4, $case['mask'] );

		Assert::true( null !== $matrix, 'encode() returned null for "' . $case['text'] . '"' );
		Assert::same( $case['version'] * 4 + 17 + 8, count( $matrix ), 'size of "' . $case['text'] . '"' );
		Assert::same( $case['rows'], cafecore_qr_rows( $matrix ), 'matrix of "' . $case['text'] . '" at ' . $case['level'] );
	}
} );

test( 'QR: every level of a fixed string picks the expected version', function () {
	$expected = array( 'L' => 3, 'M' => 3, 'Q' => 4, 'H' => 5 );

	foreach ( $expected as $level => $version ) {
		$plan = Encoder::plan( 'https://cafepresso.example/menu?ref=qr', $level );

		Assert::same( $version, $plan['version'], 'version at ' . $level );
	}
} );

test( 'QR: the quiet zone is added and never dropped', function () {
	$bare  = Encoder::encode( 'https://example.com/menu', 'M', 1, 0 );
	$quiet = Encoder::encode( 'https://example.com/menu', 'M', 1, 4 );

	Assert::same( count( $bare ) + 8, count( $quiet ) );
	Assert::same( false, $quiet[0][0], 'the first module of the quiet zone is light' );
	Assert::same( false, $quiet[ count( $quiet ) - 1 ][ count( $quiet ) - 1 ] );
} );

test( 'QR: automatic mask selection is deterministic', function () {
	$first  = Encoder::encode( 'https://example.com/menu', 'M' );
	$second = Encoder::encode( 'https://example.com/menu', 'M' );

	Assert::same( cafecore_qr_rows( $first ), cafecore_qr_rows( $second ) );
} );

test( 'QR: a payload that cannot fit returns null instead of truncating', function () {
	Assert::same( null, Encoder::encode( str_repeat( 'a', 3000 ), 'H' ) );
	Assert::same( null, Encoder::encode( str_repeat( 'a', 70000 ), 'L' ) );
} );

test( 'QR: empty and single-character payloads still encode', function () {
	foreach ( array( '', 'A' ) as $text ) {
		$matrix = Encoder::encode( $text, 'M' );

		Assert::true( null !== $matrix );
		Assert::same( 21 + 8, count( $matrix ) );
	}
} );

test( 'QR: UTF-8 payloads encode as bytes, not characters', function () {
	$matrix = Encoder::encode( 'سلام', 'Q' );
	$bytes  = Encoder::encode( "\xD8\xB3\xD9\x84\xD8\xA7\xD9\x85", 'Q' );

	Assert::same( cafecore_qr_rows( $matrix ), cafecore_qr_rows( $bytes ) );
} );

test( 'QR: tables agree with the standard for capacity and alignment', function () {
	Assert::same( 19, QrTables::data_codewords( 1, 'L' ) );
	Assert::same( 16, QrTables::data_codewords( 1, 'M' ) );
	Assert::same( 13, QrTables::data_codewords( 1, 'Q' ) );
	Assert::same( 9, QrTables::data_codewords( 1, 'H' ) );
	Assert::same( 3706, QrTables::total_codewords( 40 ) );

	Assert::same( array( 6, 22, 38 ), QrTables::alignment( 7 ) );
	Assert::same( array( 6, 34, 60, 86, 112, 138 ), QrTables::alignment( 32 ) );
	Assert::same( array(), QrTables::alignment( 1 ) );
} );

test( 'QR: Reed-Solomon matches the reference EC codewords', function () {
	$data = array( 64, 20, 16, 236, 17, 236, 17, 236, 17, 236, 17, 236, 17, 236, 17, 236, 17, 236, 17 );

	Assert::same( array( 82, 75, 181, 59, 175, 141, 241 ), ReedSolomon::encode( $data, 7 ) );
} );

test( 'QR: remainder bits never exceed what the block layout leaves', function () {
	// 0, 7 and the three mid-range values; versions 35+ have none.
	Assert::same( 0, Encoder::remainder_bits( 1 ) );
	Assert::same( 7, Encoder::remainder_bits( 2 ) );
	Assert::same( 0, Encoder::remainder_bits( 7 ) );
	Assert::same( 3, Encoder::remainder_bits( 14 ) );
	Assert::same( 4, Encoder::remainder_bits( 21 ) );
	Assert::same( 3, Encoder::remainder_bits( 28 ) );
	Assert::same( 0, Encoder::remainder_bits( 40 ) );
} );

test( 'QR: SVG output is standalone and escapes its labels', function () {
	$matrix = Encoder::encode( 'https://example.com/menu', 'M' );
	$svg    = Svg::render( $matrix, array( 'title' => 'Menu "entrance" & co', 'fg' => '#2b211b', 'bg' => '#ffffff' ) );

	Assert::contains( '<svg xmlns="http://www.w3.org/2000/svg"', $svg );
	Assert::contains( 'viewBox="0 0 33 33"', $svg );
	Assert::contains( '&#039;', str_replace( '&quot;', '&#039;', $svg ), 'the quote in the label is escaped' );
	Assert::false( false !== strpos( $svg, 'Menu "entrance"' ), 'no raw double quote may reach the markup' );
	Assert::contains( '<path fill="#2b211b" d="M', $svg );
	Assert::same( '', Svg::render( array() ) );
} );

test( 'QR: SVG scales without changing the module grid', function () {
	$matrix = Encoder::encode( 'https://example.com/menu', 'M' );
	$small  = Svg::render( $matrix, array( 'scale' => 4 ) );
	$large  = Svg::render( $matrix, array( 'scale' => 16 ) );

	Assert::contains( 'width="132" height="132"', $small );
	Assert::contains( 'width="528" height="528"', $large );
} );

test( 'QR: PNG output has a valid signature, chunks and CRC', function () {
	$matrix = Encoder::encode( 'https://example.com/menu', 'M' );
	$png    = Png::render( $matrix, array( 'fg' => array( 43, 33, 27 ), 'bg' => array( 255, 255, 255 ), 'scale' => 2 ) );

	Assert::true( '' !== $png, 'the PNG must not be empty (zlib is required)' );
	Assert::same( "\x89PNG\r\n\x1a\n", substr( $png, 0, 8 ) );

	$pos    = 8;
	$types  = array();

	while ( $pos < strlen( $png ) ) {
		$length = unpack( 'N', substr( $png, $pos, 4 ) )[1];
		$type   = substr( $png, $pos + 4, 4 );
		$body   = substr( $png, $pos + 8, $length );
		$crc    = unpack( 'N', substr( $png, $pos + 8 + $length, 4 ) )[1];

		Assert::same( crc32( $type . $body ), $crc, 'CRC of ' . $type );
		$types[] = $type;
		$pos    += 12 + $length;
	}

	Assert::same( array( 'IHDR', 'PLTE', 'IDAT', 'IEND' ), $types );

	// IHDR: width, height, bit depth 1, palette, no interlace.
	$header = unpack( 'Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', substr( $png, 16, 13 ) );
	Assert::same( 66, $header['width'] );
	Assert::same( 1, $header['depth'] );
	Assert::same( 3, $header['color'] );
} );

test( 'QR: PNG colours are normalised from either hex or a triple', function () {
	Assert::same( array( 43, 33, 27 ), Png::rgb( '#2b211b' ) );
	Assert::same( array( 255, 255, 255 ), Png::rgb( '#fff' ) );
	Assert::same( array( 1, 2, 3 ), Png::rgb( array( 1, 2, 3 ) ) );
	Assert::same( array( 0, 0, 0 ), Png::rgb( 'javascript:alert(1)' ) );
} );

test( 'QR codes: tokens are URL-safe and stable, ids are sequential', function () {
	cafecore_test_reset();

	$first  = QrCode::save( array( 'label' => 'Menu – entrance', 'target_type' => 'menu', 'target_ref' => '' ) );
	$second = QrCode::save( array( 'label' => 'Table 3', 'target_type' => 'table', 'target_ref' => 'table-3' ) );

	Assert::true( is_int( $first ), 'the first code is stored' );
	Assert::true( is_int( $second ) );

	$row = QrCode::find( $first );

	Assert::same( 16, strlen( (string) $row['token'] ) );
	Assert::true( 1 === preg_match( '/^[a-z0-9]{16}$/', (string) $row['token'] ) );
	Assert::same( 'menu', $row['target_type'] );
	Assert::same( '', $row['target_ref'] );
	Assert::same( $row['token'], QrCode::find( $first )['token'], 'the token never changes on read' );

	$table = QrCode::find( $second );

	Assert::same( 'table-3', $table['target_ref'] );
	Assert::true( $row['token'] !== $table['token'] );
} );

test( 'QR codes: the printed URL carries only the token', function () {
	cafecore_test_reset();

	$id  = QrCode::save( array( 'label' => 'Menu', 'target_type' => 'menu', 'target_ref' => '' ) );
	$row = QrCode::find( $id );

	$url = QrCode::public_url( (string) $row['token'] );

	Assert::same( 'https://example.test/?cafecore_qr=' . $row['token'], $url );
	Assert::false( false !== strpos( $url, 'menu' ), 'the URL must not contain the target slug' );
} );

test( 'QR codes: editing a code keeps its token', function () {
	cafecore_test_reset();

	$id = QrCode::save( array( 'label' => 'Old name', 'target_type' => 'menu', 'target_ref' => '' ) );
	$before = (string) QrCode::find( $id )['token'];

	QrCode::save(
		array(
			'id'          => $id,
			'label'       => 'New name',
			'target_type' => 'table',
			'target_ref'  => 'terrace-2',
		)
	);

	$after = QrCode::find( $id );

	Assert::same( $before, (string) $after['token'], 'a printed code must survive a rename' );
	Assert::same( 'New name', $after['label'] );
	Assert::same( 'table', $after['target_type'] );
	Assert::same( 'terrace-2', $after['target_ref'] );
} );

test( 'QR codes: invalid input is rejected, never half-saved', function () {
	cafecore_test_reset();

	Assert::same( 'target', QrCode::save( array( 'label' => 'X', 'target_type' => 'nonsense' ) ) );
	Assert::same( 'target', QrCode::save( array( 'label' => 'X', 'target_type' => 'table', 'target_ref' => '   ' ) ) );
	Assert::same( 'url', QrCode::save( array( 'label' => 'X', 'target_type' => 'custom', 'target_ref' => 'https://evil.example/menu' ) ) );
	Assert::same( 'url', QrCode::save( array( 'label' => 'X', 'target_type' => 'custom', 'target_ref' => 'not a url' ) ) );

	Assert::same( 0, count( QrCode::all() ), 'nothing may be stored by a rejected request' );
} );

test( 'QR codes: a custom target on this site is accepted', function () {
	cafecore_test_reset();

	$id = QrCode::save( array( 'label' => 'Gallery', 'target_type' => 'custom', 'target_ref' => 'https://example.test/gallery' ) );

	Assert::true( is_int( $id ) );
	Assert::same( 'https://example.test/gallery', QrCode::find( $id )['target_ref'] );
} );

test( 'QR codes: an unknown token resolves to nothing', function () {
	cafecore_test_reset();

	Assert::same( '', QrCode::resolve( 'abcdefgh12345678' ) );
	Assert::same( '', QrCode::resolve( '' ) );
	Assert::same( '', QrCode::resolve( "ab' OR 1=1 --" ) );
	Assert::same( null, QrCode::by_token( 'DROP TABLE' ) );
} );

test( 'QR codes: a menu code resolves to the menu page, not to its slug', function () {
	cafecore_test_reset();

	$id  = QrCode::save( array( 'label' => 'Menu', 'target_type' => 'menu', 'target_ref' => '' ) );
	$row = QrCode::find( $id );

	update_option( 'cafecore_page_menu', 424 );
	$GLOBALS['cafecore_test_permalinks'][424] = 'https://example.test/card/';

	Assert::same( 'https://example.test/card/', QrCode::resolve( (string) $row['token'] ) );
} );

test( 'QR codes: a table code opens the menu with the table remembered', function () {
	cafecore_test_reset();

	update_option( 'cafecore_page_menu', 424 );
	$GLOBALS['cafecore_test_permalinks'][424] = 'https://example.test/menu/';

	TableRepository::save( array( 'name' => 'Table 7', 'code' => 'table-7', 'capacity' => 4 ) );

	$id  = QrCode::save( array( 'label' => 'Table 7', 'target_type' => 'table', 'target_ref' => 'table-7' ) );
	$row = QrCode::find( $id );

	Assert::same( 'https://example.test/menu/?table=table-7', QrCode::resolve( (string) $row['token'] ) );
} );

test( 'QR codes: a table code nobody can sit at opens the menu with nothing remembered', function () {
	cafecore_test_reset();

	update_option( 'cafecore_page_menu', 424 );
	$GLOBALS['cafecore_test_permalinks'][424] = 'https://example.test/menu/';

	// A code for a table that was never created, and one the owner switched off.
	$gone = QrCode::save( array( 'label' => 'Gone', 'target_type' => 'table', 'target_ref' => 'table-9' ) );

	$off_id = TableRepository::save( array( 'name' => 'Old', 'code' => 'table-8', 'capacity' => 2 ) );
	TableRepository::save( array( 'id' => $off_id, 'name' => 'Old', 'code' => 'table-8', 'capacity' => 2, 'is_active' => false ) );
	$off = QrCode::save( array( 'label' => 'Old', 'target_type' => 'table', 'target_ref' => 'table-8' ) );

	// The menu is still where the guest lands: a sticker on a table the system
	// forgot is a stale code, not a dead one.
	Assert::same( 'https://example.test/menu/', QrCode::resolve( (string) QrCode::find( $gone )['token'] ) );
	Assert::same( 'https://example.test/menu/', QrCode::resolve( (string) QrCode::find( $off )['token'] ) );
} );

test( 'QR codes: a scan is counted, and a download is counted separately', function () {
	cafecore_test_reset();

	update_option( 'cafecore_page_menu', 424 );
	$GLOBALS['cafecore_test_permalinks'][424] = 'https://example.test/';

	$id  = QrCode::save( array( 'label' => 'Menu', 'target_type' => 'menu', 'target_ref' => '' ) );
	$row = QrCode::find( $id );

	Assert::same( 0, (int) $row['scans'], 'a new code has never been scanned' );

	$handler = new \CafePresso\CafeCore\QR\Redirect();

	$_GET[ QrCode::QUERY_VAR ] = (string) $row['token'];

	for ( $scan = 0; $scan < 3; $scan++ ) {
		try {
			$handler->maybe_redirect();
		} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
			// The browser leaves; the count is what this test is about.
		}
	}

	QrCode::count_download( $id );

	$after = QrCode::find( $id );

	Assert::same( 3, (int) $after['scans'] );
	Assert::same( 1, (int) $after['downloads'], 'fetching the image is not a scan' );

	// A token that does not exist is a 404, not a scan of anything.
	$_GET[ QrCode::QUERY_VAR ] = 'abcdefgh12345678';

	try {
		$handler->maybe_redirect();
	} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
		// Expected.
	}

	Assert::same( 3, (int) QrCode::find( $id )['scans'] );
} );

test( 'QR codes: deleting a code stops the redirect', function () {
	cafecore_test_reset();

	$id  = QrCode::save( array( 'label' => 'Temporary', 'target_type' => 'menu', 'target_ref' => '' ) );
	$row = QrCode::find( $id );

	Assert::true( QrCode::delete( $id ) );
	Assert::same( '', QrCode::resolve( (string) $row['token'] ) );
} );

test( 'QR codes: the matrix is built from the public token URL', function () {
	cafecore_test_reset();

	$id  = QrCode::save( array( 'label' => 'Menu', 'target_type' => 'menu', 'target_ref' => '' ) );
	$row = QrCode::find( $id );

	$matrix = QrCode::matrix( (string) $row['token'] );
	$direct = Encoder::encode( QrCode::public_url( (string) $row['token'] ), 'M' );

	Assert::true( null !== $matrix );
	Assert::same( cafecore_qr_rows( $direct ), cafecore_qr_rows( $matrix ) );
	Assert::same( null, QrCode::matrix( 'not a token' ) );
} );

test( 'QR codes: a download is counted', function () {
	cafecore_test_reset();

	$id = QrCode::save( array( 'label' => 'Menu', 'target_type' => 'menu', 'target_ref' => '' ) );

	QrCode::count_download( $id );
	QrCode::count_download( $id );

	Assert::same( 2, (int) QrCode::find( $id )['downloads'] );
} );

test( 'QR: the redirect handler sends the browser, and 404s an unknown token', function () {
	cafecore_test_reset();

	$id  = QrCode::save( array( 'label' => 'Menu', 'target_type' => 'menu', 'target_ref' => '' ) );
	$row = QrCode::find( $id );

	$handler = new \CafePresso\CafeCore\QR\Redirect();

	update_option( 'cafecore_page_menu', 424 );
	$GLOBALS['cafecore_test_permalinks'][424] = 'https://example.test/';

	$GLOBALS['cafecore_test_redirect'] = null;
	$_GET[ QrCode::QUERY_VAR ]         = (string) $row['token'];

	$caught = '';

	try {
		$handler->maybe_redirect();
	} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
		$caught = $signal->location();
	}

	Assert::same( 'https://example.test/', $caught, 'the scan lands on the menu target' );

	// A token that does not exist must not be sent home silently.
	$_GET[ QrCode::QUERY_VAR ] = 'abcdefgh12345678';
	$caught                    = 'not-thrown';

	try {
		$handler->maybe_redirect();
	} catch ( \CafePresso\CafeCore\Core\RedirectSignal $signal ) {
		$caught = $signal->location();
	}

	Assert::same( '', $caught );
	Assert::same( 404, (int) $GLOBALS['cafecore_test_status'] );

	// No argument at all: the handler must do nothing.
	unset( $_GET[ QrCode::QUERY_VAR ] );
	$GLOBALS['cafecore_test_redirect'] = null;

	$handler->maybe_redirect();

	Assert::same( null, $GLOBALS['cafecore_test_redirect'] );
} );
