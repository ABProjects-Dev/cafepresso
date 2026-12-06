<?php
/**
 * Settings schema.
 *
 * Single source of truth for: default values, types, allowed values and the
 * sanitizer used on save. The admin UI is generated from this array, which is why
 * every field here carries a label and a help text.
 *
 * Field definition keys:
 *   type     string|text|html|int|float|bool|choice|multi|email|url|phone|whatsapp|color|time|attachment|map
 *   default  mixed
 *   label    translated label
 *   help     optional translated help text
 *   choices  array<string,string> for choice/multi
 *   min/max  int range for type=int
 *   step     number step for type=float
 *   cap      capability required (defaults to cafecore_manage_settings)
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Core;

use CafePress\CafeCore\Helpers\Arr;
use CafePress\CafeCore\Helpers\Numbers;
use CafePress\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declares, validates and sanitizes the settings tree.
 */
final class Schema {

	const NUMERAL_SYSTEMS = array( 'latin', 'persian' );
	const DATE_FORMATS    = array( 'jalali', 'gregorian' );
	const CURRENCY_MODES  = array( 'auto', 'toman', 'rial' );

	/**
	 * The schema tree.
	 *
	 * @return array<string,mixed>
	 */
	public static function tree(): array {
		$tree = array(
			'general'       => array(
				'label'  => __( 'General', 'cafe-core' ),
				'fields' => array(
					'business_name'           => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Cafe name', 'cafe-core' ),
					),
					'tagline'                 => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Tagline', 'cafe-core' ),
						'help'    => __( 'Shown under the logo and in the footer.', 'cafe-core' ),
					),
					'logo_id'                 => array(
						'type'    => 'attachment',
						'default' => 0,
						'label'   => __( 'Logo', 'cafe-core' ),
						'help'    => __( 'Used by the menu page and the QR codes. Leave empty to use the site logo.', 'cafe-core' ),
					),
					'favicon_id'              => array(
						'type'    => 'attachment',
						'default' => 0,
						'label'   => __( 'Favicon', 'cafe-core' ),
					),
					'gallery'                 => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Gallery photos', 'cafe-core' ),
						'help'    => __( 'Comma-separated image ids. The media picker fills this in; the gallery page shows whatever is here.', 'cafe-core' ),
					),
					'currency_mode'           => array(
						'type'    => 'choice',
						'default' => 'auto',
						'label'   => __( 'Currency display', 'cafe-core' ),
						'choices' => array(
							'auto'   => __( 'Follow WooCommerce / site locale', 'cafe-core' ),
							'toman'  => __( 'Toman (تومان)', 'cafe-core' ),
							'rial'   => __( 'Rial (ریال)', 'cafe-core' ),
						),
						'help'    => __( 'Display only. Stored prices are never converted.', 'cafe-core' ),
					),
					'numeral_system'          => array(
						'type'    => 'choice',
						'default' => 'latin',
						'label'   => __( 'Numerals', 'cafe-core' ),
						'choices' => array(
							'latin'   => __( 'Latin (1, 2, 3)', 'cafe-core' ),
							'persian' => __( 'Persian (۱, ۲, ۳)', 'cafe-core' ),
						),
						'help'    => __( 'Affects display only; forms always accept Latin digits too.', 'cafe-core' ),
					),
					'date_format'             => array(
						'type'    => 'choice',
						'default' => 'jalali',
						'label'   => __( 'Date format', 'cafe-core' ),
						'choices' => array(
							'jalali'    => __( 'Jalali (Persian)', 'cafe-core' ),
							'gregorian' => __( 'Gregorian', 'cafe-core' ),
						),
					),
					'admin_rtl'               => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Right-to-left admin', 'cafe-core' ),
						'help'    => __( 'Force RTL layout on CafePress admin screens regardless of the site language.', 'cafe-core' ),
					),
					'delete_data_on_uninstall' => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Delete all data on uninstall', 'cafe-core' ),
						'help'    => __( 'When enabled, removing the plugin deletes menu items, tables, reservations and settings. Irreversible.', 'cafe-core' ),
					),
					'debug_mode'              => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Debug mode', 'cafe-core' ),
						'help'    => __( 'Logs integration errors to the PHP error log. Never logs credentials.', 'cafe-core' ),
					),
				),
			),
			'contact'       => array(
				'label'  => __( 'Contact details', 'cafe-core' ),
				'fields' => array(
					'phone'      => array(
						'type'    => 'phone',
						'default' => '',
						'label'   => __( 'Phone', 'cafe-core' ),
					),
					'whatsapp'   => array(
						'type'    => 'whatsapp',
						'default' => '',
						'label'   => __( 'WhatsApp number', 'cafe-core' ),
						'help'    => __( 'International format is created automatically from a national Iranian number.', 'cafe-core' ),
					),
					'email'      => array(
						'type'    => 'email',
						'default' => '',
						'label'   => __( 'Public email', 'cafe-core' ),
					),
					'address'    => array(
						'type'    => 'text',
						'default' => '',
						'label'   => __( 'Address', 'cafe-core' ),
					),
					'map_lat'    => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Latitude', 'cafe-core' ),
						'help'    => __( 'Used for the map link and structured data. Optional.', 'cafe-core' ),
					),
					'map_lng'    => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Longitude', 'cafe-core' ),
					),
					'map_url'    => array(
						'type'    => 'url',
						'default' => '',
						'label'   => __( 'Map link', 'cafe-core' ),
						'help'    => __( 'Any public map URL (Neshan, Google Maps, Balad…). Opened in a new tab.', 'cafe-core' ),
					),
					'social'     => array(
						'label'  => __( 'Social networks', 'cafe-core' ),
						'fields' => array(
							'instagram'   => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'Instagram', 'cafe-core' ),
							),
							'telegram'    => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'Telegram', 'cafe-core' ),
							),
							'whatsapp'    => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'WhatsApp channel link', 'cafe-core' ),
							),
							'x'           => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'X (Twitter)', 'cafe-core' ),
							),
							'youtube'     => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'YouTube', 'cafe-core' ),
							),
							'tiktok'      => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'TikTok', 'cafe-core' ),
							),
							'tripadvisor' => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'Tripadvisor', 'cafe-core' ),
							),
						),
					),
				),
			),
			'hours'         => array(
				'label'  => __( 'Opening hours', 'cafe-core' ),
				'fields' => array(
					'weekly'              => array(
						'type'    => 'weekly_hours',
						'default' => self::default_week(),
						'label'   => __( 'Weekly hours', 'cafe-core' ),
					),
					'slot_resolution'     => array(
						'type'    => 'int',
						'default' => 30,
						'min'     => 5,
						'max'     => 120,
						'label'   => __( 'Reservation slot length (minutes)', 'cafe-core' ),
						'help'    => __( 'Also rounded to 5-minute steps.', 'cafe-core' ),
					),
					'last_reservation'    => array(
						'type'    => 'int',
						'default' => 30,
						'min'     => 0,
						'max'     => 240,
						'label'   => __( 'Stop taking reservations (minutes before closing)', 'cafe-core' ),
					),
				),
			),
			'menu'          => array(
				'label'  => __( 'Digital menu', 'cafe-core' ),
				'fields' => array(
					'page_id'            => array(
						'type'    => 'int',
						'default' => 0,
						'min'     => 0,
						'max'     => PHP_INT_MAX,
						'label'   => __( 'Menu page', 'cafe-core' ),
						'help'    => __( 'Created automatically on activation.', 'cafe-core' ),
					),
					'per_page'           => array(
						'type'    => 'int',
						'default' => 24,
						'min'     => 4,
						'max'     => 96,
						'label'   => __( 'Products per page', 'cafe-core' ),
					),
					'layout'             => array(
						'type'    => 'choice',
						'default' => 'grid',
						'label'   => __( 'Layout', 'cafe-core' ),
						'choices' => array(
							'grid' => __( 'Grid', 'cafe-core' ),
							'list' => __( 'List', 'cafe-core' ),
						),
					),
					'default_sort'       => array(
						'type'    => 'choice',
						'default' => 'menu_order',
						'label'   => __( 'Default sort', 'cafe-core' ),
						'choices' => array(
							'menu_order' => __( 'Recommended order', 'cafe-core' ),
							'newest'     => __( 'Newest first', 'cafe-core' ),
							'price_asc'  => __( 'Price: low to high', 'cafe-core' ),
							'price_desc' => __( 'Price: high to low', 'cafe-core' ),
							'popular'    => __( 'Most popular', 'cafe-core' ),
						),
					),
					'show_out_of_stock'  => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Show out-of-stock items', 'cafe-core' ),
					),
					'show_search'        => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Show search box', 'cafe-core' ),
					),
					'show_category_bar'  => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Show category bar', 'cafe-core' ),
					),
					'enable_ordering'    => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Allow online ordering', 'cafe-core' ),
						'help'    => __( 'Requires WooCommerce. Without it the buttons are hidden automatically.', 'cafe-core' ),
					),
					'enable_whatsapp'    => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Enable WhatsApp ordering button', 'cafe-core' ),
					),
				),
			),
			'qr'            => array(
				'label'  => __( 'QR codes', 'cafe-core' ),
				'fields' => array(
					'fg_color'      => array(
						'type'    => 'color',
						'default' => '#2B211B',
						'label'   => __( 'Foreground', 'cafe-core' ),
					),
					'bg_color'      => array(
						'type'    => 'color',
						'default' => '#FFFFFF',
						'label'   => __( 'Background', 'cafe-core' ),
					),
					'error_level'   => array(
						'type'    => 'choice',
						'default' => 'M',
						'label'   => __( 'Error correction', 'cafe-core' ),
						'choices' => array(
							'L' => __( 'Low (7%)', 'cafe-core' ),
							'M' => __( 'Medium (15%)', 'cafe-core' ),
							'Q' => __( 'Quartile (25%)', 'cafe-core' ),
							'H' => __( 'High (30%)', 'cafe-core' ),
						),
					),
					'logo_in_qr'    => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Place the logo in the middle', 'cafe-core' ),
						'help'    => __( 'Requires the High error correction level to stay scannable.', 'cafe-core' ),
					),
					'caption'       => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Caption under the QR code', 'cafe-core' ),
					),
				),
			),
			'reservations'  => array(
				'label'  => __( 'Reservations', 'cafe-core' ),
				'fields' => array(
					'enabled'            => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Enable table reservations', 'cafe-core' ),
					),
					'max_party_size'     => array(
						'type'    => 'int',
						'default' => 10,
						'min'     => 1,
						'max'     => 50,
						'label'   => __( 'Maximum party size', 'cafe-core' ),
					),
					'min_notice_minutes' => array(
						'type'    => 'int',
						'default' => 60,
						'min'     => 0,
						'max'     => 10080,
						'label'   => __( 'Minimum notice (minutes)', 'cafe-core' ),
					),
					'max_days_ahead'     => array(
						'type'    => 'int',
						'default' => 30,
						'min'     => 1,
						'max'     => 365,
						'label'   => __( 'Bookable window (days)', 'cafe-core' ),
					),
					'require_approval'   => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Manually approve new reservations', 'cafe-core' ),
					),
					'allow_table_choice' => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Let guests choose a table', 'cafe-core' ),
					),
					'daily_capacity'     => array(
						'type'    => 'int',
						'default' => 60,
						'min'     => 0,
						'max'     => 1000,
						'label'   => __( 'Guests per slot (capacity)', 'cafe-core' ),
						'help'    => __( 'Total seats available in each time slot. 0 disables the cap.', 'cafe-core' ),
					),
					'turn_minutes'       => array(
						'type'    => 'int',
						'default' => 90,
						'min'     => 15,
						'max'     => 480,
						'label'   => __( 'Table turn time (minutes)', 'cafe-core' ),
					),
					'closed_weekdays'    => array(
						'type'    => 'multi',
						'default' => array(),
						'label'   => __( 'Days with no reservations', 'cafe-core' ),
						'choices' => self::weekday_choices(),
					),
					'form_rate_limit'    => array(
						'type'    => 'int',
						'default' => 5,
						'min'     => 1,
						'max'     => 60,
						'label'   => __( 'Reservations per hour per phone number', 'cafe-core' ),
					),
				),
			),
			'orders'        => array(
				'label'  => __( 'Orders', 'cafe-core' ),
				'fields' => array(
					'enabled'           => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Enable ordering', 'cafe-core' ),
						'help'    => __( 'Requires WooCommerce to be active.', 'cafe-core' ),
					),
					'service_dine_in'   => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Dine-in', 'cafe-core' ),
					),
					'service_pickup'    => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Pickup / takeaway', 'cafe-core' ),
					),
					'service_delivery'  => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Delivery', 'cafe-core' ),
					),
					'delivery_fee'      => array(
						'type'    => 'float',
						'default' => 0.0,
						'min'     => 0.0,
						'max'     => 100000000.0,
						'step'    => 1000,
						'label'   => __( 'Delivery fee', 'cafe-core' ),
					),
					'min_order'         => array(
						'type'    => 'float',
						'default' => 0.0,
						'min'     => 0.0,
						'max'     => 100000000.0,
						'step'    => 1000,
						'label'   => __( 'Minimum order', 'cafe-core' ),
					),
					'prep_buffer'       => array(
						'type'    => 'int',
						'default' => 10,
						'min'     => 0,
						'max'     => 180,
						'label'   => __( 'Extra preparation buffer (minutes)', 'cafe-core' ),
					),
					'invoice_footer'    => array(
						'type'    => 'text',
						'default' => '',
						'label'   => __( 'Invoice footer note', 'cafe-core' ),
					),
					'thank_you_note'    => array(
						'type'    => 'text',
						'default' => '',
						'label'   => __( 'Thank-you message', 'cafe-core' ),
						'help'    => __( 'Shown on the order confirmation page.', 'cafe-core' ),
					),
				),
			),
			'notifications' => array(
				'label'  => __( 'Notifications', 'cafe-core' ),
				'fields' => array(
					'channels'          => array(
						'type'    => 'multi',
						'default' => array( 'admin', 'email' ),
						'label'   => __( 'Enabled channels', 'cafe-core' ),
						'choices' => array(
							'admin'    => __( 'Admin notice', 'cafe-core' ),
							'email'    => __( 'Email', 'cafe-core' ),
							'sms'      => __( 'SMS', 'cafe-core' ),
							'whatsapp' => __( 'WhatsApp link', 'cafe-core' ),
						),
					),
					'events'            => array(
						'type'    => 'multi',
						'default' => array( 'order_new', 'reservation_new', 'reservation_confirmed', 'reservation_cancelled', 'contact_message' ),
						'label'   => __( 'Events', 'cafe-core' ),
						'choices' => array(
							'order_new'             => __( 'New order', 'cafe-core' ),
							'order_status'          => __( 'Order status changed', 'cafe-core' ),
							'reservation_new'       => __( 'New reservation', 'cafe-core' ),
							'reservation_confirmed' => __( 'Reservation confirmed', 'cafe-core' ),
							'reservation_cancelled' => __( 'Reservation cancelled', 'cafe-core' ),
							'contact_message'       => __( 'Contact message', 'cafe-core' ),
						),
					),
					'admin_recipients'  => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Admin email recipients', 'cafe-core' ),
						'help'    => __( 'Comma separated. Defaults to the site admin email.', 'cafe-core' ),
					),
					'from_name'         => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Email sender name', 'cafe-core' ),
					),
					'from_email'        => array(
						'type'    => 'email',
						'default' => '',
						'label'   => __( 'Email sender address', 'cafe-core' ),
						'help'    => __( 'Must belong to the site domain to avoid SPF failures.', 'cafe-core' ),
					),
					'sms_provider'      => array(
						'type'    => 'choice',
						'default' => 'none',
						'label'   => __( 'SMS provider', 'cafe-core' ),
						'choices' => array(
							'none'         => __( 'None', 'cafe-core' ),
							'kavenegar'    => __( 'Kavenegar', 'cafe-core' ),
							'ghasedak'     => __( 'Ghasedak', 'cafe-core' ),
							'mellipayamak' => __( 'MelliPayamak', 'cafe-core' ),
						),
					),
					'sms_api_key'       => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'SMS API key', 'cafe-core' ),
						'help'    => __( 'Stored in the database, masked in the interface and never written to logs.', 'cafe-core' ),
					),
					'sms_sender'        => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'SMS sender line', 'cafe-core' ),
					),
					'whatsapp_auto'     => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Send WhatsApp messages automatically', 'cafe-core' ),
						'help'    => __( 'Requires a WhatsApp Business Cloud API token and an approved template. Disabled means link mode only.', 'cafe-core' ),
					),
					'whatsapp_token'    => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'WhatsApp API token', 'cafe-core' ),
					),
					'whatsapp_phone_id' => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'WhatsApp phone number id', 'cafe-core' ),
					),
				),
			),
			'advanced'      => array(
				'label'  => __( 'Advanced', 'cafe-core' ),
				'fields' => array(
					'contact_rate_limit'  => array(
						'type'    => 'int',
						'default' => 20,
						'min'     => 1,
						'max'     => 200,
						'label'   => __( 'Contact form submissions per hour per IP', 'cafe-core' ),
					),
					'recaptcha_site_key'  => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'reCAPTCHA v3 site key', 'cafe-core' ),
						'help'    => __( 'Optional. When empty, the built-in honeypot and time trap are used instead.', 'cafe-core' ),
					),
					'recaptcha_secret'    => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'reCAPTCHA v3 secret key', 'cafe-core' ),
					),
					'delete_orphans'      => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Remove orphaned option groups on save', 'cafe-core' ),
					),
				),
			),
		);

		/**
		 * Filters the settings schema so add-ons can add fields.
		 *
		 * @param array $tree Schema tree.
		 */
		return (array) apply_filters( 'cafecore/settings/schema', $tree );
	}

	/**
	 * Default value for every field, keyed like the tree.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return self::walk_defaults( self::tree() );
	}

	/**
	 * Sanitizes an arbitrary input tree against the schema.
	 *
	 * Missing keys fall back to their default, unknown keys are dropped, and a
	 * wrong type never reaches the database.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ): array {
		return self::walk_sanitize( self::tree(), $input );
	}

	/**
	 * Flat list of field definitions with their dot path, for the admin UI.
	 *
	 * @return array<int,array{path:string,label:string,fields:array<string,array<string,mixed>>}>
	 */
	public static function sections(): array {
		$sections = array();

		foreach ( self::tree() as $section_key => $section ) {
			$fields = array();
			self::flatten( (array) $section['fields'], $section_key, $fields );

			$sections[ $section_key ] = array(
				'label'  => (string) $section['label'],
				'fields' => $fields,
			);
		}

		return $sections;
	}

	/**
	 * Sanitizes one value according to its definition.
	 *
	 * @param array $definition Field definition.
	 * @param mixed $value      Raw value.
	 * @return mixed
	 */
	public static function sanitize_value( array $definition, $value ) {
		$type = isset( $definition['type'] ) ? (string) $definition['type'] : 'string';

		switch ( $type ) {
			case 'bool':
				return Sanitizer::bool( $value );

			case 'int':
				$min = isset( $definition['min'] ) ? (int) $definition['min'] : PHP_INT_MIN;
				$max = isset( $definition['max'] ) ? (int) $definition['max'] : PHP_INT_MAX;
				return Sanitizer::int_range( $value, $min, $max, isset( $definition['default'] ) ? (int) $definition['default'] : 0 );

			case 'float':
				$number = Numbers::to_float( is_scalar( $value ) ? $value : null );
				if ( null === $number ) {
					$number = isset( $definition['default'] ) ? (float) $definition['default'] : 0.0;
				}
				$min = isset( $definition['min'] ) ? (float) $definition['min'] : -PHP_FLOAT_MAX;
				$max = isset( $definition['max'] ) ? (float) $definition['max'] : PHP_FLOAT_MAX;
				return Numbers::round_money( max( $min, min( $max, $number ) ) );

			case 'choice':
				$allowed = array_keys( isset( $definition['choices'] ) ? (array) $definition['choices'] : array() );
				return Sanitizer::choice( $value, $allowed, isset( $definition['default'] ) ? (string) $definition['default'] : '' );

			case 'multi':
				$allowed = array_keys( isset( $definition['choices'] ) ? (array) $definition['choices'] : array() );
				return Sanitizer::choice_list( $value, $allowed );

			case 'email':
				return Sanitizer::email( $value );

			case 'url':
				return Sanitizer::url( $value );

			case 'phone':
				return Sanitizer::phone( $value );

			case 'whatsapp':
				return Sanitizer::whatsapp( $value );

			case 'color':
				return Sanitizer::color( $value, isset( $definition['default'] ) ? (string) $definition['default'] : '' );

			case 'attachment':
				return Sanitizer::attachment_id( $value );

			case 'secret':
				// Secrets are stored verbatim (no HTML), but trimming and a length cap
				// prevent accidental whitespace/paste damage.
				if ( ! is_scalar( $value ) ) {
					return '';
				}
				return substr( trim( (string) $value ), 0, 255 );

			case 'text':
				return Sanitizer::textarea( $value );

			case 'html':
				return Sanitizer::html( $value );

			case 'weekly_hours':
				return self::sanitize_week( $value );

			case 'string':
			default:
				return Sanitizer::text( $value );
		}
	}

	/**
	 * Default weekly opening hours: every day 08:00–22:00, closed on Friday.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_week(): array {
		$week = array();

		foreach ( array_keys( self::weekday_choices() ) as $day ) {
			$week[ $day ] = array(
				'closed' => 'friday' === $day,
				'open'   => '08:00',
				'close'  => '22:00',
			);
		}

		return $week;
	}

	/**
	 * Weekday machine keys => labels, Sunday first.
	 *
	 * @return array<string,string>
	 */
	public static function weekday_choices(): array {
		return array(
			'sunday'    => __( 'Sunday', 'cafe-core' ),
			'monday'    => __( 'Monday', 'cafe-core' ),
			'tuesday'   => __( 'Tuesday', 'cafe-core' ),
			'wednesday' => __( 'Wednesday', 'cafe-core' ),
			'thursday'  => __( 'Thursday', 'cafe-core' ),
			'friday'    => __( 'Friday', 'cafe-core' ),
			'saturday'  => __( 'Saturday', 'cafe-core' ),
		);
	}

	/**
	 * Sanitizes a weekly hours structure.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string,array{closed:bool,open:string,close:string}>
	 */
	public static function sanitize_week( $value ): array {
		$default = self::default_week();
		$input   = is_array( $value ) ? $value : array();
		$week    = array();

		foreach ( array_keys( self::weekday_choices() ) as $day ) {
			$day_input = isset( $input[ $day ] ) && is_array( $input[ $day ] ) ? $input[ $day ] : array();

			$closed = isset( $day_input['closed'] ) ? Sanitizer::bool( $day_input['closed'] ) : $default[ $day ]['closed'];
			$open   = isset( $day_input['open'] ) ? Sanitizer::time( $day_input['open'] ) : '';
			$close  = isset( $day_input['close'] ) ? Sanitizer::time( $day_input['close'] ) : '';

			// Invalid or inverted ranges fall back to the day's default instead of
			// producing a shop that is open from 22:00 to 08:00 by accident.
			if ( '' === $open || '' === $close || $close <= $open ) {
				$open  = $default[ $day ]['open'];
				$close = $default[ $day ]['close'];
			}

			$week[ $day ] = array(
				'closed' => $closed,
				'open'   => $open,
				'close'  => $close,
			);
		}

		return $week;
	}

	/**
	 * @param array<string,mixed> $fields  Field definitions of a section.
	 * @param string              $prefix  Dot path prefix.
	 * @param array<string,mixed> $target  Flattened output (by reference).
	 * @return void
	 */
	private static function flatten( array $fields, string $prefix, array &$target ): void {
		foreach ( $fields as $key => $definition ) {
			$definition = (array) $definition;
			$path       = $prefix . '.' . $key;

			if ( isset( $definition['fields'] ) ) {
				self::flatten( (array) $definition['fields'], $path, $target );
				continue;
			}

			$definition['path'] = $path;
			$target[ $key ]     = $definition;
		}
	}

	/**
	 * @param array<string,mixed> $node Schema node.
	 * @return array<string,mixed>
	 */
	private static function walk_defaults( array $node ): array {
		$output = array();

		foreach ( $node as $key => $definition ) {
			$definition = (array) $definition;

			if ( isset( $definition['fields'] ) ) {
				$output[ $key ] = self::walk_defaults( (array) $definition['fields'] );
				continue;
			}

			$output[ $key ] = isset( $definition['default'] ) ? $definition['default'] : null;
		}

		return $output;
	}

	/**
	 * @param array<string,mixed> $schema Schema node.
	 * @param array<string,mixed> $input  Raw input.
	 * @return array<string,mixed>
	 */
	private static function walk_sanitize( array $schema, array $input ): array {
		$output = array();

		foreach ( $schema as $key => $definition ) {
			$definition = (array) $definition;

			if ( isset( $definition['fields'] ) ) {
				$child           = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
				$output[ $key ] = self::walk_sanitize( (array) $definition['fields'], $child );
				continue;
			}

			$value = array_key_exists( $key, $input ) ? $input[ $key ] : ( isset( $definition['default'] ) ? $definition['default'] : null );
			$output[ $key ] = self::sanitize_value( $definition, $value );
		}

		return $output;
	}

	/**
	 * Statistics used by the dashboard ("how much is configured?").
	 *
	 * @return array{configured:int,total:int,percent:int}
	 */
	public static function completeness(): array {
		$essential = array(
			'general.business_name',
			'general.logo_id',
			'contact.phone',
			'contact.address',
			'menu.page_id',
		);

		$configured = 0;
		foreach ( $essential as $path ) {
			$value = Settings::get( $path );
			if ( ! is_array( $value ) && '' !== (string) $value && 0 !== $value ) {
				++$configured;
			}
		}

		$total   = count( $essential );
		$percent = $total > 0 ? (int) round( $configured / $total * 100 ) : 0;

		return array(
			'configured' => $configured,
			'total'      => $total,
			'percent'    => $percent,
		);
	}

	/**
	 * Reads a schema field definition by dot path.
	 *
	 * @param string $path Dot path, e.g. "general.business_name".
	 * @return array<string,mixed>|null
	 */
	public static function field( string $path ): ?array {
		$sections = self::sections();

		foreach ( $sections as $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( isset( $field['path'] ) && $field['path'] === $path ) {
					return $field;
				}
			}
		}

		return null;
	}
}
