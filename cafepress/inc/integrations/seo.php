<?php
/**
 * SEO integration.
 *
 * The theme does not print its own meta description, Open Graph tags or
 * schema when a mainstream SEO plugin is active, to avoid duplicate output.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a known SEO plugin is handling metadata.
 *
 * @return bool
 */
function cafepress_seo_plugin_active(): bool {
	$active = defined( 'WPSEO_VERSION' )          // Yoast
		|| defined( 'RANK_MATH_VERSION' )          // Rank Math
		|| defined( 'SEOPRESS_VERSION' )           // SEOPress
		|| defined( 'AIOSEO_VERSION' );            // All in One SEO

	return (bool) apply_filters( 'cafepress/seo_plugin_active', $active );
}

/**
 * Prints Open Graph tags when no SEO plugin does it.
 *
 * @return void
 */
function cafepress_open_graph(): void {
	if ( cafepress_seo_plugin_active() ) {
		return;
	}

	$title       = wp_get_document_title();
	$description = '';

	if ( is_singular() ) {
		$post = get_post();
		if ( $post instanceof WP_Post ) {
			$description = has_excerpt( $post ) ? (string) get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( (string) $post->post_content ), 30, '…' );
		}
	} else {
		$description = (string) get_bloginfo( 'description' );
	}

	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( (string) get_bloginfo( 'name' ) ) );
	printf( '<meta property="og:type" content="%s">' . "\n", esc_attr( is_singular() ? 'article' : 'website' ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );

	if ( '' !== $description ) {
		printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $description ) );
	}

	if ( is_singular() ) {
		printf( '<meta property="og:url" content="%s">' . "\n", esc_url( (string) get_permalink() ) );
	}

	if ( has_post_thumbnail() && is_singular() ) {
		$image = wp_get_attachment_image_src( (int) get_post_thumbnail_id(), 'cafepress-wide' );
		if ( is_array( $image ) ) {
			printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image[0] ) );
		}
	}

	printf( '<meta name="twitter:card" content="%s">' . "\n", 'summary_large_image' );
}
add_action( 'wp_head', 'cafepress_open_graph', 5 );

/**
 * LocalBusiness structured data for the front page only.
 *
 * @return void
 */
function cafepress_structured_data(): void {
	if ( cafepress_seo_plugin_active() || ! is_front_page() ) {
		return;
	}

	$business = cafepress_business();

	$data = array(
		'@context' => 'https://schema.org',
		'@type'    => 'CafeOrCoffeeShop',
		'name'     => $business['name'],
		'url'      => home_url( '/' ),
	);

	foreach ( array( 'phone' => 'telephone', 'email' => 'email', 'address' => 'streetAddress' ) as $key => $schema_key ) {
		if ( '' !== $business[ $key ] ) {
			$data[ $schema_key ] = $business[ $key ];
		}
	}

	if ( has_custom_logo() ) {
		$logo_id  = (int) get_theme_mod( 'custom_logo' );
		$logo_src = $logo_id > 0 ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		if ( $logo_src ) {
			$data['logo'] = $logo_src;
		}
	}

	/**
	 * Filters the LocalBusiness JSON-LD payload.
	 *
	 * @param array $data Schema data.
	 */
	$data = (array) apply_filters( 'cafepress/structured_data', $data );

	printf(
		'<script type="application/ld+json">%s</script>' . "\n",
		wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
	);
}
add_action( 'wp_head', 'cafepress_structured_data', 6 );
