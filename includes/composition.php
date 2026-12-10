<?php
/**
 * Composition endpoint: normalized block tree for the headless frontend.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

if ( ! hwk_feature_enabled( 'blocks' ) ) {
	return;
}

add_action( 'rest_api_init', 'hwk_register_composition_route' );

/**
 * Register GET /headless/v1/composition.
 */
function hwk_register_composition_route(): void {
	register_rest_route(
		'headless/v1',
		'/composition',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'hwk_rest_composition',
			'permission_callback' => '__return_true',
			'args'                => array(
				'post_id' => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
				'slug'    => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_title',
				),
			),
		)
	);
}

/**
 * Public composition of a published post or page.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_composition( WP_REST_Request $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$slug    = sanitize_title( (string) $request->get_param( 'slug' ) );

	if ( ! $post_id && '' === $slug ) {
		return new WP_Error(
			'hwk_composition_missing',
			'Indica post_id o slug.',
			array( 'status' => 400 )
		);
	}

	$post = $post_id
		? get_post( $post_id )
		: get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) );

	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
		return new WP_Error(
			'hwk_composition_not_found',
			'La entrada no existe o no está publicada.',
			array( 'status' => 404 )
		);
	}

	$response = rest_ensure_response(
		array(
			'contract' => HWK_COMPOSITION_CONTRACT,
			'post'     => array(
				'id'       => (int) $post->ID,
				'slug'     => (string) $post->post_name,
				'title'    => wp_strip_all_tags( get_the_title( $post ) ),
				'link'     => (string) get_permalink( $post ),
				'modified' => (string) get_post_modified_time( 'c', true, $post ),
			),
			'blocks'   => hwk_normalize_blocks( parse_blocks( (string) $post->post_content ) ),
		)
	);

	$response->header( 'Cache-Control', 'public, max-age=60' );

	return $response;
}

/**
 * Walk the parsed tree and keep only named blocks.
 *
 * @param array<int, array<string, mixed>> $parsed Blocks from parse_blocks().
 * @return array<int, array<string, mixed>>
 */
function hwk_normalize_blocks( array $parsed ): array {
	$blocks = array();

	foreach ( $parsed as $block ) {
		if ( empty( $block['blockName'] ) ) {
			continue;
		}

		$name     = (string) $block['blockName'];
		$attrs    = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$children = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();

		$blocks[] = array(
			'name'        => $name,
			'attributes'  => hwk_normalize_block_attributes( $name, $attrs ),
			'innerBlocks' => hwk_normalize_blocks( $children ),
		);
	}

	return $blocks;
}

/**
 * Apply defaults, cast types and drop unknown attributes.
 *
 * @param string               $name       Block name.
 * @param array<string, mixed> $attributes Raw attributes.
 * @return array<string, mixed>
 */
function hwk_normalize_block_attributes( string $name, array $attributes ): array {
	$catalog = hwk_block_catalog();

	if ( ! isset( $catalog[ $name ] ) ) {
		return array();
	}

	$normalized = array();

	foreach ( $catalog[ $name ]['attributes'] as $key => $schema ) {
		$value = array_key_exists( $key, $attributes ) ? $attributes[ $key ] : $schema['default'];

		if ( 'integer' === $schema['type'] ) {
			$value = (int) $value;

			if ( isset( $schema['min'] ) ) {
				$value = max( (int) $schema['min'], $value );
			}

			if ( isset( $schema['max'] ) ) {
				$value = min( (int) $schema['max'], $value );
			}
		} else {
			$value = trim( (string) $value );

			if ( '' === $value && is_string( $schema['default'] ) && '' !== $schema['default'] ) {
				$value = $schema['default'];
			}
		}

		$normalized[ $key ] = $value;
	}

	return $normalized;
}
