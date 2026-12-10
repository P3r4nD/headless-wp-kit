<?php
/**
 * Declarative content types, fields and relationships.
 *
 * The schema lives in the `hwk_content_types` option. The kit registers post
 * types, meta fields and REST schemas from it. Nothing is hardcoded to a
 * particular site or to museums.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

define( 'HWK_CONTENT_TYPES_OPTION', 'hwk_content_types' );
define( 'HWK_CONTENT_TYPES_VERSION', 1 );
define( 'HWK_CONTENT_TYPES_FEATURE', 'content_types' );
define( 'HWK_CONTENT_TYPES_CAPABILITY', 'manage_hwk_content_types' );

add_action( 'init', 'hwk_register_content_types', 5 );
add_action( 'init', 'hwk_register_content_type_fields', 6 );
add_action( 'admin_init', 'hwk_maybe_grant_content_types_capability' );

/**
 * Whether the content type manager is enabled by the active profile.
 */
function hwk_content_types_enabled(): bool {
	return hwk_feature_enabled( HWK_CONTENT_TYPES_FEATURE );
}

/**
 * Empty schema.
 *
 * @return array<string, mixed>
 */
function hwk_content_types_default_schema(): array {
	return array(
		'version'  => HWK_CONTENT_TYPES_VERSION,
		'revision' => 1,
		'types'    => array(),
		'fields'   => array(),
	);
}

/**
 * Current schema, normalized and cached per request.
 *
 * @param bool $refresh Drop the in-request cache.
 * @return array<string, mixed>
 */
function hwk_content_types_schema( bool $refresh = false ): array {
	static $schema = null;

	if ( $refresh ) {
		$schema = null;
	}

	if ( null !== $schema ) {
		return $schema;
	}

	$stored = get_option( HWK_CONTENT_TYPES_OPTION, array() );

	if ( ! is_array( $stored ) ) {
		$stored = array();
	}

	$schema = hwk_content_types_normalize( wp_parse_args( $stored, hwk_content_types_default_schema() ) );

	return $schema;
}

/**
 * Example schema for the capabilities endpoint and the UI.
 *
 * @return array<string, mixed>
 */
function hwk_public_content_types(): array {
	if ( ! hwk_content_types_enabled() ) {
		return array(
			'enabled'  => false,
			'version'  => HWK_CONTENT_TYPES_VERSION,
			'revision' => 0,
			'types'    => array(),
			'fields'   => array(),
		);
	}

	$schema = hwk_content_types_schema();

	return array(
		'enabled'  => true,
		'version'  => (int) $schema['version'],
		'revision' => (int) $schema['revision'],
		'types'    => $schema['types'],
		'fields'   => $schema['fields'],
	);
}

/**
 * Normalize a schema coming from the UI, an import or an old option.
 *
 * @param array<string, mixed> $schema Raw schema.
 * @return array<string, mixed>
 */
function hwk_content_types_normalize( array $schema ): array {
	$schema = wp_parse_args( $schema, hwk_content_types_default_schema() );

	$schema['version']  = max( HWK_CONTENT_TYPES_VERSION, (int) $schema['version'] );
	$schema['revision'] = max( 1, (int) $schema['revision'] );
	$schema['types']    = is_array( $schema['types'] ) ? $schema['types'] : array();
	$schema['fields']   = is_array( $schema['fields'] ) ? $schema['fields'] : array();

	$types = array();

	foreach ( $schema['types'] as $key => $type ) {
		$key = sanitize_key( (string) $key );

		if ( '' === $key || ! is_array( $type ) ) {
			continue;
		}

		$type['id']     = hwk_content_types_uuid( $type['id'] ?? '' );
		$type['slug']   = sanitize_key( (string) ( $type['slug'] ?? '' ) );
		$type['labels'] = isset( $type['labels'] ) && is_array( $type['labels'] ) ? $type['labels'] : array();
		$type['args']   = isset( $type['args'] ) && is_array( $type['args'] ) ? $type['args'] : array();

		$fields = array();

		foreach ( (array) ( $type['fields'] ?? array() ) as $field_key => $field ) {
			$field = hwk_content_types_normalize_field( $field, (string) $field_key );

			if ( '' !== $field['key'] ) {
				$fields[ $field['key'] ] = $field;
			}
		}

		$type['fields'] = $fields;
		$types[ $key ]  = $type;
	}

	$schema['types'] = $types;

	$groups = array();

	foreach ( $schema['fields'] as $post_type => $group ) {
		$post_type = sanitize_key( (string) $post_type );

		if ( '' === $post_type || ! is_array( $group ) ) {
			continue;
		}

		$fields = array();

		foreach ( $group as $field_key => $field ) {
			$field = hwk_content_types_normalize_field( $field, (string) $field_key );

			if ( '' !== $field['key'] ) {
				$fields[ $field['key'] ] = $field;
			}
		}

		$groups[ $post_type ] = $fields;
	}

	$schema['fields'] = $groups;

	return $schema;
}

