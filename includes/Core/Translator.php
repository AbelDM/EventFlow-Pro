<?php
/**
 * Built-in 3-Language Translator (L1, L2, L3) for EventFlow Pro.
 *
 * Allows translating every visible frontend calendar, EventCard, RSVP,
 * and Ticketing label directly from WP Admin without requiring .po/.mo files.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Translator {

	public const SLOTS = array( 'L1', 'L2', 'L3' );

	/**
	 * Default dictionary of translatable frontend strings.
	 *
	 * @return array<string, string>
	 */
	public static function default_strings(): array {
		return array(
			'no_events'            => 'No hay eventos programados para este período.',
			'load_more'            => 'Cargar más eventos',
			'search_placeholder'   => 'Buscar eventos, lugares u organizadores...',
			'all_categories'       => 'Todas las categorías',
			'all_locations'        => 'Todas las ubicaciones',
			'all_organizers'       => 'Todos los organizadores',
			'view_local_time'      => 'Ver en mi hora local',
			'your_local_time'      => 'Tu hora local:',
			'add_google_calendar'  => 'Añadir a Google Calendar',
			'download_ics'         => 'Descargar ICS',
			'all_day'              => 'Todo el día',
			'featured'             => 'Destacado',
			'status_scheduled'     => 'Programado',
			'status_live_now'      => 'En vivo ahora',
			'status_postponed'     => 'Pospuesto',
			'status_rescheduled'   => 'Reprogramado',
			'status_moved_online'  => 'Movido Online',
			'status_cancelled'     => 'Cancelado',
			'status_finished'      => 'FINALIZADO',
			'view_past_events'     => 'Ver eventos pasados',
			'happening_now'        => 'Sucediendo ahora',
			'virtual_event'        => 'Evento Virtual',
			'hybrid_event'         => 'Evento Híbrido',
			'join_virtual'         => 'Unirse al evento virtual',
			'virtual_locked'       => 'Regístrate o adquiere tu entrada para acceder al enlace virtual.',
			'location_heading'     => 'Ubicación',
			'organizer_heading'    => 'Organizado por',
			'faqs_heading'         => 'Preguntas frecuentes',
			'related_heading'      => 'Eventos relacionados',
			'rsvp_button'          => 'Confirmar asistencia (RSVP)',
			'rsvp_confirmed'       => '¡Asistencia confirmada!',
			'rsvp_waitlist_join'   => 'Unirse a la lista de espera',
			'buy_tickets'          => 'Comprar entradas',
			'sold_out'             => 'Agotado',
			'save_wishlist'        => 'Guardar en favoritos',
			'saved_wishlist'       => 'Guardado en favoritos',
			'speakers_heading'     => 'Ponentes y Agenda',
			'countdown_starts_in'  => 'Comienza en',
			'month_jumper_label'   => 'Ir al mes',
			'today'                => 'Hoy',
		);
	}

	/**
	 * Retrieve all translations for a specific language slot (L1, L2, L3).
	 *
	 * @param string $slot Language slot identifier.
	 * @return array<string, string>
	 */
	public static function get_slot( string $slot = 'L1' ): array {
		$slot = in_array( $slot, self::SLOTS, true ) ? $slot : 'L1';
		$all  = get_option( Options::TRANSLATIONS_OPTION, array() );
		$data = is_array( $all ) && isset( $all[ $slot ] ) && is_array( $all[ $slot ] ) ? $all[ $slot ] : array();

		return wp_parse_args( $data, self::default_strings() );
	}

	/**
	 * Save translations for a given language slot.
	 *
	 * @param string                $slot    Slot ID (L1, L2, L3).
	 * @param array<string, string> $strings Key => translated value map.
	 */
	public static function save_slot( string $slot, array $strings ): bool {
		$slot     = in_array( $slot, self::SLOTS, true ) ? $slot : 'L1';
		$defaults = self::default_strings();
		$clean    = array();

		foreach ( $defaults as $key => $fallback ) {
			$val           = isset( $strings[ $key ] ) ? sanitize_text_field( (string) $strings[ $key ] ) : $fallback;
			$clean[ $key ] = '' !== $val ? $val : $fallback;
		}

		$all = get_option( Options::TRANSLATIONS_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}

		$all[ $slot ] = $clean;

		return update_option( Options::TRANSLATIONS_OPTION, $all, false );
	}

	/**
	 * Translate a single UI key using the requested or globally active language slot.
	 *
	 * @param string      $key      String key.
	 * @param string      $default  Fallback string if key not in catalog.
	 * @param string|null $slot     Optional override slot ('L1'|'L2'|'L3').
	 */
	public static function t( string $key, string $default = '', ?string $slot = null ): string {
		if ( null === $slot ) {
			$settings = get_option( Options::SETTINGS_OPTION, array() );
			$slot     = is_array( $settings ) && ! empty( $settings['active_language_slot'] )
				? (string) $settings['active_language_slot']
				: 'L1';
		}

		$dict = self::get_slot( $slot );

		if ( isset( $dict[ $key ] ) && '' !== $dict[ $key ] ) {
			return $dict[ $key ];
		}

		return '' !== $default ? $default : $key;
	}
}
