<?php
/**
 * Content types admin screen.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'hwk_content_types_admin_menu' );
add_action( 'admin_enqueue_scripts', 'hwk_content_types_admin_assets' );

/**
 * Register the screen only when the feature is enabled.
 */
function hwk_content_types_admin_menu(): void {
	if ( ! hwk_content_types_enabled() ) {
		return;
	}

	$GLOBALS['hwk_content_types_page_hook'] = add_options_page(
		__( 'Tipos de contenido', 'headless-wp-kit' ),
		__( 'Tipos de contenido', 'headless-wp-kit' ),
		HWK_CONTENT_TYPES_CAPABILITY,
		'headless-wp-kit-content-types',
		'hwk_render_content_types_page'
	);
}

/**
 * Enqueue the React app only on our screen.
 */
function hwk_content_types_admin_assets( string $hook ): void {
	if ( ( $GLOBALS['hwk_content_types_page_hook'] ?? '' ) !== $hook ) {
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
 * Screen markup. The React app mounts on the root element.
 */
function hwk_render_content_types_page(): void {
	if ( ! hwk_content_types_can_manage() ) {
		wp_die( esc_html__( 'No tienes permiso para gestionar tipos de contenido.', 'headless-wp-kit' ) );
	}

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Tipos de contenido', 'headless-wp-kit' ) . '</h1>';

	if ( ! hwk_content_types_enabled() ) {
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Activa el perfil «Content types» en Headless WP Kit para usar esta pantalla.', 'headless-wp-kit' );
		echo '</p></div></div>';

		return;
	}

	echo '<p>';
	echo esc_html__( 'Define tipos, campos y relaciones. Los cambios se guardan en el esquema del kit y se publican por REST.', 'headless-wp-kit' );
	echo '</p>';
	echo '<div id="hwk-content-types-root"></div>';
	echo '<noscript><p>';
	echo esc_html__( 'Esta pantalla necesita JavaScript.', 'headless-wp-kit' );
	echo '</p></noscript>';
	echo '</div>';
}
