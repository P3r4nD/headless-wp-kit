<?php
/**
 * Validated JSON content import.
 *
 * Accepts a batch of items for a registered content type, validates them
 * against the schema, supports dry-run and upserts by WordPress ID or slug.
 * It never writes meta outside the type definition.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

define( 'HWK_IMPORT_CAPABILITY', 'import_hwk_content' );
define( 'HWK_IMPORT_MAX_ITEMS', 500 );
define( 'HWK_IMPORT_MAX_BYTES', 5 * 1024 * 1024 );
define( 'HWK_IMPORT_MAX_CONTENT', 200000 );
define( 'HWK_IMPORT_MAX_EXCERPT', 20000 );

add_action( 'rest_api_init', 'hwk_register_import_route' );
add_action( 'admin_init', 'hwk_maybe_grant_import_capability' );

/**
 * Route POST /headless/v1/import.
 */
function hwk_register_import_route(): void {
	register_rest_route(
		'headless/v1',
		'/import',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'hwk_rest_import',
			'permission_callback' => 'hwk_can_import_content',
		)
	);
}

/**
 * Permission callback for imports.
 */
function hwk_can_import_content(): bool {
	return is_user_logged_in() && current_user_can( HWK_IMPORT_CAPABILITY );
}

/**
 * Grant the import capability when the feature is active. Idempotent.
 */
function hwk_maybe_grant_import_capability(): void {
	if ( ! hwk_content_types_enabled() ) {
		return;
	}

	hwk_grant_import_capability();
}

/**
 * Grant the import capability to administrators.
 */
function hwk_grant_import_capability(): void {
	$role = get_role( 'administrator' );

	if ( $role && ! $role->has_cap( HWK_IMPORT_CAPABILITY ) ) {
		$role->add_cap( HWK_IMPORT_CAPABILITY );
	}
}

/**
 * POST /headless/v1/import.
 *
 * @return WP_REST_Response|WP_Error
 */
function hwk_rest_import( WP_REST_Request $request ) {
	if ( ! hwk_content_types_enabled() ) {
		return new WP_Error( 'hwk_import_disabled', 'La gestión de tipos no está activa.', array( 'status' => 404 ) );
	}

	$raw = (string) $request->get_body();

	if ( strlen( $raw ) > HWK_IMPORT_MAX_BYTES ) {
		return new WP_Error( 'hwk_import_size', 'El JSON supera el límite de 5 MB.', array( 'status' => 413 ) );
	}

	$body = $request->get_json_params();

	if ( ! is_array( $body ) ) {
		return new WP_Error( 'hwk_import_body', 'El cuerpo debe ser un objeto JSON.', array( 'status' => 400 ) );
	}

	$schema = hwk_content_types_schema();
	$type   = hwk_import_resolve_type( (string) ( $body['type'] ?? '' ), $schema );

	if ( ! $type ) {
		return new WP_Error( 'hwk_import_type', 'Tipo no encontrado.', array( 'status' => 404 ) );
	}

	$items = $body['items'] ?? null;

	if ( ! is_array( $items ) || array() === $items ) {
		return new WP_Error( 'hwk_import_items', 'items debe ser una lista no vacía.', array( 'status' => 400 ) );
	}

	if ( count( $items ) > HWK_IMPORT_MAX_ITEMS ) {
		return new WP_Error( 'hwk_import_items_limit', 'Máximo 500 ítems por petición.', array( 'status' => 413 ) );
	}

	$mode = (string) ( $body['mode'] ?? 'upsert' );

	if ( ! in_array( $mode, array( 'create', 'update', 'upsert' ), true ) ) {
		return new WP_Error( 'hwk_import_mode', 'mode debe ser create, update o upsert.', array( 'status' => 400 ) );
	}

	$status = (string) ( $body['status'] ?? 'draft' );

	if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
		return new WP_Error( 'hwk_import_status', 'status debe ser draft o publish.', array( 'status' => 400 ) );
	}

	$default_lang = sanitize_key( (string) ( $body['lang'] ?? '' ) );
	$dry_run      = rest_sanitize_boolean( $body['dry_run'] ?? false );
	$result       = hwk_import_process( $type, $items, $mode, $status, $default_lang, $dry_run );

	hwk_audit_log(
		'content_types.import_content',
		(string) $type['slug'],
		0,
		array(
			'dry_run' => $dry_run,
			'mode'    => $mode,
			'counts'  => $result['counts'],
		)
	);

	$response = new WP_REST_Response( $result, (int) ( $result['status'] ?? 200 ) );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * Resolve a custom type or a built-in post type with fields.
 *
 * @param array<string, mixed> $schema Schema.
 * @return array<string, mixed>|null
 */
