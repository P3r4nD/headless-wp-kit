<?php
/**
 * Content types admin screen.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', 'hwk_content_types_admin_assets' );
add_action( 'enqueue_block_editor_assets', 'hwk_content_types_editor_assets' );

/**
 * Enqueue the React app only on our screen.
 */
function hwk_content_types_admin_assets( string $hook ): void {
	if ( 'settings_page_headless-wp-kit' !== $hook ) {
		return;
	}

	if ( ! hwk_content_types_enabled() || ! hwk_content_types_can_manage() ) {
		return;
	}

	$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : '';

	if ( 'content-types' !== $tab ) {
		return;
	}

	$asset_file = HWK_DIR . 'assets/build/admin.asset.php';
	$asset      = is_readable( $asset_file )
		? include $asset_file
		: array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
			'version'      => HWK_VERSION,
		);

	wp_enqueue_script(
		'hwk-content-types-admin',
		HWK_URL . 'assets/build/admin.js',
		$asset['dependencies'],
		$asset['version'],
		true
	);

	wp_enqueue_style( 'wp-components' );

	if ( is_readable( HWK_DIR . 'assets/build/admin.css' ) ) {
		wp_enqueue_style(
			'hwk-content-types-admin',
			HWK_URL . 'assets/build/admin.css',
			array( 'wp-components' ),
			$asset['version']
		);
	}

	wp_localize_script(
		'hwk-content-types-admin',
		'hwkContentTypes',
		array(
			'restUrl'    => esc_url_raw( rest_url( 'headless/v1/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'canManage'  => hwk_content_types_can_manage(),
			'exportName' => 'headless-wp-kit-content-types.json',
		)
	);
}

/**
 * Content types tab inside the kit settings screen.
 */
function hwk_render_content_types_tab(): void {
	if ( ! hwk_content_types_enabled() || ! hwk_content_types_can_manage() ) {
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Activa el perfil «Content types» y usa una cuenta con permiso para gestionar tipos de contenido.', 'headless-wp-kit' );
		echo '</p></div>';

		return;
	}

	echo '<h2>' . esc_html__( 'Tipos de contenido', 'headless-wp-kit' ) . '</h2>';
	echo '<p>';
	echo esc_html__( 'Define tipos, campos y relaciones. Los cambios se guardan en el esquema del kit y se publican por REST.', 'headless-wp-kit' );
	echo '</p>';
	echo '<div id="hwk-content-types-root"></div>';
	echo '<noscript><p>';
	echo esc_html__( 'Esta pantalla necesita JavaScript.', 'headless-wp-kit' );
	echo '</p></noscript>';
}

/**
 * Editor panel for the fields of the current post type.
 */
function hwk_content_types_editor_assets(): void {
	if ( ! hwk_content_types_enabled() ) {
		return;
	}

	$asset_file = HWK_DIR . 'assets/build/editor.asset.php';
	$asset      = is_readable( $asset_file )
		? include $asset_file
		: array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-data', 'wp-editor', 'wp-plugins' ),
			'version'      => HWK_VERSION,
		);

	wp_enqueue_script(
		'hwk-content-types-editor',
		HWK_URL . 'assets/build/editor.js',
		$asset['dependencies'],
		$asset['version'],
		true
	);

	$post_id = isset( $GLOBALS['post']->ID ) ? (int) $GLOBALS['post']->ID : 0;
	$lang    = '';

	if ( function_exists( 'pll_get_post_language' ) && $post_id ) {
		$lang = (string) pll_get_post_language( $post_id, 'slug' );
	}

	if ( '' === $lang && function_exists( 'pll_current_language' ) ) {
		$lang = (string) pll_current_language( 'slug' );
	}

	wp_localize_script(
		'hwk-content-types-editor',
		'hwkContentTypesEditor',
		array(
			'restUrl' => esc_url_raw( rest_url( 'headless/v1/' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'schema'  => hwk_public_content_types(),
			'lang'    => $lang,
		)
	);
}
