<?php
/**
 * Public read-only menu endpoint resolved by location and language.
 *
 * WordPress core keeps menu REST routes behind `edit_theme_options` (or the
 * `rest_menu_read_access` filter), and Polylang stores the assigned menu per
 * location and language in its `nav_menus` option. This module exposes the
 * resolved classic menu as a flat, ordered list for the frontend build without
 * credentials.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'HWK_MENU_CONTRACT' ) ) {
	define( 'HWK_MENU_CONTRACT', 1 );
}

add_action( 'rest_api_init', 'hwk_register_menu_route' );

/**
 * Register GET /headless/v1/menu.
 */
function hwk_register_menu_route(): void {
	register_rest_route(
		'headless/v1',
		'/menu',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'hwk_rest_menu',
			'permission_callback' => '__return_true',
			'args'                => hwk_menu_route_args(),
		)
	);
}

/**
 * Route arguments.
 *
 * `lang` is declared only when Polylang is active, matching the language
 * filter of spec 006. WordPress validates the enum before the callback runs.
 *
 * @return array<string, mixed>
 */
function hwk_menu_route_args(): array {
	$args = array(
		'location' => array(
			'description'       => __( 'Registered navigation menu location.', 'headless-wp-kit' ),
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_key',
			'validate_callback' => static function ( $value ): bool {
				return is_string( $value ) && '' !== trim( $value );
			},
		),
	);

	if ( hwk_language_available() ) {
		$args['lang'] = array(
			'description' => __( 'Language slug. Resolves the menu assigned to the location for that language.', 'headless-wp-kit' ),
			'type'        => 'string',
			'required'    => true,
			'enum'        => hwk_languages(),
		);
	}

	return $args;
}

/**
 * Resolve the menu assigned to a location and language.
 *
 * With Polylang, the theme location holds the default language menu, so the
 * per-language assignment is read from the plugin's `nav_menus` option.
 *
 * @param string $location Menu location key.
 * @param string $lang     Language slug (optional without Polylang).
 * @return int Menu term ID, or 0 when none is assigned.
 */
function hwk_menu_resolve_id( string $location, string $lang = '' ): int {
	if ( hwk_language_available() ) {
		$options = get_option( 'polylang' );

		if ( is_array( $options ) && isset( $options['nav_menus'] ) && is_array( $options['nav_menus'] ) ) {
			$theme     = get_stylesheet();
			$nav_menus = $options['nav_menus'];

			if ( isset( $nav_menus[ $theme ][ $location ][ $lang ] ) ) {
				return absint( $nav_menus[ $theme ][ $location ][ $lang ] );
			}
		}

		return 0;
	}

	$locations = get_nav_menu_locations();

	return isset( $locations[ $location ] ) ? absint( $locations[ $location ] ) : 0;
}

/**
 * Public menu payload.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_menu( WP_REST_Request $request ) {
	$location = (string) $request->get_param( 'location' );
	$lang     = hwk_language_available() ? (string) $request->get_param( 'lang' ) : '';
	$menu_id  = hwk_menu_resolve_id( $location, $lang );

	if ( ! $menu_id ) {
		return new WP_Error(
			'hwk_menu_not_found',
			__( 'No menu is assigned to that location and language.', 'headless-wp-kit' ),
			array( 'status' => 404 )
		);
	}

	$menu = wp_get_nav_menu_object( $menu_id );

	if ( ! $menu || is_wp_error( $menu ) ) {
		return new WP_Error(
			'hwk_menu_not_found',
			__( 'The assigned menu does not exist.', 'headless-wp-kit' ),
			array( 'status' => 404 )
		);
	}

	$raw_items = wp_get_nav_menu_items( $menu_id );
	$items     = array();

	if ( is_array( $raw_items ) ) {
		foreach ( $raw_items as $item ) {
			if ( ! $item instanceof WP_Post ) {
				continue;
			}

			if ( 'post_type' === $item->type ) {
				$post = get_post( (int) $item->object_id );

				if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
					continue;
				}
			} elseif ( 'taxonomy' === $item->type ) {
				$term = get_term( (int) $item->object_id, (string) $item->object );

				if ( ! $term || is_wp_error( $term ) ) {
					continue;
				}
			}

			$items[] = array(
				'id'        => (int) $item->ID,
				'order'     => (int) $item->menu_order,
				'parent'    => (int) $item->menu_item_parent,
				'type'      => (string) $item->type,
				'object'    => (string) $item->object,
				'object_id' => (int) $item->object_id,
				'title'     => wp_strip_all_tags( (string) $item->title ),
				'url'       => (string) $item->url,
			);
		}
	}

	usort(
		$items,
		static function ( array $left, array $right ): int {
			if ( $left['order'] !== $right['order'] ) {
				return $left['order'] <=> $right['order'];
			}

			return $left['id'] <=> $right['id'];
		}
	);

	$response = rest_ensure_response(
		array(
			'contract' => HWK_MENU_CONTRACT,
			'location' => $location,
			'lang'     => $lang,
			'menu'     => array(
				'id'   => (int) $menu->term_id,
				'name' => (string) $menu->name,
				'slug' => (string) $menu->slug,
			),
			'items'    => $items,
		)
	);

	$response->header( 'Cache-Control', 'public, max-age=60' );

	return $response;
}