function hwk_import_resolve_type( string $reference, array $schema ): ?array {
	$type = hwk_content_types_find_type( $reference, $schema );

	if ( $type ) {
		return $type;
	}

	$post_type = sanitize_key( $reference );

	if ( '' !== $post_type && post_type_exists( $post_type ) ) {
		return array(
			'id'     => '',
			'slug'   => $post_type,
			'labels' => array(
				'name'          => $post_type,
				'singular_name' => $post_type,
			),
			'fields' => (array) ( $schema['fields'][ $post_type ] ?? array() ),
			'_key'   => $post_type,
		);
	}

	return null;
}

/**
 * Whether a type accepts the editorial fields.
 *
 * Only the built-in post and page types are editorial. Custom types keep the
 * meta-only contract of the content type manager.
 *
 * @param string $post_type Post type slug.
 */
function hwk_import_supports_editorial( string $post_type ): bool {
	return in_array( $post_type, array( 'post', 'page' ), true );
}

/**
 * Validate and sanitize the editorial fields of one item.
 *
 * Present means replace; absent means leave untouched. Categories are term
 * IDs of the category taxonomy and are never created here.
 *
 * @param array<string, mixed> $item      Raw item.
 * @param string               $post_type Target post type.
 * @param array<int, string>   $errors    Errors, by reference.
 * @return array<string, mixed>
 */
function hwk_import_prepare_editorial( array $item, string $post_type, array &$errors ): array {
	$result = array(
		'content_set'    => false,
		'content'        => '',
		'excerpt_set'    => false,
		'excerpt'        => '',
		'categories_set' => false,
		'categories'     => array(),
	);

	$present = false;

	foreach ( array( 'content', 'excerpt', 'categories' ) as $key ) {
		if ( array_key_exists( $key, $item ) ) {
			$present = true;
			break;
		}
	}

	if ( ! $present ) {
		return $result;
	}

	if ( ! hwk_import_supports_editorial( $post_type ) ) {
		$errors[] = 'Los campos editoriales solo se aceptan en post o page.';

		return $result;
	}

	if ( array_key_exists( 'content', $item ) ) {
		$result['content_set'] = true;

		if ( ! is_string( $item['content'] ) ) {
			$errors[] = 'content debe ser una cadena.';
		} else {
			$raw    = (string) $item['content'];
			$length = hwk_import_text_length( $raw );

			if ( $length > HWK_IMPORT_MAX_CONTENT ) {
				$errors[] = 'content supera el límite de ' . HWK_IMPORT_MAX_CONTENT . ' caracteres.';
			} else {
				$result['content'] = current_user_can( 'unfiltered_html' )
					? $raw
					: wp_kses_post( $raw );
			}
		}
	}

	if ( array_key_exists( 'excerpt', $item ) ) {
		$result['excerpt_set'] = true;

		if ( ! is_string( $item['excerpt'] ) ) {
			$errors[] = 'excerpt debe ser una cadena.';
		} else {
			$raw    = (string) $item['excerpt'];
			$length = hwk_import_text_length( $raw );

			if ( $length > HWK_IMPORT_MAX_EXCERPT ) {
				$errors[] = 'excerpt supera el límite de ' . HWK_IMPORT_MAX_EXCERPT . ' caracteres.';
			} else {
				$result['excerpt'] = trim( wp_kses_post( $raw ) );
			}
		}
	}

	if ( array_key_exists( 'categories', $item ) ) {
		$result['categories_set'] = true;

		if ( ! is_array( $item['categories'] ) ) {
			$errors[] = 'categories debe ser una lista de IDs de término.';
		} else {
			$seen = array();

			foreach ( $item['categories'] as $value ) {
				$term_id = 0;

				if ( is_int( $value ) ) {
					$term_id = $value;
				} elseif ( is_string( $value ) && '' !== $value && ctype_digit( $value ) ) {
					$term_id = (int) $value;
				}

				if ( $term_id <= 0 ) {
					$errors[] = 'categories contiene un ID no válido.';
					continue;
				}

				if ( isset( $seen[ $term_id ] ) ) {
					continue;
				}

				$seen[ $term_id ] = true;
				$term             = get_term( $term_id, 'category' );

				if ( ! $term || is_wp_error( $term ) ) {
					$errors[] = "La categoría $term_id no existe.";
					continue;
				}

				$result['categories'][] = (int) $term->term_id;
			}
		}
	}

	return $result;
}

