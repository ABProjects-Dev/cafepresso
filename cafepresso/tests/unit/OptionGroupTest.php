<?php
/**
 * Option group sanitizer tests.
 *
 * These protect the product editor: whatever the browser posts, the stored group
 * must be internally consistent and impossible to "not satisfy".
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

use CafePresso\CafeCore\Products\OptionGroup;
use CafePresso\CafeCore\Products\PriceResolver;

/**
 * Builds a raw group array for the sanitizer.
 *
 * @param array $overrides Top level overrides.
 * @param array $options   Option rows.
 * @return array
 */
function cafecore_test_group( array $overrides = array(), array $options = array() ): array {
	return array_merge(
		array(
			'id'           => 'grp1',
			'title'        => 'Size',
			'description'  => '',
			'selection'    => 'single',
			'required'     => false,
			'min_selected' => 0,
			'max_selected' => 0,
			'options'      => $options,
		),
		$overrides
	);
}

/**
 * @param string $id    Option id.
 * @param string $label Label.
 * @param mixed  $delta Price delta.
 * @param bool   $def   Default flag.
 * @param bool   $active Active flag.
 * @return array
 */
function cafecore_test_option( string $id, string $label, $delta = 0, bool $def = false, bool $active = true ): array {
	return array(
		'id'          => $id,
		'label'       => $label,
		'price_delta' => $delta,
		'is_default'  => $def,
		'is_active'   => $active,
		'sku_suffix'  => '',
	);
}

test( 'OptionGroup: a group without a title or options is dropped', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group( array( 'title' => '' ), array( cafecore_test_option( 'a', 'Small' ) ) ),
			cafecore_test_group( array( 'id' => 'grp2' ), array() ),
		)
	);

	Assert::same( 0, count( $groups ) );
} );

test( 'OptionGroup: empty option labels are ignored, not stored as blanks', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array(),
				array(
					cafecore_test_option( 'a', 'Small' ),
					cafecore_test_option( 'b', '   ' ),
					cafecore_test_option( 'c', 'Large' ),
				)
			),
		)
	);

	Assert::same( 2, count( $groups[0]['options'] ) );
	Assert::same( 'Small', $groups[0]['options'][0]['label'] );
	Assert::same( 'Large', $groups[0]['options'][1]['label'] );
} );

test( 'OptionGroup: single selection forces max 1 and clears min', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array( 'selection' => 'single', 'min_selected' => 3, 'max_selected' => 5 ),
				array( cafecore_test_option( 'a', 'Small' ), cafecore_test_option( 'b', 'Large' ) )
			),
		)
	);

	Assert::same( 0, $groups[0]['min_selected'] );
	Assert::same( 1, $groups[0]['max_selected'] );
} );

test( 'OptionGroup: multi select min/max stay consistent and satisfiable', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array( 'selection' => 'multiple', 'required' => true, 'min_selected' => 0, 'max_selected' => 10 ),
				array(
					cafecore_test_option( 'a', 'Vanilla', 5000 ),
					cafecore_test_option( 'b', 'Caramel', 5000 ),
					cafecore_test_option( 'c', 'Hazelnut', 5000, false, false ),
				)
			),
		)
	);

	$group = $groups[0];

	// Required => at least one; two active options => max cannot exceed two.
	Assert::same( 1, $group['min_selected'] );
	Assert::same( 2, $group['max_selected'] );
	Assert::true( $group['required'] );
} );

test( 'OptionGroup: only one default survives, and required single groups get one', function () {
	$many = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array(),
				array(
					cafecore_test_option( 'a', 'Small', 0, true ),
					cafecore_test_option( 'b', 'Medium', 5000, true ),
					cafecore_test_option( 'c', 'Large', 9000, true ),
				)
			),
		)
	);

	$defaults = array_filter( $many[0]['options'], static function ( $o ) { return $o['is_default']; } );
	Assert::same( 1, count( $defaults ) );

	$required = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array( 'required' => true ),
				array( cafecore_test_option( 'a', 'Small' ), cafecore_test_option( 'b', 'Large' ) )
			),
		)
	);

	Assert::true( ! empty( $required[0]['options'][0]['is_default'] ), 'first active option becomes the default' );
} );

test( 'OptionGroup: a group with every option inactive is removed', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array(),
				array(
					cafecore_test_option( 'a', 'Small', 0, false, false ),
					cafecore_test_option( 'b', 'Large', 0, false, false ),
				)
			),
		)
	);

	Assert::same( 0, count( $groups ) );
} );

test( 'OptionGroup: duplicate ids are made unique inside a group and across groups', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group( array( 'id' => 'dup' ), array( cafecore_test_option( 'x', 'A' ), cafecore_test_option( 'x', 'B' ) ) ),
			cafecore_test_group( array( 'id' => 'dup', 'title' => 'Milk' ), array( cafecore_test_option( 'y', 'Oat' ) ) ),
		)
	);

	Assert::same( 2, count( $groups ) );
	Assert::true( $groups[0]['id'] !== $groups[1]['id'] );
	Assert::true( $groups[0]['options'][0]['id'] !== $groups[0]['options'][1]['id'] );
} );

