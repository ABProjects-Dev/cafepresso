<?php
/**
 * Writes a demo preset into the site.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Demo;

use CafePresso\CafeCore\Core\Settings;
use CafePresso\CafeCore\Helpers\Pages;
use CafePresso\CafeCore\Menu\CategoryTaxonomy;
use CafePresso\CafeCore\Products\OptionGroup;
use CafePresso\CafeCore\Products\ProductMeta;
use CafePresso\CafeCore\Products\ProductPostType;
use CafePresso\CafeCore\Reservations\TableRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs one preset: settings, hours, categories, products, option groups,
 * tables and pages.
 *
 * Three rules make this safe to run on a live site rather than only on a fresh
 * one:
 *
 *  1. **Idempotent by slug.** A category, page, table or option-group preset that
 *     already exists with the same slug is reused, not duplicated. Running the
 *     installer twice leaves one of everything.
 *  2. **Never destructive.** Nothing is deleted and no existing product is
 *     edited; if the menu already has items, the products are skipped entirely
 *     and reported, because overwriting a real menu with demo coffees would be
 *     the single worst thing this class could do.
 *  3. **Reported, not silent.** Every step returns what it did, so the admin
 *     screen can say "12 products created, 3 skipped" instead of claiming
 *     success.
 *
 * `$dry_run` walks the same code and counts without writing, which is what lets
 * the admin screen show a preview and the tests assert on the plan.
 */
final class Installer {

	/** Option recording which preset was installed and when. */
	const OPTION_INSTALLED = 'cafecore_demo_preset';

	/**
	 * Installs a preset.
	 *
	 * @param string $key     Preset slug.
	 * @param bool   $dry_run Count only, write nothing.
	 * @return array<string,mixed>|\WP_Error Report, or an error for an unknown preset.
	 */
	public static function install( string $key, bool $dry_run = false ) {
		$preset = Presets::get( $key );

		if ( null === $preset ) {
			return new \WP_Error(
				'cafecore_unknown_preset',
				__( 'That demo preset does not exist.', 'cafepresso' ),
				array( 'status' => 404 )
			);
		}

		$report = array(
			'key'             => $key,
			'dry_run'         => $dry_run,
			'settings'        => false,
			'categories'      => array( 'created' => 0, 'reused' => 0 ),
			'products'        => array( 'created' => 0, 'skipped' => 0 ),
			'option_groups'   => array( 'created' => 0, 'reused' => 0 ),
			'tables'          => array( 'created' => 0, 'reused' => 0 ),
			'pages'           => array( 'created' => 0, 'reused' => 0 ),
			'skipped_reasons' => array(),
		);

		if ( ! $dry_run ) {
			Settings::update( (array) $preset['settings'] );
			$report['settings'] = true;

			self::install_hours( (array) $preset['hours'] );
		}

		$category_ids = self::install_categories( (array) $preset['categories'], $dry_run, $report );
		$groups       = self::install_option_groups( (array) $preset['option_groups'], $dry_run, $report );

		self::install_products( (array) $preset['products'], $category_ids, $groups, $dry_run, $report );
		self::install_tables( (array) $preset['tables'], $dry_run, $report );
		self::install_pages( (array) $preset['pages'], $dry_run, $report );

		if ( ! $dry_run ) {
			update_option(
				self::OPTION_INSTALLED,
				array(
					'key' => $key,
					'at'  => time(),
				),
				false
			);

			// The pages a preset fills only exist after Pages::install() has run,
			// and a product row is useless without the menu page pointing at it.
			Pages::install();
		}

		return $report;
	}

	/**
	 * What has been installed, if anything.
	 *
	 * @return array{key:string,at:int}|null
	 */
	public static function installed(): ?array {
		$value = get_option( self::OPTION_INSTALLED, array() );

		if ( ! is_array( $value ) || empty( $value['key'] ) ) {
			return null;
		}

		return array(
			'key' => (string) $value['key'],
			'at'  => (int) ( $value['at'] ?? 0 ),
		);
	}

	/**
	 * Expands the preset's compact hours into the schema's seven-day shape.
	 *
	 * A preset only writes the days that differ from the cafe default (Monday to
	 * Friday 09:00–18:00), so the data stays readable. `Schema::sanitize_week()`
	 * fills the rest.
	 *
	 * @param array<string,mixed> $hours Preset hours.
	 * @return array<string,array<string,mixed>>
	 */
	public static function week( array $hours ): array {
		$weekday = isset( $hours['weekday'] ) ? (array) $hours['weekday'] : array( 'open' => '09:00', 'close' => '18:00' );
		$week    = array();

		foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' ) as $day ) {
			$week[ $day ] = $weekday;
		}

		foreach ( array( 'saturday', 'sunday' ) as $day ) {
			$week[ $day ] = isset( $hours[ $day ] ) ? (array) $hours[ $day ] : array( 'closed' => true );
		}

