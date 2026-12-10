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
add_action( 'rest_api_init', 'hwk_register_content_types_routes' );
add_filter( 'pll_get_post_types', 'hwk_content_types_polylang_post_types', 10, 2 );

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

	$meta_type = hwk_content_types_input_meta_type( $input );

	if ( 'post_reference' === $input && ! empty( $field['multiple'] ) ) {
		$meta_type = 'array';
	}

	$normalized = array(
		'id'        => hwk_content_types_uuid( $field['id'] ?? '' ),
		'key'       => sanitize_key( (string) ( $field['key'] ?? $fallback_key ) ),
		'type'      => $meta_type,
		'input'     => $input,
		'label'     => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
		'required'  => ! empty( $field['required'] ),
		'multiple'  => ! empty( $field['multiple'] ),
		'options'   => hwk_content_types_normalize_options( (array) ( $field['options'] ?? array() ) ),
		'post_type' => sanitize_key( (string) ( $field['post_type'] ?? '' ) ),
		'condition' => hwk_content_types_normalize_condition( $field['condition'] ?? array() ),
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
function hwk_content_types_normalize_condition( $condition ): array {
	if ( ! is_array( $condition ) ) {
		return array();
	}

	$taxonomy = sanitize_key( (string) ( $condition['taxonomy'] ?? '' ) );
	$terms    = array_values(
		array_filter(
			array_map( 'sanitize_title', (array) ( $condition['terms'] ?? array() ) )
		)
	);

	if ( '' === $taxonomy && ! $terms ) {
		return array();
	}

	return array(
		'taxonomy' => $taxonomy,
		'terms'    => $terms,
	);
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
			if ( ! empty( $field['multiple'] ) ) {
				return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
			}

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

	if ( ! empty( $field['condition'] ) ) {
		$taxonomy = (string) ( $field['condition']['taxonomy'] ?? '' );

		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			$errors[] = "Campo $key: la taxonomía de la condición no existe.";
		}

		if ( empty( $field['condition']['terms'] ) ) {
			$errors[] = "Campo $key: la condición no tiene términos.";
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
	$schema      = hwk_content_types_normalize( $schema );
	$key_errors  = hwk_content_types_key_change_errors( $schema, hwk_content_types_schema() );

	if ( $key_errors ) {
		return new WP_Error(
			'hwk_content_types_key_change',
			implode( ' ', $key_errors ),
			array(
				'status' => 400,
				'errors' => $key_errors,
			)
		);
	}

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
 * Posts of a type, excluding inherited and trash rows.
 */
function hwk_content_types_post_count( string $slug ): int {
	$counts = wp_count_posts( $slug );

	if ( ! is_object( $counts ) ) {
		return 0;
	}

	$total = 0;

	foreach ( (array) $counts as $status => $count ) {
		if ( in_array( (string) $status, array( 'auto-draft', 'inherit', 'trash' ), true ) ) {
			continue;
		}

		$total += (int) $count;
	}

	return $total;
}

/**
 * Rows of a meta key.
 */
function hwk_content_types_meta_count( string $key ): int {
	global $wpdb;

	if ( '' === $key ) {
		return 0;
	}

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s",
			$key
		)
	);
}

/**
 * Reject key changes that would orphan existing data.
 *
 * @param array<string, mixed> $incoming Normalized incoming schema.
 * @param array<string, mixed> $current  Stored schema.
 * @return string[]
 */
function hwk_content_types_key_change_errors( array $incoming, array $current ): array {
	$errors         = array();
	$current_types  = array();
	$current_fields = array();
	$incoming_fields = array();

	foreach ( $current['types'] as $key => $type ) {
		$current_types[ (string) $type['id'] ] = array(
			'key'  => (string) $key,
			'slug' => (string) $type['slug'],
		);

		foreach ( (array) $type['fields'] as $field_key => $field ) {
			$current_fields[ (string) $field['id'] ] = array(
				'key'    => (string) $field_key,
				'parent' => (string) $key,
			);
		}
	}

	foreach ( $current['fields'] as $post_type => $group ) {
		foreach ( (array) $group as $field_key => $field ) {
			$current_fields[ (string) $field['id'] ] = array(
				'key'    => (string) $field_key,
				'parent' => (string) $post_type,
			);
		}
	}

	foreach ( $incoming['types'] as $key => $type ) {
		$id = (string) $type['id'];

		if ( ! isset( $current_types[ $id ] ) ) {
			continue;
		}

		$old = $current_types[ $id ];

		if ( $old['key'] !== (string) $key ) {
			$errors[] = "La clave interna del tipo {$old['key']} no puede cambiar.";
		}

		if ( $old['slug'] !== (string) $type['slug'] ) {
			$posts = hwk_content_types_post_count( $old['slug'] );

			if ( $posts > 0 ) {
				$errors[] = "El tipo {$old['slug']} tiene {$posts} posts; no se puede cambiar el slug.";
			}
		}
	}

	foreach ( $incoming['types'] as $type ) {
		foreach ( (array) $type['fields'] as $field ) {
			$incoming_fields[ (string) $field['id'] ] = (string) $field['key'];
		}
	}

	foreach ( $incoming['fields'] as $group ) {
		foreach ( (array) $group as $field ) {
			$incoming_fields[ (string) $field['id'] ] = (string) $field['key'];
		}
	}

	foreach ( $incoming_fields as $id => $key ) {
		if ( ! isset( $current_fields[ $id ] ) ) {
			continue;
		}

		$old = $current_fields[ $id ];

		if ( $old['key'] !== $key ) {
			$rows = hwk_content_types_meta_count( $old['key'] );

			if ( $rows > 0 ) {
				$errors[] = "El campo {$old['key']} tiene {$rows} valores; no se puede cambiar la clave.";
			}
		}
	}

	return $errors;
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
		$schema['items'] = array(
			'type' => 'post_reference' === ( $field['input'] ?? '' ) ? 'integer' : 'string',
		);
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

/**
 * Whether the current user can manage the schema.
 */
function hwk_content_types_can_manage(): bool {
	return is_user_logged_in() && current_user_can( HWK_CONTENT_TYPES_CAPABILITY );
}

/**
 * Whether the current user can use the entity selector.
 */
function hwk_content_types_can_select(): bool {
	return is_user_logged_in() && current_user_can( 'edit_posts' );
}

/**
 * Whether the current user can open the create-entity flow.
 */
function hwk_content_types_can_create_entity(): bool {
	return is_user_logged_in() && current_user_can( 'edit_posts' );
}

/**
 * Fold a name for duplicate comparisons.
 */
function hwk_content_types_normalize_text( string $value ): string {
	$value = remove_accents( $value );
	$value = strtolower( $value );
	$value = (string) preg_replace( '/[^a-z0-9]+/', ' ', $value );

	return trim( (string) preg_replace( '/\s+/', ' ', $value ) );
}

/**
 * Find a type by local key, slug or UUID.
 *
 * @param array<string, mixed>|null $schema Optional schema.
 * @return array<string, mixed>|null
 */
function hwk_content_types_find_type( string $reference, ?array $schema = null ): ?array {
	if ( '' === $reference ) {
		return null;
	}

	$schema = $schema ?? hwk_content_types_schema();

	foreach ( $schema['types'] as $key => $type ) {
		if (
			(string) $key === $reference
			|| (string) ( $type['slug'] ?? '' ) === $reference
			|| (string) ( $type['id'] ?? '' ) === $reference
		) {
			$type['_key'] = (string) $key;

			return $type;
		}
	}

	return null;
}

/**
 * Summary of one entity for selectors and responses.
 *
 * @param WP_Post              $post Post.
 * @param array<string, mixed> $type Type definition.
 * @return array<string, mixed>
 */
function hwk_content_types_entity_summary( WP_Post $post, array $type ): array {
	$meta = array();

	foreach ( (array) ( $type['fields'] ?? array() ) as $field ) {
		$key = (string) ( $field['key'] ?? '' );

		if ( '' !== $key ) {
			$meta[ $key ] = get_post_meta( $post->ID, $key, true );
		}
	}

	return array(
		'id'           => (int) $post->ID,
		'name'         => get_the_title( $post ),
		'slug'         => (string) $post->post_name,
		'language'     => hwk_content_types_post_language( (int) $post->ID ),
		'translations' => hwk_content_types_post_translations( (int) $post->ID ),
		'meta'         => $meta,
	);
}

/**
 * Language slug of a post when Polylang is active.
 */
function hwk_content_types_post_language( int $post_id ): string {
	if ( function_exists( 'pll_get_post_language' ) ) {
		return (string) pll_get_post_language( $post_id, 'slug' );
	}

	return '';
}

/**
 * Translation map of a post when Polylang is active.
 *
 * @return array<string, int>
 */
function hwk_content_types_post_translations( int $post_id ): array {
	if ( function_exists( 'pll_get_post_translations' ) ) {
		return (array) pll_get_post_translations( $post_id );
	}

	return array();
}

/**
 * Add the schema types to Polylang's translated post types.
 *
 * @param array<string, string> $types Post types.
 * @return array<string, string>
 */
function hwk_content_types_polylang_post_types( $types, $hide = false ): array {
	$types = is_array( $types ) ? $types : array();

	if ( ! hwk_content_types_enabled() ) {
		return $types;
	}

	foreach ( hwk_content_types_schema()['types'] as $type ) {
		$slug = (string) ( $type['slug'] ?? '' );

		if ( '' !== $slug ) {
			$types[ $slug ] = $slug;
		}
	}

	return $types;
}

/**
 * Register the content type REST routes.
 */
function hwk_register_content_types_routes(): void {
	register_rest_route(
		'headless/v1',
		'/content-types',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'hwk_rest_content_types_get',
				'permission_callback' => '__return_true',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'hwk_rest_content_types_save',
				'permission_callback' => 'hwk_content_types_can_manage',
			),
		)
	);

	register_rest_route(
		'headless/v1',
		'/content-types/stats',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'hwk_rest_content_types_stats',
			'permission_callback' => 'hwk_content_types_can_manage',
		)
	);

	register_rest_route(
		'headless/v1',
		'/content-types/(?P<id>[a-zA-Z0-9_-]+)',
		array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => 'hwk_rest_content_types_delete',
			'permission_callback' => 'hwk_content_types_can_manage',
		)
	);

	register_rest_route(
		'headless/v1',
		'/options',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'hwk_rest_content_types_options',
			'permission_callback' => 'hwk_content_types_can_select',
		)
	);

	register_rest_route(
		'headless/v1',
		'/entities',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'hwk_rest_content_types_entity_create',
			'permission_callback' => 'hwk_content_types_can_create_entity',
		)
	);
}

