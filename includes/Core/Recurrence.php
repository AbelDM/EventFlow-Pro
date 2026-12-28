<?php
/**
 * Date, Timezone & Recurrence Engine for EventFlow Pro.
 *
 * Handles single-day, multi-day, all-day, month-long, year-long events,
 * recurring schedules (daily, weekly, monthly, yearly, custom dates),
 * timezone conversion, and ICS / Google Calendar export generation.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use EventFlowPro\Plugin;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Recurrence {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register ICS download endpoint and maintenance hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_efp_export_ics', array( $this, 'handle_ics_export' ) );
		add_action( 'admin_post_nopriv_efp_export_ics', array( $this, 'handle_ics_export' ) );
		add_action( 'admin_post_efp_export_csv', array( $this, 'handle_csv_export' ) );
	}

	/**
	 * Resolve a safe DateTimeZone object from an IANA string or WP site timezone.
	 */
	public static function resolve_timezone( string $tz_string ): DateTimeZone {
		$candidate = trim( $tz_string );
		if ( '' === $candidate ) {
			$candidate = wp_timezone_string();
		}

		try {
			return new DateTimeZone( $candidate );
		} catch ( Throwable ) {
			return wp_timezone();
		}
	}

	/**
	 * Expand all event occurrences (base + recurring instances).
	 *
	 * @param int $event_id Event post ID.
	 * @param int $max_instances Safety cap on generated instances.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_instances( int $event_id, int $max_instances = 50 ): array {
		$start_raw = (string) get_post_meta( $event_id, '_efp_start_datetime', true );
		$end_raw   = (string) get_post_meta( $event_id, '_efp_end_datetime', true );
		$tz_name   = (string) get_post_meta( $event_id, '_efp_timezone', true ) ?: wp_timezone_string();
		$duration  = (string) get_post_meta( $event_id, '_efp_duration_mode', true ) ?: 'standard';
		$repeat    = (string) get_post_meta( $event_id, '_efp_repeat_type', true ) ?: 'none';
		$every     = max( 1, (int) get_post_meta( $event_id, '_efp_repeat_every', true ) );
		$count     = max( 1, min( $max_instances, (int) get_post_meta( $event_id, '_efp_repeat_count', true ) ?: 1 ) );
		$until_raw = (string) get_post_meta( $event_id, '_efp_repeat_until', true );
		$custom    = get_post_meta( $event_id, '_efp_repeat_custom_dates', true );

		if ( '' === $start_raw ) {
			return array();
		}

		$tz = self::resolve_timezone( $tz_name );

		try {
			$start = new DateTimeImmutable( $start_raw, $tz );
		} catch ( Throwable ) {
			return array();
		}

		try {
			$end = '' !== $end_raw ? new DateTimeImmutable( $end_raw, $tz ) : $start->modify( '+1 hour' );
		} catch ( Throwable ) {
			$end = $start->modify( '+1 hour' );
		}

		if ( $end < $start ) {
			$end = $start->modify( '+1 hour' );
		}

		// Adjust start/end boundaries for all_day, month_long, or year_long modes.
		if ( 'all_day' === $duration ) {
			$start = $start->setTime( 0, 0, 0 );
			$end   = $end->setTime( 23, 59, 59 );
		} elseif ( 'month_long' === $duration ) {
			$start = $start->modify( 'first day of this month' )->setTime( 0, 0, 0 );
			$end   = $start->modify( 'last day of this month' )->setTime( 23, 59, 59 );
		} elseif ( 'year_long' === $duration ) {
			$start = $start->setDate( (int) $start->format( 'Y' ), 1, 1 )->setTime( 0, 0, 0 );
			$end   = $start->setDate( (int) $start->format( 'Y' ), 12, 31 )->setTime( 23, 59, 59 );
		}

		$span_seconds = max( 0, $end->getTimestamp() - $start->getTimestamp() );
		$instances    = array();

		$instances[] = self::format_instance( 0, $start, $end, $tz->getName(), $duration );

		if ( 'none' === $repeat ) {
			return $instances;
		}

		if ( 'custom' === $repeat ) {
			$dates = is_array( $custom ) ? $custom : array_filter( array_map( 'trim', explode( ',', (string) $custom ) ) );
			$index = 1;
			foreach ( $dates as $date_str ) {
				if ( $index >= $max_instances ) {
					break;
				}
				try {
					$c_start     = new DateTimeImmutable( (string) $date_str, $tz );
					$c_end       = $c_start->modify( '+' . $span_seconds . ' seconds' );
					$instances[] = self::format_instance( $index, $c_start, $c_end, $tz->getName(), $duration );
					++$index;
				} catch ( Throwable ) {
					continue;
				}
			}
			return $instances;
		}

		$until = null;
		if ( '' !== $until_raw ) {
			try {
				$until = ( new DateTimeImmutable( $until_raw, $tz ) )->setTime( 23, 59, 59 );
			} catch ( Throwable ) {
				$until = null;
			}
		}

		$interval_spec = match ( $repeat ) {
			'daily'   => "P{$every}D",
			'weekly'  => "P{$every}W",
			'monthly' => "P{$every}M",
			'yearly'  => "P{$every}Y",
			default   => null,
		};

		if ( null === $interval_spec ) {
			return $instances;
		}

		$step    = new DateInterval( $interval_spec );
		$current = $start;

		for ( $i = 1; $i < $count; $i++ ) {
			$current = $current->add( $step );
			if ( null !== $until && $current > $until ) {
				break;
			}
			$cur_end     = $current->modify( '+' . $span_seconds . ' seconds' );
			$instances[] = self::format_instance( $i, $current, $cur_end, $tz->getName(), $duration );
		}

		return $instances;
	}

	/**
	 * Build normalized instance payload.
	 *
	 * @return array<string, mixed>
	 */
	private static function format_instance( int $index, DateTimeImmutable $start, DateTimeImmutable $end, string $tz_name, string $duration ): array {
		$start_dmy  = $start->format( 'd/m/Y' );
		$end_dmy    = $end->format( 'd/m/Y' );
		$start_ampm = self::format_dt_ampm( $start );
		$end_ampm   = self::format_dt_ampm( $end );

		$inst = array(
			'repeat_interval' => $index,
			'start_ts'        => $start->getTimestamp(),
			'end_ts'          => $end->getTimestamp(),
			'start_iso'       => $start->format( DATE_ATOM ),
			'end_iso'         => $end->format( DATE_ATOM ),
			'start_date'      => $start->format( 'Y-m-d' ),
			'start_date_dmy'  => $start_dmy,
			'start_time'      => $start->format( 'H:i' ),
			'start_time_ampm' => $start_ampm,
			'end_date'        => $end->format( 'Y-m-d' ),
			'end_date_dmy'    => $end_dmy,
			'end_time'        => $end->format( 'H:i' ),
			'end_time_ampm'   => $end_ampm,
			'timezone'        => $tz_name,
			'duration_mode'   => $duration,
		);

		$inst['formatted_range'] = self::format_event_range( $inst );

		return $inst;
	}

	/**
	 * Format a DateTimeImmutable time as 12-hour with lowercase a.m. / p.m. (e.g. 07:00 a.m.).
	 */
	private static function format_dt_ampm( DateTimeImmutable $dt ): string {
		$meridiem = 'am' === $dt->format( 'a' ) ? 'a.m.' : 'p.m.';
		return $dt->format( 'h:i' ) . ' ' . $meridiem;
	}

	/**
	 * Format a timestamp's time as 12-hour with a.m. / p.m.
	 */
	public static function format_time_ampm( int $timestamp, string $tz_name = '' ): string {
		if ( $timestamp <= 0 ) {
			return '';
		}
		$tz = self::resolve_timezone( $tz_name );
		$dt = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $tz );

		return self::format_dt_ampm( $dt );
	}

	/**
	 * Format an event date/time range avoiding duplicate date when start and end fall on the same day.
	 *
	 * @param array<string, mixed> $inst Normalized instance array.
	 */
	public static function format_event_range( array $inst ): string {
		$start_dmy  = (string) ( $inst['start_date_dmy'] ?? $inst['start_date'] ?? '' );
		$end_dmy    = (string) ( $inst['end_date_dmy'] ?? $inst['end_date'] ?? '' );
		$start_ampm = (string) ( $inst['start_time_ampm'] ?? $inst['start_time'] ?? '' );
		$end_ampm   = (string) ( $inst['end_time_ampm'] ?? $inst['end_time'] ?? '' );
		$mode       = (string) ( $inst['duration_mode'] ?? 'standard' );

		if ( 'all_day' === $mode ) {
			if ( '' !== $end_dmy && $end_dmy !== $start_dmy ) {
				return $start_dmy . ' → ' . $end_dmy . ' · ' . __( 'Todo el día', 'eventflow-pro' );
			}
			return $start_dmy . ' · ' . __( 'Todo el día', 'eventflow-pro' );
		}

		if ( '' !== $start_dmy && $start_dmy === $end_dmy ) {
			if ( '' !== $end_ampm && $end_ampm !== $start_ampm ) {
				return $start_dmy . ' · ' . $start_ampm . ' – ' . $end_ampm;
			}
			return $start_dmy . ' · ' . $start_ampm;
		}

		return trim( $start_dmy . ' ' . $start_ampm ) . ' → ' . trim( $end_dmy . ' ' . $end_ampm );
	}

	/**
	 * Format a timestamp in strict Day/Month/Year order with a.m. / p.m. (e.g. 27/12/2026 06:00 p.m.).
	 */
	public static function format_dmy( int $timestamp, string $tz_name = '', bool $with_time = true ): string {
		if ( $timestamp <= 0 ) {
			return '';
		}
		$tz = self::resolve_timezone( $tz_name );
		$dt = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $tz );

		return $with_time ? $dt->format( 'd/m/Y' ) . ' ' . self::format_dt_ampm( $dt ) : $dt->format( 'd/m/Y' );
	}

	/**
	 * Build a Google Calendar "Add Event" link for a specific event occurrence.
	 */
	public static function get_google_calendar_url( int $event_id, int $repeat_interval = 0 ): string {
		$instances = self::get_instances( $event_id, max( 1, $repeat_interval + 1 ) );
		$inst      = $instances[ $repeat_interval ] ?? ( $instances[0] ?? null );
		if ( null === $inst ) {
			return '';
		}

		$start_utc = gmdate( 'Ymd\THis\Z', (int) $inst['start_ts'] );
		$end_utc   = gmdate( 'Ymd\THis\Z', (int) $inst['end_ts'] );
		$location  = '';
		$loc_terms = get_the_terms( $event_id, PostTypes::TAX_LOCATION );
		if ( is_array( $loc_terms ) && ! empty( $loc_terms ) ) {
			$addr     = (string) get_term_meta( $loc_terms[0]->term_id, '_efp_address', true );
			$location = '' !== $addr ? $loc_terms[0]->name . ' - ' . $addr : $loc_terms[0]->name;
		}

		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( html_entity_decode( get_the_title( $event_id ), ENT_QUOTES, 'UTF-8' ) ),
				'dates'    => $start_utc . '/' . $end_utc,
				'details'  => rawurlencode( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $event_id ) ?: get_permalink( $event_id ) ) ),
				'location' => rawurlencode( $location ),
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Build an ICS export download URL for a single event or all events.
	 */
	public static function get_ics_url( int $event_id = 0, int $repeat_interval = 0 ): string {
		return add_query_arg(
			array(
				'action'   => 'efp_export_ics',
				'event_id' => $event_id,
				'ri'       => $repeat_interval,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Stream RFC 5545 .ics calendar file for a single event or full feed.
	 */
	public function handle_ics_export(): void {
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$ri       = isset( $_GET['ri'] ) ? absint( $_GET['ri'] ) : 0;

		$events = array();
		if ( $event_id > 0 ) {
			$post = get_post( $event_id );
			if ( ! $post || PostTypes::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
				wp_die( esc_html__( 'Evento no encontrado.', 'eventflow-pro' ), 404 );
			}
			$events[] = $post;
			$filename = sanitize_file_name( $post->post_name . '.ics' );
		} else {
			$events   = get_posts(
				array(
					'post_type'      => PostTypes::CPT,
					'post_status'    => 'publish',
					'posts_per_page' => 200,
				)
			);
			$filename = 'eventflow-pro-eventos.ics';
		}

		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//EventFlow Pro by Abel Daza//ES',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
		);

		foreach ( $events as $post ) {
			$instances = self::get_instances( $post->ID, max( 1, $ri + 1 ) );
			$inst      = $event_id > 0 ? ( $instances[ $ri ] ?? ( $instances[0] ?? null ) ) : ( $instances[0] ?? null );
			if ( null === $inst ) {
				continue;
			}

			$uid     = 'efp-' . $post->ID . '-' . $inst['repeat_interval'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST );
			$summary = self::escape_ics( html_entity_decode( get_the_title( $post->ID ), ENT_QUOTES, 'UTF-8' ) );
			$desc    = self::escape_ics( wp_strip_all_tags( (string) $post->post_excerpt ?: wp_trim_words( $post->post_content, 40 ) ) );
			$url     = (string) get_permalink( $post->ID );

			$loc_terms = get_the_terms( $post->ID, PostTypes::TAX_LOCATION );
			$location  = '';
			if ( is_array( $loc_terms ) && ! empty( $loc_terms ) ) {
				$addr     = (string) get_term_meta( $loc_terms[0]->term_id, '_efp_address', true );
				$location = self::escape_ics( '' !== $addr ? $loc_terms[0]->name . ', ' . $addr : $loc_terms[0]->name );
			}

			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . $uid;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			$lines[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', (int) $inst['start_ts'] );
			$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', (int) $inst['end_ts'] );
			$lines[] = 'SUMMARY:' . $summary;
			$lines[] = 'DESCRIPTION:' . $desc;
			if ( '' !== $location ) {
				$lines[] = 'LOCATION:' . $location;
			}
			$lines[] = 'URL:' . $url;
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';

		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Export all published events to CSV (admin-only).
	 */
	public function handle_csv_export(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'No tienes permisos para exportar eventos.', 'eventflow-pro' ), 403 );
		}

		check_admin_referer( 'efp_export_csv_nonce' );

		$events = get_posts(
			array(
				'post_type'      => PostTypes::CPT,
				'post_status'    => array( 'publish', 'draft', 'future' ),
				'posts_per_page' => -1,
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="eventflow-pro-events-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}

		// UTF-8 BOM for Excel compatibility.
		fwrite( $output, "\xEF\xBB\xBF" );
		fputcsv( $output, array( 'ID', 'Título', 'Inicio', 'Fin', 'Zona Horaria', 'Estado', 'Modalidad', 'Recurrencia', 'Destacado', 'URL' ) );

		foreach ( $events as $event ) {
			fputcsv(
				$output,
				array(
					$event->ID,
					$event->post_title,
					(string) get_post_meta( $event->ID, '_efp_start_datetime', true ),
					(string) get_post_meta( $event->ID, '_efp_end_datetime', true ),
					(string) get_post_meta( $event->ID, '_efp_timezone', true ),
					(string) get_post_meta( $event->ID, '_efp_event_status', true ) ?: 'scheduled',
					(string) get_post_meta( $event->ID, '_efp_attendance_mode', true ) ?: 'in_person',
					(string) get_post_meta( $event->ID, '_efp_repeat_type', true ) ?: 'none',
					get_post_meta( $event->ID, '_efp_featured', true ) ? 'Sí' : 'No',
					get_permalink( $event->ID ),
				)
			);
		}

		fclose( $output );
		exit;
	}

	/**
	 * Escape special characters per RFC 5545.
	 */
	private static function escape_ics( string $text ): string {
		$text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );
		return trim( $text );
	}
}
