<?php
/**
 * Header: logo, name and tagline.
 *
 * Separated from `header.php` so a child theme can replace the branding without
 * copying the whole document head — the most common theme edit there is.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

cafepress_site_branding();