/**
 * Length in characters, with a byte fallback.
 *
 * @param string $value Text.
 */
function hwk_import_text_length( string $value ): int {
	return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $value ) : strlen( $value );
}

/**
 * Non-sensitive editorial indicators for the per-item report.
 *
 * The body and excerpt are never returned; only their lengths and the applied
 * category IDs.
 *
 * @param array<string, mixed> $item Prepared item.
 * @return array<string, mixed>
 */
function hwk_import_report_editorial( array $item ): array {
	return array(
		'content_length' => ! empty( $item['content_set'] ) ? hwk_import_text_length( (string) $item['content'] ) : null,
		'excerpt_length' => ! empty( $item['excerpt_set'] ) ? hwk_import_text_length( (string) $item['excerpt'] ) : null,
		'categories'     => ! empty( $item['categories_set'] ) ? array_values( (array) $item['categories'] ) : null,
	);
}

/**
 * Validate and prepare the batch, then apply it or return a dry-run report.
 *
 * @param array<string, mixed> $type          Type.
 * @param array<int, mixed>    $items         Raw items.
 * @param string               $mode          create|update|upsert.
 * @param string               $request_status Default status for creates.
 * @param string               $default_lang  Default language.
 * @param bool                 $dry_run       Do not write.
 * @return array<string, mixed>
 */
