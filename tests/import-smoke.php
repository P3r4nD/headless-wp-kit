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
$created_terms = array();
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

$suffix = strtolower( wp_generate_password( 6, false, false ) );

$category_a = wp_insert_term( 'Categoría Smoke A', 'category', array( 'slug' => 'categoria-smoke-a-' . $suffix ) );
$category_b = wp_insert_term( 'Categoría Smoke B', 'category', array( 'slug' => 'categoria-smoke-b-' . $suffix ) );
$tag_term   = wp_insert_term( 'Etiqueta Smoke', 'post_tag', array( 'slug' => 'etiqueta-smoke-' . $suffix ) );

foreach ( array( array( $category_a, 'category' ), array( $category_b, 'category' ), array( $tag_term, 'post_tag' ) ) as $term_pair ) {
	if ( ! is_wp_error( $term_pair[0] ) ) {
		$created_terms[] = array(
			'id'       => (int) $term_pair[0]['term_id'],
			'taxonomy' => $term_pair[1],
		);
	}
}

$category_a_id = is_wp_error( $category_a ) ? 0 : (int) $category_a['term_id'];
$category_b_id = is_wp_error( $category_b ) ? 0 : (int) $category_b['term_id'];
$tag_id        = is_wp_error( $tag_term ) ? 0 : (int) $tag_term['term_id'];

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
$checks['upsert unique'] = 1 === count( get_posts( array( 'name' => 'musee-smoke', 'post_type' => 'hwk_museum', 'numberposts' => -1, 'post_status' => 'any' ) ) );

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

$editorial_slug    = 'exposicion-smoke-' . $suffix;
$editorial_content = '<p>Texto <strong>editorial</strong>.</p>';
$editorial_excerpt = 'Resumen de la exposición.';

$checks['smoke categories ready'] = $category_a_id > 0 && $category_b_id > 0 && $tag_id > 0;

$response = hwk_import_smoke_request(
	array(
		'type'   => 'post',
		'mode'   => 'upsert',
		'status' => 'draft',
		'lang'   => 'es',
		'items'  => array(
			array(
				'slug'       => $editorial_slug,
				'title'      => 'Exposición Smoke',
				'content'    => $editorial_content,
				'excerpt'    => $editorial_excerpt,
				'categories' => array( $category_a_id, $category_a_id, $category_b_id ),
				'fields'     => array( 'museum_id' => $museum_id ),
			),
		),
	)
);
$data         = $response->get_data();
$editorial_id = (int) ( $data['items'][0]['id'] ?? 0 );
$assigned     = array_map( 'intval', wp_get_post_categories( $editorial_id, array( 'fields' => 'ids' ) ) );
$expected     = array( $category_a_id, $category_b_id );
sort( $assigned );
sort( $expected );

$checks['editorial create status']    = 200 === $response->get_status();
$checks['editorial create action']    = 'created' === ( $data['items'][0]['action'] ?? '' );
$checks['editorial content']          = $editorial_content === get_post_field( 'post_content', $editorial_id );
$checks['editorial excerpt']          = $editorial_excerpt === get_post_field( 'post_excerpt', $editorial_id );
$checks['editorial categories']       = $expected === $assigned;
$checks['editorial meta']             = $museum_id === (int) get_post_meta( $editorial_id, 'museum_id', true );
$checks['editorial status']           = 'draft' === get_post_status( $editorial_id );
$checks['editorial report content']   = hwk_import_text_length( $editorial_content ) === (int) ( $data['items'][0]['content_length'] ?? -1 );
$checks['editorial report categories'] = $expected === array_map( 'intval', (array) ( $data['items'][0]['categories'] ?? array() ) );

if ( $editorial_id ) {
	$created[] = $editorial_id;
}

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'items' => array(
			array(
				'id'    => $editorial_id,
				'title' => 'Exposición Smoke actualizada',
			),
		),
	)
);
$data     = $response->get_data();
$assigned = array_map( 'intval', wp_get_post_categories( $editorial_id, array( 'fields' => 'ids' ) ) );
sort( $assigned );

$checks['editorial update action']     = 'updated' === ( $data['items'][0]['action'] ?? '' );
$checks['editorial update title']      = 'Exposición Smoke actualizada' === get_the_title( $editorial_id );
$checks['editorial update content']    = $editorial_content === get_post_field( 'post_content', $editorial_id );
$checks['editorial update excerpt']    = $editorial_excerpt === get_post_field( 'post_excerpt', $editorial_id );
$checks['editorial update categories'] = $expected === $assigned;

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'lang'  => 'es',
		'items' => array(
			array(
				'id'         => $editorial_id,
				'content'    => '<p>Nuevo cuerpo.</p>',
				'categories' => array( $category_b_id ),
			),
		),
	)
);
$assigned = array_map( 'intval', wp_get_post_categories( $editorial_id, array( 'fields' => 'ids' ) ) );

$checks['editorial replace content']    = '<p>Nuevo cuerpo.</p>' === get_post_field( 'post_content', $editorial_id );
$checks['editorial keep excerpt']       = $editorial_excerpt === get_post_field( 'post_excerpt', $editorial_id );
$checks['editorial replace categories'] = array( $category_b_id ) === $assigned;

$deny_unfiltered = static function ( $allcaps, $caps, $args ) {
	if ( isset( $args[0] ) && 'unfiltered_html' === $args[0] ) {
		$allcaps['unfiltered_html'] = false;
	}

	return $allcaps;
};

add_filter( 'user_has_cap', $deny_unfiltered, 10, 3 );
$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'items' => array(
			array(
				'id'      => $editorial_id,
				'content' => '<p>Permitido</p><script>alert(1)</script>',
			),
		),
	)
);
remove_filter( 'user_has_cap', $deny_unfiltered, 10 );
$stored = (string) get_post_field( 'post_content', $editorial_id );

