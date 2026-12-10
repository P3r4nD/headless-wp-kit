<?php
/**
 * Signed outbound webhook for content changes.
 *
 * WordPress notifies an external build pipeline when a public post or page is
 * published or updated. The body carries public identifiers only and is signed
 * with HMAC-SHA256 so the receiver can verify the origin.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

add_action( 'transition_post_status', 'hwk_notify_content_change', 10, 3 );

/**
 * Configured receiver. An empty URL disables the webhook.
 */
function hwk_webhook_url(): string {
	$url = (string) hwk_get_setting( 'webhook_url', '' );

	return (string) apply_filters( 'hwk_webhook_url', esc_url_raw( $url ) );
}

/**
 * Shared secret used to sign the body.
 */
function hwk_webhook_secret(): string {
	$secret = (string) hwk_get_setting( 'webhook_secret', '' );

	return (string) apply_filters( 'hwk_webhook_secret', $secret );
}

/**
 * Fire when a public post or page is published or updated.
 *
 * Autosaves, revisions and drafts are ignored: the build only consumes public
 * content, so notifying about anything else would only waste builds.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Previous status.
 * @param WP_Post $post       Post object.
 */
function hwk_notify_content_change( $new_status, $old_status, $post ): void {
	if ( ! $post instanceof WP_Post || 'publish' !== $new_status ) {
		return;
	}

	if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return;
	}

	if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	$url = hwk_webhook_url();

	if ( '' === $url ) {
		return;
	}

	$event = 'publish' === $old_status ? 'post.update' : 'post.publish';

	hwk_send_webhook( $url, $event, $post );
}

/**
 * Send one signed request, without blocking the editor.
 *
 * @param string  $url   Receiver.
 * @param string  $event Event name.
 * @param WP_Post $post  Post object.
 */
function hwk_send_webhook( string $url, string $event, WP_Post $post ): void {
	static $sent = array();

	$key = $post->ID . '|' . $event;

	if ( isset( $sent[ $key ] ) ) {
		return;
	}

	$sent[ $key ] = true;

	$payload = array(
		'event' => $event,
		'site'  => home_url(),
		'post'  => array(
			'id'       => (int) $post->ID,
			'type'     => (string) $post->post_type,
			'status'   => (string) $post->post_status,
			'slug'     => (string) $post->post_name,
			'modified' => (string) get_post_modified_time( 'c', true, $post ),
			'link'     => (string) get_permalink( $post ),
			'lang'     => function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $post->ID ) : '',
		),
	);

	$body    = (string) wp_json_encode( $payload );
	$secret  = hwk_webhook_secret();
	$headers = array(
		'Content-Type'   => 'application/json',
		'X-HWK-Event'    => $event,
		'X-HWK-Delivery' => wp_generate_uuid4(),
	);

	if ( '' !== $secret ) {
		$headers['X-HWK-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $secret );
	}

	wp_remote_post(
		$url,
		array(
			'blocking' => false,
			'timeout'  => 5,
			'headers'  => $headers,
			'body'     => $body,
		)
	);

	hwk_audit_log( 'webhook.send', (string) $post->post_type, (int) $post->ID );
}
