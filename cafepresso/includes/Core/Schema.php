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
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Core;

use CafePresso\CafeCore\Helpers\Arr;
use CafePresso\CafeCore\Helpers\Numbers;
use CafePresso\CafeCore\Helpers\Sanitizer;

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
				'label'  => __( 'General', 'cafepresso' ),
				'fields' => array(
					'business_name'           => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Cafe name', 'cafepresso' ),
					),
					'tagline'                 => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Tagline', 'cafepresso' ),
						'help'    => __( 'Shown under the logo and in the footer.', 'cafepresso' ),
					),
					'logo_id'                 => array(
						'type'    => 'attachment',
						'default' => 0,
						'label'   => __( 'Logo', 'cafepresso' ),
						'help'    => __( 'Used by the menu page and the QR codes. Leave empty to use the site logo.', 'cafepresso' ),
					),
					'favicon_id'              => array(
						'type'    => 'attachment',
						'default' => 0,
						'label'   => __( 'Favicon', 'cafepresso' ),
					),
					'gallery'                 => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Gallery photos', 'cafepresso' ),
						'help'    => __( 'Comma-separated image ids. The media picker fills this in; the gallery page shows whatever is here.', 'cafepresso' ),
					),
					'currency_mode'           => array(
						'type'    => 'choice',
						'default' => 'auto',
						'label'   => __( 'Currency display', 'cafepresso' ),
						'choices' => array(
							'auto'   => __( 'Follow WooCommerce / site locale', 'cafepresso' ),
							'toman'  => __( 'Toman (تومان)', 'cafepresso' ),
							'rial'   => __( 'Rial (ریال)', 'cafepresso' ),
						),
						'help'    => __( 'Display only. Stored prices are never converted.', 'cafepresso' ),
					),
					'numeral_system'          => array(
						'type'    => 'choice',
						'default' => 'latin',
						'label'   => __( 'Numerals', 'cafepresso' ),
						'choices' => array(
							'latin'   => __( 'Latin (1, 2, 3)', 'cafepresso' ),
							'persian' => __( 'Persian (۱, ۲, ۳)', 'cafepresso' ),
						),
						'help'    => __( 'Affects display only; forms always accept Latin digits too.', 'cafepresso' ),
					),
					'date_format'             => array(
						'type'    => 'choice',
						'default' => 'jalali',
						'label'   => __( 'Date format', 'cafepresso' ),
						'choices' => array(
							'jalali'    => __( 'Jalali (Persian)', 'cafepresso' ),
							'gregorian' => __( 'Gregorian', 'cafepresso' ),
						),
					),
					'admin_rtl'               => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Right-to-left admin', 'cafepresso' ),
						'help'    => __( 'Force RTL layout on CafePresso admin screens regardless of the site language.', 'cafepresso' ),
					),
					'delete_data_on_uninstall' => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Delete all data on uninstall', 'cafepresso' ),
						'help'    => __( 'When enabled, removing the plugin deletes menu items, tables, reservations and settings. Irreversible.', 'cafepresso' ),
					),
					'debug_mode'              => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Debug mode', 'cafepresso' ),
						'help'    => __( 'Logs integration errors to the PHP error log. Never logs credentials.', 'cafepresso' ),
					),
				),
			),
			'contact'       => array(
				'label'  => __( 'Contact details', 'cafepresso' ),
				'fields' => array(
					'phone'      => array(
						'type'    => 'phone',
						'default' => '',
						'label'   => __( 'Phone', 'cafepresso' ),
					),
					'whatsapp'   => array(
						'type'    => 'whatsapp',
						'default' => '',
						'label'   => __( 'WhatsApp number', 'cafepresso' ),
						'help'    => __( 'International format is created automatically from a national Iranian number.', 'cafepresso' ),
					),
					'email'      => array(
						'type'    => 'email',
						'default' => '',
						'label'   => __( 'Public email', 'cafepresso' ),
					),
					'address'    => array(
						'type'    => 'text',
						'default' => '',
						'label'   => __( 'Address', 'cafepresso' ),
					),
					'map_lat'    => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Latitude', 'cafepresso' ),
						'help'    => __( 'Used for the map link and structured data. Optional.', 'cafepresso' ),
					),
					'map_lng'    => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Longitude', 'cafepresso' ),
					),
					'map_url'    => array(
						'type'    => 'url',
						'default' => '',
						'label'   => __( 'Map link', 'cafepresso' ),
						'help'    => __( 'Any public map URL (Neshan, Google Maps, Balad…). Opened in a new tab.', 'cafepresso' ),
					),
					'social'     => array(
						'label'  => __( 'Social networks', 'cafepresso' ),
						'fields' => array(
							'instagram'   => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'Instagram', 'cafepresso' ),
							),
							'telegram'    => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'Telegram', 'cafepresso' ),
							),
							'whatsapp'    => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'WhatsApp channel link', 'cafepresso' ),
							),
							'x'           => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'X (Twitter)', 'cafepresso' ),
							),
							'youtube'     => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'YouTube', 'cafepresso' ),
							),
							'tiktok'      => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'TikTok', 'cafepresso' ),
							),
							'tripadvisor' => array(
								'type'    => 'url',
								'default' => '',
								'label'   => __( 'Tripadvisor', 'cafepresso' ),
							),
						),
					),
				),
			),
			'hours'         => array(
				'label'  => __( 'Opening hours', 'cafepresso' ),
				'fields' => array(
					'weekly'              => array(
						'type'    => 'weekly_hours',
						'default' => self::default_week(),
						'label'   => __( 'Weekly hours', 'cafepresso' ),
					),
					'slot_resolution'     => array(
						'type'    => 'int',
						'default' => 30,
						'min'     => 5,
						'max'     => 120,
						'label'   => __( 'Reservation slot length (minutes)', 'cafepresso' ),
						'help'    => __( 'Also rounded to 5-minute steps.', 'cafepresso' ),
					),
					'last_reservation'    => array(
						'type'    => 'int',
						'default' => 30,
						'min'     => 0,
						'max'     => 240,
						'label'   => __( 'Stop taking reservations (minutes before closing)', 'cafepresso' ),
					),
				),
			),
			'menu'          => array(
				'label'  => __( 'Digital menu', 'cafepresso' ),
				'fields' => array(
					'page_id'            => array(
						'type'    => 'int',
						'default' => 0,
						'min'     => 0,
						'max'     => PHP_INT_MAX,
						'label'   => __( 'Menu page', 'cafepresso' ),
						'help'    => __( 'Created automatically on activation.', 'cafepresso' ),
					),
					'per_page'           => array(
						'type'    => 'int',
						'default' => 24,
						'min'     => 4,
						'max'     => 96,
						'label'   => __( 'Products per page', 'cafepresso' ),
					),
					'layout'             => array(
						'type'    => 'choice',
						'default' => 'grid',
						'label'   => __( 'Layout', 'cafepresso' ),
						'choices' => array(
							'grid' => __( 'Grid', 'cafepresso' ),
							'list' => __( 'List', 'cafepresso' ),
						),
					),
					'default_sort'       => array(
						'type'    => 'choice',
						'default' => 'menu_order',
						'label'   => __( 'Default sort', 'cafepresso' ),
						'choices' => array(
							'menu_order' => __( 'Recommended order', 'cafepresso' ),
							'newest'     => __( 'Newest first', 'cafepresso' ),
							'price_asc'  => __( 'Price: low to high', 'cafepresso' ),
							'price_desc' => __( 'Price: high to low', 'cafepresso' ),
							'popular'    => __( 'Most popular', 'cafepresso' ),
						),
					),
					'show_out_of_stock'  => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Show out-of-stock items', 'cafepresso' ),
					),
					'show_search'        => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Show search box', 'cafepresso' ),
					),
					'show_category_bar'  => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Show category bar', 'cafepresso' ),
					),
					'enable_ordering'    => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Allow online ordering', 'cafepresso' ),
						'help'    => __( 'Requires WooCommerce. Without it the buttons are hidden automatically.', 'cafepresso' ),
					),
					'enable_whatsapp'    => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Enable WhatsApp ordering button', 'cafepresso' ),
					),
				),
			),
			'qr'            => array(
				'label'  => __( 'QR codes', 'cafepresso' ),
				'fields' => array(
					'fg_color'      => array(
						'type'    => 'color',
						'default' => '#2B211B',
						'label'   => __( 'Foreground', 'cafepresso' ),
					),
					'bg_color'      => array(
						'type'    => 'color',
						'default' => '#FFFFFF',
						'label'   => __( 'Background', 'cafepresso' ),
					),
					'error_level'   => array(
						'type'    => 'choice',
						'default' => 'M',
						'label'   => __( 'Error correction', 'cafepresso' ),
						'choices' => array(
							'L' => __( 'Low (7%)', 'cafepresso' ),
							'M' => __( 'Medium (15%)', 'cafepresso' ),
							'Q' => __( 'Quartile (25%)', 'cafepresso' ),
							'H' => __( 'High (30%)', 'cafepresso' ),
						),
					),
					'logo_in_qr'    => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Place the logo in the middle', 'cafepresso' ),
						'help'    => __( 'Requires the High error correction level to stay scannable.', 'cafepresso' ),
					),
					'caption'       => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Caption under the QR code', 'cafepresso' ),
					),
				),
			),
			'reservations'  => array(
				'label'  => __( 'Reservations', 'cafepresso' ),
				'fields' => array(
					'enabled'            => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Enable table reservations', 'cafepresso' ),
					),
					'max_party_size'     => array(
						'type'    => 'int',
						'default' => 10,
						'min'     => 1,
						'max'     => 50,
						'label'   => __( 'Maximum party size', 'cafepresso' ),
					),
					'min_notice_minutes' => array(
						'type'    => 'int',
						'default' => 60,
						'min'     => 0,
						'max'     => 10080,
						'label'   => __( 'Minimum notice (minutes)', 'cafepresso' ),
					),
					'max_days_ahead'     => array(
						'type'    => 'int',
						'default' => 30,
						'min'     => 1,
						'max'     => 365,
						'label'   => __( 'Bookable window (days)', 'cafepresso' ),
					),
					'require_approval'   => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Manually approve new reservations', 'cafepresso' ),
					),
					'allow_table_choice' => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Let guests choose a table', 'cafepresso' ),
					),
					'daily_capacity'     => array(
						'type'    => 'int',
						'default' => 60,
						'min'     => 0,
						'max'     => 1000,
						'label'   => __( 'Guests per slot (capacity)', 'cafepresso' ),
						'help'    => __( 'Total seats available in each time slot. 0 disables the cap.', 'cafepresso' ),
					),
					'turn_minutes'       => array(
						'type'    => 'int',
						'default' => 90,
						'min'     => 15,
						'max'     => 480,
						'label'   => __( 'Table turn time (minutes)', 'cafepresso' ),
					),
					'closed_weekdays'    => array(
						'type'    => 'multi',
						'default' => array(),
						'label'   => __( 'Days with no reservations', 'cafepresso' ),
						'choices' => self::weekday_choices(),
					),
					'form_rate_limit'    => array(
						'type'    => 'int',
						'default' => 5,
						'min'     => 1,
						'max'     => 60,
						'label'   => __( 'Reservations per hour per phone number', 'cafepresso' ),
					),
				),
			),
			'orders'        => array(
				'label'  => __( 'Orders', 'cafepresso' ),
				'fields' => array(
					'enabled'           => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Enable ordering', 'cafepresso' ),
						'help'    => __( 'Requires WooCommerce to be active.', 'cafepresso' ),
					),
					'service_dine_in'   => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Dine-in', 'cafepresso' ),
					),
					'service_pickup'    => array(
						'type'    => 'bool',
						'default' => true,
						'label'   => __( 'Pickup / takeaway', 'cafepresso' ),
					),
					'service_delivery'  => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Delivery', 'cafepresso' ),
					),
					'delivery_fee'      => array(
						'type'    => 'float',
						'default' => 0.0,
						'min'     => 0.0,
						'max'     => 100000000.0,
						'step'    => 1000,
						'label'   => __( 'Delivery fee', 'cafepresso' ),
					),
					'min_order'         => array(
						'type'    => 'float',
						'default' => 0.0,
						'min'     => 0.0,
						'max'     => 100000000.0,
						'step'    => 1000,
						'label'   => __( 'Minimum order', 'cafepresso' ),
					),
					'prep_buffer'       => array(
						'type'    => 'int',
						'default' => 10,
						'min'     => 0,
						'max'     => 180,
						'label'   => __( 'Extra preparation buffer (minutes)', 'cafepresso' ),
					),
					'invoice_footer'    => array(
						'type'    => 'text',
						'default' => '',
						'label'   => __( 'Invoice footer note', 'cafepresso' ),
					),
					'thank_you_note'    => array(
						'type'    => 'text',
						'default' => '',
						'label'   => __( 'Thank-you message', 'cafepresso' ),
						'help'    => __( 'Shown on the order confirmation page.', 'cafepresso' ),
					),
				),
			),
			'notifications' => array(
				'label'  => __( 'Notifications', 'cafepresso' ),
				'fields' => array(
					'channels'          => array(
						'type'    => 'multi',
						'default' => array( 'admin', 'email' ),
						'label'   => __( 'Enabled channels', 'cafepresso' ),
						'choices' => array(
							'admin'    => __( 'Admin notice', 'cafepresso' ),
							'email'    => __( 'Email', 'cafepresso' ),
							'sms'      => __( 'SMS', 'cafepresso' ),
							'whatsapp' => __( 'WhatsApp link', 'cafepresso' ),
						),
					),
					'events'            => array(
						'type'    => 'multi',
						'default' => array( 'order_new', 'reservation_new', 'reservation_confirmed', 'reservation_cancelled', 'contact_message' ),
						'label'   => __( 'Events', 'cafepresso' ),
						'choices' => array(
							'order_new'             => __( 'New order', 'cafepresso' ),
							'order_status'          => __( 'Order status changed', 'cafepresso' ),
							'reservation_new'       => __( 'New reservation', 'cafepresso' ),
							'reservation_confirmed' => __( 'Reservation confirmed', 'cafepresso' ),
							'reservation_cancelled' => __( 'Reservation cancelled', 'cafepresso' ),
							'contact_message'       => __( 'Contact message', 'cafepresso' ),
						),
					),
					'admin_recipients'  => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Admin email recipients', 'cafepresso' ),
						'help'    => __( 'Comma separated. Defaults to the site admin email.', 'cafepresso' ),
					),
					'from_name'         => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'Email sender name', 'cafepresso' ),
					),
					'from_email'        => array(
						'type'    => 'email',
						'default' => '',
						'label'   => __( 'Email sender address', 'cafepresso' ),
						'help'    => __( 'Must belong to the site domain to avoid SPF failures.', 'cafepresso' ),
					),
					'sms_provider'      => array(
						'type'    => 'choice',
						'default' => 'none',
						'label'   => __( 'SMS provider', 'cafepresso' ),
						'choices' => array(
							'none'         => __( 'None', 'cafepresso' ),
							'kavenegar'    => __( 'Kavenegar', 'cafepresso' ),
							'ghasedak'     => __( 'Ghasedak', 'cafepresso' ),
							'mellipayamak' => __( 'MelliPayamak', 'cafepresso' ),
						),
					),
					'sms_api_key'       => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'SMS API key', 'cafepresso' ),
						'help'    => __( 'Stored in the database, masked in the interface and never written to logs.', 'cafepresso' ),
					),
					'sms_sender'        => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'SMS sender line', 'cafepresso' ),
					),
					'whatsapp_auto'     => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Send WhatsApp messages automatically', 'cafepresso' ),
						'help'    => __( 'Requires a WhatsApp Business Cloud API token and an approved template. Disabled means link mode only.', 'cafepresso' ),
					),
					'whatsapp_token'    => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'WhatsApp API token', 'cafepresso' ),
					),
					'whatsapp_phone_id' => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'WhatsApp phone number id', 'cafepresso' ),
					),
				),
			),
			'advanced'      => array(
				'label'  => __( 'Advanced', 'cafepresso' ),
				'fields' => array(
					'contact_rate_limit'  => array(
						'type'    => 'int',
						'default' => 20,
						'min'     => 1,
						'max'     => 200,
						'label'   => __( 'Contact form submissions per hour per IP', 'cafepresso' ),
					),
					'recaptcha_site_key'  => array(
						'type'    => 'string',
						'default' => '',
						'label'   => __( 'reCAPTCHA v3 site key', 'cafepresso' ),
						'help'    => __( 'Optional. When empty, the built-in honeypot and time trap are used instead.', 'cafepresso' ),
					),
					'recaptcha_secret'    => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'reCAPTCHA v3 secret key', 'cafepresso' ),
					),
					'delete_orphans'      => array(
						'type'    => 'bool',
						'default' => false,
						'label'   => __( 'Remove orphaned option groups on save', 'cafepresso' ),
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
			'sunday'    => __( 'Sunday', 'cafepresso' ),
			'monday'    => __( 'Monday', 'cafepresso' ),
			'tuesday'   => __( 'Tuesday', 'cafepresso' ),
			'wednesday' => __( 'Wednesday', 'cafepresso' ),
			'thursday'  => __( 'Thursday', 'cafepresso' ),
			'friday'    => __( 'Friday', 'cafepresso' ),
			'saturday'  => __( 'Saturday', 'cafepresso' ),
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
