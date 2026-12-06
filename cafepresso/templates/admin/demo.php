<?php
/**
 * Demo content screen.
 *
 * Each card shows what the installer would create, counted by the installer
 * itself in a dry run — so the numbers cannot disagree with the button next to
 * them.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<string,array<string,mixed>> $presets    Presets with a `plan`.
 * @var array{key:string,at:int}|null     $installed  What is installed now.
 * @var array<string,mixed>               $report     Last run's report.
 * @var string                            $nonce      Nonce action.
 * @var string                            $action_url Form action.
 * @var string                            $done       Preset key just installed.
 * @var string                            $error      Error message.
 * @var string                            $wizard_url Wizard URL.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cafecore-admin">
	<h1><?php esc_html_e( 'Demo content', 'cafepresso' ); ?></h1>

	<?php if ( '' !== (string) $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( (string) $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== (string) $done ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Demo content installed. Check the menu, the hours and a page on the front end, then edit anything you like.', 'cafepresso' ); ?></p>
		</div>
	<?php endif; ?>

	<p class="description cafecore-demo__intro">
		<?php esc_html_e( 'A preset fills an empty site with a plausible cafe: settings, opening hours, categories, products, option groups, tables and a couple of pages. Nothing is deleted, and nothing that already exists is overwritten — a menu that already has items is left alone.', 'cafepresso' ); ?>
	</p>

	<?php if ( null !== $installed ) : ?>
		<p class="cafecore-demo__installed">
			<?php
			printf(
				/* translators: 1: preset name, 2: human time difference. */
				esc_html__( 'Last installed: %1$s (%2$s ago).', 'cafepresso' ),
				esc_html( (string) ( $presets[ $installed['key'] ]['label'] ?? $installed['key'] ) ),
				esc_html(
					function_exists( 'human_time_diff' )
						? (string) human_time_diff( (int) $installed['at'] )
						: (string) max( 0, (int) ( ( time() - (int) $installed['at'] ) / 60 ) ) . ' min'
				)
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $report ) && '' === (string) $done ) : ?>
		<details class="cafecore-demo__report">
			<summary><?php esc_html_e( 'What the last install did', 'cafepresso' ); ?></summary>
			<pre><?php echo esc_html( (string) wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
		</details>
	<?php endif; ?>

	<div class="cafecore-demo__grid">
		<?php foreach ( $presets as $key => $preset ) : ?>
			<?php
			$plan = isset( $preset['plan'] ) ? (array) $preset['plan'] : array();
			$is_current = null !== $installed && $installed['key'] === $key;
			?>
			<?php $cafecore_classes = 'cafecore-demo__card' . ( $is_current ? ' is-installed' : '' ); ?>
			<article class="<?php echo esc_attr( $cafecore_classes ); ?>">
				<h2 class="cafecore-demo__title"><?php echo esc_html( (string) $preset['label'] ); ?></h2>
				<p class="cafecore-demo__desc"><?php echo esc_html( (string) $preset['description'] ); ?></p>

				<ul class="cafecore-demo__plan">
					<?php
					$rows = array(
						sprintf(
							/* translators: %d: number of products. */
							_n( '%d product', '%d products', (int) ( $plan['products']['created'] ?? 0 ), 'cafepresso' ),
							(int) ( $plan['products']['created'] ?? 0 )
						),
						sprintf(
							/* translators: %d: number of categories. */
							_n( '%d category', '%d categories', (int) ( $plan['categories']['created'] ?? 0 ), 'cafepresso' ),
							(int) ( $plan['categories']['created'] ?? 0 )
						),
						sprintf(
							/* translators: %d: number of option groups. */
							_n( '%d option group', '%d option groups', (int) ( $plan['option_groups']['created'] ?? 0 ), 'cafepresso' ),
							(int) ( $plan['option_groups']['created'] ?? 0 )
						),
						sprintf(
							/* translators: %d: number of tables. */
							_n( '%d table', '%d tables', (int) ( $plan['tables']['created'] ?? 0 ), 'cafepresso' ),
							(int) ( $plan['tables']['created'] ?? 0 )
						),
						sprintf(
							/* translators: %d: number of pages. */
							_n( '%d extra page', '%d extra pages', (int) ( $plan['pages']['created'] ?? 0 ), 'cafepresso' ),
							(int) ( $plan['pages']['created'] ?? 0 )
						),
					);
					?>
					<?php foreach ( $rows as $row ) : ?>
						<li><?php echo esc_html( $row ); ?></li>
					<?php endforeach; ?>
					<li><?php esc_html_e( 'business info, opening hours and menu settings', 'cafepresso' ); ?></li>
				</ul>

				<?php if ( ! empty( $plan['skipped_reasons'] ) ) : ?>
					<?php foreach ( (array) $plan['skipped_reasons'] as $reason ) : ?>
						<p class="cafecore-demo__warn"><?php echo esc_html( (string) $reason ); ?></p>
					<?php endforeach; ?>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( (string) $action_url ); ?>">
					<input type="hidden" name="action" value="cafecore_demo_install" />
					<input type="hidden" name="preset" value="<?php echo esc_attr( (string) $key ); ?>" />
					<?php wp_nonce_field( (string) $nonce ); ?>
					<button type="submit" class="button button-primary">
						<?php
						echo esc_html(
							$is_current
								? __( 'Install again', 'cafepresso' )
								: __( 'Install this preset', 'cafepresso' )
						);
						?>
					</button>
				</form>
			</article>
		<?php endforeach; ?>
	</div>

	<p class="cafecore-demo__footer">
		<a href="<?php echo esc_url( (string) $wizard_url ); ?>"><?php esc_html_e( 'Back to the setup wizard', 'cafepresso' ); ?></a>
	</p>
</div>
