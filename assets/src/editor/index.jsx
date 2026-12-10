/* eslint-disable import/no-extraneous-dependencies, import/no-unresolved */
/**
 * Editor panel for the fields and relationships defined in the kit schema.
 *
 * The panel reads the current post type from the editor store, renders the
 * fields attached to it and, for post references, searches the target type and
 * creates a missing entity from a modal.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	ComboboxControl,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

const config = window.hwkContentTypesEditor || {};
const schema = config.schema || { types: {}, fields: {} };
const lang = config.lang || '';

apiFetch.use( apiFetch.createNonceMiddleware( config.nonce || '' ) );

function typeEntryForPostType( postType ) {
	return Object.entries( schema.types || {} ).find(
		( [ , type ] ) => type.slug === postType
	);
}

function fieldsForPostType( postType ) {
	const entry = typeEntryForPostType( postType );

	if ( entry ) {
		return entry[ 1 ].fields || {};
	}

	return schema.fields?.[ postType ] || {};
}

function matchesCondition( field, categorySlugs ) {
	const condition = field.condition;

	if (
		! condition ||
		! Array.isArray( condition.terms ) ||
		! condition.terms.length
	) {
		return true;
	}

	if ( 'category' !== condition.taxonomy ) {
		return true;
	}

	return condition.terms.some( ( term ) => categorySlugs.includes( term ) );
}

function optionLabel( item ) {
	const suffix = item.language ? ` (${ item.language.toUpperCase() })` : '';

	return `${ item.name }${ suffix }`;
}

function inputType( input ) {
	if ( 'date' === input ) {
		return 'date';
	}

	if ( 'integer' === input ) {
		return 'number';
	}

	if ( 'url' === input ) {
		return 'url';
	}

	return 'text';
}

function idsFromValue( value, multiple ) {
	if ( multiple ) {
		return Array.isArray( value ) ? value : [];
	}

	return value ? [ value ] : [];
}

function fieldValue( meta, key, field ) {
	if ( meta[ key ] !== undefined ) {
		return meta[ key ];
	}

	if ( field.multiple ) {
		return [];
	}

	return field.default ?? '';
}

function CreateEntityModal( {
	targetKey,
	targetType,
	initialTitle,
	onClose,
	onCreated,
} ) {
	const [ title, setTitle ] = useState( initialTitle || '' );
	const [ values, setValues ] = useState( {} );
	const [ duplicate, setDuplicate ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const fields = Object.entries( targetType.fields || {} ).filter(
		( [ , field ] ) => 'post_reference' !== field.input
	);

	const setValue = ( key, value ) => {
		setValues( ( previous ) => ( { ...previous, [ key ]: value } ) );
	};

	const validate = () => {
		if ( ! title.trim() ) {
			return __( 'El título es obligatorio.', 'headless-wp-kit' );
		}

		for ( const [ , field ] of fields ) {
			if ( field.required && ! values[ field.key ] ) {
				return sprintf(
					/* translators: %s: field label. */
					__( 'El campo «%s» es obligatorio.', 'headless-wp-kit' ),
					field.label || field.key
				);
			}
		}

		return '';
	};

	const create = async ( translationOf = 0 ) => {
		const message = validate();

		if ( message ) {
			setError( message );
			return;
		}

		setBusy( true );
		setError( '' );

		try {
			const entity = await apiFetch( {
				path: '/headless/v1/entities',
				method: 'POST',
				data: {
					type: targetKey,
					title,
					lang,
					status: 'publish',
					fields: values,
					translation_of: translationOf || 0,
				},
			} );
			onCreated( entity );
		} catch ( requestError ) {
			setError(
				requestError?.message ||
					requestError?.data?.message ||
					__( 'No se pudo crear la entidad.', 'headless-wp-kit' )
			);
		} finally {
			setBusy( false );
		}
	};

	const checkAndCreate = async () => {
		const message = validate();

		if ( message ) {
			setError( message );
			return;
		}

		setBusy( true );
		setError( '' );

		try {
			const result = await apiFetch( {
				path: `/headless/v1/options?post_type=${ encodeURIComponent(
					targetKey
				) }&search=${ encodeURIComponent( title ) }&exact=1&lang=all`,
			} );
			const match = ( result.items || [] )[ 0 ];

			if ( match ) {
				setDuplicate( match );
				setBusy( false );
				return;
			}

			await create();
		} catch ( requestError ) {
			setError(
				requestError?.message ||
					requestError?.data?.message ||
					__(
						'No se pudo comprobar el duplicado.',
						'headless-wp-kit'
					)
			);
			setBusy( false );
		}
	};

	const singular = targetType.labels?.singular_name || targetKey;

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: entity singular name. */
				__( 'Crear %s', 'headless-wp-kit' ),
				singular
			) }
			onRequestClose={ onClose }
		>
			<p>
				{ __( 'Se creará en el idioma:', 'headless-wp-kit' ) }{ ' ' }
				<strong>
					{ lang || __( 'sin idioma', 'headless-wp-kit' ) }
				</strong>
			</p>

			{ error && <Notice status="error">{ error }</Notice> }

			{ duplicate && (
				<Notice status="warning">
					{ duplicate.language === lang
						? sprintf(
								/* translators: %s: entity name. */
								__(
									'Ya existe «%s» en este idioma.',
									'headless-wp-kit'
								),
								duplicate.name
							)
						: sprintf(
								/* translators: 1: entity name, 2: language code. */
								__(
									'Ya existe «%1$s» en %2$s.',
									'headless-wp-kit'
								),
								duplicate.name,
								( duplicate.language || '' ).toUpperCase()
							) }
				</Notice>
			) }

			<TextControl
				label={ __( 'Título', 'headless-wp-kit' ) }
				value={ title }
				onChange={ setTitle }
			/>

			{ fields.map( ( [ , field ] ) => {
				const value = values[ field.key ] ?? field.default ?? '';

				if ( 'select' === field.input ) {
					return (
						<SelectControl
							key={ field.key }
							label={ field.label || field.key }
							value={ value }
							options={ [
								{
									label: __(
										'Selecciona…',
										'headless-wp-kit'
									),
									value: '',
								},
								...Object.entries( field.options || {} ).map(
									( [ key, label ] ) => ( {
										label,
										value: key,
									} )
								),
							] }
							onChange={ ( next ) => setValue( field.key, next ) }
						/>
					);
				}

				if ( 'boolean' === field.input ) {
					return (
						<CheckboxControl
							key={ field.key }
							label={ field.label || field.key }
							checked={ !! value }
							onChange={ ( next ) => setValue( field.key, next ) }
						/>
					);
				}

				if ( 'textarea' === field.input || 'list' === field.input ) {
					return (
						<TextareaControl
							key={ field.key }
							label={ field.label || field.key }
							value={
								'list' === field.input && Array.isArray( value )
									? value.join( '\n' )
									: value
							}
							onChange={ ( next ) =>
								setValue(
									field.key,
									'list' === field.input
										? next.split( '\n' )
										: next
								)
							}
						/>
					);
				}

				return (
					<TextControl
						key={ field.key }
						label={ field.label || field.key }
						type={ inputType( field.input ) }
						value={ value }
						onChange={ ( next ) =>
							setValue(
								field.key,
								'integer' === field.input
									? parseInt( next, 10 ) || 0
									: next
							)
						}
					/>
				);
			} ) }

			{ fields.some(
				( [ , field ] ) => 'post_reference' === field.input
			) && (
				<Notice status="info">
					{ __(
						'Las relaciones dentro del modal se configuran después de crear la entidad.',
						'headless-wp-kit'
					) }
				</Notice>
			) }

			<div className="hwk-editor__modal-actions">
				{ ! duplicate && (
					<Button
						variant="primary"
						onClick={ checkAndCreate }
						disabled={ busy }
					>
						{ __( 'Crear', 'headless-wp-kit' ) }
						{ busy && <Spinner /> }
					</Button>
				) }

				{ duplicate && duplicate.language === lang && (
					<Button
						variant="primary"
						onClick={ () => onCreated( duplicate ) }
						disabled={ busy }
					>
						{ __( 'Usar este', 'headless-wp-kit' ) }
					</Button>
				) }

				{ duplicate && duplicate.language !== lang && (
					<Button
						variant="primary"
						onClick={ () => create( duplicate.id ) }
						disabled={ busy }
					>
						{ __( 'Crear traducción', 'headless-wp-kit' ) }
					</Button>
				) }

				<Button
					variant="secondary"
					onClick={ onClose }
					disabled={ busy }
				>
					{ __( 'Cancelar', 'headless-wp-kit' ) }
				</Button>
			</div>
		</Modal>
	);
}

