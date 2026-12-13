<?php
/**
 * Login hardening.
 *
 * Generic login messages, failures limited by IP and by username, closed
 * signup screens and author enumeration. Application passwords and cookie
 * sessions are never counted or locked.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

define( 'HWK_LOGIN_FEATURE', 'login_hardening' );

add_filter( 'authenticate', 'hwk_login_check_lockout', 30, 3 );
add_action( 'wp_login_failed', 'hwk_login_record_failure', 10, 2 );
add_action( 'wp_login', 'hwk_login_clear_counters', 10, 2 );
add_filter( 'login_errors', 'hwk_login_generic_errors' );
add_action( 'template_redirect', 'hwk_login_block_author_listing', 1 );
add_action( 'init', 'hwk_login_block_signup', 1 );

/**
 * Whether login hardening is active.
 *
 * The feature and the setting must both be on. The feature lets a profile
 * remove the module; the setting lets the site owner disable it at runtime.
 */
function hwk_login_hardening_enabled(): bool {
	if ( ! hwk_feature_enabled( HWK_LOGIN_FEATURE ) ) {
		return false;
	}

	return 'on' === (string) hwk_get_setting( 'login_hardening', 'off' );
}

/**
 * Clamped thresholds.
 *
 * @return array{attempts: int, window: int, lockout: int}
 */
function hwk_login_thresholds(): array {
	return array(
		'attempts' => max( 1, min( 20, (int) hwk_get_setting( 'login_attempts', 5 ) ) ),
		'window'   => max( 60, min( 86400, (int) hwk_get_setting( 'login_window', 900 ) ) ),
		'lockout'  => max( 60, min( 86400, (int) hwk_get_setting( 'login_lockout', 900 ) ) ),
	);
}

/**
 * Client IP.
 *
 * Only `REMOTE_ADDR` is trusted: `X-Forwarded-For` is controlled by the
 * client. A well-configured reverse proxy must rewrite `REMOTE_ADDR`
 * (`mod_remoteip`), otherwise every visitor shares the proxy address.
 */
function hwk_login_client_ip(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';

	return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}

/**
 * Whether the current request carries application password credentials.
 *
 * Application passwords authenticate machines, not people at the login form.
 * They must not be counted or locked even when the form is blocked.
 */
function hwk_login_is_application_password_request(): bool {
	if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
		return true;
	}

	$header = '';

	if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
		$header = (string) $_SERVER['HTTP_AUTHORIZATION'];
	} elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
		$header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
	}

	return 0 === stripos( $header, 'Basic ' );
}

/**
 * Hashed counter key for one scope.
 *
 * The value is hashed so no IP address or username is stored in the option
 * name.
 *
 * @param string $scope `ip` or `user`.
 * @param string $value Raw IP address or username.
 * @param string $kind  `fail` or `lock`.
 */
function hwk_login_key( string $scope, string $value, string $kind = 'fail' ): string {
	return 'hwk_login_' . $kind . '_' . $scope . '_' . md5( strtolower( $value ) );
}

/**
 * Counter and lock keys for an IP and an optional username.
 *
 * @param string $username Attempted username.
 * @return array<string, string>
 */
function hwk_login_keys( string $username = '' ): array {
	$keys = array(
		'ip' => hwk_login_key( 'ip', hwk_login_client_ip() ),
	);

	if ( '' !== $username ) {
		$keys['user'] = hwk_login_key( 'user', $username );
	}

	return $keys;
}

/**
 * Increment a failure counter.
 *
 * @param string $key   Counter key.
 * @param int    $ttl   Window in seconds.
 * @return int New value.
 */
function hwk_login_increment( string $key, int $ttl ): int {
	$value = (int) get_transient( $key );
	++$value;
	set_transient( $key, $value, $ttl );

	return $value;
}

/**
 * Set a lock and report whether it was newly created.
 *
 * @param string $key     Lock key.
 * @param int    $lockout Lockout duration in seconds.
 */
function hwk_login_set_lock( string $key, int $lockout ): bool {
	$now     = time();
	$current = (int) get_transient( $key );
	$was     = $current > $now;

	set_transient( $key, $now + $lockout, $lockout );

	return ! $was;
}

