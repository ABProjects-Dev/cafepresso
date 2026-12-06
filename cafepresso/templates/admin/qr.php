<?php
/**
 * QR codes screen.
 *
 * @package CafePresso\CafeCore
 *
 * @var array<int,array<string,mixed>> $codes        Codes with derived fields.
 * @var array<string,mixed>|null       $editing      Code being edited, or null.
 * @var string                         $action_url   admin-post.php URL.
 * @var array<string,string>           $targets      Target type labels.
 * @var string                         $menu_url     Menu page URL, '' when missing.
 * @var bool                           $menu_missing Whether the menu page exists.
 * @var string                         $error        Error message.
 * @var bool                           $saved        Success flag.
 * @var string                         $settings_url QR settings screen.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_editing_id = is_array( $editing ) ? (int) $editing['id'] : 0;
$cafecore_type       = is_array( $editing ) ? (string) $editing['target_type'] : 'menu';
$cafecore_ref        = is_array( $editing ) ? (string) $editing['target_ref'] : '';
$cafecore_label      = is_array( $editing ) ? (string) $editing['label'] : '';
?>
<div class="wrap cafecore-admin cafecore-qr">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'QR codes', 'cafepresso' ); ?></h1>
	<a href="<?php echo esc_url( $settings_url ); ?>" class="page-title-action"><?php esc_html_e( 'Colours & error level', 'cafepresso' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'cafepresso' ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( $menu_missing ) : ?>
		<div class="notice notice-warning"><p>
			<?php esc_html_e( 'There is no menu page yet. A menu QR will not resolve until the menu page exists.', 'cafepresso' ); ?>
		</p></div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'Every QR code encodes a short, permanent link such as example.com/?cafecore_qr=ab12cd34ef56gh78. The link points at the menu or table, not at a slug — so if you rename the menu page later, the printed code keeps working and you never reprint a sticker.', 'cafepresso' ); ?>
	</p>

	<div class="cafecore-grid-2 cafecore-qr__layout">
		<div class="cafecore-card">
			<h2><?php echo $cafecore_editing_id > 0 ? esc_html__( 'Edit code', 'cafepresso' ) : esc_html__( 'New code', 'cafepresso' ); // phpcs:ignore audit both branches escaped. ?></h2>

			<form method="post" action="<?php echo esc_url( $action_url ); ?>">
				<?php wp_nonce_field( 'cafecore_qr_codes' ); ?>
				<input type="hidden" name="action" value="cafecore_save_qr" />
				<input type="hidden" name="qr_id" value="<?php echo esc_attr( (string) $cafecore_editing_id ); ?>" />

				<p>
					<label for="cp-qr-label"><strong><?php esc_html_e( 'Name', 'cafepresso' ); ?></strong></label><br />
					<input type="text" id="cp-qr-label" name="qr_label" class="regular-text" maxlength="120" required
						value="<?php echo esc_attr( $cafecore_label ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. Menu – entrance, Table 3', 'cafepresso' ); ?>" />
					<span class="description"><?php esc_html_e( 'Only you see this; it is also the download file name.', 'cafepresso' ); ?></span>
				</p>

				<p>
					<label for="cp-qr-target-type"><strong><?php esc_html_e( 'Points at', 'cafepresso' ); ?></strong></label><br />
					<select id="cp-qr-target-type" name="target_type">
						<?php foreach ( $targets as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $cafecore_type, $value ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</p>

				<p>
					<label for="cp-qr-target-ref"><strong><?php esc_html_e( 'Table code or URL', 'cafepresso' ); ?></strong></label><br />
					<input type="text" id="cp-qr-target-ref" name="target_ref" class="regular-text"
						value="<?php echo esc_attr( $cafecore_ref ); ?>"
						placeholder="<?php esc_attr_e( 'table-3  or  https://example.com/menu', 'cafepresso' ); ?>" />
					<span class="description"><?php esc_html_e( 'Leave empty for the digital menu. A custom URL must be on this site.', 'cafepresso' ); ?></span>
				</p>

				<?php if ( $cafecore_editing_id > 0 ) : ?>
					<p class="description">
						<?php esc_html_e( 'Saving changes the name and the target. The code’s own link never changes, so a printed copy stays valid.', 'cafepresso' ); ?>
					</p>
				<?php endif; ?>

				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save code', 'cafepresso' ); ?></button>
					<?php if ( $cafecore_editing_id > 0 ) : ?>
						<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'cafecore-qr' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'cafepresso' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Your codes', 'cafepresso' ); ?></h2>

			<?php if ( ! $codes ) : ?>
				<p><?php esc_html_e( 'No codes yet. Create one on the left — a single menu code is usually all a cafe needs.', 'cafepresso' ); ?></p>
			<?php else : ?>
				<ul class="cafecore-qr__list" role="list">
					<?php foreach ( $codes as $cafecore_code ) : ?>
						<li class="cafecore-qr__item">
							<div class="cafecore-qr__preview">
								<?php echo $cafecore_code['preview']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by QR\Svg with escaped attributes. ?>
							</div>

							<div class="cafecore-qr__meta">
								<p class="cafecore-qr__label"><strong><?php echo esc_html( $cafecore_code['label'] ); ?></strong></p>
								<p class="cafecore-qr__target">
									<?php echo esc_html( $targets[ $cafecore_code['target_type'] ] ?? $cafecore_code['target_type'] ); ?>
									<?php if ( '' !== $cafecore_code['target_ref'] ) : ?>
										— <code><?php echo esc_html( $cafecore_code['target_ref'] ); ?></code>
									<?php endif; ?>
								</p>

								<p class="cafecore-qr__url">
									<code><?php echo esc_html( $cafecore_code['public_url'] ); ?></code>
								</p>

								<?php if ( '' === $cafecore_code['target_url'] ) : ?>
									<p class="cafecore-qr__broken"><?php esc_html_e( 'This target does not exist right now.', 'cafepresso' ); ?></p>
								<?php endif; ?>

								<p class="description">
									<?php
									printf(
										/* translators: %d: number of scans. */
										esc_html__( 'Scanned %d times', 'cafepresso' ),
										(int) $cafecore_code['scans']
									);
									?>
									·
									<?php
									printf(
										/* translators: %d: number of downloads. */
										esc_html__( 'Downloaded %d times', 'cafepresso' ),
										(int) $cafecore_code['downloads']
									);
									?>
								</p>

								<div class="cafecore-qr__actions">
									<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-qr__download">
										<?php wp_nonce_field( 'cafecore_qr_codes' ); ?>
										<input type="hidden" name="action" value="cafecore_download_qr" />
										<input type="hidden" name="qr_id" value="<?php echo esc_attr( (string) $cafecore_code['id'] ); ?>" />
										<input type="hidden" name="format" value="png" />
										<button type="submit" class="button"><?php esc_html_e( 'PNG', 'cafepresso' ); ?></button>
									</form>

									<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-qr__download">
										<?php wp_nonce_field( 'cafecore_qr_codes' ); ?>
										<input type="hidden" name="action" value="cafecore_download_qr" />
										<input type="hidden" name="qr_id" value="<?php echo esc_attr( (string) $cafecore_code['id'] ); ?>" />
										<input type="hidden" name="format" value="svg" />
										<button type="submit" class="button"><?php esc_html_e( 'SVG', 'cafepresso' ); ?></button>
									</form>

									<a class="button" href="<?php echo esc_url( $cafecore_code['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'cafepresso' ); ?></a>

									<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-qr__delete"
										onsubmit="return confirm('<?php echo esc_js( __( 'Delete this code? A printed copy will stop working.', 'cafepresso' ) ); ?>');">
										<?php wp_nonce_field( 'cafecore_qr_codes' ); ?>
										<input type="hidden" name="action" value="cafecore_delete_qr" />
										<input type="hidden" name="qr_id" value="<?php echo esc_attr( (string) $cafecore_code['id'] ); ?>" />
										<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete', 'cafepresso' ); ?></button>
									</form>
								</div>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
</div>
