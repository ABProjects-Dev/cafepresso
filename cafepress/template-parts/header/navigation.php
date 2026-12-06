<?php
/**
 * Header: primary navigation.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<nav class="cp-header__nav" aria-label="<?php esc_attr_e( 'Primary', 'cafepress' ); ?>">
	<?php cafepress_primary_nav(); ?>
</nav>