/**
 * Seconds left in the longest active lock, or 0.
 *
 * @param string $username Attempted username.
 */
function hwk_login_lock_remaining( string $username = '' ): int {
	$now = time();
	$max = 0;
	$ip  = hwk_login_client_ip();

	$locks = array( hwk_login_key( 'ip', $ip, 'lock' ) );

	if ( '' !== $username ) {
		$locks[] = hwk_login_key( 'user', $username, 'lock' );
	}

	foreach ( $locks as $key ) {
		$lock = (int) get_transient( $key );

		if ( $lock > $max ) {
			$max = $lock;
		}
	}

	return max( 0, $max - $now );
}

/**
 * Whether the login is locked for this IP or username.
 *
 * @param string $username Attempted username.
 */
function hwk_login_is_locked( string $username = '' ): bool {
	return hwk_login_hardening_enabled() && hwk_login_lock_remaining( $username ) > 0;
}

/**
 * Generic lockout message with the remaining time.
 *
 * @param string $username Attempted username.
 */
function hwk_login_lock_message( string $username = '' ): string {
	$minutes = max( 1, (int) ceil( hwk_login_lock_remaining( $username ) / 60 ) );

	return '<strong>' . esc_html__( 'Error:', 'headless-wp-kit' ) . '</strong> ' . sprintf(
		/* translators: %d: minutes until the login is available again. */
		esc_html__( 'Too many login attempts. Try again in %d minutes.', 'headless-wp-kit' ),
		$minutes
	);
}

/**
 * Block a locked login before WordPress accepts the password.
 *
 * Runs at priority 30, after the credential callbacks at priority 20: those
 * callbacks overwrite a WP_Error returned earlier, so a lower priority would
 * let a correct password through during a lockout.
 *
 * @param WP_User|WP_Error|null $user     Current authentication result.
 * @param string                $username Attempted username.
 * @param string                $password Attempted password.
 * @return WP_User|WP_Error|null
 */
function hwk_login_check_lockout( $user, $username, $password ) {
	unset( $password );

	if ( ! hwk_login_hardening_enabled() ) {
		return $user;
	}

	if ( hwk_login_is_application_password_request() ) {
		return $user;
	}

	// Check the lock before trusting a successful credential result: a correct
	// password must still be rejected during the lockout.
	if ( hwk_login_is_locked( (string) $username ) ) {
		return new WP_Error(
			'hwk_login_locked',
			hwk_login_lock_message( (string) $username ),
			array( 'status' => 429 )
		);
	}

	return $user;
}

/**
 * Record a failed login on both counters.
 *
 * `wp_login_failed` also fires when the lockout rejects an attempt, so a
 * sustained attack keeps the lock alive.
 *
 * @param string        $username Attempted username.
 * @param WP_Error|null $error    Authentication error.
 */
function hwk_login_record_failure( string $username, $error = null ): void {
	$code = $error instanceof WP_Error ? (string) $error->get_error_code() : '';

	$GLOBALS['hwk_login_last_error'] = $code;

	if ( ! hwk_login_hardening_enabled() ) {
		return;
	}

	if ( hwk_login_is_application_password_request() ) {
		return;
	}

	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return;
	}

	if ( in_array( $code, array( 'empty_username', 'empty_password' ), true ) ) {
		return;
	}

	if ( '' === $username ) {
		return;
	}

	$thresholds = hwk_login_thresholds();
	$ip_key     = hwk_login_key( 'ip', hwk_login_client_ip() );
	$user_key   = hwk_login_key( 'user', $username );

	$ip_failures   = hwk_login_increment( $ip_key, $thresholds['window'] );
	$user_failures = hwk_login_increment( $user_key, $thresholds['window'] );

	if ( $ip_failures >= $thresholds['attempts'] ) {
		$new = hwk_login_set_lock( hwk_login_key( 'ip', hwk_login_client_ip(), 'lock' ), $thresholds['lockout'] );

		if ( $new ) {
			hwk_login_log_lock( 'ip' );
		}
	}

	if ( $user_failures >= $thresholds['attempts'] ) {
		$new = hwk_login_set_lock( hwk_login_key( 'user', $username, 'lock' ), $thresholds['lockout'] );

		if ( $new ) {
			hwk_login_log_lock( 'user' );
		}
	}
}

