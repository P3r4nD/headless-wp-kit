<?php
/**
 * Login hardening smoke test.
 *
 * Run with: wp eval-file tests/login-smoke.php
 *
 * Covers the feature switch, generic messages, dual counters, lockout with a
 * correct password, cleanup, application password exclusion and the
 * enumeration predicates. Restores settings and removes the temporary user.
 *
 * @package Headless_WP_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$failures          = array();
$original_settings = get_option( 'hwk_settings', null );
$original_ip       = $_SERVER['REMOTE_ADDR'] ?? null;
$created_user      = 0;

$check = static function ( string $name, bool $ok ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $name;
	}
};

$set_settings = static function ( array $overrides ): void {
	$settings = get_option( 'hwk_settings', array() );
	$settings = is_array( $settings ) ? $settings : array();
	$settings = array_merge(
		$settings,
		array(
			'profile'         => 'core',
			'login_hardening' => 'on',
			'login_attempts'  => 5,
			'login_window'    => 900,
			'login_lockout'   => 900,
		),
		$overrides
	);
	update_option( 'hwk_settings', $settings, false );
};

$clean = static function ( string $username ) use ( &$created_user ): void {
	$ip = hwk_login_client_ip();

	delete_transient( hwk_login_key( 'ip', $ip ) );
	delete_transient( hwk_login_key( 'ip', $ip, 'lock' ) );
	delete_transient( hwk_login_key( 'user', $username ) );
	delete_transient( hwk_login_key( 'user', $username, 'lock' ) );

	unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );
};

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$login                  = 'hwk_login_smoke';

$existing = get_user_by( 'login', $login );
if ( $existing ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( (int) $existing->ID );
}

$created_user = wp_create_user( $login, 'SmokePass123!', 'hwk-login-smoke@example.com' );

$check( 'temporary user created', $created_user > 0 && ! is_wp_error( $created_user ) );

$clean( $login );

// Feature and setting.
$set_settings( array( 'login_hardening' => 'off' ) );
$check( 'setting off disables hardening', false === hwk_login_hardening_enabled() );

$set_settings( array( 'login_hardening' => 'on' ) );
$check( 'setting on enables hardening', true === hwk_login_hardening_enabled() );

$disable_feature = static function ( $enabled, $feature ) {
	return 'login_hardening' === $feature ? false : $enabled;
};
add_filter( 'hwk_feature_enabled', $disable_feature, 10, 2 );
$check( 'feature off disables hardening', false === hwk_login_hardening_enabled() );
remove_filter( 'hwk_feature_enabled', $disable_feature, 10 );

// Generic messages.
$set_settings( array( 'login_hardening' => 'on' ) );

$GLOBALS['hwk_login_last_error'] = 'invalid_username';
$invalid                         = hwk_login_generic_errors( '<strong>Error:</strong> Unknown username.' );
$GLOBALS['hwk_login_last_error'] = 'incorrect_password';
$wrong                           = hwk_login_generic_errors( '<strong>Error:</strong> Wrong password.' );

$check( 'unknown user and wrong password share one message', $invalid === $wrong );
$check( 'the generic message does not leak the original text', false === strpos( $invalid, 'Unknown username' ) );

$GLOBALS['hwk_login_last_error'] = 'empty_username';
$check( 'empty fields keep their own message', '<strong>Error:</strong> Empty.' === hwk_login_generic_errors( '<strong>Error:</strong> Empty.' ) );

$GLOBALS['hwk_login_last_error'] = '';

// Dual counters and lockout.
$clean( $login );
$set_settings( array( 'login_hardening' => 'on' ) );

for ( $i = 0; $i < 5; $i++ ) {
	do_action( 'wp_login_failed', $login, new WP_Error( 'incorrect_password', 'Wrong password.' ) );
}

$check( 'five failures lock the username', true === hwk_login_is_locked( $login ) );
$check( 'the IP is locked too', true === hwk_login_is_locked( 'another-user' ) );
$check( 'the lock has time left', hwk_login_lock_remaining( $login ) > 0 );

$blocked = wp_authenticate( $login, 'SmokePass123!' );
$check(
	'a correct password is rejected during the lockout',
	is_wp_error( $blocked ) && 'hwk_login_locked' === $blocked->get_error_code()
);

// Application passwords bypass the lockout.
$_SERVER['PHP_AUTH_USER'] = $login;
$_SERVER['PHP_AUTH_PW']   = 'application-password';
$check( 'application passwords bypass the lockout', null === hwk_login_check_lockout( null, $login, 'application-password' ) );

$before = (int) get_transient( hwk_login_key( 'ip', hwk_login_client_ip() ) );
hwk_login_record_failure( $login, new WP_Error( 'incorrect_password', 'Wrong password.' ) );
$check( 'application password failures are not counted', $before === (int) get_transient( hwk_login_key( 'ip', hwk_login_client_ip() ) ) );
unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );

// Successful login clears counters and locks.
$user = get_user_by( 'login', $login );
do_action( 'wp_login', $login, $user );

$check( 'a successful login clears the IP counter', false === get_transient( hwk_login_key( 'ip', hwk_login_client_ip() ) ) );
$check( 'a successful login clears the username counter', false === get_transient( hwk_login_key( 'user', $login ) ) );
$check( 'a successful login clears the lock', false === hwk_login_is_locked( $login ) );

// Enumeration and signup predicates.
$_GET['author'] = '1';
$check( 'author enumeration is denied', true === hwk_login_author_denied() );
unset( $_GET['author'] );
$check( 'a normal request is not denied', false === hwk_login_author_denied() );

$check( 'wp-signup.php is denied', true === hwk_login_signup_denied( '/var/www/html/wp-signup.php' ) );
$check( 'wp-registration.php is denied', true === hwk_login_signup_denied( '/var/www/html/wp-registration.php' ) );
$check( 'index.php is not a signup screen', false === hwk_login_signup_denied( '/var/www/html/index.php' ) );

$set_settings( array( 'login_hardening' => 'off' ) );
$check( 'the predicates are inert when hardening is off', false === hwk_login_author_denied() );
$GLOBALS['hwk_login_last_error'] = 'invalid_username';
$check( 'messages are untouched when hardening is off', 'original' === hwk_login_generic_errors( 'original' ) );

// Cleanup.
$clean( $login );

if ( null === $original_settings ) {
	delete_option( 'hwk_settings' );
} else {
	update_option( 'hwk_settings', $original_settings, false );
}

if ( null === $original_ip ) {
	unset( $_SERVER['REMOTE_ADDR'] );
} else {
	$_SERVER['REMOTE_ADDR'] = $original_ip;
}

unset( $_GET['author'], $GLOBALS['hwk_login_last_error'] );

if ( $created_user > 0 && ! is_wp_error( $created_user ) ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( (int) $created_user );
}

if ( $failures ) {
	fwrite( STDERR, 'FAILED: ' . implode( ', ', $failures ) . "\n" );
	exit( 1 );
}

echo "LOGIN SMOKE OK\n";
