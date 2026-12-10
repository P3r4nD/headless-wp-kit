/* eslint-disable import/no-extraneous-dependencies, import/no-unresolved */
/**
 * Content types admin app.
 *
 * Talks to the kit REST API. The server validates and stores the schema; this
 * screen only edits a working copy.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import './admin.css';

const config = window.hwkContentTypes || {};
apiFetch.use( apiFetch.createNonceMiddleware( config.nonce || '' ) );

const EMPTY_SCHEMA = { version: 1, revision: 1, types: {}, fields: {} };
const SUPPORTS = [ 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ];
const INPUTS = [
	{ label: __( 'Texto', 'headless-wp-kit' ), value: 'text' },
	{ label: __( 'Texto largo', 'headless-wp-kit' ), value: 'textarea' },
	{ label: __( 'URL', 'headless-wp-kit' ), value: 'url' },
	{ label: __( 'Selección', 'headless-wp-kit' ), value: 'select' },
	{ label: __( 'Fecha', 'headless-wp-kit' ), value: 'date' },
	{ label: __( 'Número entero', 'headless-wp-kit' ), value: 'integer' },
	{ label: __( 'Booleano', 'headless-wp-kit' ), value: 'boolean' },
	{ label: __( 'Lista de texto', 'headless-wp-kit' ), value: 'list' },
	{
		label: __( 'Referencia a contenido', 'headless-wp-kit' ),
		value: 'post_reference',
	},
];

function clone( value ) {
	return JSON.parse( JSON.stringify( value ) );
}

function newId() {
	return window.crypto?.randomUUID
		? window.crypto.randomUUID()
		: `tmp-${ Date.now() }-${ Math.random().toString( 16 ).slice( 2 ) }`;
}

function parseOptions( text ) {
	const options = {};

	text.split( '\n' ).forEach( ( line ) => {
		const [ rawKey, ...rest ] = line.split( ':' );
		const key = rawKey.trim();

		if ( key ) {
			options[ key ] = rest.join( ':' ).trim() || key;
		}
	} );

	return options;
}

function formatOptions( options ) {
	return Object.entries( options || {} )
		.map( ( [ key, label ] ) => `${ key }:${ label }` )
		.join( '\n' );
}

function errorMessage( error ) {
	const details = error?.data?.errors;

	if ( Array.isArray( details ) && details.length ) {
		return details.join( ' ' );
	}

	return (
		error?.message ||
		error?.data?.message ||
		__( 'Error desconocido.', 'headless-wp-kit' )
	);
}

function groupOf( schema, parent ) {
	if ( schema.types[ parent ] ) {
		return schema.types[ parent ].fields || {};
	}

	return schema.fields[ parent ] || {};
}

function fieldCount( stats, parent, key ) {
	return Number( stats?.fields?.[ parent ]?.[ key ] || 0 );
}

function postCount( stats, key ) {
	return Number( stats?.types?.[ key ]?.posts || 0 );
}

function FieldsEditor( {
	parent,
	fields,
	stats,
	targetOptions,
	onChange,
	onAdd,
	onRemove,
} ) {
	const entries = Object.entries( fields || {} );

	return (
		<section className="hwk-ct__fields">
			<div className="hwk-ct__fields-head">
				<h3>{ __( 'Campos', 'headless-wp-kit' ) }</h3>
				<Button variant="secondary" onClick={ onAdd }>
					{ __( 'Añadir campo', 'headless-wp-kit' ) }
				</Button>
			</div>

			{ entries.length === 0 && (
				<p>{ __( 'Sin campos.', 'headless-wp-kit' ) }</p>
			) }

			{ entries.map( ( [ key, field ] ) => (
				<FieldEditor
					key={ field.id || key }
					parent={ parent }
					field={ field }
					count={ fieldCount( stats, parent, key ) }
					targetOptions={ targetOptions }
					onChange={ ( patch ) => onChange( key, patch ) }
					onRemove={ () => onRemove( key ) }
				/>
			) ) }
		</section>
	);
}

function FieldEditor( { field, count, targetOptions, onChange, onRemove } ) {
	const keyLocked = count > 0;

	return (
		<div className="hwk-ct__field">
			<div className="hwk-ct__field-grid">
				<TextControl
					label={ __( 'Clave', 'headless-wp-kit' ) }
					help={
						keyLocked
							? __(
									'Bloqueada: ya hay valores.',
									'headless-wp-kit'
								)
							: __(
									'Puedes corregirla mientras no haya valores.',
									'headless-wp-kit'
								)
					}
					value={ field.key || '' }
					disabled={ keyLocked }
					onChange={ ( value ) => onChange( { key: value } ) }
				/>
				<TextControl
					label={ __( 'Etiqueta', 'headless-wp-kit' ) }
					value={ field.label || '' }
					onChange={ ( value ) => onChange( { label: value } ) }
				/>
				<SelectControl
					label={ __( 'Entrada', 'headless-wp-kit' ) }
					value={ field.input || 'text' }
					options={ INPUTS }
					onChange={ ( value ) => onChange( { input: value } ) }
				/>
				<CheckboxControl
					label={ __( 'Obligatorio', 'headless-wp-kit' ) }
					checked={ !! field.required }
					onChange={ ( value ) => onChange( { required: value } ) }
				/>
			</div>

			{ field.input === 'select' && (
				<TextareaControl
					label={ __( 'Opciones', 'headless-wp-kit' ) }
					help={ __(
						'Una por línea, con formato clave:etiqueta.',
						'headless-wp-kit'
					) }
					value={ formatOptions( field.options ) }
					onChange={ ( value ) =>
						onChange( { options: parseOptions( value ) } )
					}
				/>
			) }

			{ field.input === 'post_reference' && (
				<div className="hwk-ct__field-grid">
					<SelectControl
						label={ __( 'Tipo destino', 'headless-wp-kit' ) }
						value={ field.post_type || '' }
						options={ [
							{
								label: __( 'Selecciona…', 'headless-wp-kit' ),
								value: '',
							},
							...targetOptions,
						] }
						onChange={ ( value ) =>
							onChange( { post_type: value } )
						}
					/>
					<CheckboxControl
						label={ __( 'Múltiple', 'headless-wp-kit' ) }
						checked={ !! field.multiple }
						onChange={ ( value ) =>
							onChange( { multiple: value } )
						}
					/>
				</div>
			) }

			<TextControl
				label={ __( 'Mostrar solo en categorías', 'headless-wp-kit' ) }
				help={ __(
					'Slugs separados por comas. Vacío: se muestra siempre.',
					'headless-wp-kit'
				) }
				value={ ( field.condition?.terms || [] ).join( ', ' ) }
				onChange={ ( value ) => {
					const terms = value
						.split( ',' )
						.map( ( term ) => term.trim() )
						.filter( Boolean );

					onChange( {
						condition: terms.length
							? { taxonomy: 'category', terms }
							: {},
					} );
				} }
			/>

			<div className="hwk-ct__field-actions">
				<Button variant="link" isDestructive onClick={ onRemove }>
					{ __( 'Quitar campo', 'headless-wp-kit' ) }
				</Button>
			</div>
		</div>
	);
}

function ImportContentModal( { typeKey, typeLabel, onClose, onImported } ) {
	const [ text, setText ] = useState( '' );
	const [ mode, setMode ] = useState( 'upsert' );
	const [ status, setStatus ] = useState( 'draft' );
	const [ report, setReport ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const parseItems = () => {
		let parsed;

		try {
			parsed = JSON.parse( text );
		} catch {
			throw new Error( __( 'El JSON no es válido.', 'headless-wp-kit' ) );
		}

		const items = Array.isArray( parsed ) ? parsed : parsed?.items;

		if ( ! Array.isArray( items ) || ! items.length ) {
			throw new Error(
				__( 'El JSON debe ser una lista de ítems.', 'headless-wp-kit' )
			);
		}

		return items;
	};

	const run = async ( dryRun ) => {
		setError( '' );
		let items;

		try {
			items = parseItems();
		} catch ( parseError ) {
			setError( parseError.message );
			return;
		}

		setBusy( true );

		try {
			const data = await apiFetch( {
				path: '/headless/v1/import',
				method: 'POST',
				data: { type: typeKey, mode, status, dry_run: dryRun, items },
			} );
			setReport( data );

			if ( ! dryRun ) {
				onImported( data );
			}
		} catch ( requestError ) {
			setError( errorMessage( requestError ) );
		} finally {
			setBusy( false );
		}
	};

	const counts = report?.counts || {};

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: content type name. */
				__( 'Importar contenido en %s', 'headless-wp-kit' ),
				typeLabel
			) }
			onRequestClose={ onClose }
		>
			<p>
				{ __(
					'Pega un array de ítems o un objeto con items. Primero previsualiza; después aplica.',
					'headless-wp-kit'
				) }
			</p>
			<input
				type="file"
				accept="application/json"
				onChange={ async ( event ) => {
					const file = event.target.files?.[ 0 ];

					if ( file ) {
						setText( await file.text() );
					}
				} }
			/>
			<TextareaControl value={ text } onChange={ setText } rows={ 12 } />
			<div className="hwk-ct__field-grid">
				<SelectControl
					label={ __( 'Modo', 'headless-wp-kit' ) }
					value={ mode }
					options={ [
						{
							label: __(
								'Crear o actualizar',
								'headless-wp-kit'
							),
							value: 'upsert',
						},
						{
							label: __( 'Solo crear', 'headless-wp-kit' ),
							value: 'create',
						},
						{
							label: __( 'Solo actualizar', 'headless-wp-kit' ),
							value: 'update',
						},
					] }
					onChange={ setMode }
				/>
				<SelectControl
					label={ __( 'Estado', 'headless-wp-kit' ) }
					value={ status }
					options={ [
						{
							label: __( 'Borrador', 'headless-wp-kit' ),
							value: 'draft',
						},
						{
							label: __( 'Publicado', 'headless-wp-kit' ),
							value: 'publish',
						},
					] }
					onChange={ setStatus }
				/>
			</div>
			{ error && <Notice status="error">{ error }</Notice> }
			{ report && (
				<>
					<Notice status={ counts.error ? 'warning' : 'success' }>
						{ sprintf(
							/* translators: 1: created, 2: updated, 3: errors. */
							__(
								'Creados: %1$d. Actualizados: %2$d. Errores: %3$d.',
								'headless-wp-kit'
							),
							counts.create || 0,
							counts.update || 0,
							counts.error || 0
						) }
					</Notice>
					<ul className="hwk-ct__report">
						{ ( report.items || [] ).map( ( item ) => (
							<li key={ item.index }>
								<strong>#{ item.index }</strong> { item.action }
								{ item.id ? ` #${ item.id }` : '' }
								{ item.slug ? ` (${ item.slug })` : '' }
								{ ( item.errors || [] ).length > 0
									? ` — ${ item.errors.join( ' ' ) }`
									: '' }
							</li>
						) ) }
					</ul>
				</>
			) }
			<div className="hwk-ct__modal-actions">
				<Button
					variant="secondary"
					onClick={ () => run( true ) }
					disabled={ busy || ! text }
				>
					{ __( 'Previsualizar', 'headless-wp-kit' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ () => run( false ) }
					disabled={ busy || ! text }
				>
					{ __( 'Aplicar', 'headless-wp-kit' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ onClose }
					disabled={ busy }
				>
					{ __( 'Cerrar', 'headless-wp-kit' ) }
				</Button>
			</div>
		</Modal>
	);
}

