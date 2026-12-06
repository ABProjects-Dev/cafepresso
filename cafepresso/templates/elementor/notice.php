<?php
/**
 * Notice / opening banner.
 *
 * `role="status"` on an informational notice and `role="alert"` only for one the
 * editor marked urgent: an alert interrupts a screen reader, and a cafe's "we are
 * open today" is not an interruption.
 *
 * @package CafePresso\CafeCore
 *
 * @var string $text   Message.
 * @var string $title  Optional bold lead-in.
 * @var string $type   info|success|warning|error.
 * @var bool   $dismissible Whether the close button is offered.
 * @var string $icon   Optional glyph.
 * @var string $action_label Link label, '' for none.
 * @var string $action_url   Link URL.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_type = in_array( (string) $type, array( 'info', 'success', 'warning', 'error' ), true ) ? (string) $type : 'info';
$cafecore_role = 'error' === $cafecore_type ? 'alert' : 'status';
?>
<div class="cafecore cafecore-widget cafecore-widget--notice cafecore-notice-widget cafecore-notice-widget--<?php echo esc_attr( $cafecore_type ); ?>"
	role="<?php echo esc_attr( $cafecore_role ); ?>">
	<?php if ( '' !== (string) $icon ) : ?>
		<span class="cafecore-notice-widget__icon" aria-hidden="true"><?php echo esc_html( (string) $icon ); ?></span>
	<?php endif; ?>

	<div class="cafecore-notice-widget__body">
		<?php if ( '' !== (string) $title ) : ?>
			<p class="cafecore-notice-widget__title"><?php echo esc_html( (string) $title ); ?></p>
		<?php endif; ?>
		<p class="cafecore-notice-widget__text"><?php echo esc_html( (string) $text ); ?></p>

		<?php if ( '' !== (string) $action_label && '' !== (string) $action_url ) : ?>
			<p class="cafecore-notice-widget__action">
				<a class="cafecore-button cafecore-button--small" href="<?php echo esc_url( (string) $action_url ); ?>"><?php echo esc_html( (string) $action_label ); ?></a>
			</p>
		<?php endif; ?>
	</div>

	<?php if ( $dismissible ) : ?>
		<button type="button" class="cafecore-notice-widget__close" data-cafecore-dismiss aria-label="<?php esc_attr_e( 'Close', 'cafepresso' ); ?>">&times;</button>
	<?php endif; ?>
</div>
