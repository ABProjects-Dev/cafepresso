<?php
/**
 * Front page: opening hours and "open now".
 *
 * @package CafePress\Theme
 *
 * @var array<int,array<string,mixed>> $hours Day rows.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$hours = isset( $hours ) && is_array( $hours ) ? $hours : array();

if ( ! $hours ) {
	return;
}

// `wp_date( 'l' )` is translated, and the keys are English slugs, so the day has
// to come from the numeric weekday: 0 is Sunday, the slugs start at Monday.
$cafepress_slugs = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
$cafepress_index = (int) current_time( 'w' );
$cafepress_today = $cafepress_slugs[ $cafepress_index ] ?? '';
?>
<section class="cp-section cp-section--tint cp-hours-section" aria-labelledby="cp-hours-title">
	<div class="cp-container cp-hours-section__inner">
		<div>
			<h2 class="cp-section__title" id="cp-hours-title"><?php esc_html_e( 'Opening hours', 'cafepress' ); ?></h2>
			<?php cafepress_open_status(); ?>
		</div>

		<dl class="cp-hours" role="list">
			<?php foreach ( $hours as $cafepress_day ) : ?>
				<?php $cafepress_is_today = (string) ( $cafepress_day['day'] ?? '' ) === $cafepress_today; ?>
				<?php
				$cafepress_row = 'cp-hours__row';

				if ( $cafepress_is_today ) {
					$cafepress_row .= ' is-today';
				}

				if ( ! empty( $cafepress_day['closed'] ) ) {
					$cafepress_row .= ' is-closed';
				}
				?>
				<div class="<?php echo esc_attr( $cafepress_row ); ?>">
					<dt class="cp-hours__day"><?php echo esc_html( (string) ( $cafepress_day['label'] ?? '' ) ); ?></dt>
					<dd class="cp-hours__time" dir="ltr">
						<?php
						$cafepress_time = ! empty( $cafepress_day['closed'] )
							? esc_html__( 'Closed', 'cafepress' )
							: esc_html( (string) $cafepress_day['open'] ) . ' – ' . esc_html( (string) $cafepress_day['close'] );

						echo esc_html( $cafepress_time );
						?>
					</dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</div>
</section>
