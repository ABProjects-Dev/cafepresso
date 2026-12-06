<?php
/**
 * Featured items widget.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Elementor\Widgets;

use CafePresso\CafeCore\Elementor\BaseWidget;
use CafePresso\CafeCore\Elementor\Data;
use CafePresso\CafeCore\Products\PriceResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A hand-picked strip of items: featured, popular, or ids the editor chose.
 */
final class Featured_Items extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-featured';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Featured items', 'cafepresso' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-star';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'featured', 'popular', 'specials', 'highlight', 'menu' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls( __( 'Today’s picks', 'cafepresso' ) );

		$this->start_controls_section(
			'section_source',
			array(
				'label' => __( 'Which items', 'cafepresso' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'source',
			array(
				'label'   => __( 'Source', 'cafepresso' ),
				'type'    => 'select',
				'default' => 'featured',
				'options' => array(
					'featured' => __( 'Items marked “featured”', 'cafepresso' ),
					'popular'  => __( 'Items marked “popular”', 'cafepresso' ),
					'latest'   => __( 'Newest items', 'cafepresso' ),
					'category' => __( 'One category', 'cafepresso' ),
				),
			)
		);

		$this->add_control(
			'category',
			array(
				'label'     => __( 'Category', 'cafepresso' ),
				'type'      => 'select',
				'options'   => $this->category_options(),
				'condition' => array( 'source' => 'category' ),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'How many', 'cafepresso' ),
				'type'    => 'number',
				'min'     => 1,
				'max'     => 12,
				'default' => 3,
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'   => __( 'Columns', 'cafepresso' ),
				'type'    => 'select',
				'default' => '3',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => __( 'Description', 'cafepresso' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();

		$this->add_shared_style_controls();
		$this->add_spacing_controls();
	}

	/**
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$source   = isset( $settings['source'] ) ? (string) $settings['source'] : 'featured';
		$limit    = isset( $settings['limit'] ) ? (int) $settings['limit'] : 3;

		$args = array(
			'limit' => $limit,
			'order' => 'menu_order',
		);

		if ( 'popular' === $source ) {
			$args['popular'] = true;
		} elseif ( 'latest' === $source ) {
			$args['order'] = 'newest';
		} elseif ( 'category' === $source ) {
			$args['category'] = isset( $settings['category'] ) ? (string) $settings['category'] : '';
		} else {
			$args['featured'] = true;

			// A cafe that has marked nothing as featured still wants a strip rather
			// than an empty box: fall back to popular, then to the owner's order.
			if ( ! Data::items( $args ) ) {
				$args['featured'] = false;
			}
		}

		$this->render_template(
			'elementor/menu.php',
			array(
				'items'        => Data::items( $args ),
				'heading'      => $this->heading_data( $settings ),
				'layout'       => 'grid',
				'columns'      => isset( $settings['columns'] ) ? max( 1, min( 4, (int) $settings['columns'] ) ) : 3,
				'show_price'   => true,
				'show_image'   => true,
				'show_excerpt' => ! isset( $settings['show_excerpt'] ) || 'yes' === $settings['show_excerpt'],
				'show_badges'  => true,
				'ordering'     => false,
				'order_action' => '',
				'order_label'  => '',
				'currency'     => PriceResolver::currency(),
				'empty_text'   => __( 'Mark items as featured, or add products first.', 'cafepresso' ),
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private function category_options(): array {
		$out = array( '' => __( 'Every category', 'cafepresso' ) );

		foreach ( Data::categories( true ) as $category ) {
			$out[ (string) $category['slug'] ] = (string) $category['name'];
		}

		return $out;
	}
}