function RelationshipControl( { field, value, onChange } ) {
	const targetKey = field.post_type;
	const targetType = schema.types?.[ targetKey ];
	const multiple = !! field.multiple;
	const [ search, setSearch ] = useState( '' );
	const [ options, setOptions ] = useState( [] );
	const [ selected, setSelected ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const [ modalOpen, setModalOpen ] = useState( false );

	const ids = idsFromValue( value, multiple );
	const idsKey = ids.join( ',' );

	useEffect( () => {
		let active = true;

		const loadSelected = async () => {
			if ( ! targetKey || ! ids.length ) {
				setSelected( [] );
				return;
			}

			const items = await Promise.all(
				ids.map( ( id ) =>
					apiFetch( {
						path: `/headless/v1/options?post_type=${ encodeURIComponent(
							targetKey
						) }&id=${ id }`,
					} )
						.then( ( result ) => ( result.items || [] )[ 0 ] )
						.catch( () => null )
				)
			);

			if ( active ) {
				setSelected( items.filter( Boolean ) );
			}
		};

		loadSelected();

		return () => {
			active = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ targetKey, idsKey ] );

	useEffect( () => {
		if ( ! targetKey ) {
			return undefined;
		}

		let active = true;
		const timer = setTimeout( async () => {
			setLoading( true );

			try {
				const query = search
					? `&search=${ encodeURIComponent( search ) }`
					: '';
				const result = await apiFetch( {
					path: `/headless/v1/options?post_type=${ encodeURIComponent(
						targetKey
					) }${ query }&lang=all&per_page=20`,
				} );

				if ( active ) {
					setOptions( result.items || [] );
				}
			} catch {
				if ( active ) {
					setOptions( [] );
				}
			} finally {
				if ( active ) {
					setLoading( false );
				}
			}
		}, 300 );

		return () => {
			active = false;
			clearTimeout( timer );
		};
	}, [ targetKey, search ] );

	const combined = [ ...selected, ...options ].filter(
		( item, index, all ) =>
			all.findIndex( ( candidate ) => candidate.id === item.id ) === index
	);

	const addEntity = ( entity ) => {
		if ( multiple ) {
			const next = Array.from( new Set( [ ...ids, entity.id ] ) );
			onChange( next );
		} else {
			onChange( entity.id );
		}

		setModalOpen( false );
	};

	const selectValue = ( next ) => {
		if ( multiple ) {
			const selectedId = parseInt( next, 10 );

			if ( selectedId && ! ids.includes( selectedId ) ) {
				onChange( [ ...ids, selectedId ] );
			}

			return;
		}

		onChange( next ? parseInt( next, 10 ) : 0 );
	};

	if ( ! targetKey || ! targetType ) {
		return (
			<Notice status="warning">
				{ __(
					'La relación apunta a un tipo que no existe.',
					'headless-wp-kit'
				) }
			</Notice>
		);
	}

	const singular = targetType.labels?.singular_name || targetKey;

	return (
		<div className="hwk-editor__relationship">
			{ multiple && selected.length > 0 && (
				<ul className="hwk-editor__chips">
					{ selected.map( ( item ) => (
						<li key={ item.id }>
							<span>{ optionLabel( item ) }</span>
							<Button
								variant="link"
								isDestructive
								onClick={ () =>
									onChange(
										ids.filter( ( id ) => id !== item.id )
									)
								}
							>
								{ __( 'Quitar', 'headless-wp-kit' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }

			<ComboboxControl
				label={ field.label || singular }
				value={ ! multiple && value ? String( value ) : '' }
				options={ combined.map( ( item ) => ( {
					label: optionLabel( item ),
					value: String( item.id ),
				} ) ) }
				onFilterValueChange={ setSearch }
				onChange={ selectValue }
				help={
					multiple
						? __(
								'Selecciona una entidad para añadirla a la lista.',
								'headless-wp-kit'
							)
						: undefined
				}
			/>

			{ ( loading || ids.length > 0 ) && ! selected.length && (
				<Spinner />
			) }

			<Button variant="secondary" onClick={ () => setModalOpen( true ) }>
				{ sprintf(
					/* translators: %s: entity singular name. */
					__( 'Crear %s', 'headless-wp-kit' ),
					singular
				) }
			</Button>

			{ modalOpen && (
				<CreateEntityModal
					targetKey={ targetKey }
					targetType={ targetType }
					initialTitle={ search }
					onClose={ () => setModalOpen( false ) }
					onCreated={ addEntity }
				/>
			) }
		</div>
	);
}

function FieldControl( { field, value, onChange } ) {
	switch ( field.input ) {
		case 'textarea':
			return (
				<TextareaControl
					label={ field.label || field.key }
					value={ value || '' }
					onChange={ onChange }
				/>
			);
		case 'url':
			return (
				<TextControl
					label={ field.label || field.key }
					type="url"
					value={ value || '' }
					onChange={ onChange }
				/>
			);
		case 'date':
			return (
				<TextControl
					label={ field.label || field.key }
					type="date"
					value={ value || '' }
					onChange={ onChange }
				/>
			);
		case 'integer':
			return (
				<TextControl
					label={ field.label || field.key }
					type="number"
					value={ value || 0 }
					onChange={ ( next ) =>
						onChange( parseInt( next, 10 ) || 0 )
					}
				/>
			);
		case 'boolean':
			return (
				<CheckboxControl
					label={ field.label || field.key }
					checked={ !! value }
					onChange={ onChange }
				/>
			);
		case 'select':
			return (
				<SelectControl
					label={ field.label || field.key }
					value={ value || '' }
					options={ [
						{
							label: __( 'Selecciona…', 'headless-wp-kit' ),
							value: '',
						},
						...Object.entries( field.options || {} ).map(
							( [ key, label ] ) => ( { label, value: key } )
						),
					] }
					onChange={ onChange }
				/>
			);
		case 'list':
			return (
				<TextareaControl
					label={ field.label || field.key }
					help={ __( 'Un elemento por línea.', 'headless-wp-kit' ) }
					value={ Array.isArray( value ) ? value.join( '\n' ) : '' }
					onChange={ ( next ) => onChange( next.split( '\n' ) ) }
				/>
			);
		case 'post_reference':
			return (
				<RelationshipControl
					field={ field }
					value={ value }
					onChange={ onChange }
				/>
			);
		default:
			return (
				<TextControl
					label={ field.label || field.key }
					value={ value || '' }
					onChange={ onChange }
				/>
			);
	}
}

function FieldsPanel() {
	const postType = useSelect(
		( select ) => select( 'core/editor' ).getCurrentPostType(),
		[]
	);
	const meta = useSelect(
		( select ) =>
			select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {},
		[]
	);
	const categoryIds = useSelect(
		( select ) =>
			select( 'core/editor' ).getEditedPostAttribute( 'categories' ) ||
			[],
		[]
	);
	const categoryKey = categoryIds.join( ',' );
	const categorySlugs = useSelect(
		( select ) => {
			if ( ! categoryIds.length ) {
				return [];
			}

			const records = select( 'core' ).getEntityRecords(
				'taxonomy',
				'category',
				{
					include: categoryIds,
					per_page: 100,
				}
			);

			return records ? records.map( ( record ) => record.slug ) : [];
		},
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ categoryKey ]
	);
	const { editPost } = useDispatch( 'core/editor' );

	const fields = fieldsForPostType( postType ) || {};
	const visible = Object.entries( fields ).filter( ( [ , field ] ) =>
		matchesCondition( field, categorySlugs )
	);

	if ( ! visible.length ) {
		return null;
	}

	const typeEntry = typeEntryForPostType( postType );
	const title =
		( typeEntry && typeEntry[ 1 ].labels?.name ) ||
		__( 'Campos', 'headless-wp-kit' );

	return (
		<PluginDocumentSettingPanel name="hwk-content-fields" title={ title }>
			{ visible.map( ( [ key, field ] ) => {
				const value = fieldValue( meta, key, field );

				return (
					<FieldControl
						key={ field.id || key }
						field={ field }
						value={ value }
						onChange={ ( next ) =>
							editPost( { meta: { [ key ]: next } } )
						}
					/>
				);
			} ) }
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'hwk-content-fields', { render: FieldsPanel } );