/**
 * Normalize one field definition.
 *
 * @param mixed  $field        Raw field.
 * @param string $fallback_key Key used when the field has none.
 * @return array<string, mixed>
 */
function hwk_content_types_normalize_field( $field, string $fallback_key ): array {
	if ( ! is_array( $field ) ) {
		$field = array();
	}

	$input = sanitize_key( (string) ( $field['input'] ?? 'text' ) );

	if ( ! in_array( $input, hwk_content_types_allowed_inputs(), true ) ) {
		$input = 'text';
	}

	$normalized = array(
		'id'        => hwk_content_types_uuid( $field['id'] ?? '' ),
		'key'       => sanitize_key( (string) ( $field['key'] ?? $fallback_key ) ),
		'type'      => hwk_content_types_input_meta_type( $input ),
		'input'     => $input,
		'label'     => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
		'required'  => ! empty( $field['required'] ),
		'multiple'  => ! empty( $field['multiple'] ),
		'options'   => hwk_content_types_normalize_options( (array) ( $field['options'] ?? array() ) ),
		'post_type' => sanitize_key( (string) ( $field['post_type'] ?? '' ) ),
	);

	if ( array_key_exists( 'default', $field ) ) {
		$normalized['default'] = hwk_content_types_sanitize_value( $field['default'], $normalized );
	}

	return $normalized;
}

/**
 * Stable UUID for a type or a field.
 *
 * @param mixed $value Existing id.
 */
function hwk_content_types_uuid( $value ): string {
	if ( is_string( $value ) && '' !== $value ) {
		return $value;
	}

	return wp_generate_uuid4();
}

/**
 * Inputs supported in v1.
 *
 * @return string[]
 */
function hwk_content_types_allowed_inputs(): array {
	return array( 'text', 'textarea', 'url', 'select', 'date', 'integer', 'boolean', 'list', 'post_reference' );
}

/**
 * Meta type derived from the input.
 */
function hwk_content_types_input_meta_type( string $input ): string {
	if ( in_array( $input, array( 'integer', 'post_reference' ), true ) ) {
		return 'integer';
	}

	if ( 'boolean' === $input ) {
		return 'boolean';
	}

	if ( 'list' === $input ) {
		return 'array';
	}

	return 'string';
}

/**
 * Normalize select options to value => label.
 *
 * @param array<mixed> $options Raw options.
 * @return array<string, string>
 */
function hwk_content_types_normalize_options( array $options ): array {
	$normalized = array();

	foreach ( $options as $key => $value ) {
		if ( is_int( $key ) ) {
			$key = $value;
		}

		$key   = sanitize_key( (string) $key );
		$value = sanitize_text_field( (string) $value );

		if ( '' !== $key ) {
			$normalized[ $key ] = $value;
		}
	}

	return $normalized;
}

/**
 * Sanitize a value for a field definition.
 *
 * @param mixed                $value Raw value.
 * @param array<string, mixed> $field Field definition.
 * @return mixed
 */