/**
 * Write one audit row when a lock starts.
 *
 * Never stores the password or the attempted username.
 *
 * @param string $scope `ip` or `user`.
 */
function hwk_login_log_lock( string $scope ): void {
	$thresholds = hwk_login_thresholds();

	hwk_audit_log(
		'access.login_locked',
		'user',
		0,
		array(
			'ip'      => hwk_login_client_ip(),
			'scope'   => $scope,
			'minutes' => (int) ceil( $thresholds['lockout'] / 60 ),
		)
	);
}

/**
 * Clear counters and locks after a successful login.
 *
 * @param string       $user_login Logged-in username.
 * @param WP_User|null $user       Logged-in user.
 */
function hwk_login_clear_counters( string $user_login, $user = null ): void {
	if ( ! hwk_login_hardening_enabled() ) {
		return;
	}

	$ip     = hwk_login_client_ip();
	$logins = array( $user_login );

	if ( $user instanceof WP_User ) {
		$logins[] = (string) $user->user_login;

		if ( '' !== (string) $user->user_email ) {
			$logins[] = (string) $user->user_email;
		}
	}

	delete_transient( hwk_login_key( 'ip', $ip ) );
	delete_transient( hwk_login_key( 'ip', $ip, 'lock' ) );

	foreach ( array_unique( $logins ) as $login ) {
		delete_transient( hwk_login_key( 'user', $login ) );
		delete_transient( hwk_login_key( 'user', $login, 'lock' ) );
	}
}

/**
 * Replace enumeration errors with one generic message.
 *
 * WordPress 7 applies `login_errors` to the rendered HTML string, so the
 * error code is captured in `wp_login_failed` and read here.
 *
 * @param string $errors Rendered error HTML.
 */
function hwk_login_generic_errors( $errors ): string {
	if ( ! hwk_login_hardening_enabled() ) {
		return (string) $errors;
	}

	$code = isset( $GLOBALS['hwk_login_last_error'] ) ? (string) $GLOBALS['hwk_login_last_error'] : '';

	if ( 'hwk_login_locked' === $code ) {
		return hwk_login_lock_message();
	}

	if ( in_array( $code, array( 'invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed' ), true ) ) {
		return '<strong>' . esc_html__( 'Error:', 'headless-wp-kit' ) . '</strong> ' . esc_html__( 'The username or password is incorrect.', 'headless-wp-kit' );
	}

	return (string) $errors;
}

/**
 * Whether the request tries to enumerate authors with `?author=N`.
 */
function hwk_login_author_denied(): bool {
	if ( ! hwk_login_hardening_enabled() ) {
		return false;
	}

	if ( is_admin() ) {
		return false;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return false;
	}

	if ( ! isset( $_GET['author'] ) ) {
		return false;
	}

	$author = sanitize_text_field( wp_unslash( (string) $_GET['author'] ) );

	return '' !== $author;
}

/**
 * Answer 404 for `?author=N` on the public site.
 */
function hwk_login_block_author_listing(): void {
	if ( ! hwk_login_author_denied() ) {
		return;
	}

	status_header( 404 );
	nocache_headers();
	exit;
}

/**
 * Whether the current script is a registration screen.
 *
 * @param string|null $script Script path, detected when omitted.
 */
function hwk_login_signup_denied( ?string $script = null ): bool {
	if ( ! hwk_login_hardening_enabled() ) {
		return false;
	}

	if ( null === $script ) {
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? (string) $_SERVER['SCRIPT_NAME'] : '';
	}

	$file = strtolower( basename( (string) $script ) );

	return in_array( $file, array( 'wp-signup.php', 'wp-registration.php' ), true );
}

/**
 * Answer 404 for the signup and registration screens.
 */
function hwk_login_block_signup(): void {
	if ( ! hwk_login_signup_denied() ) {
		return;
	}

	status_header( 404 );
	nocache_headers();
	exit;
}
