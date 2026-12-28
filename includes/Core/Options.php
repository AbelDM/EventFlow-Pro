<?php
/**
 * Centralized Options & Settings Repository for EventFlow Pro.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Options {

	public const SETTINGS_OPTION     = 'efp_settings';
	public const MODULES_OPTION      = 'efp_modules';
	public const DESIGNER_OPTION     = 'efp_card_designer';
	public const TRANSLATIONS_OPTION = 'efp_translations';
	public const UPDATER_OPTION      = 'efp_updater_settings';

	/**
	 * In-memory cache to avoid redundant get_option() lookups per request.
	 *
	 * @var array<string, mixed>
	 */
	private array $cache = array();

	/**
	 * Seed default options on initial installation.
	 */
	public function seed_defaults(): void {
		if ( false === get_option( self::SETTINGS_OPTION, false ) ) {
			add_option( self::SETTINGS_OPTION, self::default_settings(), '', false );
		}

		if ( false === get_option( self::MODULES_OPTION, false ) ) {
			add_option( self::MODULES_OPTION, self::default_modules(), '', false );
		}

		if ( false === get_option( self::DESIGNER_OPTION, false ) ) {
			add_option( self::DESIGNER_OPTION, self::default_designer(), '', false );
		}

		if ( false === get_option( self::UPDATER_OPTION, false ) ) {
			add_option( self::UPDATER_OPTION, self::default_updater_settings(), '', false );
		}
	}

	/**
	 * Default general settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'primary_color'            => '#2563eb',
			'secondary_color'          => '#0f172a',
			'accent_gradient_start'    => '#2563eb',
			'accent_gradient_end'      => '#7c3aed',
			'default_interaction'      => 'accordion', // accordion | modal | single | external
			'default_timezone'         => wp_timezone_string(),
			'show_local_timezone_btn'  => true,
			'auto_local_timezone'      => true,
			'show_event_duration'      => true,
			'show_category_icons'          => true,
			'hide_single_event_title'      => false,
			'single_layout'                => 'two_columns', // two_columns | modern_card | minimal
			'single_max_width'             => 1040,
			'single_show_hero'             => true,
			'single_show_sidebar'          => true,
			'single_show_share_buttons'    => true,
			'single_back_to_calendar_url'  => '',
			'single_enable_comments'       => false,
			'single_show_related'          => true,
			'list_show_featured_image'     => true,
			'list_card_bg_color'           => '#ffffff',
			'list_apply_event_color_bg'    => true,
			'org_sponsor_logo_size'        => 64,
			'livenow_bg_color'             => '#0f172a',
			'livenow_title_text'           => 'Eventos sucediendo ahora',
			'default_reg_btn_text'         => 'REGISTRARSE AQUÍ',
			'default_reg_helper_text'      => 'Para participar en este evento es necesario que se registre con sus datos.',
			'default_reg_shortcode'        => '',
			// Configurable Typography (color, size in px, weight)
			'typo_filters_color'           => '',
			'typo_filters_size'            => 13,
			'typo_filters_weight'          => '600',
			'typo_list_title_color'        => '',
			'typo_list_title_size'         => 17,
			'typo_list_title_weight'       => '700',
			'typo_list_meta_color'         => '',
			'typo_list_meta_size'          => 13,
			'typo_list_meta_weight'        => '500',
			'typo_btn_color'               => '',
			'typo_btn_size'                => 13,
			'typo_btn_weight'              => '600',
			'typo_popup_title_color'       => '',
			'typo_popup_title_size'        => 22,
			'typo_popup_title_weight'      => '700',
			'typo_popup_heading_color'     => '',
			'typo_popup_heading_size'      => 15,
			'typo_popup_heading_weight'    => '700',
			'typo_popup_body_color'        => '',
			'typo_popup_body_size'         => 14,
			'typo_popup_body_weight'       => '400',
			'reg_btn_bg_color'             => '#2563eb',
			'reg_btn_text_color'           => '#ffffff',
			'reg_btn_font_size'            => 14,
			'reg_btn_font_weight'          => '700',
			'filter_show_search'           => true,
			'filter_show_category'         => true,
			'filter_show_location'         => true,
			'filter_show_organizer'        => true,
			'filter_show_price'            => true,
			'filter_show_time_scope'       => true,
			'filter_show_orderby'          => true,
			'filter_show_color_pills'      => true,
			'date_format'                  => 'd/m/Y',
			'time_format'              => 'h:i a',
			'map_provider'             => 'osm', // osm | google
			'google_maps_api_key'      => '',
			'google_maps_lang'         => 'es',
			'zoom_account_id'          => '',
			'zoom_client_id'           => '',
			'zoom_client_secret'       => '',
			'jitsi_domain'             => 'meet.jit.si',
			'enable_schema_jsonld'     => true,
			'auto_cleanup_past_days'   => 0,
			'webhooks_enabled'         => false,
			'webhook_urls'             => '',
			'webhook_secret'           => '',
			'webhook_triggers'         => array( 'event_published', 'event_updated', 'rsvp_confirmed', 'ticket_created', 'checkin_completed' ),
			'custom_css'               => '',
			'active_language_slot'     => 'L1',
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Default module activation states.
	 *
	 * @return array<string, bool>
	 */
	public static function default_modules(): array {
		return array(
			// Views
			'view_fullcal'        => true,
			'view_weekly'         => true,
			'view_daily'          => true,
			'view_yearly'         => false,
			'view_tile'           => true,
			'view_lists_ext'      => true,
			'view_slider'         => false,
			'view_map'            => true,
			// Ticketing & Bookings
			'tickets_wc'          => false,
			'bookings_slots'      => false,
			'dynamic_pricing'     => false,
			'pdfer_qr'            => false,
			'checkins'            => true,
			// RSVP & Community
			'rsvp'                => true,
			'rsvp_waitlist'       => true,
			'rsvp_invitees'       => false,
			'rsvp_points'         => false,
			'action_user'         => false,
			'polls'               => false,
			// Content & Productivity
			'speakers_schedule'   => true,
			'photos_plus'         => true,
			'filters_plus'        => true,
			'countdown'           => true,
			'quickly'             => true,
			// AI
			'ai_assist'           => true,
		);
	}

	/**
	 * Default EventTop & EventCard designer blocks order and visibility.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function default_designer(): array {
		return array(
			'eventtop'  => array(
				array( 'id' => 'event_thumb', 'label' => 'Miniatura destacada (primero)', 'enabled' => true ),
				array( 'id' => 'date_badge', 'label' => 'Fecha destacada', 'enabled' => true ),
				array( 'id' => 'title', 'label' => 'Título y subtítulo', 'enabled' => true ),
				array( 'id' => 'status_pill', 'label' => 'Estado (Programado/Live/Cancelado)', 'enabled' => true ),
				array( 'id' => 'time_meta', 'label' => 'Horario, duración y zona horaria', 'enabled' => true ),
				array( 'id' => 'location_meta', 'label' => 'Ubicación / Modalidad virtual', 'enabled' => true ),
				array( 'id' => 'categories', 'label' => 'Categorías con color e ícono', 'enabled' => true ),
			),
			'eventcard' => array(
				array( 'id' => 'featured_image', 'label' => 'Imagen destacada', 'enabled' => true ),
				array( 'id' => 'description', 'label' => 'Descripción completa', 'enabled' => true ),
				array( 'id' => 'datetime_tz', 'label' => 'Fecha, duración, hora Check-in y zona local', 'enabled' => true ),
				array( 'id' => 'virtual_access', 'label' => 'Acceso evento virtual (Zoom/Jitsi)', 'enabled' => true ),
				array( 'id' => 'location_map', 'label' => 'Ubicación, teléfono y mapa ampliable', 'enabled' => true ),
				array( 'id' => 'organizer', 'label' => 'Organizadores (con teléfono clicable)', 'enabled' => true ),
				array( 'id' => 'vendors', 'label' => 'Proveedores / Sponsors (Vendors)', 'enabled' => true ),
				array( 'id' => 'event_types', 'label' => 'Etiquetas de categorías en EventCard', 'enabled' => true ),
				array( 'id' => 'custom_meta', 'label' => 'Campos personalizados y archivos adjuntos', 'enabled' => true ),
				array( 'id' => 'highlights_health', 'label' => 'Highlights y protocolos', 'enabled' => true ),
				array( 'id' => 'speakers_schedule', 'label' => 'Ponentes y agenda', 'enabled' => true ),
				array( 'id' => 'tickets_rsvp', 'label' => 'Tickets / Reservas / RSVP', 'enabled' => true ),
				array( 'id' => 'faqs', 'label' => 'Preguntas frecuentes (FAQs)', 'enabled' => true ),
				array( 'id' => 'gallery', 'label' => 'Galería de fotos', 'enabled' => true ),
				array( 'id' => 'calendar_export', 'label' => 'Exportar ICS / Google Calendar', 'enabled' => true ),
				array( 'id' => 'related_events', 'label' => 'Eventos relacionados', 'enabled' => true ),
			),
		);
	}

	/**
	 * Default GitHub Updater settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_updater_settings(): array {
		return array(
			'info_url'      => EFP_DEFAULT_UPDATE_INFO_URL,
			'cache_hours'   => 12,
			'auto_check'    => true,
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( ! isset( $this->cache[ self::SETTINGS_OPTION ] ) ) {
			$stored                                  = get_option( self::SETTINGS_OPTION, array() );
			$this->cache[ self::SETTINGS_OPTION ]    = wp_parse_args(
				is_array( $stored ) ? $stored : array(),
				self::default_settings()
			);
		}

		return $this->cache[ self::SETTINGS_OPTION ];
	}

	/**
	 * Get a single setting key.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if key does not exist.
	 * @return mixed
	 */
	public function get( string $key, mixed $default = null ): mixed {
		$all = $this->all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Persist updated settings.
	 *
	 * @param array<string, mixed> $values New setting values to merge.
	 */
	public function update( array $values ): bool {
		$merged = array_merge( $this->all(), $values );
		$this->cache[ self::SETTINGS_OPTION ] = $merged;

		return update_option( self::SETTINGS_OPTION, $merged, false );
	}

	/**
	 * Retrieve module activation states merged with defaults.
	 *
	 * @return array<string, bool>
	 */
	public function get_modules(): array {
		if ( ! isset( $this->cache[ self::MODULES_OPTION ] ) ) {
			$stored = get_option( self::MODULES_OPTION, array() );
			$merged = wp_parse_args(
				is_array( $stored ) ? $stored : array(),
				self::default_modules()
			);
			$this->cache[ self::MODULES_OPTION ] = array_map( 'boolval', $merged );
		}

		return $this->cache[ self::MODULES_OPTION ];
	}

	/**
	 * Check whether a specific module is enabled.
	 *
	 * @param string $module_id Module identifier.
	 */
	public function is_module_enabled( string $module_id ): bool {
		$modules = $this->get_modules();

		return ! empty( $modules[ $module_id ] );
	}

	/**
	 * Toggle a module on or off.
	 *
	 * @param string $module_id Module identifier.
	 * @param bool   $enabled   New state.
	 */
	public function set_module_enabled( string $module_id, bool $enabled ): bool {
		$modules               = $this->get_modules();
		$modules[ $module_id ] = $enabled;
		$this->cache[ self::MODULES_OPTION ] = $modules;

		return update_option( self::MODULES_OPTION, $modules, false );
	}

	/**
	 * Get GitHub updater configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function get_updater_settings(): array {
		if ( ! isset( $this->cache[ self::UPDATER_OPTION ] ) ) {
			$stored = get_option( self::UPDATER_OPTION, array() );
			$this->cache[ self::UPDATER_OPTION ] = wp_parse_args(
				is_array( $stored ) ? $stored : array(),
				self::default_updater_settings()
			);
		}

		return $this->cache[ self::UPDATER_OPTION ];
	}

	/**
	 * Update GitHub updater configuration.
	 *
	 * @param array<string, mixed> $values New updater values.
	 */
	public function update_updater_settings( array $values ): bool {
		$merged = array_merge( $this->get_updater_settings(), $values );
		$this->cache[ self::UPDATER_OPTION ] = $merged;

		return update_option( self::UPDATER_OPTION, $merged, false );
	}

	/**
	 * Flush in-memory cache.
	 */
	public function flush_cache(): void {
		$this->cache = array();
	}
}
