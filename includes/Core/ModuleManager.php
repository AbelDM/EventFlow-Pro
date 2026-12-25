<?php
/**
 * Dynamic Module Loader & Registry for EventFlow Pro.
 *
 * Manages the catalog of built-in addons, dependency checks, enable/disable state,
 * and lazy booting so disabled modules have zero runtime overhead.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ModuleManager {

	private Options $options;

	/**
	 * Loaded and booted module instances keyed by module ID.
	 *
	 * @var array<string, ModuleInterface>
	 */
	private array $loaded = array();

	/**
	 * @param Options $options Options repository.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
		add_action( 'wp_ajax_efp_toggle_module', array( $this, 'ajax_toggle_module' ) );
	}

	/**
	 * Full catalog of EventFlow Pro modular addons.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_catalog(): array {
		return array(
			// --- VISTAS AVANZADAS ---
			'view_fullcal'      => array(
				'name'         => __( 'FullCal (Cuadrícula Mensual)', 'eventflow-pro' ),
				'description'  => __( 'Cuadrícula mensual interactiva minimalista con vista rápida de eventos por día.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\FullCalModule',
				'dependencies' => array(),
			),
			'view_daily'        => array(
				'name'         => __( 'Daily View (Vista Diaria)', 'eventflow-pro' ),
				'description'  => __( 'Franja horizontal interactiva por día con navegación rápida y filtro diario.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\DailyViewModule',
				'dependencies' => array(),
			),
			'view_weekly'       => array(
				'name'         => __( 'Weekly View (Vista Semanal)', 'eventflow-pro' ),
				'description'  => __( 'Cuadrícula semanal responsiva con pestañas codificadas por color de categoría.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\WeeklyViewModule',
				'dependencies' => array(),
			),
			'view_yearly'       => array(
				'name'         => __( 'Yearly View (Vista Anual)', 'eventflow-pro' ),
				'description'  => __( 'Resumen anual con los 12 meses clicables e indicadores de actividad.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\YearlyViewModule',
				'dependencies' => array(),
			),
			'view_tile'         => array(
				'name'         => __( 'Tile / Grid View', 'eventflow-pro' ),
				'description'  => __( 'Tarjetas visuales en cuadrícula moderna con imagen de fondo y degradados.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\TileViewModule',
				'dependencies' => array(),
			),
			'view_lists_ext'    => array(
				'name'         => __( 'Event Lists Extended', 'eventflow-pro' ),
				'description'  => __( 'Listados extendidos con ordenamiento avanzado y filtros de eventos pasados/futuros.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\ListsExtModule',
				'dependencies' => array(),
			),
			'view_slider'       => array(
				'name'         => __( 'Event Slider', 'eventflow-pro' ),
				'description'  => __( 'Carrusel táctil y responsivo para destacar eventos en portadas.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\SliderViewModule',
				'dependencies' => array(),
			),
			'view_map'          => array(
				'name'         => __( 'Events Map (OSM / Google Maps)', 'eventflow-pro' ),
				'description'  => __( 'Mapa interactivo con Leaflet.js + OpenStreetMap (o Google Maps opcional) y clusters numéricos.', 'eventflow-pro' ),
				'category'     => 'views',
				'class'        => '\\EventFlowPro\\Modules\\Views\\MapViewModule',
				'dependencies' => array(),
			),

			// --- TICKETING, RESERVAS Y CHECK-IN ---
			'tickets_wc'        => array(
				'name'         => __( 'Event Tickets (WooCommerce)', 'eventflow-pro' ),
				'description'  => __( 'Venta de entradas integrada con WooCommerce, control de stock y variaciones.', 'eventflow-pro' ),
				'category'     => 'ticketing',
				'class'        => '\\EventFlowPro\\Modules\\Ticketing\\TicketsModule',
				'dependencies' => array( 'plugin:woocommerce' ),
			),
			'bookings_slots'    => array(
				'name'         => __( 'Bookings (Time-Slots)', 'eventflow-pro' ),
				'description'  => __( 'Reservas por franjas horarias con control de capacidad por bloque.', 'eventflow-pro' ),
				'category'     => 'ticketing',
				'class'        => '\\EventFlowPro\\Modules\\Ticketing\\BookingsModule',
				'dependencies' => array(),
			),
			'dynamic_pricing'   => array(
				'name'         => __( 'Dynamic Pricing', 'eventflow-pro' ),
				'description'  => __( 'Precios dinámicos por fecha (Early Bird) o por rol/membresía de usuario.', 'eventflow-pro' ),
				'category'     => 'ticketing',
				'class'        => '\\EventFlowPro\\Modules\\Ticketing\\DynamicPricingModule',
				'dependencies' => array( 'module:tickets_wc' ),
			),
			'seat_map'          => array(
				'name'         => __( 'Seat Map (Mapa de Asientos)', 'eventflow-pro' ),
				'description'  => __( 'Editor visual y selector interactivo de asientos en el frontend con reserva temporal.', 'eventflow-pro' ),
				'category'     => 'ticketing',
				'class'        => '\\EventFlowPro\\Modules\\Ticketing\\SeatMapModule',
				'dependencies' => array(),
			),
			'pdfer_qr'          => array(
				'name'         => __( 'PDFer & QR Code Tickets', 'eventflow-pro' ),
				'description'  => __( 'Generación de entradas PDF con código QR único y envío automático por correo.', 'eventflow-pro' ),
				'category'     => 'ticketing',
				'class'        => '\\EventFlowPro\\Modules\\Ticketing\\PdferQrModule',
				'dependencies' => array(),
			),
			'checkins'          => array(
				'name'         => __( 'Check-ins App & Escáner QR', 'eventflow-pro' ),
				'description'  => __( 'Panel móvil y escáner QR en tiempo real para registrar la asistencia en puerta.', 'eventflow-pro' ),
				'category'     => 'ticketing',
				'class'        => '\\EventFlowPro\\Modules\\Ticketing\\CheckinsModule',
				'dependencies' => array(),
			),

			// --- RSVP Y COMUNIDAD ---
			'rsvp'              => array(
				'name'         => __( 'RSVP Events', 'eventflow-pro' ),
				'description'  => __( 'Confirmación gratuita de asistencia (nombre, email, cupos) y gestión en backend.', 'eventflow-pro' ),
				'category'     => 'rsvp',
				'class'        => '\\EventFlowPro\\Modules\\RSVP\\RsvpModule',
				'dependencies' => array(),
			),
			'rsvp_waitlist'     => array(
				'name'         => __( 'RSVP Waitlist (Lista de Espera)', 'eventflow-pro' ),
				'description'  => __( 'Lista de espera automática cuando se alcanza el aforo máximo con notificación.', 'eventflow-pro' ),
				'category'     => 'rsvp',
				'class'        => '\\EventFlowPro\\Modules\\RSVP\\WaitlistModule',
				'dependencies' => array( 'module:rsvp' ),
			),
			'rsvp_invitees'     => array(
				'name'         => __( 'RSVP Invitees', 'eventflow-pro' ),
				'description'  => __( 'Gestión de listas de invitados privados y enlaces de invitación personalizados.', 'eventflow-pro' ),
				'category'     => 'rsvp',
				'class'        => '\\EventFlowPro\\Modules\\RSVP\\InviteesModule',
				'dependencies' => array( 'module:rsvp' ),
			),
			'rsvp_points'       => array(
				'name'         => __( 'RSVP Points & Recompensas', 'eventflow-pro' ),
				'description'  => __( 'Sistema de puntos acumulados por confirmación y asistencia verificada.', 'eventflow-pro' ),
				'category'     => 'rsvp',
				'class'        => '\\EventFlowPro\\Modules\\RSVP\\PointsModule',
				'dependencies' => array( 'module:rsvp' ),
			),
			'action_user'       => array(
				'name'         => __( 'Action User (Envío Frontend)', 'eventflow-pro' ),
				'description'  => __( 'Formulario frontend para envío de eventos por usuarios con moderación y permisos por rol.', 'eventflow-pro' ),
				'category'     => 'community',
				'class'        => '\\EventFlowPro\\Modules\\Community\\ActionUserModule',
				'dependencies' => array(),
			),
			'wishlist'          => array(
				'name'         => __( 'Event Wishlist (Favoritos)', 'eventflow-pro' ),
				'description'  => __( 'Permite a los usuarios guardar sus eventos favoritos y consultarlos desde su perfil.', 'eventflow-pro' ),
				'category'     => 'community',
				'class'        => '\\EventFlowPro\\Modules\\Community\\WishlistModule',
				'dependencies' => array(),
			),
			'polls'             => array(
				'name'         => __( 'Event Polls (Encuestas)', 'eventflow-pro' ),
				'description'  => __( 'Encuestas interactivas en tiempo real integradas dentro de la tarjeta del evento.', 'eventflow-pro' ),
				'category'     => 'community',
				'class'        => '\\EventFlowPro\\Modules\\Community\\PollsModule',
				'dependencies' => array(),
			),

			// --- CONTENIDO Y PRODUCTIVIDAD ---
			'speakers_schedule' => array(
				'name'         => __( 'Speakers & Schedule', 'eventflow-pro' ),
				'description'  => __( 'Perfiles de ponentes con biografías clicables y agenda estructurada por horarios.', 'eventflow-pro' ),
				'category'     => 'content',
				'class'        => '\\EventFlowPro\\Modules\\Content\\SpeakersScheduleModule',
				'dependencies' => array(),
			),
			'photos_plus'       => array(
				'name'         => __( 'Event Photos Plus', 'eventflow-pro' ),
				'description'  => __( 'Galerías fotográficas optimizadas con visor lightbox nativo.', 'eventflow-pro' ),
				'category'     => 'content',
				'class'        => '\\EventFlowPro\\Modules\\Content\\PhotosPlusModule',
				'dependencies' => array(),
			),
			'filters_plus'      => array(
				'name'         => __( 'Filters Plus & Búsqueda AJAX', 'eventflow-pro' ),
				'description'  => __( 'Buscador en tiempo real y filtros combinables por categoría, ubicación, organizador, fecha y precio.', 'eventflow-pro' ),
				'category'     => 'content',
				'class'        => '\\EventFlowPro\\Modules\\Content\\FiltersPlusModule',
				'dependencies' => array(),
			),
			'countdown'         => array(
				'name'         => __( 'Event Countdown', 'eventflow-pro' ),
				'description'  => __( 'Temporizador en cuenta regresiva en tiempo real para próximos eventos.', 'eventflow-pro' ),
				'category'     => 'content',
				'class'        => '\\EventFlowPro\\Modules\\Content\\CountdownModule',
				'dependencies' => array(),
			),
			'quickly'           => array(
				'name'         => __( 'Quickly Editor', 'eventflow-pro' ),
				'description'  => __( 'Modal en la barra superior de WordPress para crear o editar eventos sin recargar.', 'eventflow-pro' ),
				'category'     => 'content',
				'class'        => '\\EventFlowPro\\Modules\\Content\\QuicklyModule',
				'dependencies' => array(),
			),

			// --- INTELIGENCIA ARTIFICIAL ---
			'ai_assist'         => array(
				'name'         => __( 'AI Assist (Redacción IA)', 'eventflow-pro' ),
				'description'  => __( 'Asistente IA opcional (OpenAI / APIs compatibles) para títulos, descripciones y copy social.', 'eventflow-pro' ),
				'category'     => 'ai',
				'class'        => '\\EventFlowPro\\Modules\\AI\\AiAssistModule',
				'dependencies' => array(),
			),
		);
	}

	/**
	 * Category labels for grouping modules in the admin UI.
	 *
	 * @return array<string, string>
	 */
	public function get_categories(): array {
		return array(
			'views'     => __( 'Vistas Avanzadas de Calendario', 'eventflow-pro' ),
			'ticketing' => __( 'Tickets, Reservas y Check-in', 'eventflow-pro' ),
			'rsvp'      => __( 'Sistema RSVP y Asistencia', 'eventflow-pro' ),
			'community' => __( 'Comunidad e Interacción', 'eventflow-pro' ),
			'content'   => __( 'Contenido y Productividad', 'eventflow-pro' ),
			'ai'        => __( 'Inteligencia Artificial', 'eventflow-pro' ),
		);
	}

	/**
	 * Boot every active module whose dependencies are satisfied and implementation exists.
	 */
	public function boot_active_modules(): void {
		$catalog = $this->get_catalog();
		$plugin  = Plugin::instance();

		foreach ( $catalog as $module_id => $meta ) {
			if ( ! $this->is_enabled( $module_id ) ) {
				continue;
			}

			if ( ! empty( $this->get_missing_dependencies( $module_id ) ) ) {
				continue;
			}

			$class = (string) ( $meta['class'] ?? '' );
			if ( '' === $class || ! class_exists( $class ) ) {
				continue;
			}

			$instance = new $class( $plugin, $this->options );
			if ( $instance instanceof ModuleInterface ) {
				$instance->boot();
				$this->loaded[ $module_id ] = $instance;
			}
		}
	}

	/**
	 * Check whether a module is enabled in settings.
	 *
	 * @param string $module_id Module identifier.
	 */
	public function is_enabled( string $module_id ): bool {
		return $this->options->is_module_enabled( $module_id );
	}

	/**
	 * Check whether a module is actively booted in the current request.
	 *
	 * @param string $module_id Module identifier.
	 */
	public function is_loaded( string $module_id ): bool {
		return isset( $this->loaded[ $module_id ] );
	}

	/**
	 * Retrieve a booted module instance by ID.
	 *
	 * @param string $module_id Module identifier.
	 */
	public function get( string $module_id ): ?ModuleInterface {
		return $this->loaded[ $module_id ] ?? null;
	}

	/**
	 * Evaluate unmet dependencies for a given module.
	 *
	 * @param string $module_id Module identifier.
	 * @return array<int, string> Human-readable missing dependency labels.
	 */
	public function get_missing_dependencies( string $module_id ): array {
		$catalog = $this->get_catalog();
		if ( ! isset( $catalog[ $module_id ] ) ) {
			return array();
		}

		$missing = array();
		$deps    = $catalog[ $module_id ]['dependencies'] ?? array();

		foreach ( $deps as $dep ) {
			if ( str_starts_with( $dep, 'plugin:' ) ) {
				$plugin_slug = substr( $dep, 7 );
				if ( 'woocommerce' === $plugin_slug && ! class_exists( 'WooCommerce' ) ) {
					$missing[] = 'WooCommerce';
				}
			} elseif ( str_starts_with( $dep, 'module:' ) ) {
				$req_module = substr( $dep, 7 );
				if ( ! $this->is_enabled( $req_module ) ) {
					$missing[] = (string) ( $catalog[ $req_module ]['name'] ?? $req_module );
				}
			}
		}

		return $missing;
	}

	/**
	 * AJAX handler to toggle a module on/off from the Admin panel.
	 */
	public function ajax_toggle_module(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'efp_manage_modules' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No tienes permisos para administrar módulos.', 'eventflow-pro' ) ),
				403
			);
		}

		$module_id = isset( $_POST['module_id'] ) ? sanitize_key( wp_unslash( $_POST['module_id'] ) ) : '';
		$enabled   = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		$catalog = $this->get_catalog();
		if ( '' === $module_id || ! isset( $catalog[ $module_id ] ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Módulo inválido.', 'eventflow-pro' ) ),
				400
			);
		}

		if ( $enabled ) {
			$missing = $this->get_missing_dependencies( $module_id );
			if ( ! empty( $missing ) ) {
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: Comma-separated list of missing dependencies. */
							__( 'Faltan dependencias requeridas: %s', 'eventflow-pro' ),
							implode( ', ', $missing )
						),
					),
					422
				);
			}
		}

		$this->options->set_module_enabled( $module_id, $enabled );

		wp_send_json_success(
			array(
				'module_id' => $module_id,
				'enabled'   => $enabled,
				'message'   => $enabled
					? __( 'Módulo activado correctamente.', 'eventflow-pro' )
					: __( 'Módulo desactivado correctamente.', 'eventflow-pro' ),
			)
		);
	}
}
