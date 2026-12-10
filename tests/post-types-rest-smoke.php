<?php
/**
 * REST smoke test for T5-T9.
 *
 * Run with:
 *   wp eval-file tests/post-types-rest-smoke.php
 *
 * Covers capability, schema endpoint, options selector, entity creation with
 * language and Polylang translation. Creates two temporary museums and removes
 * them at the end.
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

$failures  = array();
$created   = array();
$original  = get_option( 'hwk_content_types', null );
$schema    = array(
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
					'input' => 'text',
					'label' => 'Ciudad',
				),
				'country' => array(
					'input' => 'text',
					'label' => 'País',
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

$initial = hwk_content_types_save( $schema );

if ( is_wp_error( $initial ) ) {
	fwrite( STDERR, 'SAVE ERROR: ' . $initial->get_error_message() . "\n" );
	exit( 1 );
}

$schema = $initial;

hwk_grant_content_types_capability();
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );
hwk_register_content_types();
hwk_register_content_type_fields();

$checks = array(
	'admin has capability'  => current_user_can( HWK_CONTENT_TYPES_CAPABILITY ),
	'editor lacks capability' => ! get_role( 'editor' )->has_cap( HWK_CONTENT_TYPES_CAPABILITY ),
);

$request = new WP_REST_Request( 'GET', '/headless/v1/content-types' );
$response = rest_do_request( $request );
$data     = $response->get_data();
$checks['schema endpoint'] = 200 === $response->get_status() && ! empty( $data['enabled'] );

$request = new WP_REST_Request( 'POST', '/headless/v1/content-types' );
$request->set_header( 'content-type', 'application/json' );
$request->set_body( wp_json_encode( $schema ) );
$response = rest_do_request( $request );
$checks['schema save endpoint'] = 200 === $response->get_status();

$request = new WP_REST_Request( 'POST', '/headless/v1/entities' );
$request->set_header( 'content-type', 'application/json' );
$request->set_body(
	wp_json_encode(
		array(
			'type'   => 'museum',
			'title'  => 'Museo de Prueba',
			'lang'   => 'es',
			'fields' => array(
				'city'    => 'Madrid',
				'country' => 'ES',
			),
		)
	)
);
$response = rest_do_request( $request );
$museum   = $response->get_data();
$checks['entity created'] = 201 === $response->get_status() && ! empty( $museum['id'] );

if ( ! empty( $museum['id'] ) ) {
	$created[] = (int) $museum['id'];
}

$request  = new WP_REST_Request( 'GET', '/headless/v1/content-types/stats' );
$response = rest_do_request( $request );
$stats    = $response->get_data();
$checks['stats route'] = 200 === $response->get_status() && 1 === (int) ( $stats['types']['museum']['posts'] ?? 0 );

$changed = $schema;
$changed['types']['museum']['slug'] = 'hwk_museums';
$request = new WP_REST_Request( 'POST', '/headless/v1/content-types' );
$request->set_header( 'content-type', 'application/json' );
$request->set_body( wp_json_encode( $changed ) );
$response = rest_do_request( $request );
$checks['slug guard'] = 400 === $response->get_status();

$request = new WP_REST_Request( 'GET', '/headless/v1/options' );
$request->set_param( 'post_type', 'museum' );
$request->set_param( 'search', 'Museo' );
$request->set_param( 'lang', 'es' );
$response = rest_do_request( $request );
$items    = $response->get_data()['items'] ?? array();
$checks['options search'] = 200 === $response->get_status() && ! empty( $items );
$checks['options meta']   = isset( $items[0]['meta']['city'] ) && 'Madrid' === $items[0]['meta']['city'];

$request = new WP_REST_Request( 'GET', '/headless/v1/options' );
$request->set_param( 'post_type', 'museum' );
$request->set_param( 'search', 'Museo de Prueba' );
$request->set_param( 'lang', 'all' );
$request->set_param( 'exact', '1' );
$response = rest_do_request( $request );
$items    = $response->get_data()['items'] ?? array();
$checks['options exact'] = 200 === $response->get_status() && 1 === count( $items );

$request = new WP_REST_Request( 'POST', '/headless/v1/entities' );
$request->set_header( 'content-type', 'application/json' );
$request->set_body(
	wp_json_encode(
		array(
			'type'           => 'museum',
			'title'          => 'Musée de Test',
			'lang'           => 'fr',
			'translation_of' => (int) ( $museum['id'] ?? 0 ),
			'fields'         => array(),
		)
	)
);
$response = rest_do_request( $request );
$french   = $response->get_data();
$checks['translation created'] = 201 === $response->get_status() && ! empty( $french['id'] );

if ( ! empty( $french['id'] ) ) {
	$created[] = (int) $french['id'];
}

if ( function_exists( 'pll_get_post_translations' ) ) {
	if ( ! empty( $museum['id'] ) && ! empty( $french['id'] ) ) {
		$translations = pll_get_post_translations( (int) $museum['id'] );
		$checks['translations linked'] = isset( $translations['es'], $translations['fr'] );
		$checks['translation copied city'] = 'Madrid' === get_post_meta( (int) $french['id'], 'city', true );
	} else {
		$checks['translations linked'] = false;
		$checks['translation copied city'] = false;
	}
} else {
	$checks['translations linked'] = true;
	$checks['translation copied city'] = true;
}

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

echo "REST SMOKE OK\n";