$checks['editorial sanitized status'] = 200 === $response->get_status();
$checks['editorial sanitized']        = false === strpos( $stored, '<script' ) && false !== strpos( $stored, 'Permitido' );

$post_count = count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'items' => array(
			array(
				'slug'    => 'exposicion-content-grande-' . $suffix,
				'title'   => 'Contenido grande',
				'content' => str_repeat( 'a', HWK_IMPORT_MAX_CONTENT + 1 ),
				'fields'  => array( 'museum_id' => $museum_id ),
			),
		),
	)
);

$checks['editorial content limit']    = 422 === $response->get_status();
$checks['editorial content no write'] = $post_count === count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'lang'  => 'es',
		'items' => array(
			array(
				'slug'       => 'exposicion-categorias-tipo-' . $suffix,
				'title'      => 'Categorías mal tipadas',
				'categories' => 'no-es-lista',
				'fields'     => array( 'museum_id' => $museum_id ),
			),
		),
	)
);

$checks['editorial categories type'] = 422 === $response->get_status();

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'lang'  => 'es',
		'items' => array(
			array(
				'slug'       => 'exposicion-categoria-invalida-' . $suffix,
				'title'      => 'Categoría inválida',
				'categories' => array( 999999999 ),
				'fields'     => array( 'museum_id' => $museum_id ),
			),
		),
	)
);
$data = $response->get_data();

$checks['editorial invalid category status'] = 422 === $response->get_status();
$checks['editorial invalid category error']  = false !== strpos( (string) ( $data['items'][0]['errors'][0] ?? '' ), 'no existe' );
$checks['editorial invalid category no write'] = $post_count === count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'lang'  => 'es',
		'items' => array(
			array(
				'slug'       => 'exposicion-taxonomia-invalida-' . $suffix,
				'title'      => 'Taxonomía inválida',
				'categories' => array( $tag_id ),
				'fields'     => array( 'museum_id' => $museum_id ),
			),
		),
	)
);

$checks['editorial other taxonomy status'] = 422 === $response->get_status();

$response = hwk_import_smoke_request(
	array(
		'type'    => 'post',
		'mode'    => 'upsert',
		'dry_run' => true,
		'lang'    => 'es',
		'items'   => array(
			array(
				'slug'       => 'exposicion-dry-' . $suffix,
				'title'      => 'Exposición dry-run',
				'content'    => '<p>Dry</p>',
				'categories' => array( $category_a_id ),
				'fields'     => array( 'museum_id' => $museum_id ),
			),
		),
	)
);
$data = $response->get_data();

$checks['editorial dry-run status']     = 200 === $response->get_status();
$checks['editorial dry-run action']     = 'would_create' === ( $data['items'][0]['action'] ?? '' );
$checks['editorial dry-run content']    = hwk_import_text_length( '<p>Dry</p>' ) === (int) ( $data['items'][0]['content_length'] ?? -1 );
$checks['editorial dry-run categories'] = array( $category_a_id ) === ( $data['items'][0]['categories'] ?? array() );
$checks['editorial dry-run no write']   = $post_count === count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$museum_count = count( get_posts( array( 'post_type' => 'hwk_museum', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'  => 'museum',
		'mode'  => 'upsert',
		'items' => array(
			array(
				'slug'    => 'museo-editorial-' . $suffix,
				'title'   => 'Museo editorial',
				'content' => '<p>No permitido</p>',
				'fields'  => array( 'city' => 'Madrid' ),
			),
		),
	)
);

$checks['editorial custom type status']   = 422 === $response->get_status();
$checks['editorial custom type no write'] = $museum_count === count( get_posts( array( 'post_type' => 'hwk_museum', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$post_count = count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );

$response = hwk_import_smoke_request(
	array(
		'type'  => 'post',
		'mode'  => 'upsert',
		'lang'  => 'es',
		'items' => array(
			array(
				'slug'       => 'exposicion-batch-ok-' . $suffix,
				'title'      => 'Batch correcto',
				'categories' => array( $category_a_id ),
				'fields'     => array( 'museum_id' => $museum_id ),
			),
			array(
				'slug'       => 'exposicion-batch-bad-' . $suffix,
				'title'      => 'Batch inválido',
				'categories' => array( 999999998 ),
				'fields'     => array( 'museum_id' => $museum_id ),
			),
		),
	)
);

$checks['editorial batch all-or-nothing'] = 422 === $response->get_status();
$checks['editorial batch no write']       = $post_count === count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );

if ( function_exists( 'pll_languages_list' ) ) {
	$post_count = count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );
	$response   = hwk_import_smoke_request(
		array(
			'type'  => 'post',
			'mode'  => 'upsert',
			'items' => array(
				array(
					'slug'       => 'exposicion-sin-lang-' . $suffix,
					'title'      => 'Categorías sin idioma',
					'categories' => array( $category_a_id ),
					'fields'     => array( 'museum_id' => $museum_id ),
				),
			),
		)
	);
	$data = $response->get_data();

	$checks['editorial categories need lang'] = 422 === $response->get_status()
		&& false !== strpos( (string) ( $data['items'][0]['errors'][0] ?? '' ), 'lang' )
		&& $post_count === count( get_posts( array( 'post_type' => 'post', 'numberposts' => -1, 'post_status' => 'any' ) ) );
} else {
	$checks['editorial categories need lang'] = true;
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

foreach ( $created_terms as $term ) {
	wp_delete_term( (int) $term['id'], (string) $term['taxonomy'] );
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
