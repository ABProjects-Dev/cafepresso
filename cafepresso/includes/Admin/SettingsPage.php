<?php
/**
 * Settings screens (tabbed).
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin;

use CafePresso\CafeCore\Core\Capabilities;
use CafePresso\CafeCore\Core\Schema;
use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the schema-driven settings form.
 *
 * One option, one nonce, one save path: every tab posts the same option group, so
 * there is no way to bypass validation by editing a hidden field.
 */
final class SettingsPage {

	const GROUP = 'cafecore_settings_group';

	/**
	 * Section shown when no tab is requested.
	 *
	 * @var string
	 */
	private $section;

	/**
	 * Extra sections rendered on the same screen (used by the business screen,
	 * which groups "general" and "contact" together).
	 *
	 * @var string[]
	 */
	private $extra_sections;

	/**
	 * Whether the tab bar is rendered.
	 *
	 * @var bool
	 */
	private $show_tabs;

	/**
	 * @param string   $section        Section key from Schema::tree().
	 * @param string[] $extra_sections Additional sections rendered below it.
	 * @param bool     $show_tabs      Render the tab bar.
	 */
	public function __construct( string $section = 'general', array $extra_sections = array(), bool $show_tabs = true ) {
		$this->section        = $section;
		$this->extra_sections = $extra_sections;
		$this->show_tabs      = $show_tabs;
	}

	/**
	 * Hooks into the Settings API.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_handle_reset' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Handles the "Reset this section" action.
	 *
	 * Runs on admin_init, so it happens before any output and can redirect back to
	 * the tab with a success flag. Requires the capability plus a dedicated nonce.
	 *
	 * @return void
	 */
	public function maybe_handle_reset(): void {
		if ( '1' !== Input::get_key( 'cafecore_reset' ) ) {
			return;
		}

		if ( 'cafecore-settings' !== Input::get_key( 'page' ) ) {
			return;
		}

		Admin::guard( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'cafecore_reset_section' );

		$section = Input::get_key( 'section', 'general' );

		if ( Settings::reset_section( $section ) ) {
			add_settings_error(
				'cafecore_settings',
				'cafecore_section_reset',
				__( 'The section was reset to its defaults.', 'cafepresso' ),
				'updated'
			);
		}

		wp_safe_redirect( $this->tab_url( $section, array( 'cafecore_reset_done' => '1' ) ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'merge_submitted' ),
				'show_in_rest'      => false,
			)
		);

