<?php
/**
 * Language filtering for REST collections.
 *
 * Polylang filters `WP_Query` by the `lang` parameter, but not the REST
 * collections: a request asking for one language receives every language, and
 * the payload does not carry the language of each item either. This module
 * moves `lang` from the request into the query and lets Polylang do the work.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'hwk_language_register_rest_filters', 10 );

/**
 * Whether Polylang is available.
 */
function hwk_language_available(): bool {
	return function_exists( 'pll_languages_list' );
}

/**
 * Whether a language slug is configured.
 *
 * @param string $lang Language slug, e.g. `fr`.
 */
function hwk_language_is_supported( string $lang ): bool {
	return hwk_language_available() && in_array( $lang, hwk_languages(), true );
}

/**
 * Post types exposed in REST.
 *
 * Includes pages and custom post types, not only posts.
 *
 * @return string[]
 */
function hwk_language_rest_post_types(): array {
	$types = get_post_types( array( 'show_in_rest' => true ), 'names' );

	return array_values( array_map( 'strval', (array) $types ) );
}

/**
 * Declare `lang` and its query filter on every REST collection.
 *
 * Core builds the routes in `create_initial_rest_routes`, hooked to
 * `rest_api_init` at priority 99, so the filters have to be in place before
 * that runs.
 */
function hwk_language_register_rest_filters(): void {
	if ( ! hwk_language_available() ) {
		return;
	}

	foreach ( hwk_language_rest_post_types() as $type ) {
		add_filter( "rest_{$type}_collection_params", 'hwk_language_collection_params' );
		add_filter( "rest_{$type}_query", 'hwk_language_query', 10, 2 );
	}
}

/**
 * Add `lang` to the collection schema.
 *
 * WordPress validates the enum before the callback runs, so an unknown or empty
 * language is a 400 instead of a list with every language in it.
 *
 * @param array<string, mixed> $params Collection parameters.
 * @return array<string, mixed>
 */
function hwk_language_collection_params( array $params ): array {
	$params['lang'] = array(
		'description' => __( 'Language slug. Returns only content in that language.', 'headless-wp-kit' ),
		'type'        => 'string',
		'enum'        => hwk_languages(),
	);

	return $params;
}

/**
 * Move `lang` into the query arguments.
 *
 * Polylang filters `WP_Query` by `lang`; an unsupported value never reaches
 * this point because the route schema rejects it.
 *
 * @param array<string, mixed> $args    Query arguments.
 * @param WP_REST_Request      $request Current request.
 * @return array<string, mixed>
 */
function hwk_language_query( array $args, WP_REST_Request $request ): array {
	$lang = $request->get_param( 'lang' );

	if ( null === $lang ) {
		return $args;
	}

	$args['lang'] = (string) $lang;

	return $args;
}
