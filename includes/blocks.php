<?php
/**
 * Composition blocks for the headless frontend.
 *
 * Blocks are dynamic: they store attributes only and never print frontend
 * markup in WordPress. The frontend reads the block tree from the composition
 * endpoint and renders it with its own components.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block catalog: single source of truth for attributes and versions.
 *
 * @return array<string, array<string, mixed>>
 */
function hwk_block_catalog(): array {
	return array(
		'hwk/expositions' => array(
			'version'    => 1,
			'title'      => 'Exposiciones',
			'attributes' => array(
				'title'       => array(
					'type'    => 'string',
					'default' => 'Exposiciones',
				),
				'limit'       => array(
					'type'    => 'integer',
					'default' => 12,
					'min'     => 1,
					'max'     => 24,
				),
				'link'        => array(
					'type'    => 'string',
					'default' => '/temas/exposiciones',
				),
				'linkLabel'   => array(
					'type'    => 'string',
					'default' => 'Ver todo',
				),
				'description' => array(
					'type'    => 'string',
					'default' => 'Exposiciones en curso, programadas y recientes.',
				),
			),
		),
		'hwk/home-latest' => array(
			'version'    => 1,
			'title'      => 'Últimos artículos',
			'attributes' => array(
				'count'           => array(
					'type'    => 'integer',
					'default' => 3,
					'min'     => 1,
					'max'     => 12,
				),
				'secondary_count' => array(
					'type'    => 'integer',
					'default' => 5,
					'min'     => 1,
					'max'     => 12,
				),
				'category'        => array(
					'type'    => 'string',
					'default' => '',
				),
				'title'           => array(
					'type'    => 'string',
					'default' => 'Últimos artículos',
				),
			),
		),
	);
}

/**
 * Non-sensitive block catalog for the capabilities handshake.
 *
 * @return array<int, array<string, mixed>>
 */
function hwk_public_block_catalog(): array {
	$public = array();

	if ( ! hwk_feature_enabled( 'blocks' ) ) {
		return $public;
	}

	foreach ( hwk_block_catalog() as $name => $block ) {
		$public[] = array(
			'name'       => (string) $name,
			'version'    => (int) $block['version'],
			'attributes' => $block['attributes'],
		);
	}

	return $public;
}

/**
 * Adapt the catalog to the attributes expected by register_block_type().
 *
 * @param array<string, mixed> $block Catalog entry.
 * @return array<string, array<string, mixed>>
 */
function hwk_block_attributes( array $block ): array {
	$attributes = array();

	foreach ( $block['attributes'] as $name => $schema ) {
		$attributes[ $name ] = array(
			'type'    => $schema['type'],
			'default' => $schema['default'],
		);
	}

	return $attributes;
}

if ( hwk_feature_enabled( 'blocks' ) ) {
	add_action( 'init', 'hwk_register_composition_blocks' );
}

/**
 * Register the catalog as dynamic Gutenberg blocks.
 *
 * The save output is null: WordPress only stores the block comment with its
 * attributes, and the frontend owns the markup.
 */
function hwk_register_composition_blocks(): void {
	wp_register_script(
		'hwk-blocks-editor',
		HWK_URL . 'assets/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
		HWK_VERSION,
		true
	);

	foreach ( hwk_block_catalog() as $name => $block ) {
		register_block_type(
			$name,
			array(
				'api_version'     => 3,
				'title'           => $block['title'],
				'category'        => 'theme',
				'icon'            => 'layout',
				'attributes'      => hwk_block_attributes( $block ),
				'supports'        => array(
					'html'            => false,
					'customClassName' => false,
				),
				'editor_script'   => 'hwk-blocks-editor',
				'render_callback' => 'hwk_render_composition_block',
			)
		);
	}
}

/**
 * Frontend render: intentionally empty, WordPress is a headless backend.
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @param string               $content    Saved content.
 * @param WP_Block             $block      Block instance.
 * @return string
 */
function hwk_render_composition_block( $attributes, $content, $block ): string {
	return '';
}
