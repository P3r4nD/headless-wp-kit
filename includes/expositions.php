<?php
/**
 * Read-only REST fields used by the exhibitions section.
 *
 * The frontend must not know museum names or fetch a museum for every card.
 * The post reference stays in `museum_id`; this field resolves it to a small,
 * public summary that the build can render.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'hwk_register_exposition_rest_fields' );

/**
 * Register the `museum` field on posts when the content type field exists.
 */
function hwk_register_exposition_rest_fields(): void {
	if ( ! function_exists( 'hwk_content_types_enabled' ) || ! hwk_content_types_enabled() ) {
		return;
	}

	$schema = hwk_content_types_schema();
	$field  = $schema['fields']['post']['museum_id'] ?? null;

	if ( ! is_array( $field ) ) {
		return;
	}

	$type = hwk_content_types_find_type( (string) ( $field['post_type'] ?? '' ), $schema );

	if ( ! $type ) {
		return;
	}

	register_rest_field(
		'post',
		'museum',
		array(
			'get_callback' => static function ( $post ) use ( $type ) {
				return hwk_exposition_museum( (int) $post['id'], $type );
			},
			'schema'       => array(
				'description' => 'Museo o sede de la exposición.',
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'properties'  => array(
					'id'      => array( 'type' => 'integer' ),
					'slug'    => array( 'type' => 'string' ),
					'name'    => array( 'type' => 'string' ),
					'city'    => array( 'type' => 'string' ),
					'country' => array( 'type' => 'string' ),
					'website' => array( 'type' => 'string' ),
				),
			),
		)
	);
}

/**
 * Public summary of the museum referenced by a post, in the post language.
 *
 * @param int                  $post_id Post ID.
 * @param array<string, mixed> $type    Museum content type definition.
 * @return array<string, mixed>|null
 */
function hwk_exposition_museum( int $post_id, array $type ): ?array {
	$museum_id = absint( get_post_meta( $post_id, 'museum_id', true ) );

	if ( ! $museum_id ) {
		return null;
	}

	$lang = function_exists( 'pll_get_post_language' )
		? (string) pll_get_post_language( $post_id )
		: '';

	return hwk_museum_summary( $museum_id, $type, $lang );
}

/**
 * Normalise a language code so it can be appended to a meta key.
 *
 * Unknown or malformed codes resolve to an empty string, which means "use the
 * original name and city".
 *
 * @param string $lang Language code, for example `es` or `fr`.
 */
function hwk_museum_lang_key( string $lang ): string {
	$lang = strtolower( trim( $lang ) );

	return preg_match( '/^[a-z]{2}(?:[-_][a-z]{2})?$/', $lang ) ? $lang : '';
}

/**
 * Resolve a museum summary for a language.
 *
 * The name comes from `alias_{lang}` and the city from `city_{lang}`. If either
 * is missing, the original title or `city` field is used.
 *
 * @param int                  $museum_id Museum post ID.
 * @param array<string, mixed> $type      Museum content type definition.
 * @param string               $lang      Language code; empty for the original.
 * @return array<string, mixed>|null
 */
function hwk_museum_summary( int $museum_id, array $type, string $lang = '' ): ?array {
	static $cache = array();

	$lang = hwk_museum_lang_key( $lang );
	$key  = $museum_id . ':' . $lang;

	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}

	$museum = get_post( $museum_id );
	$slug   = (string) ( $type['slug'] ?? '' );

	if ( ! $museum || $museum->post_type !== $slug || 'publish' !== $museum->post_status ) {
		$cache[ $key ] = null;

		return null;
	}

	$name = $lang ? wp_strip_all_tags( (string) get_post_meta( $museum_id, 'alias_' . $lang, true ) ) : '';

	if ( '' === trim( $name ) ) {
		$name = wp_strip_all_tags( get_the_title( $museum ) );
	}

	$city = $lang ? (string) get_post_meta( $museum_id, 'city_' . $lang, true ) : '';

	if ( '' === trim( $city ) ) {
		$city = (string) get_post_meta( $museum_id, 'city', true );
	}

	$cache[ $key ] = array(
		'id'      => $museum_id,
		'slug'    => (string) $museum->post_name,
		'name'    => $name,
		'city'    => $city,
		'country' => (string) get_post_meta( $museum_id, 'country', true ),
		'website' => (string) get_post_meta( $museum_id, 'website', true ),
	);

	return $cache[ $key ];
}
