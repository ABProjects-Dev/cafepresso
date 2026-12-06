<?php
/**
 * Reusable media picker field.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Admin\Fields;

use CafePresso\CafeCore\Helpers\Arr;
use CafePresso\CafeCore\Helpers\Input;
use CafePresso\CafeCore\Helpers\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single attachment selector backed by the media modal (assets/js/admin.js).
 */
final class ImageField {

	/**
	 * Renders the control.
	 *
	 * @param array<string,mixed> $args {
	 *     @type string $name    Input name (required).
	 *     @type string $id      Input id.
	 *     @type int    $value   Current attachment id.
	 *     @type string $label   Field label.
	 *     @type string $help    Help text.
	 *     @type string $size    Preview image size.
	 * }
	 * @return void
	 */
	public static function render( array $args ): void {
		$name     = isset( $args['name'] ) ? (string) $args['name'] : '';
		$id       = isset( $args['id'] ) ? (string) $args['id'] : 'cafecore-' . Sanitizer::key( $name );
		$value    = isset( $args['value'] ) ? absint( $args['value'] ) : 0;
		$label    = isset( $args['label'] ) ? (string) $args['label'] : '';
		$help     = isset( $args['help'] ) ? (string) $args['help'] : '';
		$size     = isset( $args['size'] ) ? (string) $args['size'] : 'medium';
		$preview  = $value > 0 ? wp_get_attachment_image_url( $value, $size ) : '';

		if ( '' === $name ) {
			return;
		}
		?>
		<div class="cafecore-field cafecore-media" data-target="<?php echo esc_attr( $id ); ?>">
			<?php if ( '' !== $label ) : ?>
				<span class="cafecore-field__label"><?php echo esc_html( $label ); ?></span>
			<?php endif; ?>

			<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />

			<div class="cafecore-media__preview">
				<?php if ( $preview ) : ?>
					<img src="<?php echo esc_url( $preview ); ?>" alt="" />
				<?php endif; ?>
			</div>

			<button type="button" class="button cafecore-media__select"><?php esc_html_e( 'Choose image', 'cafepresso' ); ?></button>
			<button type="button" class="button-link cafecore-media__clear"><?php esc_html_e( 'Remove', 'cafepresso' ); ?></button>

			<?php if ( '' !== $help ) : ?>
				<p class="cafecore-field__help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Reads the submitted value.
	 *
	 * @param string $name Input name.
	 * @return int
	 */
	public static function read( string $name ): int {
		return Sanitizer::attachment_id( Input::post_int( $name, 0, PHP_INT_MAX, 0 ) );
	}

	/**
	 * Renders a compact gallery/image-list editor.
	 *
	 * @param string  $name  Input name (submits a comma separated id list).
	 * @param int[]   $ids   Current ids.
	 * @param string  $label Label.
	 * @return void
	 */
	public static function render_gallery( string $name, array $ids, string $label = '' ): void {
		$ids   = Arr::ids( $ids );
		$value = implode( ',', $ids );
		?>
		<div class="cafecore-field cafecore-gallery" data-target="<?php echo esc_attr( 'cafecore-' . Sanitizer::key( $name ) ); ?>">
			<?php if ( '' !== $label ) : ?>
				<span class="cafecore-field__label"><?php echo esc_html( $label ); ?></span>
			<?php endif; ?>

			<input type="hidden" id="<?php echo esc_attr( 'cafecore-' . Sanitizer::key( $name ) ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />

			<ul class="cafecore-gallery__list">
				<?php foreach ( $ids as $id ) : ?>
					<?php $thumb = wp_get_attachment_image_url( $id, 'thumbnail' ); ?>
					<li data-id="<?php echo esc_attr( (string) $id ); ?>">
						<?php if ( $thumb ) : ?>
							<img src="<?php echo esc_url( $thumb ); ?>" alt="" />
						<?php endif; ?>
						<button type="button" class="cafecore-gallery__remove" aria-label="<?php esc_attr_e( 'Remove image', 'cafepresso' ); ?>">&times;</button>
					</li>
				<?php endforeach; ?>
			</ul>

			<button type="button" class="button cafecore-gallery__select"><?php esc_html_e( 'Add images', 'cafepresso' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Parses a comma separated id list from a submission.
	 *
	 * @param string $name Input name.
	 * @return int[]
	 */
	public static function read_gallery( string $name ): array {
		$raw = Input::post_string( $name );

		if ( '' === $raw ) {
			return array();
		}

		return Arr::ids( explode( ',', $raw ) );
	}
}