function hwk_import_process( array $type, array $items, string $mode, string $request_status, string $default_lang, bool $dry_run ): array {
	$seen     = array();
	$prepared = array();

	foreach ( $items as $index => $item ) {
		if ( ! is_array( $item ) ) {
			$prepared[] = array(
				'index'  => $index,
				'id'     => 0,
				'slug'   => '',
				'action' => 'error',
				'errors' => array( 'El ítem no es un objeto.' ),
			);
			continue;
		}

		$prepared[] = hwk_import_prepare_item( $item, $type, $mode, $request_status, $default_lang, $seen, (int) $index );
	}

	$invalid = 0;
	$creates = 0;
	$updates = 0;

	foreach ( $prepared as $item ) {
		if ( ! empty( $item['errors'] ) ) {
			$invalid++;
		} elseif ( 'create' === $item['action'] ) {
			$creates++;
		} else {
			$updates++;
		}
	}

	if ( $invalid > 0 ) {
		$report = array();

		foreach ( $prepared as $item ) {
			$report[] = array_merge(
				array(
					'index'  => $item['index'],
					'id'     => $item['id'] ? (int) $item['id'] : null,
					'slug'   => (string) $item['slug'],
					'action' => ! empty( $item['errors'] )
						? 'error'
						: ( 'create' === $item['action'] ? 'would_create' : 'would_update' ),
					'errors' => (array) $item['errors'],
				),
				hwk_import_report_editorial( $item )
			);
		}

		return array(
			'status'  => 422,
			'type'    => (string) $type['slug'],
			'dry_run' => $dry_run,
			'mode'    => $mode,
			'counts'  => array(
				'create' => 0,
				'update' => 0,
				'error'  => $invalid,
			),
			'items'   => $report,
		);
	}

	if ( $dry_run ) {
		$report = array();

		foreach ( $prepared as $item ) {
			$report[] = array_merge(
				array(
					'index'  => $item['index'],
					'id'     => $item['id'] ? (int) $item['id'] : null,
					'slug'   => (string) $item['slug'],
					'action' => 'create' === $item['action'] ? 'would_create' : 'would_update',
					'errors' => array(),
				),
				hwk_import_report_editorial( $item )
			);
		}

		return array(
			'status'  => 200,
			'type'    => (string) $type['slug'],
			'dry_run' => true,
			'mode'    => $mode,
			'counts'  => array(
				'create' => $creates,
				'update' => $updates,
				'error'  => 0,
			),
			'items'   => $report,
		);
	}

	$created = 0;
	$updated = 0;
	$failed  = 0;
	$report  = array();

	foreach ( $prepared as $item ) {
		$applied = hwk_import_apply_item( $item, $type );

		if ( 'error' === $applied['action'] ) {
			$failed++;
			$report_id = (int) ( $applied['id'] ?? 0 );

			if ( ! $report_id && ! empty( $item['id'] ) ) {
				$report_id = (int) $item['id'];
			}

			$report[] = array_merge(
				array(
					'index'  => $item['index'],
					'id'     => $report_id ? $report_id : null,
					'slug'   => (string) ( $applied['slug'] ?? $item['slug'] ),
					'action' => 'error',
					'errors' => (array) $applied['errors'],
				),
				hwk_import_report_editorial( $item )
			);
			continue;
		}

		if ( 'created' === $applied['action'] ) {
			$created++;
		} else {
			$updated++;
		}

		$report[] = array_merge(
			array(
				'index'  => $item['index'],
				'id'     => (int) $applied['id'],
				'slug'   => (string) $applied['slug'],
				'action' => (string) $applied['action'],
				'errors' => array(),
			),
			hwk_import_report_editorial( $item )
		);
	}

	return array(
		'status'  => 200,
		'type'    => (string) $type['slug'],
		'dry_run' => false,
		'mode'    => $mode,
		'counts'  => array(
			'create' => $created,
			'update' => $updated,
			'error'  => $failed,
		),
		'items'   => $report,
	);
}

/**
 * Validate one item and prepare its sanitized values.
 *
 * @param array<string, mixed> $item          Raw item.
 * @param array<string, mixed> $type          Type.
 * @param string               $mode          Mode.
 * @param string               $request_status Default status.
 * @param string               $default_lang  Default language.
 * @param array<string, bool>  $seen          Seen identities.
 * @param int                  $index         Item index.
 * @return array<string, mixed>
 */
