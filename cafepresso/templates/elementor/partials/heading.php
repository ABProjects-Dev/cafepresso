<?php
/**
 * Widget heading partial.
 *
 * @package CafePresso\CafeCore
 *
 * @var array{show:bool,title:string,subheading:string,tag:string} $heading Heading data.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $heading['show'] ) || ( '' === $heading['title'] && '' === $heading['subheading'] ) ) {
	return;
}

$cafecore_tag = isset( $heading['tag'] ) ? (string) $heading['tag'] : 'h2';
$cafecore_tag = in_array( $cafecore_tag, array( 'h1', 'h2', 'h3', 'h4', 'p' ), true ) ? $cafecore_tag : 'h2';
?>
<header class="cafecore-widget__header">
	<<?php echo esc_attr( $cafecore_tag ); ?> class="cafecore-widget__title"><?php echo esc_html( (string) $heading['title'] ); ?></<?php echo esc_attr( $cafecore_tag ); ?>>
	<?php if ( '' !== (string) $heading['subheading'] ) : ?>
		<p class="cafecore-widget__subtitle"><?php echo esc_html( (string) $heading['subheading'] ); ?></p>
	<?php endif; ?>
</header>
