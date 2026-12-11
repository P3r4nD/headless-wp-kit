<?php
/**
 * Smoke test for resolving museum name and city by post language.
 *
 * Run with:
 *   wp eval-file tests/expositions-i18n-smoke.php
 *
 * Creates a temporary museum and two temporary expositions, checks the ES, FR,
 * EN and fallback resolutions, and removes everything afterwards.
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$failures = array();
$created  = array();

/**
 * Record a check result.
 *
 * @param string $name Check name.
 * @param bool   $ok   Result.
 */
$check = static function ( string $name, bool $ok ) use ( &$failures ): void {
	echo ( $ok ? 'OK ' : 'FAIL ' ) . $name . "\n";

	if ( ! $ok ) {
		$failures[] = $name;
	}
};

$schema = hwk_content_types_schema();
$type   = hwk_content_types_find_type( 'museum', $schema );

if ( ! $type ) {
	fwrite( STDERR, "FAILED: tipo museum no encontrado\n" );
	exit( 1 );
}

$museum_id = wp_insert_post(
	array(
		'post_type'   => (string) $type['slug'],
		'post_status' => 'publish',
		'post_title'  => 'Musée du Luxembourg',
	)
);

$plain_id = wp_insert_post(
	array(
		'post_type'   => (string) $type['slug'],
		'post_status' => 'publish',
		'post_title'  => 'Museo sin alias',
	)
);

if ( is_wp_error( $museum_id ) || is_wp_error( $plain_id ) ) {
	fwrite( STDERR, "FAILED: no se pudo crear el museo temporal\n" );
	exit( 1 );
}

$created[] = $museum_id;
$created[] = $plain_id;

update_post_meta( $museum_id, 'city', 'Luxemburgo' );
update_post_meta( $museum_id, 'city_es', 'Luxemburgo' );
update_post_meta( $museum_id, 'city_fr', 'Luxembourg' );
update_post_meta( $museum_id, 'city_en', 'Luxembourg' );
update_post_meta( $museum_id, 'alias_es', 'Museo de Luxemburgo' );
update_post_meta( $museum_id, 'alias_fr', 'Musée du Luxembourg' );
update_post_meta( $museum_id, 'alias_en', 'Luxembourg Museum' );
update_post_meta( $museum_id, 'country', 'lu' );
update_post_meta( $museum_id, 'website', 'https://example.test' );

update_post_meta( $plain_id, 'city', 'Viena' );
update_post_meta( $plain_id, 'city_fr', 'Vienne' );
update_post_meta( $plain_id, 'country', 'at' );

$post_es = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'post_title'  => 'Exposición temporal ES',
	)
);

$post_fr = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'post_title'  => 'Exposition temporaire FR',
	)
);

$created[] = $post_es;
$created[] = $post_fr;

update_post_meta( $post_es, 'museum_id', $museum_id );
update_post_meta( $post_fr, 'museum_id', $museum_id );

$has_polylang = function_exists( 'pll_set_post_language' ) && function_exists( 'pll_get_post_language' );

if ( $has_polylang ) {
	pll_set_post_language( $post_es, 'es' );
	pll_set_post_language( $post_fr, 'fr' );
} else {
	echo "SKIP Polylang no está activo; se prueba el resolutor puro\n";
}

$check( 'resolutor puro disponible', function_exists( 'hwk_museum_summary' ) );

if ( function_exists( 'hwk_museum_summary' ) ) {
	$es = hwk_museum_summary( $museum_id, $type, 'es' );
	$fr = hwk_museum_summary( $museum_id, $type, 'fr' );
	$en = hwk_museum_summary( $museum_id, $type, 'en' );

	$check(
		'ES usa alias y ciudad',
		is_array( $es )
			&& 'Museo de Luxemburgo' === ( $es['name'] ?? '' )
			&& 'Luxemburgo' === ( $es['city'] ?? '' )
	);

	$check(
		'FR usa alias y ciudad',
		is_array( $fr )
			&& 'Musée du Luxembourg' === ( $fr['name'] ?? '' )
			&& 'Luxembourg' === ( $fr['city'] ?? '' )
	);

	$check(
		'EN usa alias y ciudad',
		is_array( $en )
			&& 'Luxembourg Museum' === ( $en['name'] ?? '' )
			&& 'Luxembourg' === ( $en['city'] ?? '' )
	);

	$de = hwk_museum_summary( $museum_id, $type, 'de' );

	$check(
		'idioma sin datos cae al original',
		is_array( $de )
			&& 'Musée du Luxembourg' === ( $de['name'] ?? '' )
			&& 'Luxemburgo' === ( $de['city'] ?? '' )
	);

	$none = hwk_museum_summary( $museum_id, $type, '' );

	$check(
		'sin idioma cae al original',
		is_array( $none )
			&& 'Musée du Luxembourg' === ( $none['name'] ?? '' )
			&& 'Luxemburgo' === ( $none['city'] ?? '' )
	);

	$plain = hwk_museum_summary( $plain_id, $type, 'fr' );

	$check(
		'sin alias usa título y ciudad del idioma',
		is_array( $plain )
			&& 'Museo sin alias' === ( $plain['name'] ?? '' )
			&& 'Vienne' === ( $plain['city'] ?? '' )
	);

	update_post_meta( $plain_id, 'alias_es', '   ' );
	$blank = hwk_museum_summary( $plain_id, $type, 'es' );

	$check(
		'alias en blanco cae al título',
		is_array( $blank )
			&& 'Museo sin alias' === ( $blank['name'] ?? '' )
			&& 'Viena' === ( $blank['city'] ?? '' )
	);

	$check(
		'museo inexistente devuelve null',
		null === hwk_museum_summary( 99999999, $type, 'es' )
	);

	$check(
		'país y web se conservan',
		is_array( $es )
			&& 'lu' === ( $es['country'] ?? '' )
			&& 'https://example.test' === ( $es['website'] ?? '' )
	);
}

if ( $has_polylang ) {
	$resolved_es = hwk_exposition_museum( $post_es, $type );
	$resolved_fr = hwk_exposition_museum( $post_fr, $type );

	$check(
		'resuelve por idioma ES del post',
		is_array( $resolved_es ) && 'Museo de Luxemburgo' === ( $resolved_es['name'] ?? '' )
	);

	$check(
		'resuelve por idioma FR del post',
		is_array( $resolved_fr ) && 'Musée du Luxembourg' === ( $resolved_fr['name'] ?? '' )
	);
}

foreach ( $created as $id ) {
	wp_delete_post( (int) $id, true );
}

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "SMOKE I18N OK\n";
