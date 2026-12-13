<?php
/**
 * Uninstall: remove plugin settings, manifests and audit table.
 *
 * Content, posts and terms are not deleted.
 *
 * @package Headless_WP_Kit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'hwk_settings' );
delete_option( 'hwk_redirects' );
delete_option( 'hwk_retired' );

global $wpdb;

// Login counters and locks are transients; drop them without waiting for their
// TTL. With an external object cache the entries expire on their own.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_hwk_login_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_hwk_login_' ) . '%'
	)
);

$table = $wpdb->prefix . 'hwk_audit';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
