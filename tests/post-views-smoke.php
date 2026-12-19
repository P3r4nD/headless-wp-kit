<?php
/**
 * Public post views endpoint smoke test.
 *
 * Run with: wp eval-file tests/post-views-smoke.php
 *
 * Covers the route, language validation, payload contract, ordering, published
 * posts only, zero values and capabilities. Requires Polylang with at least two
 * languages configured.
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
	fwrite( STDERR, "POST VIEWS SMOKE: Polylang is required.\n" );
	exit( 1 );
}

$languages = hwk_languages();

$check( 'at least two languages are configured', count( $languages ) >= 2 );

if ( count( $languages ) < 2 ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

$lang_es = in_array( 'es', $languages, true ) ? 'es' : (string) $languages[0];
$lang_other = (string) ( $languages[0] === $lang_es ? ( $languages[1] ?? '' ) : $languages[0] );

do_action( 'rest_api_init', rest_get_server() );

$routes = rest_get_server()->get_routes();
$route  = isset( $routes['/headless/v1/post-views'][0] ) ? $routes['/headless/v1/post-views'][0] : array();

$check( 'the post views route is registered', ! empty( $route ) );
$check(
	'the route declares lang with the configured enum',
	isset( $route['args']['lang']['enum'] )
		&& true === ( $route['args']['lang']['required'] ?? null )
		&& array_values( $languages ) === array_values( (array) $route['args']['lang']['enum'] )
);

$check( 'numeric meta is normalized', 12 === hwk_post_views_normalize( '12' ) );
$check( 'zero stays zero', 0 === hwk_post_views_normalize( '0' ) );
$check( 'missing meta is zero', 0 === hwk_post_views_normalize( '' ) );
$check( 'non numeric meta is zero', 0 === hwk_post_views_normalize( 'nope' ) );
$check( 'negative meta is zero', 0 === hwk_post_views_normalize( '-9' ) );

$query = static function ( array $params ) {
	$request = new WP_REST_Request( 'GET', '/headless/v1/post-views' );

	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}

	return rest_do_request( $request );
};

$check_language_payload = static function ( string $lang ) use ( $query, $check ): void {
	$response = $query( array( 'lang' => $lang ) );
	$data     = $response->get_data();

	$check( "the {$lang} response is 200", 200 === $response->get_status() );
	$check( "the {$lang} response carries contract 1", 1 === ( $data['contract'] ?? null ) );
	$check( "the {$lang} response echoes the language", $lang === ( $data['lang'] ?? null ) );

	$items = is_array( $data['items'] ?? null ) ? $data['items'] : array();
	$check( "the {$lang} response has items", count( $items ) > 0 );

	$previous_id = 0;
	$seen        = array();
	$positive    = 0;
	$zero        = 0;
	$shaped      = true;
	$ordered     = true;
	$unique      = true;
	$published   = true;
	$language_ok = true;

	foreach ( $items as $item ) {
		$id    = $item['id'] ?? null;
		$views = $item['views'] ?? null;

		if ( ! is_int( $id ) || $id <= 0 || ! is_int( $views ) || $views < 0 ) {
			$shaped = false;
			continue;
		}

		if ( isset( $seen[ $id ] ) ) {
			$unique = false;
		}

		$seen[ $id ] = true;

		if ( $id <= $previous_id ) {
			$ordered = false;
		}

		$previous_id = $id;

		if ( $views > 0 ) {
			$positive++;
		} else {
			$zero++;
		}

		if ( 'post' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			$published = false;
		}

		if ( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $id ) !== $lang ) {
			$language_ok = false;
		}
	}

	$check( "every {$lang} item has contract fields and types", $shaped );
	$check( "{$lang} items are ordered by id ascending", $ordered );
	$check( "{$lang} items have unique ids", $unique );
	$check( "{$lang} items are published posts", $published );
	$check( "{$lang} items belong to the requested language", $language_ok );
	$check( "{$lang} has posts with positive views", $positive > 0 );
	$check( "{$lang} has posts without views", $zero > 0 );
};

$check_language_payload( $lang_es );
$check_language_payload( $lang_other );

$check( 'a missing language is rejected with 400', 400 === $query( array() )->get_status() );
$check( 'an empty language is rejected with 400', 400 === $query( array( 'lang' => '' ) )->get_status() );
$check( 'an unknown language is rejected with 400', 400 === $query( array( 'lang' => 'xx' ) )->get_status() );

$capabilities = hwk_rest_capabilities()->get_data();
$check(
	'capabilities announce the post views endpoint',
	true === ( $capabilities['post_views']['enabled'] ?? null )
		&& 1 === ( $capabilities['post_views']['contract'] ?? null )
		&& '/headless/v1/post-views' === ( $capabilities['post_views']['endpoint'] ?? null )
);

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "POST VIEWS SMOKE OK\n";
