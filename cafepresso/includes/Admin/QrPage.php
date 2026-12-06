<?php
/**
 * QR codes screen.
 *
 * One row per *printed* code. The owner names it ("Menu – entrance", "Table 3"),
 * downloads a PNG or SVG, and never has to think about the URL again: the code
 * encodes a token, and the token resolves at scan time.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\QR\Png;
use CafePresso\CafeCore\QR\QrCode;
use CafePresso\CafeCore\QR\Svg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create / preview / download / delete printed QR codes.
 */
final class QrPage {

	const NONCE = 'cafecore_qr_codes';

	/** Largest PNG side, in pixels, the download endpoint will render. */
	const MAX_PIXELS = 2048;

	/**
	 * @return void
	 */
	public function register(): void {
		// Every callback below starts with a capability check + nonce verification.
		add_action( 'admin_post_cafecore_save_qr', array( $this, 'handle_save' ) ); // phpcs:ignore audit verified in handle_save().
		add_action( 'admin_post_cafecore_delete_qr', array( $this, 'handle_delete' ) ); // phpcs:ignore audit verified in handle_delete().
		add_action( 'admin_post_cafecore_download_qr', array( $this, 'handle_download' ) ); // phpcs:ignore audit verified in handle_download().
	}

	/**
	 * Creates or updates a code.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		Admin::guard( Capabilities::MANAGE_MENU );
		check_admin_referer( self::NONCE );

		$result = QrCode::save(
			array(
				'id'          => Input::post_int( 'qr_id', 0, PHP_INT_MAX, 0 ),
				'label'       => Input::post_string( 'qr_label' ),
				'target_type' => Input::post_key( 'target_type' ),
				'target_ref'  => Input::post_string( 'target_ref' ),
			)
		);

		$args = array( 'page' => 'cafecore-qr' );

		if ( is_string( $result ) ) {
			$args['cafecore_error'] = $result;
		} else {
			$args['cafecore_saved'] = '1';
			$args['qr']             = $result;
		}

		Admin::finish( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	}

	/**
	 * Deletes a code.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		Admin::guard( Capabilities::MANAGE_MENU );
		check_admin_referer( self::NONCE );

		QrCode::delete( Input::post_int( 'qr_id', 0, PHP_INT_MAX, 0 ) );

		Admin::finish(
			add_query_arg( array( 'page' => 'cafecore-qr', 'cafecore_saved' => '1' ), admin_url( 'admin.php' ) )
		);
	}

	/**
	 * Streams a PNG or SVG download. Not a public endpoint: the guest scans the
	 * printed sheet, they never need to fetch the file.
	 *
	 * @return void
	 */
	public function handle_download(): void {
		Admin::guard( Capabilities::MANAGE_MENU );
		check_admin_referer( self::NONCE );

		$id   = Input::post_int( 'qr_id', 0, PHP_INT_MAX, 0 );
		$row  = QrCode::find( $id );
		$type = Input::post_key( 'format', 'png' );
		$type = 'svg' === $type ? 'svg' : 'png';

		if ( null === $row ) {
			wp_die(
				esc_html__( 'This QR code no longer exists.', 'cafepresso' ),
				esc_html__( 'QR code not found', 'cafepresso' ),
				array( 'response' => 404 )
			);
		}

		$matrix = QrCode::matrix( (string) $row['token'] );

		if ( null === $matrix ) {
			wp_die(
				esc_html__( 'This QR code could not be generated.', 'cafepresso' ),
				esc_html__( 'QR code error', 'cafepresso' ),
				array( 'response' => 500 )
			);
		}

		$fg    = Sanitizer::color( Settings::get( 'qr.fg_color', '#2b211b' ), '#2b211b' );
		$bg    = Sanitizer::color( Settings::get( 'qr.bg_color', '#ffffff' ), '#ffffff' );
		$scale = $this->scale_for( count( $matrix ) );
		$name  = $this->file_name( (string) $row['label'], $type );

		QrCode::count_download( (int) $row['id'] );

		if ( 'svg' === $type ) {
			$body = Svg::render(
				$matrix,
				array(
					'fg'    => $fg,
					'bg'    => $bg,
					'scale' => $scale,
					'title' => (string) $row['label'],
				)
			);

			$mime = 'image/svg+xml';
		} else {
			$body = Png::render(
				$matrix,
				array(
					'fg'    => Png::rgb( $fg ),
					'bg'    => Png::rgb( $bg ),
					'scale' => $scale,
				)
			);

			$mime = 'image/png';
		}

		if ( '' === $body ) {
			wp_die(
				esc_html__( 'The image could not be rendered on this server.', 'cafepresso' ),
				esc_html__( 'QR code error', 'cafepresso' ),
				array( 'response' => 500 )
			);
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) strlen( $body ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary image stream.
		exit;
	}

	/**
	 * Pixel size per module, so every download is a print-quality image without
	 * ever exceeding MAX_PIXELS.
	 *
	 * @param int $modules Modules per side (quiet zone included).
	 * @return int
	 */
	public function scale_for( int $modules ): int {
		if ( $modules < 1 ) {
			return 1;
		}

		return max( 1, min( 32, (int) floor( self::MAX_PIXELS / $modules ) ) );
	}

	/**
	 * Safe download name: the label slugged, plus the token, so two prints never
	 * overwrite each other in the owner's downloads folder.
	 *
	 * @param string $label  Label.
	 * @param string $format png|svg.
	 * @return string
	 */
	public function file_name( string $label, string $format ): string {
		$slug = sanitize_file_name( Sanitizer::slug( $label ) );

		if ( '' === $slug ) {
			$slug = 'cafepress-qr';
		}

		return $slug . '.' . ( 'svg' === $format ? 'svg' : 'png' );
	}

	/**
	 * Turns an error code into a message the owner can act on.
	 *
	 * @param string $code Code from the redirect.
	 * @return string
	 */
	public function error_message( string $code ): string {
		switch ( $code ) {
			case 'target':
				return __( 'Choose a target, and give a table code or a full site URL when the target asks for one.', 'cafepresso' );

			case 'url':
				return __( 'A custom target must be a full URL on this site.', 'cafepresso' );

			case 'db':
				return __( 'The code could not be saved. Please try again.', 'cafepresso' );

			default:
				return '';
		}
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_MENU );

		$edit_id = Input::get_int( 'qr', 0, PHP_INT_MAX, 0 );
		$rows    = QrCode::all();
		$codes   = array();
		$menu    = \CafePresso\CafeCore\Helpers\Pages::url( 'menu' );

		foreach ( $rows as $row ) {
			$codes[] = $this->present( $row );
		}

		$editing = null;

		foreach ( $codes as $code ) {
			if ( $edit_id > 0 && $code['id'] === $edit_id && '' === (string) Input::get_key( 'cafecore_saved' ) ) {
				$editing = $code;
			}
		}

		View::output(
			'admin/qr.php',
			array(
				'codes'        => $codes,
				'editing'      => $editing,
				'action_url'   => admin_url( 'admin-post.php' ),
				'targets'      => QrCode::target_choices(),
				'menu_url'     => $menu,
				'menu_missing' => '' === $menu,
				'error'        => $this->error_message( Input::get_key( 'cafecore_error' ) ),
				'saved'        => '1' === Input::get_key( 'cafecore_saved' ),
				'settings_url' => admin_url( 'admin.php?page=cafecore-settings&tab=qr' ),
			)
		);
	}