function hwk_content_types_sanitize_value( $value, array $field ) {
	switch ( $field['input'] ?? 'text' ) {
		case 'textarea':
			return sanitize_textarea_field( (string) $value );
		case 'url':
			return esc_url_raw( (string) $value );
		case 'select':
			$key = sanitize_key( (string) $value );

			return isset( $field['options'][ $key ] ) ? $key : '';
		case 'date':
			return hwk_content_types_sanitize_date( (string) $value );
		case 'integer':
			return (int) $value;
		case 'post_reference':
			return absint( $value );
		case 'boolean':
			return rest_sanitize_boolean( $value );
		case 'list':
			return array_values( array_filter( array_map( 'sanitize_text_field', (array) $value ) ) );
		default:
			return sanitize_text_field( (string) $value );
	}
}

/**
 * Accept only YYYY-MM-DD dates.
 */
function hwk_content_types_sanitize_date( string $value ): string {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}

	list( $year, $month, $day ) = array_map( 'intval', explode( '-', $value ) );

	return checkdate( $month, $day, $year ) ? $value : '';
}

/**
 * Reserved post type slugs.
 *
 * @return string[]
 */
function hwk_content_types_reserved_slugs(): array {
	return array(
		'post',
		'page',
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
		'wp_font_family',
		'wp_font_face',
	);
}

/**
 * Whether a post type exists, registered or in the schema.
 *
 * @param array<string, mixed> $schema Schema.
 */
function hwk_content_types_post_type_exists( string $post_type, array $schema ): bool {
	if ( '' === $post_type ) {
		return false;
	}

	if ( post_type_exists( $post_type ) ) {
		return true;
	}

	foreach ( $schema['types'] as $key => $type ) {
		if ( (string) $key === $post_type || (string) ( $type['slug'] ?? '' ) === $post_type ) {
			return true;
		}
	}

	return false;
}

/**
 * Validate a whole schema. Returns a flat list of messages.
 *
 * @param array<string, mixed> $schema Schema.
 * @return string[]
 */
function hwk_content_types_validate_schema( array $schema ): array {
	$errors = array();
	$slugs  = array();

	foreach ( $schema['types'] as $key => $type ) {
		if ( '' === (string) ( $type['slug'] ?? '' ) ) {
			$errors[] = "El tipo $key no tiene slug.";
			continue;
		}

		$slug = (string) $type['slug'];
		$id   = (string) ( $type['id'] ?? '' );

		if ( ! str_starts_with( $slug, 'hwk_' ) ) {
			$errors[] = "El slug $slug debe empezar por hwk_.";
		}

		if ( in_array( $slug, hwk_content_types_reserved_slugs(), true ) ) {
			$errors[] = "El slug $slug está reservado.";
		}

		if ( isset( $slugs[ $slug ] ) && $slugs[ $slug ] !== $id ) {
			$errors[] = "Slug duplicado: $slug.";
		}

		$slugs[ $slug ] = $id;

		if ( empty( $type['labels']['name'] ) ) {
			$errors[] = "El tipo $key no tiene nombre.";
		}

		foreach ( (array) ( $type['fields'] ?? array() ) as $field_key => $field ) {
			$errors = array_merge( $errors, hwk_content_types_validate_field( $field, (array) $type['fields'], $schema ) );
		}
	}

	foreach ( $schema['fields'] as $post_type => $group ) {
		if ( ! hwk_content_types_post_type_exists( (string) $post_type, $schema ) ) {
			$errors[] = "El grupo de campos apunta a un tipo inexistente: $post_type.";
		}

		foreach ( (array) $group as $field ) {
			$errors = array_merge( $errors, hwk_content_types_validate_field( $field, (array) $group, $schema ) );
		}
	}

	return array_values( array_unique( $errors ) );
}

/**
 * Validate one field against its group.
 *
 * @param array<string, mixed> $field     Field.
 * @param array<string, mixed> $group     Sibling fields.
 * @param array<string, mixed> $schema    Whole schema.
 * @return string[]
 */
