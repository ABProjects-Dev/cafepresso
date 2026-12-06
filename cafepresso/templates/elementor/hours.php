<?php
/**
 * Opening hours table.
 *
 * Uses <time> with the machine date so a search engine (and a screen reader) reads
 * the schedule as a schedule, and marks today, because "are they open now" is the
 * only question this table is asked.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,mixed> $hours        Data::hours().
 * @var array               $heading      Heading data.
 * @var bool                $show_status  Show the "Open until …" line.
 * @var bool                $show_today   Highlight today.
 * @var bool                $collapse     Keep only the weekday names.
 * @var string              $today_label  Row marker text.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_today = isset( $hours['today']['day'] ) ? (string) $hours['today']['day'] : '';
?>
<div class="cafecore cafecore-widget cafecore-widget--hours cafecore-hours-widget">
	<?php \CafePresso\CafeCore\Helpers\View::output( 'elementor/partials/heading.php', array( 'heading' => $heading ) ); ?>

	<?php if ( $show_status ) : ?>
		<p class="cafecore-hours-widget__status<?php echo ! empty( $hours['open'] ) ? ' is-open' : ' is-closed'; ?>">
			<span class="cafecore-hours-widget__dot" aria-hidden="true"></span>
			<?php echo esc_html( (string) \CafePresso\CafeCore\Elementor\Data::status_line() ); ?>
		</p>
	<?php endif; ?>

	<dl class="cafecore-hours-widget__list">
		<?php foreach ( (array) $hours['week'] as $cafecore_day ) : ?>
			<?php
			$cafecore_is_today = $show_today && (string) $cafecore_day['day'] === $cafecore_today;
			$cafecore_classes  = 'cafecore-hours-widget__row';

			if ( $cafecore_is_today ) {
				$cafecore_classes .= ' is-today';
			}

			if ( ! empty( $cafecore_day['closed'] ) ) {
				$cafecore_classes .= ' is-closed';
			}
			?>
			<div class="<?php echo esc_attr( $cafecore_classes ); ?>"
				<?php echo $cafecore_is_today ? 'aria-current="date"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute, not a value. ?>>
				<dt class="cafecore-hours-widget__day">
					<?php
					// A short name supplied by the schedule ("Mon", or "دوشنبه" in
					// Persian). Without one the full name is shown: cutting it to
					// three letters is right in English and wrong everywhere else.
					$cafecore_day_label = $collapse && isset( $cafecore_day['short'] ) && '' !== (string) $cafecore_day['short']
						? (string) $cafecore_day['short']
						: (string) $cafecore_day['label'];

					echo esc_html( $cafecore_day_label );
					?>
					<?php if ( $cafecore_is_today && '' !== (string) $today_label ) : ?>
						<span class="cafecore-hours-widget__badge"><?php echo esc_html( (string) $today_label ); ?></span>
					<?php endif; ?>
				</dt>
				<dd class="cafecore-hours-widget__time">
					<?php if ( ! empty( $cafecore_day['closed'] ) ) : ?>
						<span class="cafecore-hours-widget__closed"><?php esc_html_e( 'Closed', 'cafepresso' ); ?></span>
					<?php else : ?>
						<time datetime="<?php echo esc_attr( (string) $cafecore_day['open'] ); ?>"><?php echo esc_html( (string) $cafecore_day['open'] ); ?></time>
						<span aria-hidden="true">–</span>
						<time datetime="<?php echo esc_attr( (string) $cafecore_day['close'] ); ?>"><?php echo esc_html( (string) $cafecore_day['close'] ); ?></time>
					<?php endif; ?>
				</dd>
			</div>
		<?php endforeach; ?>
	</dl>
</div>