function contentTypeLabelFor( selected, selectedType ) {
	if ( selected?.kind === 'type' ) {
		return selectedType?.labels?.name || selected.key;
	}

	return selected?.key === 'post'
		? __( 'Posts', 'headless-wp-kit' )
		: __( 'Páginas', 'headless-wp-kit' );
}

function App() {
	const [ schema, setSchema ] = useState( null );
	const [ stats, setStats ] = useState( { types: {}, fields: {} } );
	const [ selected, setSelected ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ createOpen, setCreateOpen ] = useState( false );
	const [ importOpen, setImportOpen ] = useState( false );
	const [ deleteOpen, setDeleteOpen ] = useState( false );
	const [ contentOpen, setContentOpen ] = useState( false );
	const [ importText, setImportText ] = useState( '' );
	const [ newType, setNewType ] = useState( {
		key: '',
		name: '',
		singular: '',
		slug: '',
		rest_base: '',
	} );

	const loadStats = async () => {
		try {
			const data = await apiFetch( {
				path: '/headless/v1/content-types/stats',
			} );
			setStats( { types: data.types || {}, fields: data.fields || {} } );
		} catch {
			setStats( { types: {}, fields: {} } );
		}
	};

	const applySchema = ( data ) => {
		setSchema( {
			...clone( EMPTY_SCHEMA ),
			...data,
			types: data.types || {},
			fields: data.fields || {},
		} );
	};

	const load = async () => {
		setBusy( true );

		try {
			const data = await apiFetch( {
				path: '/headless/v1/content-types',
			} );
			applySchema(
				data.enabled === false ? clone( EMPTY_SCHEMA ) : data
			);
			await loadStats();
		} catch ( error ) {
			setNotice( { status: 'error', message: errorMessage( error ) } );
		} finally {
			setBusy( false );
		}
	};

	useEffect( () => {
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	useEffect( () => {
		if ( ! schema || selected ) {
			return;
		}

		const keys = Object.keys( schema.types );
		setSelected(
			keys.length
				? { kind: 'type', key: keys[ 0 ] }
				: { kind: 'fields', key: 'post' }
		);
	}, [ schema, selected ] );

	const updateType = ( key, patch ) => {
		setSchema( ( previous ) => {
			const next = clone( previous );
			next.types[ key ] = { ...next.types[ key ], ...patch };
			return next;
		} );
	};

	const updateTypeLabels = ( key, patch ) => {
		setSchema( ( previous ) => {
			const next = clone( previous );
			next.types[ key ] = {
				...next.types[ key ],
				labels: { ...next.types[ key ].labels, ...patch },
			};
			return next;
		} );
	};

	const updateTypeArgs = ( key, patch ) => {
		setSchema( ( previous ) => {
			const next = clone( previous );
			next.types[ key ] = {
				...next.types[ key ],
				args: { ...next.types[ key ].args, ...patch },
			};
			return next;
		} );
	};

	const setFields = ( parent, fields ) => {
		setSchema( ( previous ) => {
			const next = clone( previous );

			if ( next.types[ parent ] ) {
				next.types[ parent ].fields = fields;
			} else {
				next.fields[ parent ] = fields;
			}

			return next;
		} );
	};

	const addField = ( parent ) => {
		const id = newId();
		const field = {
			id,
			key: '',
			type: 'string',
			input: 'text',
			label: '',
			required: false,
			multiple: false,
			options: {},
			post_type: '',
		};

		setFields( parent, {
			...groupOf( schema, parent ),
			[ `field_${ id.slice( 0, 8 ) }` ]: field,
		} );
	};

	const updateField = ( parent, oldKey, patch ) => {
		const group = { ...groupOf( schema, parent ) };
		const field = { ...group[ oldKey ], ...patch };
		let key = oldKey;

		if (
			Object.prototype.hasOwnProperty.call( patch, 'key' ) &&
			patch.key
		) {
			key = patch.key;
		}

		delete group[ oldKey ];
		group[ key ] = field;
		setFields( parent, group );
	};

	const removeField = ( parent, key ) => {
		const group = { ...groupOf( schema, parent ) };
		delete group[ key ];
		setFields( parent, group );
	};

	const createType = () => {
		const key = newType.key
			.trim()
			.toLowerCase()
			.replace( /[^a-z0-9_]/g, '_' );

		if ( ! key || ! newType.name || ! newType.slug ) {
			setNotice( {
				status: 'error',
				message: __(
					'Completa clave interna, nombre y slug.',
					'headless-wp-kit'
				),
			} );
			return;
		}

		if ( schema.types[ key ] ) {
			setNotice( {
				status: 'error',
				message: __(
					'Ya existe un tipo con esa clave interna.',
					'headless-wp-kit'
				),
			} );
			return;
		}

		const type = {
			id: newId(),
			slug: newType.slug.startsWith( 'hwk_' )
				? newType.slug
				: `hwk_${ newType.slug }`,
			labels: {
				name: newType.name,
				singular_name: newType.singular || newType.name,
			},
			args: {
				public: false,
				show_in_rest: true,
				rest_base: newType.rest_base || key,
				supports: [ 'title', 'thumbnail' ],
			},
			fields: {},
		};

		setSchema( ( previous ) => {
			const next = clone( previous );
			next.types[ key ] = type;
			return next;
		} );
		setSelected( { kind: 'type', key } );
		setCreateOpen( false );
		setNewType( {
			key: '',
			name: '',
			singular: '',
			slug: '',
			rest_base: '',
		} );
	};

	const validate = () => {
		const errors = [];

		Object.entries( schema.types ).forEach( ( [ key, type ] ) => {
			if ( ! type.slug ) {
				errors.push( `${ key }: falta el slug.` );
			} else if ( ! type.slug.startsWith( 'hwk_' ) ) {
				errors.push( `${ key }: el slug debe empezar por hwk_.` );
			}

			if ( ! type.labels?.name ) {
				errors.push( `${ key }: falta el nombre.` );
			}

			Object.entries( type.fields || {} ).forEach(
				( [ fieldKey, field ] ) => {
					if ( ! field.key ) {
						errors.push(
							`${ key }/${ fieldKey }: falta la clave del campo.`
						);
					}

					if ( ! field.label ) {
						errors.push(
							`${ key }/${ fieldKey }: falta la etiqueta.`
						);
					}

					if (
						field.input === 'select' &&
						! Object.keys( field.options || {} ).length
					) {
						errors.push(
							`${ key }/${ fieldKey }: el select necesita opciones.`
						);
					}

					if (
						field.input === 'post_reference' &&
						! field.post_type
					) {
						errors.push(
							`${ key }/${ fieldKey }: falta el tipo destino.`
						);
					}
				}
			);
		} );

		Object.entries( schema.fields || {} ).forEach(
			( [ parent, group ] ) => {
				Object.entries( group || {} ).forEach(
					( [ fieldKey, field ] ) => {
						if ( ! field.key ) {
							errors.push(
								`${ parent }/${ fieldKey }: falta la clave del campo.`
							);
						}

						if ( ! field.label ) {
							errors.push(
								`${ parent }/${ fieldKey }: falta la etiqueta.`
							);
						}

						if (
							field.input === 'post_reference' &&
							! field.post_type
						) {
							errors.push(
								`${ parent }/${ fieldKey }: falta el tipo destino.`
							);
						}
					}
				);
			}
		);

		return errors;
	};

	const save = async () => {
		const errors = validate();

		if ( errors.length ) {
			setNotice( { status: 'error', message: errors.join( ' ' ) } );
			return;
		}

		setBusy( true );

		try {
			const data = await apiFetch( {
				path: '/headless/v1/content-types',
				method: 'POST',
				data: schema,
			} );
			applySchema( data );
			setNotice( {
				status: 'success',
				message: __( 'Esquema guardado.', 'headless-wp-kit' ),
			} );
			await loadStats();
		} catch ( error ) {
			setNotice( { status: 'error', message: errorMessage( error ) } );
		} finally {
			setBusy( false );
		}
	};

	const removeType = async () => {
		if ( ! selected || selected.kind !== 'type' ) {
			return;
		}

		setBusy( true );

		try {
			const data = await apiFetch( {
				path: `/headless/v1/content-types/${ encodeURIComponent( selected.key ) }`,
				method: 'DELETE',
			} );
			applySchema( data );
			setSelected( null );
			setDeleteOpen( false );
			setNotice( {
				status: 'success',
				message: __(
					'Tipo desactivado. Los posts y sus datos se conservan.',
					'headless-wp-kit'
				),
			} );
			await loadStats();
		} catch ( error ) {
			setNotice( { status: 'error', message: errorMessage( error ) } );
		} finally {
			setBusy( false );
		}
	};

	const exportSchema = () => {
		const blob = new Blob( [ JSON.stringify( schema, null, 2 ) ], {
			type: 'application/json',
		} );
		const url = URL.createObjectURL( blob );
		const link = document.createElement( 'a' );
		link.href = url;
		link.download =
			config.exportName || 'headless-wp-kit-content-types.json';
		document.body.appendChild( link );
		link.click();
		document.body.removeChild( link );
		URL.revokeObjectURL( url );
	};

	const importSchema = async () => {
		let parsed;

		try {
			parsed = JSON.parse( importText );
		} catch {
			setNotice( {
				status: 'error',
				message: __( 'El JSON no es válido.', 'headless-wp-kit' ),
			} );
			return;
		}

		if ( ! parsed || typeof parsed !== 'object' || ! parsed.types ) {
			setNotice( {
				status: 'error',
				message: __(
					'El JSON no tiene el esquema esperado.',
					'headless-wp-kit'
				),
			} );
			return;
		}

		setBusy( true );

		try {
			const data = await apiFetch( {
				path: '/headless/v1/content-types',
				method: 'POST',
				data: parsed,
			} );
			applySchema( data );
			setImportOpen( false );
			setImportText( '' );
			setSelected( null );
			setNotice( {
				status: 'success',
				message: __( 'Esquema importado.', 'headless-wp-kit' ),
			} );
			await loadStats();
		} catch ( error ) {
			setNotice( { status: 'error', message: errorMessage( error ) } );
		} finally {
			setBusy( false );
		}
	};

	if ( ! schema ) {
		return (
			<div className="hwk-ct">
				<Spinner />
			</div>
		);
	}

	const typeKeys = Object.keys( schema.types );
	const selectedType =
		selected?.kind === 'type' ? schema.types[ selected.key ] : null;
	const selectedFields = selected ? groupOf( schema, selected.key ) : {};
	const targetOptions = typeKeys.map( ( key ) => ( {
		label: schema.types[ key ].labels?.name || key,
		value: key,
	} ) );

	const deleteMessage = sprintf(
		/* translators: %s: content type name. */
		__(
			'El tipo «%s» dejará de registrarse. Los posts y sus datos no se borran.',
			'headless-wp-kit'
		),
		selectedType?.labels?.name || selected?.key || ''
	);

	return (
		<div className="hwk-ct">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<div className="hwk-ct__actions">
				<Button variant="primary" onClick={ save } disabled={ busy }>
					{ __( 'Guardar', 'headless-wp-kit' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ () => setCreateOpen( true ) }
					disabled={ busy }
				>
					{ __( 'Nuevo tipo', 'headless-wp-kit' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ exportSchema }
					disabled={ busy }
				>
					{ __( 'Exportar', 'headless-wp-kit' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ () => setImportOpen( true ) }
					disabled={ busy }
				>
					{ __( 'Importar', 'headless-wp-kit' ) }
				</Button>
				{ busy && <Spinner /> }
			</div>

			<div className="hwk-ct__grid">
				<aside className="hwk-ct__sidebar">
					<h2>{ __( 'Tipos', 'headless-wp-kit' ) }</h2>
					<ul className="hwk-ct__list">
						{ typeKeys.map( ( key ) => (
							<li key={ key }>
								<Button
									className={
										selected?.kind === 'type' &&
										selected.key === key
											? 'is-active'
											: ''
									}
									onClick={ () =>
										setSelected( { kind: 'type', key } )
									}
								>
									{ schema.types[ key ].labels?.name || key }
								</Button>
							</li>
						) ) }
					</ul>

					<h2>{ __( 'Campos de posts', 'headless-wp-kit' ) }</h2>
					<ul className="hwk-ct__list">
						{ [ 'post', 'page' ].map( ( parent ) => (
							<li key={ parent }>
								<Button
									className={
										selected?.kind === 'fields' &&
										selected.key === parent
											? 'is-active'
											: ''
									}
									onClick={ () =>
										setSelected( {
											kind: 'fields',
											key: parent,
										} )
									}
								>
									{ parent === 'post'
										? __( 'Posts', 'headless-wp-kit' )
										: __( 'Páginas', 'headless-wp-kit' ) }
								</Button>
							</li>
						) ) }
					</ul>
				</aside>

				<main className="hwk-ct__main">
					{ selected?.kind === 'type' && selectedType && (
						<>
							<h2>
								{ selectedType.labels?.name || selected.key }
							</h2>

							<div className="hwk-ct__field-grid">
								<TextControl
									label={ __( 'Nombre', 'headless-wp-kit' ) }
									value={ selectedType.labels?.name || '' }
									onChange={ ( value ) =>
										updateTypeLabels( selected.key, {
											name: value,
										} )
									}
								/>
								<TextControl
									label={ __(
										'Nombre singular',
										'headless-wp-kit'
									) }
									value={
										selectedType.labels?.singular_name || ''
									}
									onChange={ ( value ) =>
										updateTypeLabels( selected.key, {
											singular_name: value,
										} )
									}
								/>
								<TextControl
									label={ __(
										'Slug del tipo',
										'headless-wp-kit'
									) }
									help={
										postCount( stats, selected.key ) > 0
											? __(
													'Bloqueado: el tipo ya tiene contenido.',
													'headless-wp-kit'
												)
											: __(
													'Puedes corregirlo mientras no haya contenido.',
													'headless-wp-kit'
												)
									}
									value={ selectedType.slug || '' }
									disabled={
										postCount( stats, selected.key ) > 0
									}
									onChange={ ( value ) =>
										updateType( selected.key, {
											slug: value,
										} )
									}
								/>
								<TextControl
									label={ __(
										'REST base',
										'headless-wp-kit'
									) }
									value={ selectedType.args?.rest_base || '' }
									onChange={ ( value ) =>
										updateTypeArgs( selected.key, {
											rest_base: value,
										} )
									}
								/>
							</div>

							<CheckboxControl
								label={ __( 'Público', 'headless-wp-kit' ) }
								checked={ !! selectedType.args?.public }
								onChange={ ( value ) =>
									updateTypeArgs( selected.key, {
										public: value,
									} )
								}
							/>
							<CheckboxControl
								label={ __( 'En REST', 'headless-wp-kit' ) }
								checked={
									selectedType.args?.show_in_rest !== false
								}
								onChange={ ( value ) =>
									updateTypeArgs( selected.key, {
										show_in_rest: value,
									} )
								}
							/>

							<fieldset className="hwk-ct__supports">
								<legend>
									{ __( 'Soportes', 'headless-wp-kit' ) }
								</legend>
								{ SUPPORTS.map( ( support ) => (
									<CheckboxControl
										key={ support }
										label={ support }
										checked={ (
											selectedType.args?.supports || []
										).includes( support ) }
										onChange={ ( checked ) => {
											const supports = new Set(
												selectedType.args?.supports ||
													[]
											);
											if ( checked ) {
												supports.add( support );
											} else {
												supports.delete( support );
											}
											updateTypeArgs( selected.key, {
												supports:
													Array.from( supports ),
											} );
										} }
									/>
								) ) }
							</fieldset>

							<FieldsEditor
								parent={ selected.key }
								fields={ selectedFields }
								stats={ stats }
								targetOptions={ targetOptions }
								onChange={ ( fieldKey, patch ) =>
									updateField( selected.key, fieldKey, patch )
								}
								onAdd={ () => addField( selected.key ) }
								onRemove={ ( fieldKey ) =>
									removeField( selected.key, fieldKey )
								}
							/>

							<div className="hwk-ct__actions">
								<Button
									variant="secondary"
									onClick={ () => setContentOpen( true ) }
								>
									{ __(
										'Importar contenido',
										'headless-wp-kit'
									) }
								</Button>
							</div>

							<Button
								variant="link"
								isDestructive
								onClick={ () => setDeleteOpen( true ) }
							>
								{ __( 'Desactivar tipo', 'headless-wp-kit' ) }
							</Button>
						</>
					) }

					{ selected?.kind === 'fields' && (
						<>
							<h2>
								{ selected.key === 'post'
									? __( 'Campos de posts', 'headless-wp-kit' )
									: __(
											'Campos de páginas',
											'headless-wp-kit'
										) }
							</h2>
							<FieldsEditor
								parent={ selected.key }
								fields={ selectedFields }
								stats={ stats }
								targetOptions={ targetOptions }
								onChange={ ( fieldKey, patch ) =>
									updateField( selected.key, fieldKey, patch )
								}
								onAdd={ () => addField( selected.key ) }
								onRemove={ ( fieldKey ) =>
									removeField( selected.key, fieldKey )
								}
							/>

							<div className="hwk-ct__actions">
								<Button
									variant="secondary"
									onClick={ () => setContentOpen( true ) }
								>
									{ __(
										'Importar contenido',
										'headless-wp-kit'
									) }
								</Button>
							</div>
						</>
					) }

					{ ! selected && (
						<p>
							{ __(
								'Crea un tipo para empezar.',
								'headless-wp-kit'
							) }
						</p>
					) }
				</main>
			</div>

			{ createOpen && (
				<Modal
					title={ __( 'Nuevo tipo', 'headless-wp-kit' ) }
					onRequestClose={ () => setCreateOpen( false ) }
				>
					<TextControl
						label={ __( 'Clave interna', 'headless-wp-kit' ) }
						help={ __(
							'Minúsculas, números y guion bajo. Ej.: museum.',
							'headless-wp-kit'
						) }
						value={ newType.key }
						onChange={ ( value ) =>
							setNewType( { ...newType, key: value } )
						}
					/>
					<TextControl
						label={ __( 'Nombre', 'headless-wp-kit' ) }
						value={ newType.name }
						onChange={ ( value ) =>
							setNewType( { ...newType, name: value } )
						}
					/>
					<TextControl
						label={ __( 'Nombre singular', 'headless-wp-kit' ) }
						value={ newType.singular }
						onChange={ ( value ) =>
							setNewType( { ...newType, singular: value } )
						}
					/>
					<TextControl
						label={ __( 'Slug', 'headless-wp-kit' ) }
						help={ __(
							'Se añade hwk_ si falta.',
							'headless-wp-kit'
						) }
						value={ newType.slug }
						onChange={ ( value ) =>
							setNewType( { ...newType, slug: value } )
						}
					/>
					<TextControl
						label={ __( 'REST base', 'headless-wp-kit' ) }
						value={ newType.rest_base }
						onChange={ ( value ) =>
							setNewType( { ...newType, rest_base: value } )
						}
					/>
					<div className="hwk-ct__modal-actions">
						<Button variant="primary" onClick={ createType }>
							{ __( 'Crear', 'headless-wp-kit' ) }
						</Button>
						<Button
							variant="secondary"
							onClick={ () => setCreateOpen( false ) }
						>
							{ __( 'Cancelar', 'headless-wp-kit' ) }
						</Button>
					</div>
				</Modal>
			) }

			{ importOpen && (
				<Modal
					title={ __( 'Importar esquema', 'headless-wp-kit' ) }
					onRequestClose={ () => setImportOpen( false ) }
				>
					<p>
						{ __(
							'Pega el JSON o elige un archivo. Se validará antes de guardar.',
							'headless-wp-kit'
						) }
					</p>
					<input
						type="file"
						accept="application/json"
						onChange={ async ( event ) => {
							const file = event.target.files?.[ 0 ];

							if ( file ) {
								setImportText( await file.text() );
							}
						} }
					/>
					<TextareaControl
						value={ importText }
						onChange={ setImportText }
						rows={ 12 }
					/>
					<div className="hwk-ct__modal-actions">
						<Button
							variant="primary"
							onClick={ importSchema }
							disabled={ ! importText }
						>
							{ __( 'Importar', 'headless-wp-kit' ) }
						</Button>
						<Button
							variant="secondary"
							onClick={ () => setImportOpen( false ) }
						>
							{ __( 'Cancelar', 'headless-wp-kit' ) }
						</Button>
					</div>
				</Modal>
			) }

			{ deleteOpen && (
				<Modal
					title={ __( 'Desactivar tipo', 'headless-wp-kit' ) }
					onRequestClose={ () => setDeleteOpen( false ) }
				>
					<p>{ deleteMessage }</p>
					<div className="hwk-ct__modal-actions">
						<Button
							variant="primary"
							isDestructive
							onClick={ removeType }
						>
							{ __( 'Desactivar', 'headless-wp-kit' ) }
						</Button>
						<Button
							variant="secondary"
							onClick={ () => setDeleteOpen( false ) }
						>
							{ __( 'Cancelar', 'headless-wp-kit' ) }
						</Button>
					</div>
				</Modal>
			) }

			{ contentOpen && selected && (
				<ImportContentModal
					typeKey={ selected.key }
					typeLabel={ contentTypeLabelFor( selected, selectedType ) }
					onClose={ () => setContentOpen( false ) }
					onImported={ async () => {
						await loadStats();
						setNotice( {
							status: 'success',
							message: __(
								'Contenido importado.',
								'headless-wp-kit'
							),
						} );
					} }
				/>
			) }
		</div>
	);
}

const root = document.getElementById( 'hwk-content-types-root' );

if ( root ) {
	createRoot( root ).render( <App /> );
}