function hwk_import_prepare_item( array $item, array $type, string $mode, string $request_status, string $default_lang, array &$seen, int $index ): array {
	$errors  = array();
	$allowed = array( 'id', 'slug', 'title', 'fields', 'status', 'lang', 'thumbnail_id', 'translation_of', 'content', 'excerpt', 'categories' );

	foreach ( array_keys( $item ) as $key ) {
		if ( ! in_array( (string) $key, $allowed, true ) ) {
			$errors[] = "Clave no permitida: $key.";
		}
	}

	$id          = absint( $item['id'] ?? 0 );
	$slug        = sanitize_title( (string) ( $item['slug'] ?? '' ) );
	$existing    = null;
	$post_type   = (string) $type['slug'];
	$schema      = hwk_content_types_schema();

	if ( $id ) {
		$post = get_post( $id );

		if ( ! $post || $post->post_type !== $post_type ) {
			$errors[] = 'El id no pertenece al tipo.';
		} else {
			$existing = $post;
		}
	}

	if ( '' !== $slug ) {
		$matches = get_posts(
			array(
				'name'        => $slug,
				'post_type'   => $post_type,
				'numberposts' => 1,
				'post_status' => 'any',
			)
		);
		$by_slug = $matches[0] ?? null;

		if ( $existing && $by_slug && (int) $existing->ID !== (int) $by_slug->ID ) {
			$errors[] = 'id y slug apuntan a posts distintos.';
		}

		if ( ! $existing && $by_slug ) {
			$existing = $by_slug;
		}

		if ( $existing && $existing->post_name !== $slug ) {
			$errors[] = 'El slug no coincide con el post del id.';
		}
	}

	$identities = array();

	if ( $id ) {
		$identities[] = "id:$id";
	}

	if ( '' !== $slug ) {
		$identities[] = "slug:$slug";
	}

	foreach ( $identities as $identity ) {
		if ( isset( $seen[ $identity ] ) ) {
			$errors[] = "Identidad duplicada en el lote: $identity.";
		}

		$seen[ $identity ] = true;
	}

	$action = '';

	if ( 'create' === $mode ) {
		if ( $existing ) {
			$errors[] = 'El ítem ya existe y mode=create.';
		} else {
			$action = 'create';
		}
	} elseif ( 'update' === $mode ) {
		if ( ! $existing ) {
			$errors[] = 'El ítem no existe y mode=update.';
		} else {
			$action = 'update';
		}
	} else {
		$action = $existing ? 'update' : 'create';
	}

	$title = array_key_exists( 'title', $item ) ? sanitize_text_field( (string) $item['title'] ) : '';

	if ( 'create' === $action && '' === $title ) {
		$errors[] = 'El título es obligatorio al crear.';
	}

	$item_status = '';

	if ( array_key_exists( 'status', $item ) ) {
		$item_status = (string) $item['status'];

		if ( ! in_array( $item_status, array( 'draft', 'publish' ), true ) ) {
			$errors[] = 'Estado no válido.';
			$item_status = '';
		}
	}

	$effective_status = '' !== $item_status ? $item_status : ( 'create' === $action ? $request_status : '' );
	$lang             = array_key_exists( 'lang', $item ) ? sanitize_key( (string) $item['lang'] ) : $default_lang;

	if ( '' !== $lang && function_exists( 'pll_languages_list' ) && ! in_array( $lang, (array) pll_languages_list(), true ) ) {
		$errors[] = 'Idioma no disponible.';
	}

	$input_fields = $item['fields'] ?? array();

	if ( ! is_array( $input_fields ) ) {
		$errors[]      = 'fields debe ser un objeto.';
		$input_fields  = array();
	}

	$schema_fields = (array) ( $type['fields'] ?? array() );

	foreach ( array_keys( $input_fields ) as $key ) {
		if ( ! isset( $schema_fields[ $key ] ) ) {
			$errors[] = "Campo no definido: $key.";
		}
	}

	$meta = array();

	foreach ( $schema_fields as $key => $field ) {
		if ( ! array_key_exists( $key, $input_fields ) ) {
			if ( 'create' === $action && ! empty( $field['required'] ) ) {
				$errors[] = "Falta el campo obligatorio: $key.";
			}

			continue;
		}

		$value = $input_fields[ $key ];
		$error = hwk_import_validate_value( $value, $field );

		if ( '' !== $error ) {
			$errors[] = "$key: $error";
			continue;
		}

		$empty = null === $value || '' === $value || array() === $value;

		if ( ! empty( $field['required'] ) && $empty ) {
			$errors[] = "El campo $key es obligatorio.";
			continue;
		}

		$meta[ $key ] = null === $value ? null : hwk_content_types_sanitize_value( $value, $field );
	}

	$editorial = hwk_import_prepare_editorial( $item, $post_type, $errors );

	if ( ! empty( $editorial['categories_set'] ) && '' === $lang && function_exists( 'pll_languages_list' ) ) {
		$errors[] = 'lang es obligatorio cuando se envían categories en un sitio multilingüe.';
	}

	$thumbnail_set = array_key_exists( 'thumbnail_id', $item );
	$thumbnail     = $thumbnail_set ? absint( $item['thumbnail_id'] ) : 0;

	if ( $thumbnail ) {
		$attachment = get_post( $thumbnail );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			$errors[] = 'thumbnail_id no es un adjunto.';
		}
	}

	$translation_of = absint( $item['translation_of'] ?? 0 );

	if ( $translation_of ) {
		$source = get_post( $translation_of );

		if ( ! $source || $source->post_type !== $post_type ) {
			$errors[] = 'translation_of no es del tipo.';
		}

		if ( $existing && (int) $existing->ID === $translation_of ) {
			$errors[] = 'Un ítem no puede ser traducción de sí mismo.';
		}
	}

	return array(
		'index'          => $index,
		'id'             => $existing ? (int) $existing->ID : 0,
		'slug'           => $slug,
		'action'         => $action,
		'title'          => $title,
		'status'         => $effective_status,
		'lang'           => $lang,
		'meta'           => $meta,
		'thumbnail_set'  => $thumbnail_set,
		'thumbnail'      => $thumbnail,
		'translation_of' => $translation_of,
		'content_set'    => (bool) $editorial['content_set'],
		'content'        => (string) $editorial['content'],
		'excerpt_set'    => (bool) $editorial['excerpt_set'],
		'excerpt'        => (string) $editorial['excerpt'],
		'categories_set' => (bool) $editorial['categories_set'],
		'categories'     => (array) $editorial['categories'],
		'errors'         => $errors,
	);
}

