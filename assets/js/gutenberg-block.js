/**
 * EventFlow Pro — Native Gutenberg Block (eventflow-pro/calendar)
 * Uses WordPress global wp.* packages so it works immediately with zero build step.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		return;
	}

	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, ToggleControl, RangeControl } = wp.components;

	registerBlockType('eventflow-pro/calendar', {
		title: 'EventFlow Pro Calendar',
		description: 'Muestra el calendario interactivo de EventFlow Pro con vistas avanzadas y filtros AJAX.',
		icon: 'calendar-alt',
		category: 'widgets',
		attributes: {
			view: { type: 'string', default: 'list' },
			category: { type: 'string', default: '' },
			location: { type: 'string', default: '' },
			organizer: { type: 'string', default: '' },
			lang: { type: 'string', default: 'L1' },
			limit: { type: 'number', default: 10 },
			filters: { type: 'string', default: 'yes' },
			featured_only: { type: 'string', default: 'no' },
			hide_past: { type: 'string', default: 'no' },
			members_only: { type: 'string', default: 'no' },
		},
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps({
				style: {
					padding: '20px',
					borderRadius: '12px',
					border: '1px solid #cbd5e1',
					background: '#f8fafc',
				},
			});

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Configuración de EventFlow Pro', initialOpen: true },
						el(SelectControl, {
							label: 'Vista inicial',
							value: attributes.view,
							options: [
								{ label: 'Lista Minimalista', value: 'list' },
								{ label: 'FullCal (Mes)', value: 'fullcal' },
								{ label: 'Weekly (Semana)', value: 'weekly' },
								{ label: 'Daily (Día)', value: 'daily' },
								{ label: 'Yearly (Año)', value: 'yearly' },
								{ label: 'Tile / Grid', value: 'tile' },
								{ label: 'Event Slider', value: 'slider' },
								{ label: 'Events Map', value: 'map' },
							],
							onChange: (val) => setAttributes({ view: val }),
						}),
						el(TextControl, {
							label: 'Categoría (slug)',
							value: attributes.category,
							onChange: (val) => setAttributes({ category: val }),
						}),
						el(SelectControl, {
							label: 'Idioma',
							value: attributes.lang,
							options: [
								{ label: 'L1', value: 'L1' },
								{ label: 'L2', value: 'L2' },
								{ label: 'L3', value: 'L3' },
							],
							onChange: (val) => setAttributes({ lang: val }),
						}),
						el(RangeControl, {
							label: 'Eventos por página',
							value: attributes.limit,
							min: 1,
							max: 50,
							onChange: (val) => setAttributes({ limit: val }),
						}),
						el(ToggleControl, {
							label: 'Mostrar barra de filtros AJAX',
							checked: attributes.filters === 'yes',
							onChange: (val) => setAttributes({ filters: val ? 'yes' : 'no' }),
						}),
						el(ToggleControl, {
							label: 'Solo eventos destacados',
							checked: attributes.featured_only === 'yes',
							onChange: (val) => setAttributes({ featured_only: val ? 'yes' : 'no' }),
						}),
						el(ToggleControl, {
							label: 'Ocultar eventos pasados',
							checked: attributes.hide_past === 'yes',
							onChange: (val) => setAttributes({ hide_past: val ? 'yes' : 'no' }),
						}),
						el(ToggleControl, {
							label: 'Solo miembros conectados',
							checked: attributes.members_only === 'yes',
							onChange: (val) => setAttributes({ members_only: val ? 'yes' : 'no' }),
						})
					)
				),
				el(
					'div',
					blockProps,
					el('strong', { style: { fontSize: '15px', color: '#0f172a' } }, 'EventFlow Pro — Calendario'),
					el(
						'p',
						{ style: { margin: '6px 0 0', fontSize: '13px', color: '#475569' } },
						'Vista: ' +
							attributes.view.toUpperCase() +
							' | Idioma: ' +
							attributes.lang +
							' | Límite: ' +
							attributes.limit +
							(attributes.category ? ' | Categoría: ' + attributes.category : '')
					)
				)
			);
		},
		save: function () {
			return null; // Dynamic PHP render_callback.
		},
	});
})(window.wp);
