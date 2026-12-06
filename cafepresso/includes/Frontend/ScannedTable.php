<?php
/**
 * The table a guest arrived with.
 *
 * A table QR opens the menu with `?table=<code>`. The menu passes it on to the
 * checkout, the checkout fills in the table field, and the booking form picks
 * the table in its picker — so the sticker on the table is what ties an order or
 * a reservation to it. A code that is not an active table is ignored: a stale
 * sticker or a hand-edited URL must never invent a table.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Frontend;

use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Reservations\TableRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads `?table=` and resolves it against the active tables.
 */
final class ScannedTable {

	/** Query argument a table QR leaves on the URL. */
	const QUERY_VAR = 'table';

	/**
	 * The active table the guest scanned, null when there is none.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function current(): ?array {
		$code = Input::get_key( self::QUERY_VAR, '' );

		if ( '' === $code ) {
			return null;
		}

		return TableRepository::by_code( $code, true );
	}

	/**
	 * The scanned table's code, '' when there is none.
	 *
	 * @return string
	 */
	public static function code(): string {
		$table = self::current();

		return null === $table ? '' : (string) $table['code'];
	}
}
