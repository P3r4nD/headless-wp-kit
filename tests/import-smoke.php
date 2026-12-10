<?php
/**
 * Import smoke test.
 *
 * Run with: wp eval-file tests/import-smoke.php
 *
 * Covers dry-run, create, upsert, validation, post type imports and the
 * capability. Cleans up the created posts and restores the schema.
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
$created  = array();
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
				'city'    => array(
					'input'    => 'text',
					'label'    => 'Ciudad',
					'required' => true,
				),
				'country' => array(
					'input'   => 'select',
					'label'   => 'País',
					'options' => array(
						'ES' => 'España',
						'FR' => 'Francia',
					),
				),
				'website' => array(
					'input' => 'url',
					'label' => 'Web',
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
	exit( 1 );
}

$schema = $saved;

hwk_grant_content_types_capability();
hwk_grant_import_capability();

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$admin  = (int) ( $admins[0] ?? 0 );
wp_set_current_user( $admin );

hwk_register_content_types();
hwk_register_content_type_fields();

/**
 * Run one import request.
 *
 * @param array $payload Payload.
 * @return WP_REST_Response|WP_Error
 */
function hwk_import_smoke_request( array $payload ) {
	$request = new WP_REST_Request( 'POST', '/headless/v1/import' );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_body( wp_json_encode( $payload ) );

	return rest_do_request( $request );
}

$museum_item = array(
	'slug'   => 'musee-smoke',
	'title'  => 'Museo de Prueba',
	'lang'   => 'es',
	'fields' => array(
		'city'    => 'París',
		'country' => 'FR',
		'website' => 'https://example.org',
	),
);

$before = count( get_posts( array( 'post_type' => 'hwk_museum', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'    => 'museum',
		'mode'    => 'upsert',
		'status'  => 'publish',
		'dry_run' => true,
		'items'   => array( $museum_item ),
	)
);
$data = $response->get_data();
$checks['dry-run status'] = 200 === $response->get_status();
$checks['dry-run action'] = 'would_create' === ( $data['items'][0]['action'] ?? '' );
$checks['dry-run no write'] = $before === count( get_posts( array( 'post_type' => 'hwk_museum', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'   => 'museum',
		'mode'   => 'upsert',
		'status' => 'publish',
		'items'  => array( $museum_item ),
	)
);
$data = $response->get_data();
$museum_id = (int) ( $data['items'][0]['id'] ?? 0 );
$checks['create status'] = 200 === $response->get_status();
$checks['create action'] = 'created' === ( $data['items'][0]['action'] ?? '' );
$checks['create meta']   = 'París' === get_post_meta( $museum_id, 'city', true );

if ( $museum_id ) {
	$created[] = $museum_id;
}

$response = hwk_import_smoke_request(
	array(
		'type'   => 'museum',
		'mode'   => 'upsert',
		'status' => 'publish',
		'items'  => array(
			array_merge(
				$museum_item,
				array( 'title' => 'Museo de Prueba actualizado' )
			),
		),
	)
);
$data = $response->get_data();
$checks['upsert action'] = 'updated' === ( $data['items'][0]['action'] ?? '' );
$checks['upsert id']     = $museum_id === (int) ( $data['items'][0]['id'] ?? 0 );
$checks['upsert title']  = 'Museo de Prueba actualizado' === get_the_title( $museum_id );
$checks['upsert unique'] = 1 === count( get_posts( array( 'post_type' => 'hwk_museum', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'  => 'museum',
		'mode'  => 'upsert',
		'items' => array(
			array(
				'slug'   => 'musee-invalid',
				'title'  => 'Inválido',
				'fields' => array( 'nope' => 'x' ),
			),
		),
	)
);
$checks['unknown field'] = 422 === $response->get_status();

$response = hwk_import_smoke_request(
	array(
		'type'  => 'museum',
		'mode'  => 'create',
		'items' => array( $museum_item ),
	)
);
$checks['create duplicate'] = 422 === $response->get_status();

$response = hwk_import_smoke_request(
	array(
		'type'  => 'museum',
		'mode'  => 'update',
		'items' => array(
			array(
				'slug'   => 'no-existe',
				'fields' => array( 'city' => 'Madrid' ),
			),
		),
	)
);
$checks['update missing'] = 422 === $response->get_status();

$post_id = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_title'  => 'Post de prueba import',
		'post_status' => 'publish',
	)
);

if ( $post_id && ! is_wp_error( $post_id ) ) {
	$created[] = $post_id;

	$response = hwk_import_smoke_request(
		array(
			'type'  => 'post',
			'mode'  => 'upsert',
			'items' => array(
				array(
					'id'     => $post_id,
					'fields' => array( 'museum_id' => $museum_id ),
				),
			),
		)
	);
	$data = $response->get_data();
	$checks['post import status'] = 200 === $response->get_status();
	$checks['post import action'] = 'updated' === ( $data['items'][0]['action'] ?? '' );
	$checks['post import meta']   = $museum_id === (int) get_post_meta( $post_id, 'museum_id', true );
	$checks['post status kept']   = 'publish' === get_post_status( $post_id );
}

$subscribers = get_users( array( 'role' => 'subscriber', 'number' => 1, 'fields' => 'ID' ) );

if ( ! empty( $subscribers[0] ) ) {
	wp_set_current_user( (int) $subscribers[0] );
	$response = hwk_import_smoke_request(
		array(
			'type'  => 'museum',
			'mode'  => 'upsert',
			'items' => array( $museum_item ),
		)
	);
	$checks['capability'] = 401 === $response->get_status() || 403 === $response->get_status();
	wp_set_current_user( $admin );
} else {
	$checks['capability'] = true;
}

$checks['schema still valid'] = ! is_wp_error( hwk_content_types_save( $schema ) );

foreach ( $checks as $name => $ok ) {
	echo ( $ok ? 'OK ' : 'FAIL ' ) . $name . "\n";

	if ( ! $ok ) {
		$failures[] = $name;
	}
}

foreach ( $created as $post_id ) {
	wp_delete_post( $post_id, true );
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

echo "IMPORT SMOKE OK\n";