		return $week;
	}

	/**
	 * @param array<string,mixed> $hours Preset hours.
	 * @return void
	 */
	private static function install_hours( array $hours ): void {
		Settings::update_value( 'hours.weekly', self::week( $hours ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $categories Preset categories.
	 * @param bool                           $dry_run    Count only.
	 * @param array<string,mixed>            $report     Report, by reference.
	 * @return array<string,int> Category name => term id.
	 */
	private static function install_categories( array $categories, bool $dry_run, array &$report ): array {
		$ids = array();

		foreach ( $categories as $category ) {
			$name = isset( $category['name'] ) ? (string) $category['name'] : '';
			$slug = sanitize_title( $name );

			if ( '' === $name || '' === $slug ) {
				continue;
			}

			$existing = self::term_by_slug( $slug );

			if ( null !== $existing ) {
				$ids[ $name ] = (int) $existing->term_id;
				++$report['categories']['reused'];
				continue;
			}

			++$report['categories']['created'];

			if ( $dry_run ) {
				continue;
			}

			$created = wp_insert_term(
				$name,
				CategoryTaxonomy::TAXONOMY,
				array(
					'slug'        => $slug,
					'description' => isset( $category['description'] ) ? (string) $category['description'] : '',
				)
			);

			if ( is_wp_error( $created ) || empty( $created['term_id'] ) ) {
				--$report['categories']['created'];
				$report['skipped_reasons'][] = sprintf(
					/* translators: %s: category name. */
					__( 'Category "%s" could not be created.', 'cafepresso' ),
					$name
				);
				continue;
			}

			$ids[ $name ] = (int) $created['term_id'];

			update_term_meta( (int) $created['term_id'], CategoryTaxonomy::META_SORT, count( $ids ) );
			update_term_meta( (int) $created['term_id'], CategoryTaxonomy::META_ACTIVE, 1 );

			if ( isset( $category['icon'] ) ) {
				update_term_meta( (int) $created['term_id'], CategoryTaxonomy::META_ICON, (string) $category['icon'] );
			}
		}

		return $ids;
	}

	/**
	 * Option-group presets, by name. Reused when a preset with the same title exists.
	 *
	 * @param array<int,array<string,mixed>> $groups  Preset groups.
	 * @param bool                            $dry_run Count only.
	 * @param array<string,mixed>             $report  Report, by reference.
	 * @return array<string,int> Group name => preset post id.
	 */
	private static function install_option_groups( array $groups, bool $dry_run, array &$report ): array {
		$ids = array();

		foreach ( $groups as $group ) {
			$name = isset( $group['name'] ) ? (string) $group['name'] : '';

			if ( '' === $name ) {
				continue;
			}

			foreach ( OptionGroup::presets() as $existing_group ) {
				if ( $existing_group instanceof \WP_Post && (string) $existing_group->post_title === $name ) {
					$ids[ $name ] = (int) $existing_group->ID;
					++$report['option_groups']['reused'];
					continue 2;
				}
			}

			++$report['option_groups']['created'];

			if ( $dry_run ) {
				continue;
			}

			$options = array();

			foreach ( (array) ( $group['options'] ?? array() ) as $position => $option ) {
				$options[] = array(
					'label'       => isset( $option['label'] ) ? (string) $option['label'] : '',
					'price_delta' => isset( $option['delta'] ) ? (float) $option['delta'] : 0.0,
					'is_default'  => 0 === $position,
					'is_active'   => true,
				);
			}

			$created = OptionGroup::save_preset(
				0,
				array(
					'title'     => $name,
					'selection' => 'checkbox' === ( $group['type'] ?? 'radio' ) ? OptionGroup::SELECT_MULTIPLE : OptionGroup::SELECT_SINGLE,
					'required'  => false,
					'options'   => $options,
				)
			);

			if ( is_wp_error( $created ) ) {
				--$report['option_groups']['created'];
				$report['skipped_reasons'][] = $created->get_error_message();
				continue;
			}

			$ids[ $name ] = (int) $created;
		}

		return $ids;
	}

	/**
	 * Products, attached to their category. Skipped entirely when the menu already
	 * has items, so a real menu is never replaced by demo food.
	 *
	 * @param array<int,array<string,mixed>> $products     Preset products.
	 * @param array<string,int>              $category_ids Category name => term id.
	 * @param array<string,int>              $groups       Group name => preset id.
	 * @param bool                           $dry_run      Count only.
	 * @param array<string,mixed>            $report       Report, by reference.
	 * @return void
	 */
	private static function install_products( array $products, array $category_ids, array $groups, bool $dry_run, array &$report ): void {
		$existing = self::product_count();

		if ( $existing > 0 ) {
			$report['products']['skipped'] = count( $products );
			$report['skipped_reasons'][]   = sprintf(
				/* translators: %d: number of existing menu items. */
				__( 'The menu already has %d item(s); demo products were not added. Delete them first if you want the demo menu.', 'cafepresso' ),
				$existing
			);

			return;
		}

		foreach ( $products as $position => $product ) {
			$title = isset( $product['title'] ) ? (string) $product['title'] : '';

			if ( '' === $title ) {
				continue;
			}

			++$report['products']['created'];

			if ( $dry_run ) {
				continue;
			}

			$post_id = wp_insert_post(
				array(
					'post_type'    => ProductPostType::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_excerpt' => isset( $product['excerpt'] ) ? (string) $product['excerpt'] : '',
					'menu_order'   => $position,
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				--$report['products']['created'];
				$report['skipped_reasons'][] = $post_id->get_error_message();
				continue;
			}

			$meta = array(
				ProductMeta::PRICE => isset( $product['price'] ) ? (float) $product['price'] : 0.0,
				ProductMeta::STOCK => ProductMeta::STOCK_IN,
			);

			if ( ! empty( $product['featured'] ) ) {
				$meta[ ProductMeta::IS_FEATURED ] = true;
			}

			if ( isset( $product['badge'] ) ) {
				$meta[ ProductMeta::BADGE ] = (string) $product['badge'];
			}

			// Option groups are snapshotted per product, so a later edit to the
			// preset never rewrites a menu the guest has already seen.
			$applied = array();

			foreach ( $groups as $group_name => $preset_id ) {
				$snapshot = OptionGroup::snapshot_from_preset( $preset_id );

				if ( null !== $snapshot ) {
					$applied[] = $snapshot;
				}
			}

			if ( $applied ) {
				$meta[ ProductMeta::OPTION_GROUPS ] = $applied;
			}

			ProductMeta::save( (int) $post_id, $meta );

			$category = isset( $product['category'] ) ? (string) $product['category'] : '';

			if ( '' !== $category && isset( $category_ids[ $category ] ) ) {
				wp_set_object_terms( (int) $post_id, array( (int) $category_ids[ $category ] ), CategoryTaxonomy::TAXONOMY );
			}
		}
	}

	/**
	 * Tables, reused by code.
	 *
	 * @param array<int,array<string,mixed>> $tables  Preset tables.
	 * @param bool                            $dry_run Count only.
	 * @param array<string,mixed>             $report  Report, by reference.
	 * @return void
	 */
	private static function install_tables( array $tables, bool $dry_run, array &$report ): void {
		foreach ( $tables as $position => $table ) {
			$name = isset( $table['name'] ) ? (string) $table['name'] : '';

			if ( '' === $name ) {
				continue;
			}

			$code = TableRepository::slug_for( $name );

			if ( null !== TableRepository::by_code( $code ) ) {
				++$report['tables']['reused'];
				continue;
			}

			++$report['tables']['created'];

			if ( $dry_run ) {
				continue;
			}

			$saved = TableRepository::save(
				array(
					'name'       => $name,
					'code'       => $code,
					'capacity'   => isset( $table['capacity'] ) ? (int) $table['capacity'] : 2,
					'zone'       => isset( $table['zone'] ) ? (string) $table['zone'] : '',
					'sort_order' => $position,
					'is_active'  => true,
				)
			);

			if ( is_string( $saved ) ) {
				--$report['tables']['created'];
				$report['skipped_reasons'][] = sprintf(
					/* translators: 1: table name, 2: reason code. */
					__( 'Table "%1$s" was not created (%2$s).', 'cafepresso' ),
					$name,
					$saved
				);
			}
		}
	}

	/**
	 * Extra pages a preset adds ("our story", "pre-order a loaf").
	 *
	 * @param array<int,array<string,mixed>> $pages   Preset pages.
	 * @param bool                            $dry_run Count only.
	 * @param array<string,mixed>             $report  Report, by reference.
	 * @return void
	 */
	private static function install_pages( array $pages, bool $dry_run, array &$report ): void {
		foreach ( $pages as $page ) {
			$slug  = isset( $page['slug'] ) ? sanitize_title( (string) $page['slug'] ) : '';
			$title = isset( $page['title'] ) ? (string) $page['title'] : '';

			if ( '' === $slug || '' === $title ) {
				continue;
			}

			$found = function_exists( 'get_page_by_path' ) ? get_page_by_path( $slug, OBJECT, 'page' ) : null;

			if ( $found instanceof \WP_Post ) {
				++$report['pages']['reused'];
				continue;
			}

			++$report['pages']['created'];

			if ( $dry_run ) {
				continue;
			}

			$created = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_name'    => $slug,
					'post_content' => isset( $page['content'] ) ? (string) $page['content'] : '',
				),
				true
			);

			if ( is_wp_error( $created ) ) {
				--$report['pages']['created'];
				$report['skipped_reasons'][] = $created->get_error_message();
			}
		}
	}

	/**
	 * @param string $slug Term slug.
	 * @return \WP_Term|null
	 */
	private static function term_by_slug( string $slug ): ?\WP_Term {
		if ( ! function_exists( 'get_term_by' ) ) {
			return null;
		}

		$term = get_term_by( 'slug', $slug, CategoryTaxonomy::TAXONOMY );

		return $term instanceof \WP_Term ? $term : null;
	}

	/**
	 * How many menu items already exist, ignoring revisions and trash.
	 *
	 * @return int
	 */
	private static function product_count(): int {
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}

		$posts = get_posts(
			array(
				'post_type'      => ProductPostType::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		return is_array( $posts ) ? count( $posts ) : 0;
	}
}