/**
 * GET /headless/v1/content-types.
 */
function hwk_rest_content_types_get(): WP_REST_Response {
	$response = new WP_REST_Response( hwk_public_content_types(), 200 );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * GET /headless/v1/content-types/stats.
 */
function hwk_rest_content_types_stats(): WP_REST_Response {
	$schema = hwk_content_types_schema();
	$types  = array();
	$fields = array();

	foreach ( $schema['types'] as $key => $type ) {
		$types[ $key ] = array(
			'slug'  => (string) $type['slug'],
			'posts' => hwk_content_types_post_count( (string) $type['slug'] ),
		);

		foreach ( (array) $type['fields'] as $field ) {
			$fields[ $key ][ (string) $field['key'] ] = hwk_content_types_meta_count( (string) $field['key'] );
		}
	}

	foreach ( $schema['fields'] as $post_type => $group ) {
		foreach ( (array) $group as $field ) {
			$fields[ $post_type ][ (string) $field['key'] ] = hwk_content_types_meta_count( (string) $field['key'] );
		}
	}

	$response = new WP_REST_Response(
		array(
			'types'  => $types,
			'fields' => $fields,
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * POST /headless/v1/content-types.
 *
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_content_types_save( WP_REST_Request $request ) {
	$body = $request->get_json_params();

	if ( ! is_array( $body ) ) {
		return new WP_Error( 'hwk_content_types_body', 'El cuerpo debe ser un objeto JSON.', array( 'status' => 400 ) );
	}

	if ( isset( $body['schema'] ) && is_array( $body['schema'] ) ) {
		$body = $body['schema'];
	}

	$saved = hwk_content_types_save( $body );

	if ( is_wp_error( $saved ) ) {
		return $saved;
	}

	hwk_audit_log( 'content_types.save', 'schema', 0, array( 'revision' => (int) $saved['revision'] ) );

	return new WP_REST_Response( $saved, 200 );
}

/**
 * DELETE /headless/v1/content-types/{id}.
 *
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_content_types_delete( WP_REST_Request $request ) {
	$reference = sanitize_text_field( (string) $request['id'] );
	$schema    = hwk_content_types_schema();
	$found     = false;
	$slug      = '';

	foreach ( $schema['types'] as $key => $type ) {
		if (
			(string) $key === $reference
			|| (string) ( $type['slug'] ?? '' ) === $reference
			|| (string) ( $type['id'] ?? '' ) === $reference
		) {
			$slug = (string) ( $type['slug'] ?? '' );
			unset( $schema['types'][ $key ] );
			$found = true;
			break;
		}
	}

	if ( ! $found ) {
		return new WP_Error( 'hwk_content_types_not_found', 'Tipo no encontrado.', array( 'status' => 404 ) );
	}

	$saved = hwk_content_types_save( $schema );

	if ( is_wp_error( $saved ) ) {
		return $saved;
	}

	hwk_audit_log( 'content_types.delete', 'schema', 0, array( 'type' => $slug ) );

	return new WP_REST_Response( $saved, 200 );
}

/**
 * GET /headless/v1/options.
 *
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_content_types_options( WP_REST_Request $request ) {
	$schema    = hwk_content_types_schema();
	$reference = sanitize_text_field( (string) $request->get_param( 'post_type' ) );
	$type      = hwk_content_types_find_type( $reference, $schema );

	if ( ! $type ) {
		return new WP_Error( 'hwk_content_types_type', 'Tipo no encontrado.', array( 'status' => 404 ) );
	}

	$slug     = (string) $type['slug'];
	$id       = absint( $request->get_param( 'id' ) );

	if ( $id ) {
		$post = get_post( $id );

		if ( ! $post || $post->post_type !== $slug ) {
			return new WP_Error( 'hwk_content_types_not_found', 'Entidad no encontrada.', array( 'status' => 404 ) );
		}

		$response = new WP_REST_Response( array( 'items' => array( hwk_content_types_entity_summary( $post, $type ) ) ), 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
	$lang     = sanitize_key( (string) $request->get_param( 'lang' ) );
	$exact    = rest_sanitize_boolean( $request->get_param( 'exact' ) );
	$per_page = (int) ( $request->get_param( 'per_page' ) ?: 20 );
	$per_page = max( 1, min( 50, $per_page ) );

	$args = array(
		'post_type'      => $slug,
		'post_status'    => 'publish',
		'posts_per_page' => $exact ? 50 : $per_page,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	);

	if ( '' !== $search ) {
		$args['s'] = $search;
	}

	if ( '' !== $lang && 'all' !== $lang ) {
		$args['lang'] = $lang;
	} elseif ( 'all' === $lang ) {
		$args['lang'] = '';
	}

	$posts = get_posts( $args );
	$items = array();

	foreach ( $posts as $post ) {
		if ( $exact && hwk_content_types_normalize_text( get_the_title( $post ) ) !== hwk_content_types_normalize_text( $search ) ) {
			continue;
		}

		$items[] = hwk_content_types_entity_summary( $post, $type );
	}

	$response = new WP_REST_Response(
		array(
			'items' => $items,
			'type'  => array(
				'key'    => (string) ( $type['_key'] ?? '' ),
				'slug'   => $slug,
				'fields' => (array) ( $type['fields'] ?? array() ),
			),
		),
		200
	);
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * POST /headless/v1/entities.
 *
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_content_types_entity_create( WP_REST_Request $request ) {
	$body = $request->get_json_params();

	if ( ! is_array( $body ) ) {
		return new WP_Error( 'hwk_content_types_body', 'El cuerpo debe ser un objeto JSON.', array( 'status' => 400 ) );
	}

	$schema = hwk_content_types_schema();
	$type   = hwk_content_types_find_type( sanitize_text_field( (string) ( $body['type'] ?? '' ) ), $schema );

	if ( ! $type ) {
		return new WP_Error( 'hwk_content_types_type', 'Tipo no encontrado.', array( 'status' => 404 ) );
	}

	$slug  = (string) $type['slug'];
	$title = sanitize_text_field( (string) ( $body['title'] ?? '' ) );

	if ( '' === $title ) {
		return new WP_Error( 'hwk_content_types_title', 'El título es obligatorio.', array( 'status' => 400 ) );
	}

	$status = (string) ( $body['status'] ?? 'publish' );
	$status = in_array( $status, array( 'publish', 'draft' ), true ) ? $status : 'publish';

	if ( 'publish' === $status && ! current_user_can( 'publish_posts' ) ) {
		return new WP_Error( 'hwk_content_types_forbidden', 'No puedes publicar este tipo.', array( 'status' => 403 ) );
	}

	$lang           = sanitize_key( (string) ( $body['lang'] ?? '' ) );
	$translation_of = absint( $body['translation_of'] ?? 0 );
	$fields         = isset( $body['fields'] ) && is_array( $body['fields'] ) ? $body['fields'] : array();

	if ( $translation_of ) {
		$source = get_post( $translation_of );

		if ( ! $source || $source->post_type !== $slug ) {
			return new WP_Error( 'hwk_content_types_translation', 'La entidad de origen no es válida.', array( 'status' => 400 ) );
		}

		if ( '' === $lang ) {
			return new WP_Error( 'hwk_content_types_language', 'Falta el idioma de la traducción.', array( 'status' => 400 ) );
		}

		foreach ( (array) ( $type['fields'] ?? array() ) as $field ) {
			$key = (string) ( $field['key'] ?? '' );

			if ( '' !== $key && ! array_key_exists( $key, $fields ) ) {
				$fields[ $key ] = get_post_meta( $translation_of, $key, true );
			}
		}
	}

	$meta_input = array();

	foreach ( (array) ( $type['fields'] ?? array() ) as $field ) {
		$key = (string) ( $field['key'] ?? '' );

		if ( '' !== $key && array_key_exists( $key, $fields ) ) {
			$meta_input[ $key ] = hwk_content_types_sanitize_value( $fields[ $key ], $field );
		}
	}

	$post_id = wp_insert_post(
		array(
			'post_type'   => $slug,
			'post_title'  => $title,
			'post_status' => $status,
			'meta_input'  => $meta_input,
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	if ( '' !== $lang && function_exists( 'pll_set_post_language' ) ) {
		pll_set_post_language( $post_id, $lang );
	}

	if ( $translation_of && function_exists( 'pll_save_post_translations' ) ) {
		$translations = hwk_content_types_post_translations( $translation_of );
		$translations[ $lang ] = (int) $post_id;
		pll_save_post_translations( $translations );
	}

	hwk_audit_log(
		'content_types.entity.create',
		$slug,
		(int) $post_id,
		array(
			'lang'           => $lang,
			'translation_of' => $translation_of,
		)
	);

	$response = new WP_REST_Response( hwk_content_types_entity_summary( get_post( $post_id ), $type ), 201 );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}
