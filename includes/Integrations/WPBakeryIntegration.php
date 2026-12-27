<?php
/**
 * WPBakery Page Builder (Visual Composer) Integration for EventFlow Pro.
 *
 * Registers native WPBakery elements matching EventON's WPBakery integration:
 * - EventFlow Pro — Calendario ([eventflow_calendar])
 * - EventFlow Pro — Contadores Dinámicos ([eventflow_data])
 * - EventFlow Pro — Enviar Evento ([eventflow_submit_event])
 *
 * @package EventFlowPro\Integrations
 */

declare(strict_types=1);

namespace EventFlowPro\Integrations;

use EventFlowPro\Core\PostTypes;
use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WPBakeryIntegration {

	private Plugin $plugin;
	private bool $mapped = false;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hook into WPBakery Page Builder initialization.
	 */
	public function register(): void {
		add_action( 'vc_before_init', array( $this, 'map_elements' ) );
		add_action( 'init', array( $this, 'map_elements' ), 25 );
	}

	/**
	 * Register EventFlow Pro elements via vc_map() when WPBakery is active.
	 */
	public function map_elements(): void {
		if ( $this->mapped || ! function_exists( 'vc_map' ) ) {
			return;
		}

		$this->mapped = true;

		$category_opts  = $this->get_taxonomy_dropdown( PostTypes::TAX_TYPE, __( 'Todas las categorías', 'eventflow-pro' ) );
		$location_opts  = $this->get_taxonomy_dropdown( PostTypes::TAX_LOCATION, __( 'Todas las ubicaciones', 'eventflow-pro' ) );
		$organizer_opts = $this->get_taxonomy_dropdown( PostTypes::TAX_ORGANIZER, __( 'Todos los organizadores', 'eventflow-pro' ) );

		// 1. Main EventFlow Pro Calendar Element.
		vc_map(
			array(
				'name'        => __( 'EventFlow Pro — Calendario', 'eventflow-pro' ),
				'base'        => 'eventflow_calendar',
				'description' => __( 'Inserta el calendario interactivo EventFlow Pro con vistas avanzadas y filtros AJAX.', 'eventflow-pro' ),
				'category'    => __( 'EventFlow Pro', 'eventflow-pro' ),
				'icon'        => 'dashicons-calendar-alt',
				'params'      => array(
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Vista del calendario', 'eventflow-pro' ),
						'param_name'  => 'view',
						'value'       => array(
							__( 'Lista Minimalista (Por defecto)', 'eventflow-pro' ) => 'list',
							__( 'FullCal (Cuadrícula mensual)', 'eventflow-pro' )    => 'fullcal',
							__( 'Weekly View (Semanal)', 'eventflow-pro' )           => 'weekly',
							__( 'Daily View (Diaria)', 'eventflow-pro' )             => 'daily',
							__( 'Yearly View (Anual)', 'eventflow-pro' )             => 'yearly',
							__( 'Tile / Grid View', 'eventflow-pro' )                => 'tile',
							__( 'Event Slider (Carrusel)', 'eventflow-pro' )         => 'slider',
							__( 'Events Map (OSM / Google)', 'eventflow-pro' )       => 'map',
						),
						'std'         => 'list',
						'admin_label' => true,
						'group'       => __( 'General', 'eventflow-pro' ),
					),
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Interacción al hacer clic', 'eventflow-pro' ),
						'param_name'  => 'interaction',
						'value'       => array(
							__( 'Ajuste global', 'eventflow-pro' )       => '',
							__( 'Acordeón desplegable', 'eventflow-pro' ) => 'accordion',
							__( 'Modal / Lightbox', 'eventflow-pro' )    => 'modal',
							__( 'Página individual', 'eventflow-pro' )   => 'single',
							__( 'Enlace externo', 'eventflow-pro' )      => 'external',
						),
						'std'         => '',
						'group'       => __( 'General', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Idioma (Traductor integrado)', 'eventflow-pro' ),
						'param_name' => 'lang',
						'value'      => array(
							'L1' => 'L1',
							'L2' => 'L2',
							'L3' => 'L3',
						),
						'std'        => 'L1',
						'group'      => __( 'General', 'eventflow-pro' ),
					),
					array(
						'type'        => 'textfield',
						'heading'     => __( 'Eventos por página', 'eventflow-pro' ),
						'param_name'  => 'limit',
						'value'       => '10',
						'admin_label' => true,
						'group'       => __( 'General', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Mostrar barra de filtros y búsqueda AJAX', 'eventflow-pro' ),
						'param_name' => 'filters',
						'value'      => array(
							__( 'Sí', 'eventflow-pro' ) => 'yes',
							__( 'No', 'eventflow-pro' ) => 'no',
						),
						'std'        => 'yes',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Categoría de evento', 'eventflow-pro' ),
						'param_name'  => 'category',
						'value'       => $category_opts,
						'std'         => '',
						'admin_label' => true,
						'group'       => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Ubicación', 'eventflow-pro' ),
						'param_name' => 'location',
						'value'      => $location_opts,
						'std'        => '',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Organizador', 'eventflow-pro' ),
						'param_name' => 'organizer',
						'value'      => $organizer_opts,
						'std'        => '',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Solo eventos destacados', 'eventflow-pro' ),
						'param_name' => 'featured_only',
						'value'      => array(
							__( 'No', 'eventflow-pro' ) => 'no',
							__( 'Sí', 'eventflow-pro' ) => 'yes',
						),
						'std'        => 'no',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Solo eventos sucediendo ahora (día y hora actual)', 'eventflow-pro' ),
						'param_name' => 'happening_now',
						'value'      => array(
							__( 'No', 'eventflow-pro' ) => 'no',
							__( 'Sí', 'eventflow-pro' ) => 'yes',
						),
						'std'        => 'no',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Solo eventos pasados (mes anterior atrás)', 'eventflow-pro' ),
						'param_name' => 'past_only',
						'value'      => array(
							__( 'No', 'eventflow-pro' ) => 'no',
							__( 'Sí', 'eventflow-pro' ) => 'yes',
						),
						'std'        => 'no',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Ocultar eventos pasados', 'eventflow-pro' ),
						'param_name' => 'hide_past',
						'value'      => array(
							__( 'No', 'eventflow-pro' ) => 'no',
							__( 'Sí', 'eventflow-pro' ) => 'yes',
						),
						'std'        => 'no',
						'group'      => __( 'Filtros', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Ordenar eventos por', 'eventflow-pro' ),
						'param_name' => 'orderby',
						'value'      => array(
							__( 'Fecha/hora de inicio', 'eventflow-pro' ) => 'start_ts',
							__( 'Fecha/hora de fin', 'eventflow-pro' )    => 'end_ts',
						),
						'std'        => 'start_ts',
						'group'      => __( 'Orden y Acceso', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Dirección de orden', 'eventflow-pro' ),
						'param_name' => 'order',
						'value'      => array(
							__( 'Ascendente (Próximos primero)', 'eventflow-pro' )     => 'ASC',
							__( 'Descendente (Más recientes primero)', 'eventflow-pro' ) => 'DESC',
						),
						'std'        => 'ASC',
						'group'      => __( 'Orden y Acceso', 'eventflow-pro' ),
					),
					array(
						'type'       => 'textfield',
						'heading'    => __( 'Mes fijo (1-12, opcional)', 'eventflow-pro' ),
						'param_name' => 'month',
						'value'      => '',
						'group'      => __( 'Orden y Acceso', 'eventflow-pro' ),
					),
					array(
						'type'       => 'textfield',
						'heading'    => __( 'Año fijo (ej. 2026, opcional)', 'eventflow-pro' ),
						'param_name' => 'year',
						'value'      => '',
						'group'      => __( 'Orden y Acceso', 'eventflow-pro' ),
					),
					array(
						'type'        => 'textfield',
						'heading'     => __( 'IDs de eventos a excluir (separados por coma)', 'eventflow-pro' ),
						'param_name'  => 'exclude_ids',
						'value'       => '',
						'description' => __( 'Ejemplo: 12,45,89', 'eventflow-pro' ),
						'group'       => __( 'Orden y Acceso', 'eventflow-pro' ),
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Solo usuarios conectados', 'eventflow-pro' ),
						'param_name' => 'members_only',
						'value'      => array(
							__( 'No', 'eventflow-pro' ) => 'no',
							__( 'Sí', 'eventflow-pro' ) => 'yes',
						),
						'std'        => 'no',
						'group'      => __( 'Orden y Acceso', 'eventflow-pro' ),
					),
				),
			)
		);

		// 2. Dynamic Event Counts Element ([eventflow_data]).
		vc_map(
			array(
				'name'        => __( 'EventFlow Pro — Contadores', 'eventflow-pro' ),
				'base'        => 'eventflow_data',
				'description' => __( 'Muestra estadísticas dinámicas de eventos, RSVPs o tickets en tiempo real.', 'eventflow-pro' ),
				'category'    => __( 'EventFlow Pro', 'eventflow-pro' ),
				'icon'        => 'dashicons-chart-bar',
				'params'      => array(
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Tipo de contador', 'eventflow-pro' ),
						'param_name'  => 'type',
						'value'       => array(
							__( 'Próximos eventos', 'eventflow-pro' )       => 'upcoming_count',
							__( 'Total de eventos', 'eventflow-pro' )       => 'total_events',
							__( 'Eventos pasados', 'eventflow-pro' )        => 'past_count',
							__( 'Eventos destacados', 'eventflow-pro' )     => 'featured_count',
							__( 'Eventos por categoría', 'eventflow-pro' )  => 'category_count',
							__( 'Asistentes RSVP', 'eventflow-pro' )        => 'rsvp_count',
							__( 'Tickets activos', 'eventflow-pro' )        => 'tickets_count',
						),
						'std'         => 'upcoming_count',
						'admin_label' => true,
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Categoría (opcional)', 'eventflow-pro' ),
						'param_name' => 'category',
						'value'      => $category_opts,
						'std'        => '',
					),
				),
			)
		);

		// 3. Frontend Event Submission Element ([eventflow_submit_event]).
		vc_map(
			array(
				'name'        => __( 'EventFlow Pro — Enviar Evento', 'eventflow-pro' ),
				'base'        => 'eventflow_submit_event',
				'description' => __( 'Formulario frontend para envío de eventos por usuarios (Action User).', 'eventflow-pro' ),
				'category'    => __( 'EventFlow Pro', 'eventflow-pro' ),
				'icon'        => 'dashicons-plus-alt',
				'params'      => array(
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Requerir inicio de sesión', 'eventflow-pro' ),
						'param_name' => 'require_login',
						'value'      => array(
							__( 'Sí', 'eventflow-pro' ) => 'yes',
							__( 'No', 'eventflow-pro' ) => 'no',
						),
						'std'        => 'yes',
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Publicar automáticamente (sin moderación)', 'eventflow-pro' ),
						'param_name' => 'auto_publish',
						'value'      => array(
							__( 'No (enviar a revisión)', 'eventflow-pro' ) => 'no',
							__( 'Sí', 'eventflow-pro' )                     => 'yes',
						),
						'std'        => 'no',
					),
				),
			)
		);
	}

	/**
	 * Build a WPBakery dropdown associative array (Label => slug) for a taxonomy.
	 *
	 * @return array<string, string>
	 */
	private function get_taxonomy_dropdown( string $taxonomy, string $all_label ): array {
		$options = array( $all_label => '' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return $options;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);

		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ $term->name ] = $term->slug;
			}
		}

		return $options;
	}
}
