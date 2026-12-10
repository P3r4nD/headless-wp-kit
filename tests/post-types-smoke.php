<?php
/**
 * Smoke test for the content type manager.
 *
 * Run with:
 *   wp eval-file tests/post-types-smoke.php
 *
 * It saves a temporary schema, registers it, checks the post type and the meta
 * fields and restores the previous option. It never leaves a type behind.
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

$failures = array();
$original = get_option( 'hwk_content_types', null );

$schema = array(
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
					'input'    => 'text',
					'label'    => 'Ciudad',
					'required' => true,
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
			),
		),
	),
);

$saved = hwk_content_types_save( $schema );

if ( is_wp_error( $saved ) ) {
	fwrite( STDERR, 'SAVE ERROR: ' . $saved->get_error_message() . "\n" );
	if ( null === $original ) {
		delete_option( 'hwk_content_types' );
	} else {
		update_option( 'hwk_content_types', $original, false );
	}
	exit( 1 );
}

hwk_register_content_types();
hwk_register_content_type_fields();

$checks = array(
	'type registered'        => post_type_exists( 'hwk_museum' ),
	'type rest base'         => 'museums' === ( get_post_type_object( 'hwk_museum' )->rest_base ?? '' ),
	'type field registered'  => registered_meta_key_exists( 'post', 'city', 'hwk_museum' ),
	'post field registered'  => registered_meta_key_exists( 'post', 'museum_id', 'post' ),
	'type uuid'              => ! empty( $saved['types']['museum']['id'] ),
	'field uuid'             => ! empty( $saved['fields']['post']['museum_id']['id'] ),
	'field type derived'     => 'integer' === $saved['fields']['post']['museum_id']['type'],
	'export works'           => is_string( hwk_content_types_export() ) && '' !== hwk_content_types_export(),
);

$collision = hwk_content_types_validate_schema(
	hwk_content_types_normalize(
		array(
		'version'  => 1,
		'revision' => 1,
		'types'    => array(
			'one' => array(
				'slug'   => 'hwk_repeated',
				'labels' => array( 'name' => 'One' ),
				'args'   => array(),
				'fields' => array(),
			),
			'two' => array(
				'slug'   => 'hwk_repeated',
				'labels' => array( 'name' => 'Two' ),
				'args'   => array(),
				'fields' => array(),
			),
		),
		'fields'   => array(),
		)
	)
);

$checks['duplicate slug detected'] = ! empty( $collision );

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

echo "SMOKE OK\n";