function hwk_content_types_validate_field( array $field, array $group, array $schema ): array {
	$errors = array();
	$key    = (string) ( $field['key'] ?? '' );

	if ( '' === $key ) {
		return array( 'Hay un campo sin clave.' );
	}

	$input = (string) ( $field['input'] ?? '' );

	if ( ! in_array( $input, hwk_content_types_allowed_inputs(), true ) ) {
		$errors[] = "Campo $key: input no soportado.";
	}

	foreach ( $group as $other ) {
		if ( (string) ( $other['id'] ?? '' ) === (string) ( $field['id'] ?? '' ) ) {
			continue;
		}

		if ( (string) ( $other['key'] ?? '' ) === $key ) {
			$errors[] = "Campo duplicado: $key.";
		}
	}

	if ( 'select' === $input && empty( $field['options'] ) ) {
		$errors[] = "Campo $key: un select necesita opciones.";
	}

	if ( 'post_reference' === $input ) {
		$target = (string) ( $field['post_type'] ?? '' );

		if ( '' === $target ) {
			$errors[] = "Campo $key: falta el tipo destino.";
		} elseif ( ! hwk_content_types_post_type_exists( $target, $schema ) ) {
			$errors[] = "Campo $key: el tipo destino $target no existe.";
		}
	}

	return $errors;
}

/**
 * Save a schema after normalization and validation.
 *
 * @param array<string, mixed> $schema Raw schema.
 * @return array<string, mixed>|WP_Error
 */
