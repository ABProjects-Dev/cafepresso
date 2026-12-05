<?php
/**
 * Menu widget.
 *
 * @package CafePress\CafeCore
 */

declare(strict_types=1);

namespace CafePress\CafeCore\Elementor\Widgets;

use CafePress\CafeCore\Elementor\BaseWidget;
use CafePress\CafeCore\Elementor\Data;
use CafePress\CafeCore\Frontend\Menu;
use CafePress\CafeCore\Products\PriceResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The menu as a short, embeddable list.
 */
final class Menu_Widget extends BaseWidget {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cafecore-menu';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Cafe menu', 'cafe-core' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-menu-card';
	}

	/**
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'menu', 'cafe', 'coffee', 'items', 'price', 'food' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() { // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- Elementor's API name.
		$this->add_heading_controls( __( 'Our menu', 'cafe-core' ) );

		$this->start_controls_section(
			'section_items',
			array(
				'label' => __( 'Which items', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'category',
			array(
				'label'   => __( 'Category', 'cafe-core' ),
				'type'    => 'select',
				'options' => $this->category_options(),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'How many', 'cafe-core' ),
				'type'    => 'number',
				'min'     => 1,
				'max'     => 60,
				'step'    => 1,
				'default' => 6,
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => __( 'Order', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'menu_order',
				'options' => array(
					'menu_order' => __( 'Owner’s order', 'cafe-core' ),
					'price_asc'  => __( 'Cheapest first', 'cafe-core' ),
					'price_desc' => __( 'Most expensive first', 'cafe-core' ),
					'newest'     => __( 'Newest first', 'cafe-core' ),
					'popular'    => __( 'Most popular', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'featured_only',
			array(
				'label'        => __( 'Only featured items', 'cafe-core' ),
				'type'         => 'switcher',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'search',
			array(
				'label'       => __( 'Only items matching', 'cafe-core' ),
				'type'        => 'text',
				'description' => __( 'Leave empty for everything.', 'cafe-core' ),
				'label_block' => true,
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_appearance',
			array(
				'label' => __( 'What to show', 'cafe-core' ),
				'tab'   => 'content',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'cafe-core' ),
				'type'    => 'select',
				'default' => 'grid',
				'options' => array(
					'grid' => __( 'Grid', 'cafe-core' ),
					'list' => __( 'List', 'cafe-core' ),
				),
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'     => __( 'Columns', 'cafe-core' ),
				'type'      => 'select',
				'default'   => '2',
				'options'   => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'condition' => array( 'layout' => 'grid' ),
			)
		);

		$this->add_control(
			'show_image',
			array(
				'label'        => __( 'Image', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_price',
			array(
				'label'        => __( 'Price', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => __( 'Description', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_badges',
			array(
				'label'        => __( 'Badges and allergens', 'cafe-core' ),
				'type'         => 'switcher',
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'ordering',
			array(
				'label'        => __( 'Add-to-order buttons', 'cafe-core' ),
				'type'         => 'switcher',
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Only shown when WooCommerce is active and ordering is enabled.', 'cafe-core' ),
			)
		);

		$this->add_control(
			'order_label',
			array(
				'label'     => __( 'Button label', 'cafe-core' ),
				'type'      => 'text',
				'default'   => __( 'Add to order', 'cafe-core' ),
				'condition' => array( 'ordering' => 'yes' ),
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

		$items = Data::items(
			array(
				'category' => isset( $settings['category'] ) ? (string) $settings['category'] : '',
				'limit'    => isset( $settings['limit'] ) ? (int) $settings['limit'] : 6,
				'order'    => isset( $settings['order'] ) ? (string) $settings['order'] : 'menu_order',
				'featured' => isset( $settings['featured_only'] ) && 'yes' === $settings['featured_only'],
				'search'   => isset( $settings['search'] ) ? (string) $settings['search'] : '',
			)
		);

		$ordering = isset( $settings['ordering'] ) && 'yes' === $settings['ordering'] && Menu::ordering_available();

		$this->render_template(
			'elementor/menu.php',
			array(
				'items'        => $items,
				'heading'      => $this->heading_data( $settings ),
				'layout'       => isset( $settings['layout'] ) && 'list' === $settings['layout'] ? 'list' : 'grid',
				'columns'      => isset( $settings['columns'] ) ? max( 1, min( 4, (int) $settings['columns'] ) ) : 2,
				'show_price'   => ! isset( $settings['show_price'] ) || 'yes' === $settings['show_price'],
				'show_image'   => ! isset( $settings['show_image'] ) || 'yes' === $settings['show_image'],
				'show_excerpt' => ! isset( $settings['show_excerpt'] ) || 'yes' === $settings['show_excerpt'],
				'show_badges'  => ! isset( $settings['show_badges'] ) || 'yes' === $settings['show_badges'],
				'ordering'     => $ordering,
				'order_action' => $ordering ? admin_url( 'admin-post.php' ) : '',
				'order_label'  => isset( $settings['order_label'] ) && '' !== (string) $settings['order_label']
					? (string) $settings['order_label']
					: __( 'Add to order', 'cafe-core' ),
				'currency'     => PriceResolver::currency(),
				'empty_text'   => __( 'Add products in CafePress → Menu products.', 'cafe-core' ),
			)
		);
	}

	/**
	 * Category slug => name, plus "everything".
	 *
	 * @return array<string,string>
	 */
	private function category_options(): array {
		$out = array( '' => __( 'Every category', 'cafe-core' ) );

		foreach ( Data::categories( true ) as $category ) {
			$out[ (string) $category['slug'] ] = (string) $category['name'];
		}

		return $out;
	}
}