/**
 * Validate a field value against its definition.
 *
 * @param mixed                $value Value.
 * @param array<string, mixed> $field Field.
 */
function hwk_import_validate_value( $value, array $field ): string {
	if ( null === $value ) {
		return '';
	}

	$input = (string) ( $field['input'] ?? 'text' );

	switch ( $input ) {
		case 'url':
			if ( ! is_string( $value ) || ( '' !== $value && '' === esc_url_raw( $value ) ) ) {
				return 'URL no válida.';
			}
			break;
		case 'select':
			$key = sanitize_key( (string) $value );

			if ( ! isset( $field['options'][ $key ] ) ) {
				return 'Valor no permitido.';
			}
			break;
		case 'date':
			if ( '' === hwk_content_types_sanitize_date( (string) $value ) ) {
				return 'Fecha no válida (YYYY-MM-DD).';
			}
			break;
		case 'integer':
			if ( ! is_numeric( $value ) ) {
				return 'Entero no válido.';
			}
			break;
		case 'boolean':
			if ( ! is_bool( $value ) && ! in_array( $value, array( 0, 1, '0', '1' ), true ) ) {
				return 'Booleano no válido.';
			}
			break;
		case 'list':
			if ( ! is_array( $value ) ) {
				return 'La lista debe ser un array.';
			}

			foreach ( $value as $item ) {
				if ( ! is_scalar( $item ) ) {
					return 'Elemento de lista no válido.';
				}
			}
			break;
		case 'post_reference':
			$target      = hwk_content_types_find_type( (string) ( $field['post_type'] ?? '' ) );
			$target_slug = $target ? (string) $target['slug'] : (string) ( $field['post_type'] ?? '' );

			if ( empty( $field['multiple'] ) && ! is_scalar( $value ) ) {
				return 'Referencia no válida.';
			}

			$ids = ! empty( $field['multiple'] ) ? (array) $value : array( $value );

			foreach ( $ids as $id ) {
				$id   = absint( $id );
				$post = $id ? get_post( $id ) : null;

				if ( ! $post || $post->post_type !== $target_slug ) {
					return 'La referencia no existe o no es del tipo esperado.';
				}
			}
			break;
		default:
			if ( ! is_scalar( $value ) ) {
				return 'Valor no válido.';
			}
			break;
	}

	return '';
}

