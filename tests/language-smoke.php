<?php
/**
 * Language REST smoke test.
 *
 * Run with: wp eval-file tests/language-smoke.php
 *
 * Covers the `lang` parameter on REST collections: declaration, filtering,
 * validation and the capabilities payload. Requires Polylang with `fr` and `es`
 * configured. Creates and removes its own content.
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

// The guard of spec 004 would hide the routes from an anonymous dispatch.
add_filter(
	'hwk_feature_enabled',
	static function ( $enabled, $feature ) {
		return 'access_control' === $feature ? false : $enabled;
	},
	10,
	2
);

$failures = array();

$check = static function ( string $name, bool $ok ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $name;
	}
};

if ( ! hwk_language_available() ) {
	fwrite( STDERR, "LANGUAGE SMOKE: Polylang is required.\n" );
	exit( 1 );
}

$languages = hwk_languages();

$check( 'fr and es are supported', in_array( 'fr', $languages, true ) && in_array( 'es', $languages, true ) );
$check( 'unknown language is not supported', false === hwk_language_is_supported( 'xx' ) );
$check( 'known language is supported', true === hwk_language_is_supported( 'es' ) );

// Content: one post per language plus one with no language at all.
$created = array();

$make_post = static function ( string $slug, string $lang ) use ( &$created ): int {
	$post_id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_name'    => $slug,
			'post_title'   => $slug,
			'post_content' => 'language smoke',
		),
		true
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return 0;
	}

	update_post_meta( $post_id, '_hwk_language_smoke', '1' );

	if ( '' === $lang ) {
		// New posts inherit the site default language, so the only way to get
		// content without a language is to remove the term, as legacy content
		// imported before Polylang does.
		wp_set_object_terms( $post_id, array(), 'language' );
		clean_post_cache( $post_id );
		PLL()->model->clean_languages_cache();
	} else {
		pll_set_post_language( $post_id, $lang );
	}

	$created[] = (int) $post_id;

	return (int) $post_id;
};

$make_post( 'hwk-smoke-fr', 'fr' );
$make_post( 'hwk-smoke-es', 'es' );
$none_id = $make_post( 'hwk-smoke-none', '' );

$check( 'the third post has no language', false === pll_get_post_language( $none_id ) );

// Routes, with the kit filters registered the way a real request does it.
do_action( 'rest_api_init', rest_get_server() );

$routes    = rest_get_server()->get_routes();
$post_args = isset( $routes['/wp/v2/posts'][0]['args'] ) && is_array( $routes['/wp/v2/posts'][0]['args'] )
	? $routes['/wp/v2/posts'][0]['args']
	: array();

$check( 'the collection declares lang', isset( $post_args['lang'] ) );
$check(
	'lang only accepts the configured languages',
	isset( $post_args['lang']['enum'] ) && array( 'fr', 'es' ) === array_values( (array) $post_args['lang']['enum'] )
);
$check(
	'pages are covered too',
	isset( $routes['/wp/v2/pages'][0]['args']['lang'] )
);

$query = static function ( array $params ) {
	$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
	$request->set_param( 'per_page', 100 );

	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}

	return rest_do_request( $request );
};

$slugs = static function ( $response ): array {
	$data = $response->get_data();

	return is_array( $data ) ? array_map( static fn( $post ) => (string) ( $post['slug'] ?? '' ), $data ) : array();
};

$unfiltered = $query( array() );
$check( 'without lang the collection is not filtered', 200 === $unfiltered->get_status() );
$check(
	'without lang both languages appear',
	in_array( 'hwk-smoke-fr', $slugs( $unfiltered ), true ) && in_array( 'hwk-smoke-es', $slugs( $unfiltered ), true )
);

$french = $query( array( 'lang' => 'fr' ) );
$check( 'lang=fr responds 200', 200 === $french->get_status() );
$check( 'lang=fr returns French content', in_array( 'hwk-smoke-fr', $slugs( $french ), true ) );
$check( 'lang=fr excludes Spanish content', ! in_array( 'hwk-smoke-es', $slugs( $french ), true ) );
$check( 'lang=fr excludes content without language', ! in_array( 'hwk-smoke-none', $slugs( $french ), true ) );

$spanish = $query( array( 'lang' => 'es' ) );
$check( 'lang=es returns Spanish content', in_array( 'hwk-smoke-es', $slugs( $spanish ), true ) );
$check( 'lang=es excludes French content', ! in_array( 'hwk-smoke-fr', $slugs( $spanish ), true ) );

$check( 'an unknown language is rejected', 400 === $query( array( 'lang' => 'xx' ) )->get_status() );
$check( 'an empty language is rejected', 400 === $query( array( 'lang' => '' ) )->get_status() );

$data = hwk_rest_capabilities()->get_data();
$check(
	'capabilities announce the filter',
	true === ( $data['language_filter']['enabled'] ?? null )
		&& 'lang' === ( $data['language_filter']['param'] ?? null )
		&& array( 'fr', 'es' ) === array_values( (array) ( $data['language_filter']['languages'] ?? array() ) )
);

foreach ( $created as $post_id ) {
	wp_delete_post( $post_id, true );
}

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "LANGUAGE SMOKE OK\n";
