<?php
/**
 * Setup wizard template.
 *
 * @package CafePresso\CafeCore
 *
 * @var int    $step       Current step, 1-based.
 * @var int    $total      Total steps.
 * @var string $nonce      Nonce action.
 * @var array  $settings   Current settings.
 * @var array  $weekdays   Weekday labels.
 * @var string $action_url admin-post.php URL.
 * @var bool   $is_last    Whether this is the last step.
 * @var array  $presets    Demo preset key => label, for the last step.
 * @var string $demo_url   Demo content screen URL.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_general = isset( $settings['general'] ) ? (array) $settings['general'] : array();
$cafecore_contact = isset( $settings['contact'] ) ? (array) $settings['contact'] : array();
$cafecore_menu    = isset( $settings['menu'] ) ? (array) $settings['menu'] : array();
$cafecore_res     = isset( $settings['reservations'] ) ? (array) $settings['reservations'] : array();
$cafecore_week    = isset( $settings['hours']['weekly'] ) ? (array) $settings['hours']['weekly'] : array();
$cafecore_logo    = isset( $cafecore_general['logo_id'] ) ? (int) $cafecore_general['logo_id'] : 0;
$cafecore_logo_src = $cafecore_logo > 0 ? wp_get_attachment_image_url( $cafecore_logo, 'medium' ) : '';

$cafecore_titles = array(
	1 => __( 'Business details', 'cafepresso' ),
	2 => __( 'Logo', 'cafepresso' ),
	3 => __( 'Opening hours', 'cafepresso' ),
	4 => __( 'Features', 'cafepresso' ),
	5 => __( 'Done', 'cafepresso' ),
);
?>
<div class="wrap cafecore-admin cafecore-wizard">
	<h1><?php echo esc_html__( 'CafePresso setup', 'cafepresso' ); ?></h1>

	<ol class="cafecore-steps" aria-label="<?php esc_attr_e( 'Setup steps', 'cafepresso' ); ?>">
		<?php for ( $i = 1; $i <= $total; $i++ ) : ?>
			<li class="<?php echo esc_attr( $i === $step ? 'is-current' : ( $i < $step ? 'is-done' : '' ) ); ?>" <?php echo $i === $step ? 'aria-current="step"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>>
				<span class="cafecore-steps__num"><?php echo esc_html( (string) $i ); ?></span>
				<span class="cafecore-steps__label"><?php echo esc_html( (string) $cafecore_titles[ $i ] ); ?></span>
			</li>
		<?php endfor; ?>
	</ol>

	<?php if ( 'saved' === \CafePresso\CafeCore\Helpers\Input::get_key( 'cafecore_wizard' ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'cafepresso' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-wizard__form">
		<?php wp_nonce_field( $nonce ); ?>
		<input type="hidden" name="action" value="<?php echo esc_attr( $is_last ? 'cafecore_wizard_finish' : 'cafecore_wizard_save' ); ?>" />
		<input type="hidden" name="step" value="<?php echo esc_attr( (string) $step ); ?>" />

		<h2><?php echo esc_html( $cafecore_titles[ $step ] ); ?></h2>

		<?php if ( 1 === $step ) : ?>
			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><label for="cafecore-business-name"><?php esc_html_e( 'Cafe name', 'cafepresso' ); ?></label></th>
					<td><input type="text" class="regular-text" id="cafecore-business-name" name="business_name" value="<?php echo esc_attr( (string) ( $cafecore_general['business_name'] ?? '' ) ); ?>" required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cafecore-tagline"><?php esc_html_e( 'Tagline', 'cafepresso' ); ?></label></th>
					<td><input type="text" class="regular-text" id="cafecore-tagline" name="tagline" value="<?php echo esc_attr( (string) ( $cafecore_general['tagline'] ?? '' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cafecore-phone"><?php esc_html_e( 'Phone', 'cafepresso' ); ?></label></th>
					<td><input type="tel" class="regular-text" dir="ltr" id="cafecore-phone" name="phone" value="<?php echo esc_attr( (string) ( $cafecore_contact['phone'] ?? '' ) ); ?>" placeholder="09xxxxxxxxx" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cafecore-whatsapp"><?php esc_html_e( 'WhatsApp number', 'cafepresso' ); ?></label></th>
					<td><input type="tel" class="regular-text" dir="ltr" id="cafecore-whatsapp" name="whatsapp" value="<?php echo esc_attr( (string) ( $cafecore_contact['whatsapp'] ?? '' ) ); ?>" placeholder="09xxxxxxxxx" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cafecore-email"><?php esc_html_e( 'Public email', 'cafepresso' ); ?></label></th>
					<td><input type="email" class="regular-text" dir="ltr" id="cafecore-email" name="email" value="<?php echo esc_attr( (string) ( $cafecore_contact['email'] ?? '' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cafecore-address"><?php esc_html_e( 'Address', 'cafepresso' ); ?></label></th>
					<td><textarea id="cafecore-address" name="address" rows="2" class="large-text"><?php echo esc_textarea( (string) ( $cafecore_contact['address'] ?? '' ) ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Numerals', 'cafepresso' ); ?></th>
					<td>
						<select name="numeral_system">
							<option value="latin" <?php selected( (string) ( $cafecore_general['numeral_system'] ?? 'latin' ), 'latin' ); ?>><?php esc_html_e( 'Latin (1, 2, 3)', 'cafepresso' ); ?></option>
							<option value="persian" <?php selected( (string) ( $cafecore_general['numeral_system'] ?? 'latin' ), 'persian' ); ?>><?php esc_html_e( 'Persian (۱, ۲, ۳)', 'cafepresso' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Dates', 'cafepresso' ); ?></th>
					<td>
						<select name="date_format">
							<option value="jalali" <?php selected( (string) ( $cafecore_general['date_format'] ?? 'jalali' ), 'jalali' ); ?>><?php esc_html_e( 'Jalali', 'cafepresso' ); ?></option>
							<option value="gregorian" <?php selected( (string) ( $cafecore_general['date_format'] ?? 'jalali' ), 'gregorian' ); ?>><?php esc_html_e( 'Gregorian', 'cafepresso' ); ?></option>
						</select>
					</td>
				</tr>
			</tbody></table>

		<?php elseif ( 2 === $step ) : ?>
			<p class="description"><?php esc_html_e( 'A square PNG with a transparent background works best. You can change it later under CafePresso → Business Info.', 'cafepresso' ); ?></p>
			<div class="cafecore-media" data-target="cafecore-wizard-logo">
				<input type="hidden" id="cafecore-wizard-logo" name="logo_id" value="<?php echo esc_attr( (string) $cafecore_logo ); ?>" />
				<div class="cafecore-media__preview">
					<?php if ( $cafecore_logo_src ) : ?>
						<img src="<?php echo esc_url( $cafecore_logo_src ); ?>" alt="" />
					<?php endif; ?>
				</div>
				<button type="button" class="button cafecore-media__select"><?php esc_html_e( 'Choose logo', 'cafepresso' ); ?></button>
				<button type="button" class="button-link cafecore-media__clear"><?php esc_html_e( 'Remove', 'cafepresso' ); ?></button>
			</div>

		<?php elseif ( 3 === $step ) : ?>
			<p class="description"><?php esc_html_e( 'Reservations and the “open now” badge use these hours. You can add holidays later under Opening Hours.', 'cafepresso' ); ?></p>
			<table class="widefat cafecore-week"><thead><tr>
				<th><?php esc_html_e( 'Day', 'cafepresso' ); ?></th>
				<th><?php esc_html_e( 'Closed', 'cafepresso' ); ?></th>
				<th><?php esc_html_e( 'Opens', 'cafepresso' ); ?></th>
				<th><?php esc_html_e( 'Closes', 'cafepresso' ); ?></th>
			</tr></thead><tbody>
			<?php foreach ( $weekdays as $cafecore_day => $cafecore_label ) : ?>
				<?php
				$cafecore_row   = isset( $cafecore_week[ $cafecore_day ] ) ? (array) $cafecore_week[ $cafecore_day ] : array();
				$cafecore_cld   = ! empty( $cafecore_row['closed'] );
				$cafecore_open  = isset( $cafecore_row['open'] ) ? (string) $cafecore_row['open'] : '08:00';
				$cafecore_close = isset( $cafecore_row['close'] ) ? (string) $cafecore_row['close'] : '22:00';
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $cafecore_label ); ?></th>
					<td><input type="checkbox" name="weekly[<?php echo esc_attr( $cafecore_day ); ?>][closed]" value="1" <?php checked( $cafecore_cld ); ?> /></td>
					<td><input type="time" name="weekly[<?php echo esc_attr( $cafecore_day ); ?>][open]" value="<?php echo esc_attr( $cafecore_open ); ?>" /></td>
					<td><input type="time" name="weekly[<?php echo esc_attr( $cafecore_day ); ?>][close]" value="<?php echo esc_attr( $cafecore_close ); ?>" /></td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>

		<?php elseif ( 4 === $step ) : ?>
			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Online ordering', 'cafepresso' ); ?></th>
					<td>
						<label><input type="checkbox" name="enable_ordering" value="1" <?php checked( ! empty( $cafecore_menu['enable_ordering'] ) ); ?> /> <?php esc_html_e( 'Enable ordering (needs WooCommerce)', 'cafepresso' ); ?></label>
						<?php if ( ! \CafePresso\CafeCore\Core\Requirements::has_woocommerce() ) : ?>
							<p class="description"><?php esc_html_e( 'WooCommerce is not active, so this stays hidden on the site even when enabled.', 'cafepresso' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'WhatsApp', 'cafepresso' ); ?></th>
					<td><label><input type="checkbox" name="enable_whatsapp" value="1" <?php checked( ! empty( $cafecore_menu['enable_whatsapp'] ) ); ?> /> <?php esc_html_e( 'Show the WhatsApp order button', 'cafepresso' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Table reservations', 'cafepresso' ); ?></th>
					<td>
						<label><input type="checkbox" name="enable_reservations" value="1" <?php checked( ! empty( $cafecore_res['enabled'] ) ); ?> /> <?php esc_html_e( 'Accept reservations', 'cafepresso' ); ?></label><br />
						<label><input type="checkbox" name="require_approval" value="1" <?php checked( ! empty( $cafecore_res['require_approval'] ) ); ?> /> <?php esc_html_e( 'Require manual approval', 'cafepresso' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cafecore-per-page"><?php esc_html_e( 'Items per menu page', 'cafepresso' ); ?></label></th>
					<td><input type="number" min="4" max="96" id="cafecore-per-page" name="per_page" value="<?php echo esc_attr( (string) ( $cafecore_menu['per_page'] ?? 24 ) ); ?>" class="small-text" /></td>
				</tr>
			</tbody></table>

		<?php else : ?>
			<table class="form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><label for="cafecore-demo-preset"><?php esc_html_e( 'Starting content', 'cafepresso' ); ?></label></th>
					<td>
						<select id="cafecore-demo-preset" name="demo_preset">
							<option value="none"><?php esc_html_e( 'Nothing — I will add my own', 'cafepresso' ); ?></option>
							<?php foreach ( (array) $presets as $cafecore_preset_key => $cafecore_preset_label ) : ?>
								<option value="<?php echo esc_attr( (string) $cafecore_preset_key ); ?>"><?php echo esc_html( (string) $cafecore_preset_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Fills an empty site with sample products, categories, hours and tables you can edit. A menu that already has items is left untouched.', 'cafepresso' ); ?>
							<a href="<?php echo esc_url( (string) $demo_url ); ?>"><?php esc_html_e( 'Preview each preset', 'cafepresso' ); ?></a>
						</p>
					</td>
				</tr>
			</tbody></table>

			<p><?php esc_html_e( 'Everything else is set up. After this, a few good next steps:', 'cafepresso' ); ?></p>
			<ol class="cafecore-next-steps">
				<li><?php esc_html_e( 'Open the Digital Menu screen and confirm the menu page is published.', 'cafepresso' ); ?></li>
				<li><?php esc_html_e( 'Generate a QR code and scan it with your phone.', 'cafepresso' ); ?></li>
				<li><?php esc_html_e( 'Check the front page on a phone — the theme is the shop window.', 'cafepresso' ); ?></li>
			</ol>
		<?php endif; ?>

		<p class="cafecore-wizard__actions">
			<?php if ( $step > 1 ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'cafecore-wizard', 'step' => $step - 1 ), admin_url( 'admin.php' ) ) ); ?>">
					<?php esc_html_e( 'Back', 'cafepresso' ); ?>
				</a>
			<?php endif; ?>

			<button type="submit" class="button button-primary">
				<?php echo esc_html( $is_last ? __( 'Finish setup', 'cafepresso' ) : __( 'Save and continue', 'cafepresso' ) ); ?>
			</button>

			<a class="cafecore-wizard__skip" href="<?php echo esc_url( admin_url( 'admin.php?page=cafecore-dashboard' ) ); ?>">
				<?php esc_html_e( 'Skip for now', 'cafepresso' ); ?>
			</a>
		</p>
	</form>
</div>
