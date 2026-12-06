<?php
/**
 * Settings screen template.
 *
 * Renders one or more schema sections as grouped tables; the tab bar is optional
 * because the "Business info" screen merges General + Contact on one page.
 *
 * @package CafePresso\CafeCore
 *
 * @var string   $section      Active section key.
 * @var array    $sections     All sections from the schema.
 * @var array    $groups       Sections rendered on this page (key, label, fields).
 * @var array    $fields       Fields of the active section (kept for backwards compatibility).
 * @var array    $values       Current settings tree.
 * @var string   $group        Settings API option group.
 * @var string   $page_slug    Screen slug.
 * @var bool     $show_tabs    Whether to render the tab bar.
 * @var string   $reset_url    Nonced URL that resets this section.
 * @var callable $tab_url      fn(section, extra): string
 * @var callable $field_render fn(field, value): void
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_section_label = isset( $sections[ $section ]['label'] ) ? (string) $sections[ $section ]['label'] : '';
$cafecore_groups        = isset( $groups ) && is_array( $groups ) ? $groups : array(
	array(
		'key'    => $section,
		'label'  => $cafecore_section_label,
		'fields' => isset( $fields ) ? $fields : array(),
	),
);
?>
<div class="wrap cafecore-admin cafecore-settings">
	<h1><?php echo esc_html__( 'CafePresso settings', 'cafepresso' ); ?></h1>

	<?php settings_errors( 'cafecore_settings' ); ?>

	<?php if ( ! empty( $show_tabs ) ) : ?>
		<nav class="nav-tab-wrapper cafecore-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'cafepresso' ); ?>">
			<?php foreach ( $sections as $cafecore_key => $cafecore_data ) : ?>
				<a
					href="<?php echo esc_url( (string) call_user_func( $tab_url, $cafecore_key ) ); ?>"
					class="nav-tab <?php echo esc_attr( $cafecore_key === $section ? 'nav-tab-active' : '' ); ?>"
					<?php echo $cafecore_key === $section ? 'aria-current="page"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal attribute. ?>
				>
					<?php echo esc_html( (string) $cafecore_data['label'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<form method="post" action="options.php" class="cafecore-form">
		<?php settings_fields( $group ); ?>
		<input type="hidden" name="cafecore_active_section" value="<?php echo esc_attr( $section ); ?>" />

		<?php foreach ( $cafecore_groups as $cafecore_group ) : ?>
			<h2 class="cafecore-section-title"><?php echo esc_html( (string) $cafecore_group['label'] ); ?></h2>

			<table class="form-table" role="presentation">
				<tbody>
				<?php foreach ( $cafecore_group['fields'] as $cafecore_field ) : ?>
					<?php
					$cafecore_path  = isset( $cafecore_field['path'] ) ? (string) $cafecore_field['path'] : '';
					$cafecore_value = \CafePresso\CafeCore\Helpers\Arr::get( $values, $cafecore_path, isset( $cafecore_field['default'] ) ? $cafecore_field['default'] : '' );
					?>
					<tr>
						<th scope="row">
							<label for="<?php echo esc_attr( 'cafecore-' . str_replace( '.', '-', $cafecore_path ) ); ?>">
								<?php echo esc_html( isset( $cafecore_field['label'] ) ? (string) $cafecore_field['label'] : $cafecore_path ); ?>
							</label>
						</th>
						<td>
							<?php call_user_func( $field_render, $cafecore_field, $cafecore_value ); ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<?php submit_button( __( 'Save changes', 'cafepresso' ) ); ?>
	</form>

	<hr />

	<div class="cafecore-danger-zone">
		<h2><?php esc_html_e( 'Reset this section', 'cafepresso' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Restores every field of this page to its default value. Other tabs are not touched.', 'cafepresso' ); ?>
		</p>
		<a
			class="button button-secondary"
			href="<?php echo esc_url( (string) $reset_url ); ?>"
			data-cafecore-confirm="<?php esc_attr_e( 'Reset this section to its defaults?', 'cafepresso' ); ?>"
		>
			<?php esc_html_e( 'Reset to defaults', 'cafepresso' ); ?>
		</a>
	</div>
</div>
