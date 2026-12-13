<?php
/**
 * CMS access control.
 *
 * Authenticates anonymous requests to the REST API and, optionally, to the
 * public site. It does not add or remove permissions: WordPress still
 * authorizes every route through its own permission callbacks.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

define( 'HWK_ACCESS_FEATURE', 'access_control' );

add_filter( 'rest_authentication_errors', 'hwk_access_rest_guard', 110 );
add_action( 'template_redirect', 'hwk_access_web_guard', 1 );
add_action( 'init', 'hwk_access_block_xmlrpc', 1 );

/**
 * Available access modes.
 *
 * @return string[]
 */
function hwk_access_modes(): array {
	return array( 'open', 'rest', 'rest_and_web' );
}

/**
 * Labels for the access modes.
 *
 * @return array<string, string>
 */
function hwk_access_mode_labels(): array {
	return array(
		'open'         => __( 'Open: no guard', 'headless-wp-kit' ),
		'rest'         => __( 'REST API: authentication required', 'headless-wp-kit' ),
		'rest_and_web' => __( 'REST API and public site: authentication required', 'headless-wp-kit' ),
	);
}

/**
 * Active access mode.
 *
 * Falls back to `open` when the feature is disabled or the stored value is
 * unknown.
 */
function hwk_access_mode(): string {
	if ( ! hwk_feature_enabled( HWK_ACCESS_FEATURE ) ) {
		return 'open';
	}

	$mode = (string) hwk_get_setting( 'access_mode', 'open' );

	return in_array( $mode, hwk_access_modes(), true ) ? $mode : 'open';
}

/**
 * Whether anonymous requests need credentials.
 */
function hwk_access_requires_auth(): bool {
	return 'open' !== hwk_access_mode();
}

/**
 * Restrict anonymous REST requests.
 *
 * Runs after rest_cookie_check_errors (priority 100), the filter that clears
 * the session when the nonce is missing, so a cookie without a nonce is treated
 * as anonymous.
 *
 * That filter returns `true` both when the nonce is valid and when there is no
 * nonce at all, so `true` is not a reliable authentication signal. The current
 * user is: it covers cookie sessions, application passwords and internal
 * code.
 *
 * @param true|WP_Error|null $result Authentication result.
 * @return true|WP_Error|null
 */
function hwk_access_rest_guard( $result ) {
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	if ( ! hwk_access_requires_auth() || is_user_logged_in() ) {
		return $result;
	}

	return new WP_Error(
		'hwk_access_denied',
		__( 'Authentication required.', 'headless-wp-kit' ),
		array( 'status' => 401 )
	);
}

/**
 * Whether the public site must answer 404.
 */
function hwk_access_web_denied(): bool {
	if ( 'rest_and_web' !== hwk_access_mode() || is_user_logged_in() ) {
		return false;
	}

	return ! is_admin() && ! is_robots() && ! is_favicon();
}

/**
 * Close the public site for anonymous visitors.
 */
function hwk_access_web_guard(): void {
	if ( ! hwk_access_web_denied() ) {
		return;
	}

	status_header( 404 );
	nocache_headers();
	exit;
}

/**
 * Whether XML-RPC must be closed.
 *
 * @param bool|null $is_xmlrpc Request type, detected when omitted.
 */
function hwk_access_xmlrpc_denied( ?bool $is_xmlrpc = null ): bool {
	if ( null === $is_xmlrpc ) {
		$is_xmlrpc = defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST;
	}

	return hwk_access_requires_auth() && $is_xmlrpc;
}

/**
 * Close XML-RPC in the protected modes.
 */
function hwk_access_block_xmlrpc(): void {
	if ( ! hwk_access_xmlrpc_denied() ) {
		return;
	}

	status_header( 404 );
	nocache_headers();
	exit;
}
