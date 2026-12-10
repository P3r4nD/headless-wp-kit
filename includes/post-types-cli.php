<?php
/**
 * WP-CLI commands for the content type schema.
 *
 * Exports and imports the schema and renames type slugs or field keys with a
 * backup of the affected rows. Renaming with data is only possible here, never
 * from the admin UI.
 *
 * @package Headless_WP_Kit
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Content type schema commands.
 */
class HWK_Content_Types_CLI {

	/**
	 * Export the schema.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write the JSON to a file instead of stdout.
	 *
	 * @subcommand export-schema
	 *
	 * ## EXAMPLES
	 *
	 *     wp hwk export-schema --file=/tmp/schema.json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function export_schema( $args, $assoc_args ): void {
		$json = hwk_content_types_export();
		$file = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';

		if ( '' === $file ) {
			WP_CLI::line( $json );

			return;
		}

		if ( false === file_put_contents( $file, $json ) ) {
			WP_CLI::error( "No se pudo escribir $file." );
		}

		WP_CLI::success( "Esquema escrito en $file." );
	}

	/**
	 * Import the schema.
	 *
	 * ## OPTIONS
	 *
	 * --file=<path>
	 * : JSON file with the schema.
	 *
	 * [--yes]
	 * : Apply the import without asking.
	 *
	 * @subcommand import-schema
	 *
	 * ## EXAMPLES
	 *
	 *     wp hwk import-schema --file=/tmp/schema.json --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function import_schema( $args, $assoc_args ): void {
		$file = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';

		if ( '' === $file || ! is_readable( $file ) ) {
			WP_CLI::error( 'Falta --file o el archivo no se puede leer.' );
		}

		$json    = (string) file_get_contents( $file );
		$decoded = json_decode( $json, true );

		if ( ! is_array( $decoded ) ) {
			WP_CLI::error( 'El archivo no contiene un JSON válido.' );
		}

		$types  = isset( $decoded['types'] ) && is_array( $decoded['types'] ) ? count( $decoded['types'] ) : 0;
		$fields = isset( $decoded['fields'] ) && is_array( $decoded['fields'] ) ? count( $decoded['fields'] ) : 0;

		WP_CLI::log( "Tipos: $types. Grupos de campos: $fields." );

		if ( ! WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false ) ) {
			WP_CLI::warning( 'Revisa el esquema y vuelve a ejecutar con --yes.' );

			return;
		}

		$saved = hwk_content_types_import( $json );

		if ( is_wp_error( $saved ) ) {
			WP_CLI::error( $saved->get_error_message() );
		}

		hwk_audit_log( 'content_types.import', 'schema', 0, array( 'file' => $file, 'revision' => (int) $saved['revision'] ) );

		WP_CLI::success( 'Esquema importado. Revisión ' . (int) $saved['revision'] . '.' );
	}

	/**
	 * Rename a post type slug with a backup of its posts.
	 *
	 * ## OPTIONS
	 *
	 * <old>
	 * : Current local key, slug or UUID.
	 *
	 * <new>
	 * : New slug. Must start with hwk_.
	 *
	 * [--yes]
	 * : Apply the rename.
	 *
	 * @subcommand rename-type
	 *
	 * ## EXAMPLES
	 *
	 *     wp hwk rename-type hwk_museum hwk_institution --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function rename_type( $args, $assoc_args ): void {
		if ( count( $args ) < 2 ) {
			WP_CLI::error( 'Uso: wp hwk rename-type <old> <new> [--yes]' );
		}

		$old_ref  = (string) $args[0];
		$new_slug = sanitize_key( (string) $args[1] );
		$type     = hwk_content_types_find_type( $old_ref );

		if ( ! $type ) {
			WP_CLI::error( "No existe el tipo $old_ref." );
		}

		$old_slug = (string) $type['slug'];
		$type_key = (string) $type['_key'];

		if ( $old_slug === $new_slug ) {
			WP_CLI::error( 'El slug nuevo es igual al actual.' );
		}

		if ( ! str_starts_with( $new_slug, 'hwk_' ) ) {
			WP_CLI::error( 'El slug nuevo debe empezar por hwk_.' );
		}

		if ( post_type_exists( $new_slug ) ) {
			WP_CLI::error( "El tipo $new_slug ya está registrado." );
		}

		$schema = hwk_content_types_schema();

		foreach ( $schema['types'] as $existing ) {
			if ( (string) $existing['slug'] === $new_slug ) {
				WP_CLI::error( "El slug $new_slug ya existe en el esquema." );
			}
		}

		$posts = hwk_content_types_post_count( $old_slug );

		WP_CLI::log( "Tipo: $old_slug -> $new_slug. Posts afectados: $posts." );

		if ( ! WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false ) ) {
			WP_CLI::warning( 'Vuelve a ejecutar con --yes para aplicar.' );

			return;
		}

		$backup = $this->backup(
			array(
				'kind'   => 'rename-type',
				'old'    => $old_slug,
				'new'    => $new_slug,
				'schema' => $schema,
				'posts'  => get_posts(
					array(
						'post_type'   => $old_slug,
						'numberposts' => -1,
						'fields'      => 'ids',
						'post_status' => 'any',
					)
				),
			),
			'rename-type-' . $old_slug
		);

		global $wpdb;

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s",
				$new_slug,
				$old_slug
			)
		);

		if ( false === $updated ) {
			WP_CLI::error( 'No se pudieron actualizar los posts. Copia: ' . $backup );
		}

		$new_schema = $schema;

		foreach ( $new_schema['types'] as $key => $definition ) {
			if ( (string) $key === $type_key ) {
				$new_schema['types'][ $key ]['slug'] = $new_slug;
			}
		}

		$saved = hwk_content_types_save( $new_schema );

		if ( is_wp_error( $saved ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s",
					$old_slug,
					$new_slug
				)
			);
			$this->restore_schema( $schema );
			WP_CLI::error( 'El esquema no se pudo guardar: ' . $saved->get_error_message() . ' Copia: ' . $backup );
		}

		$this->update_polylang( $old_slug, $new_slug );
		flush_rewrite_rules( false );

		hwk_audit_log(
			'content_types.rename_type',
			'schema',
			0,
			array(
				'old'    => $old_slug,
				'new'    => $new_slug,
				'backup' => $backup,
			)
		);

		WP_CLI::success( "Tipo renombrado. Copia: $backup" );
	}

	/**
	 * Rename a meta field key with a backup of its rows.
	 *
	 * ## OPTIONS
	 *
	 * <parent>
	 * : Type local key or slug, or post/page.
	 *
	 * <old>
	 * : Current field key.
	 *
	 * <new>
	 * : New field key.
	 *
	 * [--yes]
	 * : Apply the rename.
	 *
	 * @subcommand rename-field
	 *
	 * ## EXAMPLES
	 *
	 *     wp hwk rename-field post museum_id institution_id --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function rename_field( $args, $assoc_args ): void {
		if ( count( $args ) < 3 ) {
			WP_CLI::error( 'Uso: wp hwk rename-field <parent> <old> <new> [--yes]' );
		}

		$parent_ref = (string) $args[0];
		$old_key    = sanitize_key( (string) $args[1] );
		$new_key    = sanitize_key( (string) $args[2] );
		$schema     = hwk_content_types_schema();
		$type       = hwk_content_types_find_type( $parent_ref, $schema );
		$is_top     = false;
		$type_key   = '';
		$group      = array();

		if ( $type ) {
			$type_key = (string) $type['_key'];
			$group    = (array) ( $schema['types'][ $type_key ]['fields'] ?? array() );
		} else {
			$post_type = sanitize_key( $parent_ref );

			if ( ! isset( $schema['fields'][ $post_type ] ) && ! post_type_exists( $post_type ) ) {
				WP_CLI::error( "No existe el tipo $parent_ref." );
			}

			$is_top   = true;
			$type_key = $post_type;
			$group    = (array) ( $schema['fields'][ $post_type ] ?? array() );
		}

		if ( ! isset( $group[ $old_key ] ) ) {
			WP_CLI::error( "No existe el campo $old_key." );
		}

		if ( $old_key === $new_key ) {
			WP_CLI::error( 'La clave nueva es igual a la actual.' );
		}

		if ( isset( $group[ $new_key ] ) ) {
			WP_CLI::error( "El campo $new_key ya existe en el grupo." );
		}

		$collision = hwk_content_types_meta_count( $new_key );

		if ( $collision > 0 ) {
			WP_CLI::error( "La clave $new_key ya tiene $collision valores." );
		}

		$rows = hwk_content_types_meta_count( $old_key );

		WP_CLI::log( "Campo: $old_key -> $new_key. Valores afectados: $rows." );

		if ( ! WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false ) ) {
			WP_CLI::warning( 'Vuelve a ejecutar con --yes para aplicar.' );

			return;
		}

		global $wpdb;

		$meta   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				$old_key
			),
			ARRAY_A
		);
		$backup = $this->backup(
			array(
				'kind'   => 'rename-field',
				'parent' => $parent_ref,
				'old'    => $old_key,
				'new'    => $new_key,
				'schema' => $schema,
				'meta'   => $meta,
			),
			'rename-field-' . $old_key
		);

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
				$new_key,
				$old_key
			)
		);

		if ( false === $updated ) {
			WP_CLI::error( 'No se pudo actualizar el meta. Copia: ' . $backup );
		}

		$new_schema = $schema;

		if ( $is_top ) {
			$field = $new_schema['fields'][ $type_key ][ $old_key ];
			unset( $new_schema['fields'][ $type_key ][ $old_key ] );
			$field['key'] = $new_key;
			$new_schema['fields'][ $type_key ][ $new_key ] = $field;
		} else {
			$field = $new_schema['types'][ $type_key ]['fields'][ $old_key ];
			unset( $new_schema['types'][ $type_key ]['fields'][ $old_key ] );
			$field['key'] = $new_key;
			$new_schema['types'][ $type_key ]['fields'][ $new_key ] = $field;
		}

		$saved = hwk_content_types_save( $new_schema );

		if ( is_wp_error( $saved ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
					$old_key,
					$new_key
				)
			);
			$this->restore_schema( $schema );
			WP_CLI::error( 'El esquema no se pudo guardar: ' . $saved->get_error_message() . ' Copia: ' . $backup );
		}

		hwk_audit_log(
			'content_types.rename_field',
			'schema',
			0,
			array(
				'parent' => $parent_ref,
				'old'    => $old_key,
				'new'    => $new_key,
				'backup' => $backup,
			)
		);

		WP_CLI::success( "Campo renombrado. Copia: $backup" );
	}

	/**
	 * Write a backup of the affected rows outside the database.
	 *
	 * @param array  $payload Payload to store.
	 * @param string $name    File name suffix.
	 */
	private function backup( array $payload, string $name ): string {
		$uploads = wp_upload_dir();
		$dir     = trailingslashit( (string) $uploads['basedir'] ) . 'hwk-migrations';

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$file = trailingslashit( $dir ) . gmdate( 'Ymd-His' ) . '-' . sanitize_file_name( $name ) . '.json';
		$json = (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === file_put_contents( $file, $json ) ) {
			WP_CLI::error( 'No se pudo escribir la copia de seguridad.' );
		}

		return $file;
	}

	/**
	 * Restore the exact schema without passing through the change guard.
	 *
	 * @param array $schema Schema to restore.
	 */
	private function restore_schema( array $schema ): void {
		update_option( HWK_CONTENT_TYPES_OPTION, $schema, false );
		hwk_content_types_schema( true );
		flush_rewrite_rules( false );
	}

	/**
	 * Replace the old post type in Polylang's settings.
	 *
	 * @param string $old Old slug.
	 * @param string $new New slug.
	 */
	private function update_polylang( string $old, string $new ): void {
		$settings = get_option( 'polylang' );

		if ( ! is_array( $settings ) || ! isset( $settings['post_types'] ) || ! is_array( $settings['post_types'] ) ) {
			return;
		}

		$index = array_search( $old, $settings['post_types'], true );

		if ( false === $index ) {
			return;
		}

		$settings['post_types'][ $index ] = $new;
		update_option( 'polylang', $settings );
	}
}

WP_CLI::add_command( 'hwk', 'HWK_Content_Types_CLI' );
