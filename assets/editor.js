/**
 * Editor UI for the Headless WP Kit composition blocks.
 *
 * The attributes mirror hwk_block_catalog() in includes/blocks.php. Keep both
 * in sync: the PHP side normalizes the values, the editor only edits them.
 */
( function ( blocks, element, components, blockEditor ) {
	'use strict';

	const el = element.createElement;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const PanelBody = components.PanelBody;
	const RangeControl = components.RangeControl;
	const TextControl = components.TextControl;

	blocks.registerBlockType( 'hwk/expositions', {
		apiVersion: 3,
		title: 'Exposiciones',
		icon: 'calendar-alt',
		category: 'theme',
		attributes: {
			title: { type: 'string', default: 'Exposiciones' },
			limit: { type: 'integer', default: 12 },
			link: { type: 'string', default: '/temas/exposiciones' },
			linkLabel: { type: 'string', default: 'Ver todo' },
			description: {
				type: 'string',
				default: 'Exposiciones en curso, programadas y recientes.',
			},
		},

		edit: function ( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const blockProps = useBlockProps( {
				className: 'hwk-block',
				style: {
					border: '1px solid #dcdcde',
					borderLeft: '4px solid #2271b1',
					padding: '12px 14px',
					background: '#fff',
				},
			} );

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Parámetros', initialOpen: true },
						el( TextControl, {
							label: 'Título de la sección',
							value: attributes.title,
							onChange: function ( value ) {
								setAttributes( { title: value } );
							},
						} ),
						el( RangeControl, {
							label: 'Exposiciones en el carrusel',
							value: attributes.limit,
							min: 1,
							max: 24,
							onChange: function ( value ) {
								setAttributes( { limit: value } );
							},
						} ),
						el( TextControl, {
							label: 'Enlace «Ver todo»',
							value: attributes.link,
							onChange: function ( value ) {
								setAttributes( { link: value } );
							},
						} ),
						el( TextControl, {
							label: 'Texto del enlace',
							value: attributes.linkLabel,
							onChange: function ( value ) {
								setAttributes( { linkLabel: value } );
							},
						} ),
						el( components.TextareaControl, {
							label: 'Descripción',
							value: attributes.description,
							onChange: function ( value ) {
								setAttributes( { description: value } );
							},
						} )
					)
				),
				el( 'strong', { style: { display: 'block' } }, attributes.title || 'Exposiciones' ),
				el(
					'span',
					{ style: { display: 'block', color: '#646970' } },
					attributes.limit + ' tarjetas · ' + ( attributes.link || 'sin enlace' )
				)
			);
		},

		save: function () {
			return null;
		},
	} );

	blocks.registerBlockType( 'hwk/home-latest', {
		apiVersion: 3,
		title: 'Últimos artículos',
		icon: 'layout',
		category: 'theme',
		attributes: {
			count: { type: 'integer', default: 3 },
			secondary_count: { type: 'integer', default: 5 },
			category: { type: 'string', default: '' },
			title: { type: 'string', default: 'Últimos artículos' },
		},

		edit: function ( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const summary = attributes.count + ' + ' + attributes.secondary_count + ' tarjetas' +
				( attributes.category ? ' · ' + attributes.category : '' );
			const blockProps = useBlockProps( {
				className: 'hwk-block',
				style: {
					border: '1px solid #dcdcde',
					borderLeft: '4px solid #2271b1',
					padding: '12px 14px',
					background: '#fff',
				},
			} );

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Parámetros', initialOpen: true },
						el( RangeControl, {
							label: 'Tarjetas principales',
							value: attributes.count,
							min: 1,
							max: 12,
							onChange: function ( value ) {
								setAttributes( { count: value } );
							},
						} ),
						el( RangeControl, {
							label: 'Segunda línea',
							value: attributes.secondary_count,
							min: 1,
							max: 12,
							onChange: function ( value ) {
								setAttributes( { secondary_count: value } );
							},
						} ),
						el( TextControl, {
							label: 'Categoría (slug)',
							help: 'Vacío: todas las categorías.',
							value: attributes.category,
							onChange: function ( value ) {
								setAttributes( { category: value } );
							},
						} ),
						el( TextControl, {
							label: 'Título de la sección',
							value: attributes.title,
							onChange: function ( value ) {
								setAttributes( { title: value } );
							},
						} )
					)
				),
				el( 'strong', { style: { display: 'block' } }, attributes.title || 'Últimos artículos' ),
				el( 'span', { style: { display: 'block', color: '#646970' } }, summary )
			);
		},

		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor );
