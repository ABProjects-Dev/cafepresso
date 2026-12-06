<?php
/**
 * Checkout form input, validated before anything is created.
 *
 * Kept separate from the WooCommerce order factory on purpose: the rules about
 * what a valid order looks like (a name, a reachable phone number, a service type
 * the owner still offers, a note nobody can smuggle HTML into) are business rules,
 * not shop plumbing. They are unit-tested without WooCommerce; the factory only
 * does the part that needs a shop.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Orders;

use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\Str;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and normalises the checkout submission.
 */
final class CheckoutRequest {

	/** Longest accepted guest name. */
	const MAX_NAME = 80;

	/** Longest accepted note. */
	const MAX_NOTE = 500;

	/** Longest accepted address line. */
	const MAX_ADDRESS = 240;

	/**
	 * Field list used by both the form and the validator, so a field can never be
	 * required by the template and unknown to the server.
	 *
	 * @return array<string,string>
	 */
	public static function fields(): array {
		return array(
			'name'    => __( 'Your name', 'cafepresso' ),
			'phone'   => __( 'Phone number', 'cafepresso' ),
			'email'   => __( 'Email (optional)', 'cafepresso' ),
			'address' => __( 'Delivery address', 'cafepresso' ),
			'note'    => __( 'Note for the kitchen (optional)', 'cafepresso' ),
			'table'   => __( 'Table number', 'cafepresso' ),
		);
	}

	/**
	 * Validates raw input.
	 *
	 * Delivery needs an address; dine-in may carry a table number; nobody needs an
	 * email, but an invalid one that was typed anyway is an error rather than a
	 * silently dropped value.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @param string              $service Service type (already sanitized).
	 * @return array{ok:bool,code:string,message:string,errors:array<string,string>,data:array<string,string>}
	 */
	public static function validate( array $input, string $service ): array {
		$service = ServiceType::sanitize( $service );

		// These are stored values, not labels, so the cap is a hard one: no
		// ellipsis is appended. A table code cut to twenty characters and then
		// given a "…" no longer matched the sticker on the table, and a name
		// that is one character over the documented limit is not what the owner
		// was told the limit was.
		$data = array(
			'name'    => Str::limit( Sanitizer::text( isset( $input['name'] ) ? $input['name'] : '' ), self::MAX_NAME, '' ),
			'phone'   => Sanitizer::phone( isset( $input['phone'] ) ? $input['phone'] : '' ),
			'email'   => Sanitizer::email( isset( $input['email'] ) ? $input['email'] : '' ),
			'address' => Str::limit( Sanitizer::text( isset( $input['address'] ) ? $input['address'] : '' ), self::MAX_ADDRESS, '' ),
			'note'    => Str::limit( Sanitizer::textarea( isset( $input['note'] ) ? $input['note'] : '' ), self::MAX_NOTE, '' ),
			'table'   => Str::limit( Sanitizer::text( isset( $input['table'] ) ? $input['table'] : '' ), 20, '' ),
		);

		$errors = array();

		if ( '' === $data['name'] ) {
			$errors['name'] = __( 'Please tell us your name.', 'cafepresso' );
		}

		if ( '' === $data['phone'] ) {
			$errors['phone'] = __( 'Please enter a phone number we can call.', 'cafepresso' );
		}

		$raw_email = isset( $input['email'] ) && is_scalar( $input['email'] ) ? trim( (string) $input['email'] ) : '';

		if ( '' !== $raw_email && '' === $data['email'] ) {
			$errors['email'] = __( 'That email address does not look right.', 'cafepresso' );
		}

		if ( ServiceType::DELIVERY === $service && '' === $data['address'] ) {
			$errors['address'] = __( 'We need an address to deliver to.', 'cafepresso' );
		}

		if ( $errors ) {
			return array(
				'ok'      => false,
				'code'    => 'validation',
				'message' => (string) reset( $errors ),
				'errors'  => $errors,
				'data'    => $data,
			);
		}

		return array(
			'ok'      => true,
			'code'    => '',
			'message' => '',
			'errors'  => array(),
			'data'    => $data,
		);
	}

	/**
	 * One-line description of where the order is going, for the admin list and
	 * the invoice.
	 *
	 * @param array<string,string> $data Validated data.
	 * @param string               $service Service type.
	 * @return string
	 */
	public static function destination( array $data, string $service ): string {
		if ( ServiceType::DELIVERY === $service ) {
			return (string) ( isset( $data['address'] ) ? $data['address'] : '' );
		}

		if ( ServiceType::DINE_IN === $service ) {
			$table = isset( $data['table'] ) ? (string) $data['table'] : '';

			return '' !== $table
				/* translators: %s: table number. */
				? sprintf( __( 'Table %s', 'cafepresso' ), $table )
				: __( 'At the table', 'cafepresso' );
		}

		return __( 'At the counter', 'cafepresso' );
	}
}