function hwk_content_types_save( array $schema ) {
	$schema = hwk_content_types_normalize( $schema );
	$errors = hwk_content_types_validate_schema( $schema );

	if ( $errors ) {
		return new WP_Error(
			'hwk_content_types_invalid',
			implode( ' ', $errors ),
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}

	$schema['version']   = HWK_CONTENT_TYPES_VERSION;
	$schema['revision']  = max( 1, (int) $schema['revision'] ) + 1;

	update_option( HWK_CONTENT_TYPES_OPTION, $schema, false );
	hwk_content_types_schema( true );
	hwk_content_types_flush_rewrite();

	return $schema;
}

/**
 * Flush rewrite rules after a structural change. Rewrites are off by default,
 * but a public type can opt in.
 */
function hwk_content_types_flush_rewrite(): void {
	if ( function_exists( 'flush_rewrite_rules' ) ) {
		flush_rewrite_rules( false );
	}
}

/**
 * Export the schema as JSON.
 */
function hwk_content_types_export(): string {
	return (string) wp_json_encode( hwk_content_types_schema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/**
 * Import a schema from JSON.
 *
 * @return array<string, mixed>|WP_Error
 */
function hwk_content_types_import( string $json ) {
	$decoded = json_decode( $json, true );

	if ( ! is_array( $decoded ) ) {
		return new WP_Error( 'hwk_content_types_json', 'El JSON no es válido.', array( 'status' => 400 ) );
	}

	return hwk_content_types_save( $decoded );
}

/**
 * Register the post types defined in the schema.
 */
function hwk_register_content_types(): void {
	if ( ! hwk_content_types_enabled() ) {
		return;
	}

	foreach ( hwk_content_types_schema()['types'] as $type ) {
		$slug = (string) ( $type['slug'] ?? '' );

		if ( '' === $slug || post_type_exists( $slug ) ) {
			continue;
		}

		register_post_type( $slug, hwk_content_types_type_args( $type ) );
	}
}

/**
 * Arguments for register_post_type().
 *
 * @param array<string, mixed> $type Type definition.
 * @return array<string, mixed>
 */
function hwk_content_types_type_args( array $type ): array {
	$slug   = (string) $type['slug'];
	$labels = (array) ( $type['labels'] ?? array() );
	$args   = (array) ( $type['args'] ?? array() );

	$defaults = array(
		'labels'              => $labels,
		'description'         => (string) ( $labels['description'] ?? '' ),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'show_in_nav_menus'   => false,
		'show_in_admin_bar'   => false,
		'show_in_rest'        => true,
		'rest_base'           => (string) ( $args['rest_base'] ?? $slug ),
		'menu_icon'           => 'dashicons-admin-generic',
		'has_archive'         => false,
		'rewrite'             => false,
		'query_var'           => false,
		'capability_type'     => 'post',
		'map_meta_cap'        => true,
		'supports'            => array( 'title', 'thumbnail' ),
	);

	$args = wp_parse_args( $args, $defaults );

	if ( ! empty( $args['public'] ) ) {
		$args['publicly_queryable']  = true;
		$args['exclude_from_search'] = false;
		$args['show_in_nav_menus']   = true;
	}

	return $args;
}

/**
 * Register the meta fields of every type and of the built-in groups.
 */
function hwk_register_content_type_fields(): void {
	if ( ! hwk_content_types_enabled() ) {
		return;
	}

	$schema = hwk_content_types_schema();

	foreach ( $schema['types'] as $type ) {
		$post_type = (string) ( $type['slug'] ?? '' );

		if ( '' === $post_type || ! post_type_exists( $post_type ) ) {
			continue;
		}

		foreach ( (array) ( $type['fields'] ?? array() ) as $field ) {
			hwk_register_content_type_field( $post_type, $field );
		}
	}

	foreach ( $schema['fields'] as $post_type => $fields ) {
		if ( ! post_type_exists( (string) $post_type ) ) {
			continue;
		}

		foreach ( (array) $fields as $field ) {
			hwk_register_content_type_field( (string) $post_type, $field );
		}
	}
}

/**
 * Register one meta field.
 *
 * @param array<string, mixed> $field Field definition.
 */
function hwk_register_content_type_field( string $post_type, array $field ): void {
	$key = (string) ( $field['key'] ?? '' );

	if ( '' === $key ) {
		return;
	}

	$args = array(
		'type'              => (string) $field['type'],
		'description'       => (string) ( $field['label'] ?? $key ),
		'single'            => true,
		'show_in_rest'      => array( 'schema' => hwk_content_types_rest_schema( $field ) ),
		'sanitize_callback' => static function ( $value ) use ( $field ) {
			return hwk_content_types_sanitize_value( $value, $field );
		},
		'auth_callback'     => 'hwk_content_types_meta_auth',
	);

	if ( array_key_exists( 'default', $field ) ) {
		$args['default'] = $field['default'];
	}

	register_post_meta( $post_type, $key, $args );
}

/**
 * REST schema for a field.
 *
 * @param array<string, mixed> $field Field definition.
 * @return array<string, mixed>
 */
function hwk_content_types_rest_schema( array $field ): array {
	$schema = array( 'type' => (string) $field['type'] );

	if ( 'array' === $field['type'] ) {
		$schema['items'] = array( 'type' => 'string' );
	}

	if ( 'string' === $field['type'] ) {
		if ( 'url' === $field['input'] ) {
			$schema['format'] = 'uri';
		}

		if ( 'date' === $field['input'] ) {
			$schema['format'] = 'date';
		}

		if ( 'select' === $field['input'] && ! empty( $field['options'] ) ) {
			$schema['enum'] = array_keys( $field['options'] );
		}
	}

	return $schema;
}

/**
 * Meta authorization: the user must be able to edit the post.
 *
 * @param bool   $allowed  Whether the user can add the meta.
 * @param string $meta_key Meta key.
 * @param int    $post_id  Post ID.
 * @return bool
 */
function hwk_content_types_meta_auth( $allowed, $meta_key, $post_id ): bool {
	return current_user_can( 'edit_post', (int) $post_id );
}

/**
 * Grant the capability when the feature is active. Idempotent.
 */
function hwk_maybe_grant_content_types_capability(): void {
	if ( ! hwk_content_types_enabled() ) {
		return;
	}

	hwk_grant_content_types_capability();
}

/**
 * Grant the content type capability to administrators.
 */
function hwk_grant_content_types_capability(): void {
	$role = get_role( 'administrator' );

	if ( $role && ! $role->has_cap( HWK_CONTENT_TYPES_CAPABILITY ) ) {
		$role->add_cap( HWK_CONTENT_TYPES_CAPABILITY );
	}
}
