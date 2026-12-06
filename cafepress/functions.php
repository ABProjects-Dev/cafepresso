<?php
/**
 * CafePress theme bootstrap.
 *
 * Intentionally thin: every behaviour lives in an include under inc/ so the file
 * stays readable and reviewable. The theme registers no post types, no
 * taxonomies and stores no business data — that is Cafe Core's job.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CAFEPRESS_VERSION', '1.2.0' );
define( 'CAFEPRESS_DIR', get_template_directory() );
define( 'CAFEPRESS_URI', get_template_directory_uri() );
define( 'CAFEPRESS_MIN_CORE', '1.0.0' );

require_once CAFEPRESS_DIR . '/inc/setup.php';
require_once CAFEPRESS_DIR . '/inc/assets.php';
require_once CAFEPRESS_DIR . '/inc/template-tags.php';
require_once CAFEPRESS_DIR . '/inc/template-functions.php';
require_once CAFEPRESS_DIR . '/inc/customizer.php';
require_once CAFEPRESS_DIR . '/inc/sections.php';
require_once CAFEPRESS_DIR . '/inc/integrations/cafe-core.php';
require_once CAFEPRESS_DIR . '/inc/integrations/woocommerce.php';
require_once CAFEPRESS_DIR . '/inc/integrations/elementor.php';
require_once CAFEPRESS_DIR . '/inc/integrations/seo.php';