		add_filter( 'pre_update_option_' . Settings::OPTION, array( $this, 'flush_cache_after_save' ), 10, 2 );
	}

	/**
	 * @param mixed $value    New value.
	 * @param mixed $old_value Old value.
	 * @return mixed
	 */
	public function flush_cache_after_save( $value, $old_value ) {
		Settings::flush_cache();
		return $value;
	}

	/**
	 * Renders the current tab.
	 *
	 * @return void
	 */
	public function render(): void {
		Admin::guard( Capabilities::MANAGE_SETTINGS );

		$current  = $this->current_section();
		$sections = Schema::sections();

		$keys = array_merge( array( $current ), $this->extra_sections );
		$groups = array();

		foreach ( $keys as $key ) {
			if ( ! isset( $sections[ $key ] ) ) {
				continue;
			}

			$groups[] = array(
				'key'    => $key,
				'label'  => (string) $sections[ $key ]['label'],
				'fields' => $sections[ $key ]['fields'],
			);
		}

		View::output(
			'admin/settings-page.php',
			array(
				'section'      => $current,
				'sections'     => $sections,
				'groups'       => $groups,
				'show_tabs'    => $this->show_tabs,
				'fields'       => isset( $sections[ $current ]['fields'] ) ? $sections[ $current ]['fields'] : array(),
				'values'       => Settings::all(),
				'group'        => self::GROUP,
				'page_slug'    => 'cafecore-settings',
				'reset_url'    => $this->reset_url( $current ),
				'tab_url'      => array( $this, 'tab_url' ),
				'field_render' => array( $this, 'render_field' ),
			)
		);
	}

	/**
	 * Tab URL for a given section.
	 *
	 * @param string              $section Section key.
	 * @param array<string,string> $extra   Extra query args.
	 * @return string
	 */
	public function tab_url( string $section, array $extra = array() ): string {
		$args = array_merge(
			array(
				'page'    => 'cafecore-settings',
				'section' => $section,
			),
			$extra
		);

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Nonced URL that resets the given section.
	 *
	 * @param string $section Section key.
	 * @return string
	 */
	public function reset_url( string $section ): string {
		return wp_nonce_url(
			$this->tab_url(
				$section,
				array(
					'cafecore_reset' => '1',
				)
			),
			'cafecore_reset_section'
		);
	}

	/**
	 * Current tab from the query string, validated against the schema.
	 *
	 * @return string
	 */
	private function current_section(): string {
		$requested = Input::get_key( 'section' );
		$sections  = Schema::sections();

		if ( '' !== $requested && isset( $sections[ $requested ] ) ) {
			return $requested;
		}

		return isset( $sections[ $this->section ] ) ? $this->section : 'general';
	}

	/**
	 * Renders a single field control. Kept public so the template stays dumb and
	 * every input type lives in one place.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param mixed               $value Current value.
	 * @return void
	 */
	public function render_field( array $field, $value ): void {
		$path = isset( $field['path'] ) ? (string) $field['path'] : '';
		$name = Settings::OPTION . '[' . str_replace( '.', '][', $path ) . ']';
		$id   = 'cafecore-' . str_replace( '.', '-', $path );
		$type = isset( $field['type'] ) ? (string) $field['type'] : 'string';

		switch ( $type ) {
			case 'bool':
				printf(
					'<label class="cafecore-toggle"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> <span>%4$s</span></label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( (bool) $value, true, false ),
					esc_html__( 'Enabled', 'cafepresso' )
				);
				break;

			case 'choice':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( (array) $field['choices'] as $key => $label ) {
					printf(
						'<option value="%s" %s>%s</option>',
						esc_attr( (string) $key ),
						selected( (string) $value, (string) $key, false ),
						esc_html( (string) $label )
					);
				}
				echo '</select>';
				break;

			case 'multi':
				echo '<fieldset class="cafecore-checklist">';
				$selected = is_array( $value ) ? $value : array();
				foreach ( (array) $field['choices'] as $key => $label ) {
					printf(
						'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s /> %4$s</label>',
						esc_attr( $name ),
						esc_attr( (string) $key ),
						checked( in_array( (string) $key, $selected, true ), true, false ),
						esc_html( (string) $label )
					);
				}
				echo '</fieldset>';
				break;

			case 'int':
			case 'float':
				printf(
					'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$s" step="%4$s" %5$s %6$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) ( is_numeric( $value ) ? $value : 0 ) ),
					esc_attr( 'float' === $type && isset( $field['step'] ) ? (string) $field['step'] : '1' ),
					isset( $field['min'] ) ? 'min="' . esc_attr( (string) $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? 'max="' . esc_attr( (string) $field['max'] ) . '"' : ''
				);
				break;

			case 'text':
				printf(
					'<textarea id="%1$s" name="%2$s" rows="3" class="large-text">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value )
				);
				break;

			case 'secret':
				$stored = (string) $value;
				$mask   = '' === $stored ? '' : '••••••' . substr( $stored, -4 );
				printf(
					'<input type="password" class="regular-text" id="%1$s" name="%2$s" value="" autocomplete="new-password" placeholder="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $mask )
				);
				echo '<p class="description">' . esc_html__( 'Leave empty to keep the stored value.', 'cafepresso' ) . '</p>';
				break;

			case 'attachment':
				$attachment_id  = (int) $value;
				$preview        = $attachment_id > 0 ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
				echo '<div class="cafecore-media" data-target="' . esc_attr( $id ) . '">';
				printf(
					'<input type="hidden" id="%1$s" name="%2$s" value="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $attachment_id )
				);
				printf(
					'<div class="cafecore-media__preview">%s</div>',
					$preview ? '<img src="' . esc_url( $preview ) . '" alt="" />' : ''
				);
				echo '<button type="button" class="button cafecore-media__select">' . esc_html__( 'Choose image', 'cafepresso' ) . '</button> ';
				echo '<button type="button" class="button-link cafecore-media__clear">' . esc_html__( 'Remove', 'cafepresso' ) . '</button>';
				echo '</div>';
				break;

			case 'weekly_hours':
				$this->render_week( $field, is_array( $value ) ? $value : array() );
				break;

			case 'color':
				printf(
					'<input type="color" id="%1$s" name="%2$s" value="%3$s" /> <code>%3$s</code>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;

			case 'email':
				printf(
					'<input type="email" class="regular-text" id="%1$s" name="%2$s" value="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;

			case 'url':
				printf(
					'<input type="url" class="regular-text" id="%1$s" name="%2$s" value="%3$s" dir="ltr" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;

			case 'phone':
			case 'whatsapp':
				printf(
					'<input type="tel" class="regular-text" id="%1$s" name="%2$s" value="%3$s" dir="ltr" placeholder="09xxxxxxxxx" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;

			case 'string':
			default:
				printf(
					'<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;
		}

		if ( ! empty( $field['help'] ) ) {
			echo '<p class="description">' . esc_html( (string) $field['help'] ) . '</p>';
		}
	}

	/**
	 * Weekly opening hours table.
	 *
	 * @param array<string,mixed>              $field Field definition.
	 * @param array<string,array<string,mixed>> $week  Current week.
	 * @return void
	 */
	private function render_week( array $field, array $week ): void {
		$path = isset( $field['path'] ) ? (string) $field['path'] : 'hours.weekly';
		$base = Settings::OPTION . '[' . str_replace( '.', '][', $path ) . ']';
		$days = Schema::weekday_choices();

		echo '<table class="widefat cafecore-week"><thead><tr>';
		echo '<th>' . esc_html__( 'Day', 'cafepresso' ) . '</th>';
		echo '<th>' . esc_html__( 'Closed', 'cafepresso' ) . '</th>';
		echo '<th>' . esc_html__( 'Opens', 'cafepresso' ) . '</th>';
		echo '<th>' . esc_html__( 'Closes', 'cafepresso' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $days as $key => $label ) {
			$row    = isset( $week[ $key ] ) ? (array) $week[ $key ] : array();
			$closed = ! empty( $row['closed'] );
			$open   = isset( $row['open'] ) ? (string) $row['open'] : '08:00';
			$close  = isset( $row['close'] ) ? (string) $row['close'] : '22:00';

			echo '<tr>';
			echo '<th scope="row">' . esc_html( $label ) . '</th>';
			printf(
				'<td><input type="checkbox" name="%1$s[%2$s][closed]" value="1" %3$s /></td>',
				esc_attr( $base ),
				esc_attr( $key ),
				checked( $closed, true, false )
			);
			printf(
				'<td><input type="time" name="%1$s[%2$s][open]" value="%3$s" /></td>',
				esc_attr( $base ),
				esc_attr( $key ),
				esc_attr( $open )
			);
			printf(
				'<td><input type="time" name="%1$s[%2$s][close]" value="%3$s" /></td>',
				esc_attr( $base ),
				esc_attr( $key ),
				esc_attr( $close )
			);
			echo '</tr>';
		}

		echo '</tbody></table>';
	}
}