test( 'OptionGroup: price deltas are numeric, bounded and rounded', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array(),
				array(
					cafecore_test_option( 'a', 'Normal', '۱۲۵۰۰' ),
					cafecore_test_option( 'b', 'Absurd', 999999999999 ),
					cafecore_test_option( 'c', 'Junk', 'free' ),
					cafecore_test_option( 'd', 'Decimal', '1500.55555' ),
				)
			),
		)
	);

	$options = $groups[0]['options'];

	Assert::floatEquals( 12500.0, (float) $options[0]['price_delta'] );
	Assert::floatEquals( 100000000.0, (float) $options[1]['price_delta'], 0.001, 'bounded to 1e8' );
	Assert::floatEquals( 0.0, (float) $options[2]['price_delta'], 0.001, 'junk becomes 0' );
	Assert::floatEquals( 1500.5556, (float) $options[3]['price_delta'], 0.0001, 'rounded to 4dp' );
} );

test( 'OptionGroup: at most 12 groups and 30 options are kept', function () {
	$many_groups = array();
	for ( $i = 1; $i <= 20; $i++ ) {
		$many_groups[] = cafecore_test_group( array( 'id' => 'g' . $i, 'title' => 'Group ' . $i ), array( cafecore_test_option( 'a', 'A' ) ) );
	}

	Assert::same( OptionGroup::MAX_GROUPS_PER_PRODUCT, count( OptionGroup::sanitize_groups( $many_groups ) ) );

	$many_options = array();
	for ( $i = 1; $i <= 40; $i++ ) {
		$many_options[] = cafecore_test_option( 'o' . $i, 'Option ' . $i );
	}

	$groups = OptionGroup::sanitize_groups( array( cafecore_test_group( array(), $many_options ) ) );

	Assert::same( OptionGroup::MAX_OPTIONS_PER_GROUP, count( $groups[0]['options'] ) );
} );

test( 'OptionGroup: a JSON string is accepted (used by the REST layer)', function () {
	$json = wp_json_encode(
		array( cafecore_test_group( array(), array( cafecore_test_option( 'a', 'Small', 0 ) ) ) )
	);

	$groups = OptionGroup::sanitize_groups( $json );

	Assert::same( 1, count( $groups ) );
	Assert::same( 'Size', $groups[0]['title'] );
} );

test( 'OptionGroup: junk input never throws', function () {
	Assert::same( array(), OptionGroup::sanitize_groups( null ) );
	Assert::same( array(), OptionGroup::sanitize_groups( 'not json' ) );
	Assert::same( array(), OptionGroup::sanitize_groups( array( 'x', 42, array() ) ) );
} );

test( 'OptionGroup: a group remembers its preset, and only a real preset id counts', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group( array( 'id' => 'grp-12', 'preset_id' => '12' ), array( cafecore_test_option( 's', 'Small' ) ) ),
			cafecore_test_group( array( 'id' => 'grp-34' ), array( cafecore_test_option( 'm', 'Medium' ) ) ),
			cafecore_test_group( array( 'id' => 'milk', 'preset_id' => '-3' ), array( cafecore_test_option( 'o', 'Oat' ) ) ),
		)
	);

	Assert::same( 12, $groups[0]['preset_id'], 'the preset survives a save' );
	Assert::same( 0, $groups[1]['preset_id'] );
	Assert::same( 0, $groups[2]['preset_id'], 'a negative id is not a preset' );

	// The second group is merely called "grp-34": that is not a link to preset
	// 34, and must not stop the owner from attaching preset 34 for real.
	Assert::same( array( 12 ), OptionGroup::used_preset_ids( $groups ) );

	$stripped = OptionGroup::sanitize_groups(
		array( cafecore_test_group( array( 'id' => 'grp-12' ), array( cafecore_test_option( 's', 'Small' ) ) ) )
	);

	Assert::same( array(), OptionGroup::used_preset_ids( $stripped ) );
} );

test( 'OptionGroup: default selection follows required groups only', function () {
	$groups = OptionGroup::sanitize_groups(
		array(
			cafecore_test_group(
				array( 'id' => 'size', 'required' => true ),
				array( cafecore_test_option( 's', 'Small' ), cafecore_test_option( 'm', 'Medium', 5000, true ) )
			),
			cafecore_test_group(
				array( 'id' => 'extra', 'title' => 'Extras', 'selection' => 'multiple', 'required' => false ),
				array( cafecore_test_option( 'e', 'Shot', 8000, true ) )
			),
		)
	);

	$defaults = PriceResolver::default_selection( $groups );

	Assert::same( array( 'm' ), $defaults );
} );
