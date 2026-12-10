<?php
/**
 * Editor script smoke test for T14-T16.
 *
 * Run with: wp eval-file tests/post-types-editor-smoke.php
 *
 * Saves a temporary schema, triggers the block editor assets hook and checks
 * the script, the asset file and the localized schema, then restores the
 * option.
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

add_filter(
	'hwk_feature_enabled',
	static function ( $enabled, $feature ) {
		return 'content_types' === $feature ? true : $enabled;
	},
	10,
	2
);

$original = get_option( 'hwk_content_types', null );
$schema   = array(
	'version'  => 1,
	'revision' => 1,
	'types'    => array(
		'museum' => array(
			'slug'   => 'hwk_museum',
			'labels' => array(
				'name'          => 'Museos',
				'singular_name' => 'Museo',
			),
			'args'   => array(
				'public'       => false,
				'show_in_rest' => true,
				'rest_base'    => 'museums',
				'supports'     => array( 'title', 'thumbnail' ),
			),
			'fields' => array(
				'city' => array(
					'input' => 'text',
					'label' => 'Ciudad',
				),
			),
		),
	),
	'fields'   => array(
		'post' => array(
			'museum_id' => array(
				'input'     => 'post_reference',
				'post_type' => 'museum',
				'label'     => 'Museo',
				'condition' => array(
					'taxonomy' => 'category',
					'terms'    => array( 'exposiciones', 'expositions' ),
				),
			),
		),
	),
);

$saved = hwk_content_types_save( $schema );

if ( is_wp_error( $saved ) ) {
	fwrite( STDERR, 'SAVE ERROR: ' . $saved->get_error_message() . "\n" );
	exit( 1 );
}

hwk_content_types_editor_assets();

$data = (string) wp_scripts()->get_data( 'hwk-content-types-editor', 'data' );

$checks = array(
	'asset file'             => is_readable( HWK_DIR . 'assets/build/editor.asset.php' ),
	'editor script enqueued' => wp_script_is( 'hwk-content-types-editor', 'enqueued' ),
	'localized schema'       => str_contains( $data, 'hwkContentTypesEditor' ),
	'field in schema'        => str_contains( $data, 'museum_id' ),
	'condition in schema'    => str_contains( $data, 'exposiciones' ),
	'language localized'     => str_contains( $data, '"lang"' ),
);

$failures = array();

foreach ( $checks as $name => $ok ) {
	echo ( $ok ? 'OK ' : 'FAIL ' ) . $name . "\n";

	if ( ! $ok ) {
		$failures[] = $name;
	}
}

if ( null === $original ) {
	delete_option( 'hwk_content_types' );
} else {
	update_option( 'hwk_content_types', $original, false );
}

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "EDITOR SMOKE OK\n";
