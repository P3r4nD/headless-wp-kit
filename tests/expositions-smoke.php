<?php
/**
 * Smoke test for the exhibitions block and the museum REST field.
 *
 * Run with:
 *   wp eval-file tests/expositions-smoke.php
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$failures = array();
$catalog  = hwk_block_catalog();

$checks = array(
	'block registered'      => isset( $catalog['hwk/expositions'] ),
	'block version'         => 1 === (int) ( $catalog['hwk/expositions']['version'] ?? 0 ),
	'block title'           => isset( $catalog['hwk/expositions']['attributes']['title'] ),
	'block limit'           => 12 === (int) ( $catalog['hwk/expositions']['attributes']['limit']['default'] ?? 0 ),
	'block link'            => isset( $catalog['hwk/expositions']['attributes']['link'] ),
	'block link label'      => isset( $catalog['hwk/expositions']['attributes']['linkLabel'] ),
	'block description'     => isset( $catalog['hwk/expositions']['attributes']['description'] ),
	'museum field defined'  => isset( hwk_content_types_schema()['fields']['post']['museum_id'] ),
	'exposition resolver'   => function_exists( 'hwk_exposition_museum' ),
	'rest fields callback'  => function_exists( 'hwk_register_exposition_rest_fields' ),
);

$schema = hwk_content_types_schema();
$type   = hwk_content_types_find_type( 'museum', $schema );

if ( $type ) {
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_key'       => 'museum_id',
			'meta_compare'   => 'EXISTS',
			'fields'         => 'ids',
		)
	);

	if ( $posts ) {
		$museum = hwk_exposition_museum( (int) $posts[0], $type );
		$checks['museum resolver returns id']   = is_array( $museum ) && ! empty( $museum['id'] );
		$checks['museum resolver returns name'] = is_array( $museum ) && '' !== ( $museum['name'] ?? '' );
	} else {
		echo "SKIP no hay posts con museum_id\n";
	}
}

foreach ( $checks as $name => $ok ) {
	echo ( $ok ? 'OK ' : 'FAIL ' ) . $name . "\n";

	if ( ! $ok ) {
		$failures[] = $name;
	}
}

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "SMOKE OK\n";
