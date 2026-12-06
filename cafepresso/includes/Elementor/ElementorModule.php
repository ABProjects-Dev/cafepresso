<?php
/**
 * Elementor integration module.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor;

use CafePresso\CafeCore\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the Elementor integration — or decides, loudly but safely, not to.
 *
 * The module is always in the plugin's module list and always loads; it is the only
 * place that checks for Elementor. Everything it adds sits behind either
 * `ElementorSupport::loaded()` or a `class_exists` guard inside the class it touches,
 * so the three bad states all lose nothing:
 *
 *  - Elementor is not installed: no hooks, no notices, no memory.
 *  - Elementor is older than 3.5: the widgets are not registered (their registration
 *    hook does not exist there) and an admin notice names the required version.
 *  - Elementor is active but its widgets manager is not loaded: registration is a
 *    no-op, not a fatal.
 *
 * @package CafePresso\CafeCore
 */
final class ElementorModule {

	/**
	 * @return void
	 */
	public function register(): void {
		$this->maybe_show_version_notice();

		if ( ! ElementorSupport::loaded() ) {
			return;
		}

		ElementorSupport::boot();

		add_action( 'elementor/dynamic_tags/register', array( $this, 'register_dynamic_tags' ) );
	}

	/**
	 * Dynamic tags: one group, so the picker shows them together rather than
	 * scattering them through Elementor's own list.
	 *
	 * @param object $dynamic_tags Elementor dynamic tags manager.
	 * @return void
	 */
	public function register_dynamic_tags( $dynamic_tags ): void {
		if ( ! is_object( $dynamic_tags ) || ! method_exists( $dynamic_tags, 'register' ) ) {
			return;
		}

		if ( method_exists( $dynamic_tags, 'register_group' ) ) {
			$dynamic_tags->register_group(
				DynamicTags\BaseTag::GROUP,
				array( 'title' => __( 'CafePresso', 'cafepresso' ) )
			);
		}

		foreach ( self::tag_classes() as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}

			$tag = new $class();

			if ( ! is_object( $tag ) || ! method_exists( $tag, 'get_name' ) ) {
				continue;
			}

			$dynamic_tags->register( $tag );
		}
	}

	/**
	 * Tag class names, in the order they appear in the picker.
	 *
	 * @return string[]
	 */
	public static function tag_classes(): array {
		$short = array(
			'BusinessNameTag',
			'TaglineTag',
			'PhoneTag',
			'PhoneUrlTag',
			'EmailTag',
			'EmailUrlTag',
			'AddressTag',
			'MapUrlTag',
			'WhatsAppUrlTag',
			'MenuUrlTag',
			'ReservationsUrlTag',
		);

		$classes = array();

		foreach ( $short as $name ) {
			$classes[] = __NAMESPACE__ . '\\DynamicTags\\' . $name;
		}

		return $classes;
	}

	/**
	 * Tells the owner their Elementor is too old, once, where they can act on it.
	 *
	 * Deliberately a notice and not a hard requirement: the shortcodes still work,
	 * so an old Elementor costs the builder, not the site.
	 *
	 * @return void
	 */
	private function maybe_show_version_notice(): void {
		if ( ! defined( 'ELEMENTOR_VERSION' ) || ElementorSupport::loaded() ) {
			return;
		}

		add_action( 'admin_notices', array( $this, 'render_version_notice' ) );
	}

	/**
	 * @return void
	 */
	public function render_version_notice(): void {
		if ( ! Capabilities::current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>';
		echo esc_html__( 'CafePresso templates:', 'cafepresso' );
		echo '</strong> ';
		echo esc_html(
			sprintf(
				/* translators: 1: installed Elementor version, 2: required version. */
				__( 'the Elementor widgets need Elementor %2$s or newer; this site has %1$s. Update Elementor to design pages with the CafePresso widgets — the shortcodes keep working meanwhile.', 'cafepresso' ),
				'' === ElementorSupport::version() ? __( 'an unknown version of', 'cafepresso' ) : ElementorSupport::version(),
				ElementorSupport::MIN_VERSION
			)
		);
		echo '</p></div>';
	}
}
