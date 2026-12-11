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
 * Public summary of the museum referenced by a post.
 *
 * @param int                  $post_id Post ID.
 * @param array<string, mixed> $type    Museum content type definition.
 * @return array<string, mixed>|null
 */
function hwk_exposition_museum( int $post_id, array $type ): ?array {
	static $cache = array();

	$museum_id = absint( get_post_meta( $post_id, 'museum_id', true ) );

	if ( ! $museum_id ) {
		return null;
	}

	if ( array_key_exists( $museum_id, $cache ) ) {
		return $cache[ $museum_id ];
	}

	$museum = get_post( $museum_id );
	$slug   = (string) ( $type['slug'] ?? '' );

	if ( ! $museum || $museum->post_type !== $slug || 'publish' !== $museum->post_status ) {
		$cache[ $museum_id ] = null;

		return null;
	}

	$cache[ $museum_id ] = array(
		'id'      => $museum_id,
		'slug'    => (string) $museum->post_name,
		'name'    => wp_strip_all_tags( get_the_title( $museum ) ),
		'city'    => (string) get_post_meta( $museum_id, 'city', true ),
		'country' => (string) get_post_meta( $museum_id, 'country', true ),
		'website' => (string) get_post_meta( $museum_id, 'website', true ),
	);

	return $cache[ $museum_id ];
}
