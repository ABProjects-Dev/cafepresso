<?php
/**
 * Option group presets screen.
 *
 * @package CafePress\CafeCore
 *
 * @var array  $presets    Existing presets.
 * @var array  $preset     Preset being edited, or null.
 * @var int    $edit_id    Edited preset id (0 for new).
 * @var string $action_url admin-post.php URL.
 * @var array  $selection  Selection type choices.
 * @var bool   $saved      Success flag.
 * @var string $error      Error message.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafecore_editing = is_array( $preset );
$cafecore_group   = $cafecore_editing ? $preset : \CafePress\CafeCore\Products\OptionGroup::empty_group();
$cafecore_options = ! empty( $cafecore_group['options'] ) ? (array) $cafecore_group['options'] : array( \CafePress\CafeCore\Products\OptionGroup::empty_option( 0 ) );
?>
<div class="wrap cafecore-admin cafecore-option-groups">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Add-ons & option groups', 'cafe-core' ); ?></h1>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'cafe-core' ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'Presets are reusable sets of choices (size, milk type, syrups, extras). When you add a preset to a product it is copied into that product, so editing a preset here never changes existing products or past orders.', 'cafe-core' ); ?>
	</p>

	<div class="cafecore-grid-2 cafecore-groups-layout">
		<div class="cafecore-card">
			<h2><?php echo $cafecore_editing ? esc_html__( 'Edit preset', 'cafe-core' ) : esc_html__( 'New preset', 'cafe-core' ); // phpcs:ignore audit both branches escaped. ?></h2>

			<form method="post" action="<?php echo esc_url( $action_url ); ?>">
				<?php wp_nonce_field( 'cafecore_option_groups' ); ?>
				<input type="hidden" name="action" value="cafecore_save_group" />
				<input type="hidden" name="preset_id" value="<?php echo esc_attr( (string) $edit_id ); ?>" />

				<p>
					<label for="cp-group-title"><strong><?php esc_html_e( 'Name', 'cafe-core' ); ?></strong></label><br />
					<input type="text" id="cp-group-title" name="group_title" class="regular-text" required
						value="<?php echo esc_attr( (string) $cafecore_group['title'] ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. Milk type, Size, Syrups', 'cafe-core' ); ?>" />
				</p>

				<p>
					<label for="cp-group-selection"><strong><?php esc_html_e( 'Selection', 'cafe-core' ); ?></strong></label><br />
					<select id="cp-group-selection" name="selection">
						<?php foreach ( $selection as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $cafecore_group['selection'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>

				<p>
					<label>
						<input type="checkbox" name="required" value="1" <?php checked( ! empty( $cafecore_group['required'] ) ); ?> />
						<?php esc_html_e( 'Required', 'cafe-core' ); ?>
					</label>
				</p>

				<p>
					<label for="cp-group-min"><?php esc_html_e( 'Min / max choices', 'cafe-core' ); ?></label>
					<input type="number" min="0" max="30" id="cp-group-min" name="min_selected" value="<?php echo esc_attr( (string) (int) $cafecore_group['min_selected'] ); ?>" class="small-text" />
					<input type="number" min="0" max="30" name="max_selected" value="<?php echo esc_attr( (string) (int) $cafecore_group['max_selected'] ); ?>" class="small-text" />
				</p>

				<table class="widefat cafecore-options-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Default', 'cafe-core' ); ?></th>
							<th><?php esc_html_e( 'Option', 'cafe-core' ); ?></th>
							<th><?php esc_html_e( 'Extra price', 'cafe-core' ); ?></th>
							<th><?php esc_html_e( 'Active', 'cafe-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( array_values( $cafecore_options ) as $index => $option ) : ?>
						<?php $option = array_merge( \CafePress\CafeCore\Products\OptionGroup::empty_option( $index ), (array) $option ); ?>
						<tr>
							<td class="cafecore-center">
								<input type="radio" name="default_index" value="<?php echo esc_attr( (string) $index ); ?>" <?php checked( ! empty( $option['is_default'] ) ); ?> />
							</td>
							<td><input type="text" name="option_label[<?php echo esc_attr( (string) $index ); ?>]" value="<?php echo esc_attr( (string) $option['label'] ); ?>" /></td>
							<td><input type="number" step="0.01" name="option_price[<?php echo esc_attr( (string) $index ); ?>]" value="<?php echo esc_attr( (string) (float) $option['price_delta'] ); ?>" class="small-text" /></td>
							<td class="cafecore-center">
								<input type="hidden" name="option_active[<?php echo esc_attr( (string) $index ); ?>]" value="0" />
								<input type="checkbox" name="option_active[<?php echo esc_attr( (string) $index ); ?>]" value="1" <?php checked( ! empty( $option['is_active'] ) ); ?> />
							</td>
						</tr>
					<?php endforeach; ?>
					<?php for ( $i = count( $cafecore_options ); $i < max( 4, count( $cafecore_options ) ); $i++ ) : ?>
						<tr>
							<td class="cafecore-center"><input type="radio" name="default_index" value="<?php echo esc_attr( (string) $i ); ?>" /></td>
							<td><input type="text" name="option_label[<?php echo esc_attr( (string) $i ); ?>]" value="" /></td>
							<td><input type="number" step="0.01" name="option_price[<?php echo esc_attr( (string) $i ); ?>]" value="0" class="small-text" /></td>
							<td class="cafecore-center">
								<input type="hidden" name="option_active[<?php echo esc_attr( (string) $i ); ?>]" value="0" />
								<input type="checkbox" name="option_active[<?php echo esc_attr( (string) $i ); ?>]" value="1" checked="checked" />
							</td>
						</tr>
					<?php endfor; ?>
					</tbody>
				</table>

				<p class="description"><?php esc_html_e( 'Empty rows are ignored. Leave every option inactive to make a group unavailable without deleting it.', 'cafe-core' ); ?></p>

				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save preset', 'cafe-core' ); ?></button>

					<?php if ( $cafecore_editing ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cafecore-options' ) ); ?>"><?php esc_html_e( 'Cancel', 'cafe-core' ); ?></a>
					<?php endif; ?>
				</p>
			</form>

			<?php if ( $cafecore_editing ) : ?>
				<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="cafecore-inline">
					<?php wp_nonce_field( 'cafecore_option_groups' ); ?>
					<input type="hidden" name="action" value="cafecore_delete_group" />
					<input type="hidden" name="preset_id" value="<?php echo esc_attr( (string) $edit_id ); ?>" />
					<button type="submit" class="button-link button-link-delete"
						data-cafecore-confirm="<?php esc_attr_e( 'Delete this preset? Products that already use it keep their copy.', 'cafe-core' ); ?>">
						<?php esc_html_e( 'Delete preset', 'cafe-core' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>

		<div class="cafecore-card">
			<h2><?php esc_html_e( 'Existing presets', 'cafe-core' ); ?></h2>

			<?php if ( $presets ) : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'cafe-core' ); ?></th>
							<th><?php esc_html_e( 'Type', 'cafe-core' ); ?></th>
							<th><?php esc_html_e( 'Options', 'cafe-core' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $presets as $item ) : ?>
						<tr>
							<td>
								<strong><?php echo esc_html( $item['title'] ); ?></strong>
								<?php if ( $item['required'] ) : ?>
									<span class="cafecore-pill"><?php esc_html_e( 'Required', 'cafe-core' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( isset( $selection[ $item['selection'] ] ) ? $selection[ $item['selection'] ] : '—' ); ?></td>
							<td><?php echo esc_html( (string) count( $item['options'] ) ); ?></td>
							<td><a href="<?php echo esc_url( $item['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'cafe-core' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No presets yet. Create one — for example “Size” with Small / Medium / Large.', 'cafe-core' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</div>
