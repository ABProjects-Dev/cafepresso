<?php
/**
 * Reservation statuses.
 *
 * Pure data plus a transition table, so the admin buttons and the repository
 * cannot disagree about which moves exist — and so a cancelled booking can never
 * quietly occupy a table again without the owner saying so.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Reservations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status definitions and legal transitions.
 */
final class ReservationStatus {

	const PENDING   = 'pending';
	const CONFIRMED = 'confirmed';
	const SEATED    = 'seated';
	const COMPLETED = 'completed';
	const CANCELLED = 'cancelled';
	const NO_SHOW   = 'no_show';

	/**
	 * Every status.
	 *
	 * @return array<string,array{label:string,color:string,open:bool}>
	 */
	public static function definitions(): array {
		return array(
			self::PENDING   => array(
				'label' => __( 'Awaiting approval', 'cafepresso' ),
				'color' => '#dba617',
				'open'  => true,
			),
			self::CONFIRMED => array(
				'label' => __( 'Confirmed', 'cafepresso' ),
				'color' => '#2271b1',
				'open'  => true,
			),
			self::SEATED    => array(
				'label' => __( 'Seated', 'cafepresso' ),
				'color' => '#00a32a',
				'open'  => true,
			),
			self::COMPLETED => array(
				'label' => __( 'Completed', 'cafepresso' ),
				'color' => '#2c3338',
				'open'  => false,
			),
			self::CANCELLED => array(
				'label' => __( 'Cancelled', 'cafepresso' ),
				'color' => '#b32d2e',
				'open'  => false,
			),
			self::NO_SHOW   => array(
				'label' => __( 'No show', 'cafepresso' ),
				'color' => '#8a2424',
				'open'  => false,
			),
		);
	}

	/**
	 * @return string[]
	 */
	public static function all(): array {
		return array_keys( self::definitions() );
	}

	/**
	 * Accepts any spelling and returns the canonical slug, '' when unknown.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize( string $value ): string {
		$value = strtolower( trim( $value ) );
		$value = (string) preg_replace( '/[\s\-]+/', '_', $value );

		return isset( self::definitions()[ $value ] ) ? $value : '';
	}

	/**
	 * @param string $status Status.
	 * @return string
	 */
	public static function label( string $status ): string {
		$slug = self::normalize( $status );

		if ( '' === $slug ) {
			return $status;
		}

		return (string) self::definitions()[ $slug ]['label'];
	}

	/**
	 * Whether the status still holds a table.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	public static function is_open( string $status ): bool {
		$slug = self::normalize( $status );

		return '' !== $slug && ! empty( self::definitions()[ $slug ]['open'] );
	}

	/**
	 * Whether a move is allowed.
	 *
	 * @param string $from Current status.
	 * @param string $to   Target status.
	 * @return bool
	 */
	public static function can_transition( string $from, string $to ): bool {
		$from = self::normalize( $from );
		$to   = self::normalize( $to );

		if ( '' === $from || '' === $to || $from === $to ) {
			return false;
		}

		$allowed = array(
			self::PENDING   => array( self::CONFIRMED, self::CANCELLED ),
			self::CONFIRMED => array( self::SEATED, self::CANCELLED, self::NO_SHOW ),
			self::SEATED    => array( self::COMPLETED ),
			self::COMPLETED => array(),
			self::CANCELLED => array(),
			// A "no show" guest may still walk in and be seated, but the owner has to
			// say so — that is an explicit, logged decision, not an automatic one.
			self::NO_SHOW   => array( self::SEATED ),
		);

		return in_array( $to, $allowed[ $from ], true );
	}

	/**
	 * Buttons to show for a reservation.
	 *
	 * @param string $from Current status.
	 * @return array<string,string>
	 */
	public static function next_choices( string $from ): array {
		$out = array();

		foreach ( self::all() as $status ) {
			if ( self::can_transition( $from, $status ) ) {
				$out[ $status ] = self::label( $status );
			}
		}

		return $out;
	}
}
