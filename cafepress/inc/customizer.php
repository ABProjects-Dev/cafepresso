<?php
/**
 * Customizer.
 *
 * Only what changes a design decision, in one panel: the four colours, the corner
 * radius and the content width. Everything else belongs to the plugin's settings
 * screens, because a cafe owner should not have to learn two places for their
 * phone number.
 *
 * The values land as CSS custom properties (`cafepress_inline_tokens()`), so the
 * Customizer never generates rules — only variables. That keeps `!important`
 * fights out of the theme and means a child theme can override a single token
 * without re-declaring the design system.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the panel, sections and settings.
 *
 * @param WP_Customize_Manager $wp_customize Customizer.
 * @return void
 */
function cafepress_customize_register( WP_Customize_Manager $wp_customize ): void {
	$defaults = cafepress_default_tokens();

	$wp_customize->add_panel(
		'cafepress_design',
		array(
			'title'       => __( 'CafePress design', 'cafepress' ),
			'description' => __( 'Colours and proportions. Every setting here writes a CSS variable, so nothing below can break the layout.', 'cafepress' ),
			'priority'    => 20,
		)
	);

	$wp_customize->add_section(
		'cafepress_colors',
		array(
			'title' => __( 'Colours', 'cafepress' ),
			'panel' => 'cafepress_design',
		)
	);

	$colors = array(
		'cafepress_color_primary' => array(
			'label'   => __( 'Primary', 'cafepress' ),
			'help'    => __( 'Buttons, links and the active menu category.', 'cafepress' ),
			'default' => (string) $defaults['primary'],
		),
		'cafepress_color_accent'  => array(
			'label'   => __( 'Accent', 'cafepress' ),
			'help'    => __( 'Badges, highlights and the "open now" dot.', 'cafepress' ),
			'default' => (string) $defaults['accent'],
		),
		'cafepress_color_surface' => array(
			'label'   => __( 'Surface', 'cafepress' ),
			'help'    => __( 'Card and page background.', 'cafepress' ),
			'default' => (string) $defaults['surface'],
		),
		'cafepress_color_ink'     => array(
			'label'   => __( 'Text', 'cafepress' ),
			'help'    => __( 'Body text. Keep it dark enough to read on the surface colour.', 'cafepress' ),
			'default' => (string) $defaults['ink'],
		),
	);

	foreach ( $colors as $setting_id => $args ) {
		$wp_customize->add_setting(
			$setting_id,
			array(
				'default'           => $args['default'],
				'type'              => 'theme_mod',
				'capability'        => 'edit_theme_options',
				'sanitize_callback' => 'sanitize_hex_color',
				'transport'         => 'postMessage',
			)
		);

		$wp_customize->add_control(
			new WP_Customize_Color_Control(
				$wp_customize,
				$setting_id,
				array(
					'label'       => $args['label'],
					'description' => $args['help'],
					'section'     => 'cafepress_colors',
					'settings'    => $setting_id,
				)
			)
		);
	}

	$wp_customize->add_section(
		'cafepress_shape',
		array(
			'title'       => __( 'Shape and width', 'cafepress' ),
			'panel'       => 'cafepress_design',
			'description' => __( 'How rounded the cards are, and how wide the page gets on a large screen.', 'cafepress' ),
		)
	);

	$wp_customize->add_setting(
		'cafepress_radius',
		array(
			'default'           => (int) $defaults['radius'],
			'type'              => 'theme_mod',
			'capability'        => 'edit_theme_options',
			'sanitize_callback' => 'cafepress_sanitize_radius',
			'transport'         => 'postMessage',
		)
	);

	$wp_customize->add_control(
		'cafepress_radius',
		array(
			'label'       => __( 'Corner radius', 'cafepress' ),
			'description' => __( 'In pixels. 0 gives square cards.', 'cafepress' ),
			'section'     => 'cafepress_shape',
			'type'        => 'range',
			'input_attrs' => array(
				'min'  => 0,
				'max'  => 48,
				'step' => 1,
			),
		)
	);

	$wp_customize->add_setting(
		'cafepress_container',
		array(
			'default'           => (int) $defaults['container'],
			'type'              => 'theme_mod',
			'capability'        => 'edit_theme_options',
			'sanitize_callback' => 'cafepress_sanitize_container',
			'transport'         => 'postMessage',
		)
	);

	$wp_customize->add_control(
		'cafepress_container',
		array(
			'label'       => __( 'Content width', 'cafepress' ),
			'description' => __( 'In pixels, for the header, sections and footer.', 'cafepress' ),
			'section'     => 'cafepress_shape',
			'type'        => 'range',
			'input_attrs' => array(
				'min'  => 640,
				'max'  => 1600,
				'step' => 20,
			),
		)
	);

	$wp_customize->add_section(
		'cafepress_header',
		array(
			'title' => __( 'Header', 'cafepress' ),
			'panel' => 'cafepress_design',
		)
	);

	$wp_customize->add_setting(
		'cafepress_header_sticky',
		array(
			'default'           => true,
			'type'              => 'theme_mod',
			'capability'        => 'edit_theme_options',
			'sanitize_callback' => 'cafepress_sanitize_checkbox',
		)
	);

	$wp_customize->add_control(
		'cafepress_header_sticky',
		array(
			'label'       => __( 'Keep the header visible while scrolling', 'cafepress' ),
			'description' => __( 'Useful on a phone in a queue. The header still hides on scroll down when scripting is available; without it this setting does nothing harmful.', 'cafepress' ),
			'section'     => 'cafepress_header',
			'type'        => 'checkbox',
		)
	);

	$wp_customize->add_setting(
		'cafepress_show_open_status',
		array(
			'default'           => true,
			'type'              => 'theme_mod',
			'capability'        => 'edit_theme_options',
			'sanitize_callback' => 'cafepress_sanitize_checkbox',
		)
	);

	$wp_customize->add_control(
		'cafepress_show_open_status',
		array(
			'label'       => __( 'Show "open now" in the header', 'cafepress' ),
			'description' => __( 'Reads the opening hours from CafePress. Never shows a status when the hours are unknown.', 'cafepress' ),
			'section'     => 'cafepress_header',
			'type'        => 'checkbox',
		)
	);

	/*
	 * Selective refresh: the colours and the two ranges are sent as postMessage and
	 * applied client-side, but a browser without scripting still needs a correct
	 * page, so the JS is created in `customize-preview.js` and the server side
	 * remains canonical.
	 */
	$wp_customize->get_setting( 'cafepress_color_primary' )->transport = 'postMessage';
	$wp_customize->get_setting( 'cafepress_color_accent' )->transport  = 'postMessage';
}
add_action( 'customize_register', 'cafepress_customize_register' );

/**
 * Radius: whole pixels, 0–48.
 *
 * @param mixed $value Raw value.
 * @return int
 */
function cafepress_sanitize_radius( $value ): int {
	return max( 0, min( 48, absint( $value ) ) );
}

/**
 * Container width: 640–1600 px, in steps of 20.
 *
 * @param mixed $value Raw value.
 * @return int
 */
function cafepress_sanitize_container( $value ): int {
	$width = max( 640, min( 1600, absint( $value ) ) );

	return (int) ( round( $width / 20 ) * 20 );
}

/**
 * Checkbox.
 *
 * @param mixed $value Raw value.
 * @return bool
 */
function cafepress_sanitize_checkbox( $value ): bool {
	return (bool) $value;
}

/**
 * Scripts for the live preview.
 *
 * @return void
 */
function cafepress_customize_preview_js(): void {
	wp_enqueue_script(
		'cafepress-customize-preview',
		CAFEPRESS_URI . '/assets/js/customize-preview.js',
		array( 'customize-preview' ),
		cafepress_asset_version( 'assets/js/customize-preview.js' ),
		true
	);
}
add_action( 'customize_preview_init', 'cafepress_customize_preview_js' );
