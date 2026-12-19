<?php
/**
 * Public read-only post views endpoint.
 *
 * Reads the historical `post_views` post meta without exposing it through the
 * core REST posts collection. Returns one entry per published post in the
 * requested language, including zero for posts without a numeric value.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'HWK_POST_VIEWS_CONTRACT' ) ) {
	define( 'HWK_POST_VIEWS_CONTRACT', 1 );
}

add_action( 'rest_api_init', 'hwk_register_post_views_route' );

/**
 * Register GET /headless/v1/post-views.
 */
function hwk_register_post_views_route(): void {
	register_rest_route(
		'headless/v1',
		'/post-views',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'hwk_rest_post_views',
			'permission_callback' => '__return_true',
			'args'                => hwk_post_views_route_args(),
		)
	);
}

/**
 * Route arguments.
 *
 * `lang` is declared only when Polylang is active, matching the language
 * filter of spec 006 and the menu endpoint of spec 007.
 *
 * @return array<string, mixed>
 */
function hwk_post_views_route_args(): array {
	$args = array();

	if ( hwk_language_available() ) {
		$args['lang'] = array(
			'description' => __( 'Language slug to filter published posts.', 'headless-wp-kit' ),
			'type'        => 'string',
			'required'    => true,
			'enum'        => hwk_languages(),
		);
	}

	return $args;
}

/**
 * Normalize a raw `post_views` meta value to a non-negative integer.
 *
 * @param mixed $raw Raw meta value.
 * @return int
 */
function hwk_post_views_normalize( $raw ): int {
	if ( ! is_numeric( $raw ) ) {
		return 0;
	}

	return max( 0, (int) $raw );
}

/**
 * Public payload with historical views for published posts.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function hwk_rest_post_views( WP_REST_Request $request ): WP_REST_Response {
	$lang  = hwk_language_available() ? (string) $request->get_param( 'lang' ) : '';
	$query = array(
		'post_type'              => 'post',
		'post_status'            => 'publish',
		'posts_per_page'         => -1,
		'fields'                 => 'ids',
		'orderby'                => 'ID',
		'order'                  => 'ASC',
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
	);

	if ( hwk_language_available() ) {
		$query['lang'] = $lang;
	}

	$ids = get_posts( $query );

	if ( ! is_array( $ids ) ) {
		$ids = array();
	}

	$ids = array_map( 'intval', $ids );

	if ( function_exists( 'update_postmeta_cache' ) ) {
		update_postmeta_cache( $ids );
	}

	$items = array();

	foreach ( $ids as $post_id ) {
		if ( $post_id <= 0 ) {
			continue;
		}

		$items[] = array(
			'id'    => $post_id,
			'views' => hwk_post_views_normalize( get_post_meta( $post_id, 'post_views', true ) ),
		);
	}

	usort(
		$items,
		static function ( array $left, array $right ): int {
			return $left['id'] <=> $right['id'];
		}
	);

	$response = rest_ensure_response(
		array(
			'contract' => HWK_POST_VIEWS_CONTRACT,
			'lang'     => $lang,
			'items'    => $items,
		)
	);

	$response->header( 'Cache-Control', 'public, max-age=60' );

	return $response;
}
