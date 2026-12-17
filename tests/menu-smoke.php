<?php
/**
 * Public menu endpoint smoke test.
 *
 * Run with: wp eval-file tests/menu-smoke.php
 *
 * Covers the route, argument validation, Polylang resolution by location and
 * language, payload contract, ordering and capabilities. Requires Polylang with
 * at least two languages configured and a menu assigned to a location.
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
	fwrite( STDERR, "MENU SMOKE: Polylang is required.\n" );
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

// Routes, with the kit filters registered the way a real request does it.
do_action( 'rest_api_init', rest_get_server() );

$routes = rest_get_server()->get_routes();
$route  = isset( $routes['/headless/v1/menu'][0] ) ? $routes['/headless/v1/menu'][0] : array();

$check( 'the menu route is registered', ! empty( $route ) );
$check(
	'the route declares location',
	isset( $route['args']['location'] ) && true === ( $route['args']['location']['required'] ?? null )
);
$check(
	'the route declares lang with the configured enum',
	isset( $route['args']['lang']['enum'] )
		&& array_values( $languages ) === array_values( (array) $route['args']['lang']['enum'] )
);

$es_menu = hwk_menu_resolve_id( 'primary', $lang_es );
$other_menu = hwk_menu_resolve_id( 'primary', $lang_other );
$missing_menu = hwk_menu_resolve_id( 'hwk-missing-location', $lang_es );

$check( 'primary has a menu for the main language', $es_menu > 0 );
$check( 'primary has a menu for the other language', $other_menu > 0 );
$check( 'ES and other language resolve different menus', $es_menu !== $other_menu );
$check( 'a missing location resolves 0', 0 === $missing_menu );

$query = static function ( array $params ) {
	$request = new WP_REST_Request( 'GET', '/headless/v1/menu' );

	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}

	return rest_do_request( $request );
};

$es = $query( array( 'location' => 'primary', 'lang' => $lang_es ) );
$check( 'the ES menu responds 200', 200 === $es->get_status() );

$data = $es->get_data();
$check( 'the response carries contract 1', 1 === ( $data['contract'] ?? null ) );
$check( 'the response echoes the location', 'primary' === ( $data['location'] ?? null ) );
$check( 'the response echoes the language', $lang_es === ( $data['lang'] ?? null ) );
$check( 'the response carries the resolved menu id', (int) ( $data['menu']['id'] ?? 0 ) === $es_menu );
$check( 'the response carries the menu name and slug', ! empty( $data['menu']['name'] ) && ! empty( $data['menu']['slug'] ) );
$check( 'the ES menu has items', is_array( $data['items'] ?? null ) && count( $data['items'] ) > 0 );

$items = is_array( $data['items'] ?? null ) ? $data['items'] : array();
$ordered = true;
$shaped = true;
$previous = null;

foreach ( $items as $item ) {
	$has_fields = is_array( $item )
		&& is_int( $item['id'] ?? null )
		&& is_int( $item['order'] ?? null )
		&& is_int( $item['parent'] ?? null )
		&& is_string( $item['type'] ?? null )
		&& is_string( $item['object'] ?? null )
		&& is_int( $item['object_id'] ?? null )
		&& is_string( $item['title'] ?? null )
		&& is_string( $item['url'] ?? null );

	if ( ! $has_fields ) {
		$shaped = false;
		continue;
	}

	if ( null !== $previous ) {
		if ( $item['order'] < $previous['order'] || ( $item['order'] === $previous['order'] && $item['id'] < $previous['id'] ) ) {
			$ordered = false;
		}
	}

	$previous = $item;
}

$check( 'every item has the contract fields and types', $shaped );
$check( 'items are ordered by order and id ascending', $ordered );

$other = $query( array( 'location' => 'primary', 'lang' => $lang_other ) );
$other_data = $other->get_data();
$check( 'the other language menu responds 200', 200 === $other->get_status() );
$check( 'the other language menu resolves its own id', (int) ( $other_data['menu']['id'] ?? 0 ) === $other_menu );
$check( 'the other language response echoes the language', $lang_other === ( $other_data['lang'] ?? null ) );

$check( 'an unknown language is rejected with 400', 400 === $query( array( 'location' => 'primary', 'lang' => 'xx' ) )->get_status() );
$check( 'an empty language is rejected with 400', 400 === $query( array( 'location' => 'primary', 'lang' => '' ) )->get_status() );
$check( 'a missing language is rejected with 400', 400 === $query( array( 'location' => 'primary' ) )->get_status() );
$check( 'an empty location is rejected with 400', 400 === $query( array( 'location' => '', 'lang' => $lang_es ) )->get_status() );
$check( 'a missing location is rejected with 400', 400 === $query( array( 'lang' => $lang_es ) )->get_status() );
$check( 'an unknown location responds 404', 404 === $query( array( 'location' => 'hwk-missing-location', 'lang' => $lang_es ) )->get_status() );

$capabilities = hwk_rest_capabilities()->get_data();
$check(
	'capabilities announce the menu endpoint',
	true === ( $capabilities['menu']['enabled'] ?? null )
		&& 1 === ( $capabilities['menu']['contract'] ?? null )
		&& '/headless/v1/menu' === ( $capabilities['menu']['endpoint'] ?? null )
);

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "MENU SMOKE OK\n";
