<?php
/**
 * Access control smoke test.
 *
 * Run with: wp eval-file tests/access-smoke.php
 *
 * Covers the three modes, the REST guard, the public site predicate, XML-RPC
 * and the capabilities payload. Restores settings and user at the end.
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

add_filter(
	'hwk_feature_enabled',
	static function ( $enabled, $feature ) {
		return 'access_control' === $feature ? true : $enabled;
	},
	10,
	2
);

$failures          = array();
$original_settings = get_option( 'hwk_settings', null );
$original_user     = get_current_user_id();

$check = static function ( string $name, bool $ok ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $name;
	}
};

$set_mode = static function ( string $mode ): void {
	$settings                = get_option( 'hwk_settings', array() );
	$settings                = is_array( $settings ) ? $settings : array();
	$settings['profile']     = 'core';
	$settings['access_mode'] = $mode;
	update_option( 'hwk_settings', $settings, false );
};

$set_mode( 'open' );
$check( 'default mode is open', 'open' === hwk_access_mode() );
$check( 'open does not require auth', false === hwk_access_requires_auth() );

$set_mode( 'bogus' );
$check( 'invalid mode falls back to open', 'open' === hwk_access_mode() );

$set_mode( 'rest' );
$check( 'mode rest is applied', 'rest' === hwk_access_mode() );

wp_set_current_user( 0 );
$result = apply_filters( 'rest_authentication_errors', null );
$check(
	'rest denies anonymous requests',
	is_wp_error( $result )
		&& 'hwk_access_denied' === $result->get_error_code()
		&& 401 === (int) ( $result->get_error_data()['status'] ?? 0 )
);

wp_set_current_user( 0 );
$check(
	'true is not an authentication signal',
	is_wp_error( apply_filters( 'rest_authentication_errors', true ) )
);

$admins   = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
$admin_id = $admins ? (int) $admins[0] : 0;

if ( $admin_id ) {
	wp_set_current_user( $admin_id );
	$check( 'rest allows an authenticated user', null === apply_filters( 'rest_authentication_errors', null ) );
}

wp_set_current_user( 0 );
$previous = new WP_Error( 'rest_cookie_invalid_nonce', 'Invalid nonce.', array( 'status' => 403 ) );
$check( 'a previous error is preserved', $previous === apply_filters( 'rest_authentication_errors', $previous ) );

$set_mode( 'rest' );
$check( 'public site stays open in rest mode', false === hwk_access_web_denied() );

$set_mode( 'rest_and_web' );
wp_set_current_user( 0 );
$check( 'public site is closed for anonymous visitors', true === hwk_access_web_denied() );

if ( $admin_id ) {
	wp_set_current_user( $admin_id );
	$check( 'public site is open for an authenticated user', false === hwk_access_web_denied() );
}

wp_set_current_user( 0 );
$set_mode( 'open' );
$check( 'xmlrpc stays open when the mode is open', false === hwk_access_xmlrpc_denied( true ) );

$set_mode( 'rest' );
$check( 'xmlrpc is closed in rest mode', true === hwk_access_xmlrpc_denied( true ) );
$check( 'xmlrpc predicate ignores other requests', false === hwk_access_xmlrpc_denied( false ) );

$data = hwk_rest_capabilities()->get_data();
$check(
	'capabilities report the protected mode',
	'rest' === ( $data['access']['mode'] ?? null ) && true === ( $data['access']['enabled'] ?? null )
);

$set_mode( 'open' );
$data = hwk_rest_capabilities()->get_data();
$check(
	'capabilities report the open mode',
	'open' === ( $data['access']['mode'] ?? null ) && false === ( $data['access']['enabled'] ?? null )
);

if ( null === $original_settings ) {
	delete_option( 'hwk_settings' );
} else {
	update_option( 'hwk_settings', $original_settings, false );
}

wp_set_current_user( $original_user );

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "ACCESS SMOKE OK\n";