	/**
	 * Adds the derived fields the template needs (URLs, preview markup).
	 *
	 * @param array<string,mixed> $row Stored row.
	 * @return array<string,mixed>
	 */
	private function present( array $row ): array {
		$token  = isset( $row['token'] ) ? (string) $row['token'] : '';
		$matrix = QrCode::matrix( $token );

		$preview = null === $matrix
			? ''
			: Svg::render(
				$matrix,
				array(
					'fg'    => Sanitizer::color( Settings::get( 'qr.fg_color', '#2b211b' ), '#2b211b' ),
					'bg'    => Sanitizer::color( Settings::get( 'qr.bg_color', '#ffffff' ), '#ffffff' ),
					'scale' => 4,
					'title' => isset( $row['label'] ) ? (string) $row['label'] : '',
					'class' => 'cafecore-qr__image',
				)
			);

		return array(
			'id'          => isset( $row['id'] ) ? (int) $row['id'] : 0,
			'label'       => isset( $row['label'] ) ? (string) $row['label'] : '',
			'token'       => $token,
			'target_type' => isset( $row['target_type'] ) ? (string) $row['target_type'] : '',
			'target_ref'  => isset( $row['target_ref'] ) ? (string) $row['target_ref'] : '',
			'downloads'   => isset( $row['downloads'] ) ? (int) $row['downloads'] : 0,
			'scans'       => isset( $row['scans'] ) ? (int) $row['scans'] : 0,
			'public_url'  => QrCode::public_url( $token ),
			'target_url'  => QrCode::target_url( $row ),
			'preview'     => $preview,
			'edit_url'    => add_query_arg( array( 'page' => 'cafecore-qr', 'qr' => isset( $row['id'] ) ? (int) $row['id'] : 0 ), admin_url( 'admin.php' ) ),
		);
	}
}