/**
 * Create or update one prepared item.
 *
 * @param array<string, mixed> $item Prepared item.
 * @param array<string, mixed> $type Type.
 * @return array<string, mixed>
 */
function hwk_import_apply_item( array $item, array $type ): array {
	$post_type = (string) $type['slug'];

	if ( 'create' === $item['action'] ) {
		$meta_input = array();

		foreach ( (array) $item['meta'] as $key => $value ) {
			if ( null !== $value ) {
				$meta_input[ $key ] = $value;
			}
		}

		$args = array(
			'post_type'   => $post_type,
			'post_title'  => (string) $item['title'],
			'post_status' => '' !== $item['status'] ? (string) $item['status'] : 'draft',
			'meta_input'  => $meta_input,
		);

		if ( ! empty( $item['content_set'] ) ) {
			$args['post_content'] = (string) $item['content'];
		}

		if ( ! empty( $item['excerpt_set'] ) ) {
			$args['post_excerpt'] = (string) $item['excerpt'];
		}

		if ( '' !== (string) $item['slug'] ) {
			$args['post_name'] = (string) $item['slug'];
		}

		$post_id = wp_insert_post( $args, true );

		if ( is_wp_error( $post_id ) ) {
			return array(
				'action' => 'error',
				'errors' => array( $post_id->get_error_message() ),
			);
		}

		$action = 'created';
	} else {
		$args = array( 'ID' => (int) $item['id'] );

		if ( '' !== (string) $item['title'] ) {
			$args['post_title'] = (string) $item['title'];
		}

		if ( '' !== (string) $item['status'] ) {
			$args['post_status'] = (string) $item['status'];
		}

		if ( ! empty( $item['content_set'] ) ) {
			$args['post_content'] = (string) $item['content'];
		}

		if ( ! empty( $item['excerpt_set'] ) ) {
			$args['post_excerpt'] = (string) $item['excerpt'];
		}

		$post_id = wp_update_post( $args, true );

		if ( is_wp_error( $post_id ) ) {
			return array(
				'action' => 'error',
				'id'     => (int) $item['id'],
				'slug'   => (string) $item['slug'],
				'errors' => array( $post_id->get_error_message() ),
			);
		}

		foreach ( (array) $item['meta'] as $key => $value ) {
			if ( null === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}

		$action = 'updated';
	}

	if ( ! empty( $item['categories_set'] ) && ( 'update' === $item['action'] || array() !== (array) $item['categories'] ) ) {
		$assigned = wp_set_post_categories( $post_id, array_map( 'absint', (array) $item['categories'] ), false );

		if ( is_wp_error( $assigned ) ) {
			return array(
				'action' => 'error',
				'id'     => (int) $post_id,
				'slug'   => (string) get_post_field( 'post_name', $post_id ),
				'errors' => array( $assigned->get_error_message() ),
			);
		}
	}

	if ( ! empty( $item['thumbnail_set'] ) ) {
		if ( ! empty( $item['thumbnail'] ) ) {
			set_post_thumbnail( $post_id, (int) $item['thumbnail'] );
		} else {
			delete_post_thumbnail( $post_id );
		}
	}

	if ( '' !== (string) $item['lang'] && function_exists( 'pll_set_post_language' ) ) {
		pll_set_post_language( $post_id, (string) $item['lang'] );
	}

	if ( ! empty( $item['translation_of'] ) && function_exists( 'pll_save_post_translations' ) ) {
		$language = '' !== (string) $item['lang']
			? (string) $item['lang']
			: hwk_content_types_post_language( (int) $post_id );

		if ( '' !== $language ) {
			$translations               = hwk_content_types_post_translations( (int) $item['translation_of'] );
			$translations[ $language ]  = (int) $post_id;
			pll_save_post_translations( $translations );
		}
	}

	return array(
		'action' => $action,
		'id'     => (int) $post_id,
		'slug'   => (string) get_post_field( 'post_name', $post_id ),
		'errors' => array(),
	);
}
