<?php
/**
 * Admin screen smoke test.
 *
 * Run with: wp eval-file tests/post-types-admin-smoke.php
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

add_filter(
	'hwk_feature_enabled',
	static function ( $enabled, $feature ) {
		return 'content_types' === $feature ? true : $enabled;
	},
	10,
	2
);

hwk_grant_content_types_capability();
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

$_GET['tab'] = 'content-types';
do_action( 'admin_enqueue_scripts', 'settings_page_headless-wp-kit' );

ob_start();
hwk_render_content_types_tab();
$html = (string) ob_get_clean();

$checks = array(
	'asset file'      => is_readable( HWK_DIR . 'assets/build/admin.asset.php' ),
	'script enqueued' => wp_script_is( 'hwk-content-types-admin', 'enqueued' ),
	'style enqueued'  => wp_style_is( 'hwk-content-types-admin', 'enqueued' ),
	'react runtime'   => wp_script_is( 'react-jsx-runtime', 'registered' ) || wp_script_is( 'react-jsx-runtime', 'enqueued' ),
	'root markup'     => str_contains( $html, 'hwk-content-types-root' ),
	'no-js notice'    => str_contains( $html, 'noscript' ),
);

ob_start();
hwk_render_settings_page();
$page = (string) ob_get_clean();

$checks['tab in kit page'] = str_contains( $page, 'nav-tab-wrapper' ) && str_contains( $page, 'hwk-content-types-root' );

$failures = array();

foreach ( $checks as $name => $ok ) {
	echo ( $ok ? 'OK ' : 'FAIL ' ) . $name . "\n";

	if ( ! $ok ) {
		$failures[] = $name;
	}
}

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "ADMIN SMOKE OK\n";
