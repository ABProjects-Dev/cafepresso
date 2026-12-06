<?php
/**
 * Option group presets screen.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;
use CafePresso\CafeCore\Helpers\View;
use CafePresso\CafeCore\Products\OptionGroup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create / edit / delete reusable option group presets.
 *
 * Presets are the "template" the owner edits once; products keep a copy, so
 * editing here is always safe.
 */
final class OptionGroupsPage {

	const NONCE = 'cafecore_option_groups';

	/**
	 * @return void
	 */
	public function register(): void {
		// Every callback below starts with a capability check + nonce verification.
		add_action( 'admin_post_cafecore_save_group', array( $this, 'handle_save' ) ); // phpcs:ignore audit verified in handle_save().
		add_action( 'admin_post_cafecore_delete_group', array( $this, 'handle_delete' ) ); // phpcs:ignore audit verified in handle_delete().
		add_action( 'wp_ajax_cafecore_get_preset', array( $this, 'ajax_get_preset' ) ); // phpcs:ignore audit verified in ajax_get_preset().
	}

	/**
	 * Serves one preset to the product editor.
	 *
	 * Returns the group in the canonical shape with a fresh id, so the editor can
	 * append it without knowing the preset storage format.
	 *
	 * @return void
	 */
	public function ajax_get_preset(): void {
		check_ajax_referer( 'cafecore_admin', 'nonce' );

		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_MENU ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cafepresso' ) ), 403 );
		}

		$preset_id = isset( $_POST['preset_id'] ) ? absint( wp_unslash( $_POST['preset_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.

		$group = OptionGroup::from_preset( $preset_id );

		if ( null === $group ) {
			wp_send_json_error( array( 'message' => __( 'This preset could not be loaded.', 'cafepresso' ) ), 404 );
		}

		$group['preset_id'] = $preset_id;

		wp_send_json_success( $group );
	}

	/**
	 * Creates or updates a preset.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		Admin::guard( Capabilities::MANAGE_MENU );
		check_admin_referer( self::NONCE );

		$preset_id = Input::post_int( 'preset_id', 0, PHP_INT_MAX, 0 );

		$result = OptionGroup::save_preset(
			$preset_id,
			array(
				'title'        => Input::post_string( 'group_title' ),
				'selection'    => Input::post_key( 'selection' ),
				'required'     => Input::post_bool( 'required' ),
				'min_selected' => Input::post_int( 'min_selected', 0, 30, 0 ),
				'max_selected' => Input::post_int( 'max_selected', 0, 30, 0 ),
				'options'      => $this->read_options(),
			)
		);

		$args = array( 'page' => 'cafecore-options' );

		if ( is_wp_error( $result ) ) {
			$code                   = (string) $result->get_error_code();
			$args['cafecore_error'] = 'cafecore_missing_title' === $code ? 'title' : ( 'cafecore_no_options' === $code ? 'options' : 'forbidden' );
		} else {
			$args['cafecore_saved'] = '1';
		}

		Admin::finish( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	}

	/**
	 * Reads the option rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read_options(): array {
		$labels  = (array) Input::post_array( 'option_label' );
		$deltas  = (array) Input::post_array( 'option_price' );
		$active  = (array) Input::post_array( 'option_active' );
		$options = array();

		foreach ( $labels as $index => $label ) {
			$label = Sanitizer::text( $label );

			if ( '' === $label ) {
				continue;
			}

			$options[] = array(
				'id'          => Sanitizer::key( 'opt' . ( count( $options ) + 1 ) ),
				'label'       => $label,
				'price_delta' => isset( $deltas[ $index ] ) ? Sanitizer::text( $deltas[ $index ] ) : '0',
				'is_default'  => ( 0 === count( $options ) && (bool) Input::post_int( 'default_index', 0, 999, -1 ) ),
				'is_active'   => isset( $active[ $index ] ) ? Sanitizer::bool( $active[ $index ] ) : false,
			);
		}

		// Honour the default radio which posts its own index.
		$default_index = Input::post_int( 'default_index', -1, 999, -1 );

		foreach ( $options as $position => $option ) {
			$options[ $position ]['is_default'] = ( $position === $default_index );
		}

		return $options;
	}

	/**
	 * Deletes a preset (products keep their copy).
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		Admin::guard( Capabilities::MANAGE_MENU );
		check_admin_referer( self::NONCE );

		$preset_id = Input::post_int( 'preset_id', 0, PHP_INT_MAX, 0 );

		if ( $preset_id > 0 ) {
			$post = get_post( $preset_id );

			if ( $post instanceof \WP_Post && OptionGroup::POST_TYPE === $post->post_type ) {
				wp_delete_post( $preset_id, true );
			}
		}

		Admin::finish(
			add_query_arg( array( 'page' => 'cafecore-options', 'cafecore_saved' => '1' ), admin_url( 'admin.php' ) )
		);
	}

	/**
	 * Turns an error code into a message the owner can act on.
	 *
	 * Error codes travel in the URL, never the raw exception text, so a crafted
	 * link cannot inject arbitrary copy into the admin screen.
	 *
	 * @param string $code Code from the redirect.
	 * @return string
	 */
	private function error_message( string $code ): string {
		switch ( $code ) {
			case 'title':
				return __( 'The option group needs a name.', 'cafepresso' );

			case 'options':
				return __( 'Add at least one option with a label.', 'cafepresso' );

			case 'forbidden':
				return __( 'You are not allowed to edit option groups.', 'cafepresso' );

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

		$edit_id = Input::get_int( 'preset', 0, PHP_INT_MAX, 0 );
		$preset  = null;

		if ( $edit_id > 0 ) {
			$snapshot = OptionGroup::snapshot_from_preset( $edit_id );

			if ( null !== $snapshot ) {
				$preset = array_merge( OptionGroup::empty_group(), $snapshot );
			}
		}

		$presets = array();

		foreach ( OptionGroup::presets() as $post ) {
			$presets[] = array(
				'id'           => (int) $post->ID,
				'title'        => (string) $post->post_title,
				'selection'    => (string) get_post_meta( (int) $post->ID, OptionGroup::META_SELECTION, true ),
				'required'     => (bool) get_post_meta( (int) $post->ID, OptionGroup::META_REQUIRED, true ),
				'options'      => (array) get_post_meta( (int) $post->ID, OptionGroup::META_OPTIONS, true ),
				'edit_url'     => add_query_arg( array( 'page' => 'cafecore-options', 'preset' => (int) $post->ID ), admin_url( 'admin.php' ) ),
			);
		}

		View::output(
			'admin/option-groups.php',
			array(
				'presets'      => $presets,
				'preset'       => $preset,
				'edit_id'      => $edit_id,
				'action_url'   => admin_url( 'admin-post.php' ),
				'selection'    => OptionGroup::selection_choices(),
				'saved'        => '1' === Input::get_key( 'cafecore_saved' ),
				'error'        => $this->error_message( Input::get_key( 'cafecore_error' ) ),
			)
		);
	}
}
