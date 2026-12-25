<?php
/**
 * REST API v1 Controller for EventFlow Pro (Namespace: eventflow/v1).
 *
 * Exposes JSON endpoints for mobile apps, headless frontends, and external integrations:
 * - GET  /wp-json/eventflow/v1/events
 * - GET  /wp-json/eventflow/v1/events/{id}
 * - POST /wp-json/eventflow/v1/events
 * - POST /wp-json/eventflow/v1/rsvp
 * - POST /wp-json/eventflow/v1/checkin
 *
 * @package EventFlowPro\API
 */

declare(strict_types=1);

namespace EventFlowPro\API;

use DateTimeImmutable;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Recurrence;
use EventFlowPro\Core\Schema;
use EventFlowPro\Frontend\EventQuery;
use EventFlowPro\Modules\Content\SpeakersScheduleModule;
use EventFlowPro\Plugin;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RestController {

	public const NAMESPACE = 'eventflow/v1';

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/events',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_events' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_event' ),
					'permission_callback' => array( $this, 'can_write_events' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/events/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_single_event' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rsvp',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_rsvp' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/checkin',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'process_checkin' ),
				'permission_callback' => array( $this, 'can_scan_checkins' ),
			)
		);
	}

	/**
	 * Permission callback for authenticated event creation.
	 */
	public function can_write_events(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission callback for check-in scanning via REST API.
	 */
	public function can_scan_checkins(): bool {
		return current_user_can( 'edit_posts' ) || current_user_can( 'efp_scan_checkins' );
	}

	/**
	 * GET /eventflow/v1/events
	 */
	public function get_events( WP_REST_Request $request ): WP_REST_Response {
		$result = EventQuery::query(
			array(
				'month'         => absint( $request->get_param( 'month' ) ?? 0 ),
				'year'          => absint( $request->get_param( 'year' ) ?? 0 ),
				'category'      => sanitize_text_field( (string) ( $request->get_param( 'category' ) ?? '' ) ),
				'location'      => sanitize_text_field( (string) ( $request->get_param( 'location' ) ?? '' ) ),
				'organizer'     => sanitize_text_field( (string) ( $request->get_param( 'organizer' ) ?? '' ) ),
				'search'        => sanitize_text_field( (string) ( $request->get_param( 'search' ) ?? '' ) ),
				'featured_only' => '1' === (string) $request->get_param( 'featured' ),
				'hide_past'     => '1' === (string) $request->get_param( 'hide_past' ),
				'limit'         => max( 1, min( 100, absint( $request->get_param( 'per_page' ) ?? 20 ) ) ),
				'page'          => max( 1, absint( $request->get_param( 'page' ) ?? 1 ) ),
				'order'         => sanitize_text_field( (string) ( $request->get_param( 'order' ) ?? 'ASC' ) ),
			)
		);

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * GET /eventflow/v1/events/{id}
	 */
	public function get_single_event( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id   = absint( $request['id'] );
		$post = get_post( $id );

		if ( ! $post || PostTypes::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'efp_not_found', __( 'Evento no encontrado.', 'eventflow-pro' ), array( 'status' => 404 ) );
		}

		$data             = EventQuery::hydrate( $post );
		$data['speakers'] = SpeakersScheduleModule::get_speakers( $id );
		$data['schedule'] = SpeakersScheduleModule::get_schedule( $id );

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * POST /eventflow/v1/events
	 */
	public function create_event( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$title    = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$content  = wp_kses_post( (string) $request->get_param( 'description' ) );
		$start_dt = sanitize_text_field( (string) $request->get_param( 'start_datetime' ) );
		$end_dt   = sanitize_text_field( (string) $request->get_param( 'end_datetime' ) );
		$tz_name  = sanitize_text_field( (string) ( $request->get_param( 'timezone' ) ?: wp_timezone_string() ) );

		if ( '' === $title || '' === $start_dt ) {
			return new WP_Error( 'efp_invalid_params', __( 'title y start_datetime son obligatorios.', 'eventflow-pro' ), array( 'status' => 400 ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => PostTypes::CPT,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$tz = Recurrence::resolve_timezone( $tz_name );
		try {
			$start_ts = ( new DateTimeImmutable( $start_dt, $tz ) )->getTimestamp();
		} catch ( Throwable ) {
			$start_ts = time();
		}
		try {
			$end_ts = '' !== $end_dt ? ( new DateTimeImmutable( $end_dt, $tz ) )->getTimestamp() : $start_ts + HOUR_IN_SECONDS;
		} catch ( Throwable ) {
			$end_ts = $start_ts + HOUR_IN_SECONDS;
		}

		update_post_meta( $post_id, '_efp_start_datetime', $start_dt );
		update_post_meta( $post_id, '_efp_end_datetime', $end_dt );
		update_post_meta( $post_id, '_efp_start_ts', $start_ts );
		update_post_meta( $post_id, '_efp_end_ts', $end_ts );
		update_post_meta( $post_id, '_efp_timezone', $tz->getName() );

		$post = get_post( $post_id );

		return new WP_REST_Response( EventQuery::hydrate( $post ), 201 );
	}

	/**
	 * POST /eventflow/v1/rsvp
	 */
	public function create_rsvp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$event_id   = absint( $request->get_param( 'event_id' ) );
		$first_name = sanitize_text_field( (string) $request->get_param( 'first_name' ) );
		$last_name  = sanitize_text_field( (string) $request->get_param( 'last_name' ) );
		$email      = sanitize_email( (string) $request->get_param( 'email' ) );
		$party_size = max( 1, min( 20, absint( $request->get_param( 'party_size' ) ?: 1 ) ) );

		if ( $event_id <= 0 || '' === $first_name || ! is_email( $email ) ) {
			return new WP_Error( 'efp_invalid_rsvp', __( 'event_id, first_name y email válido son obligatorios.', 'eventflow-pro' ), array( 'status' => 400 ) );
		}

		$rsvp_code = 'RSVP-' . strtoupper( wp_generate_password( 8, false, false ) );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Schema::table( 'rsvps' ),
			array(
				'event_id'       => $event_id,
				'user_id'        => get_current_user_id(),
				'rsvp_code'      => $rsvp_code,
				'first_name'     => $first_name,
				'last_name'      => $last_name,
				'email'          => $email,
				'party_size'     => $party_size,
				'rsvp_status'    => 'yes',
				'checkin_status' => 'pending',
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		do_action( 'efp_rsvp_confirmed', $event_id, get_current_user_id(), $email, $rsvp_code );

		return new WP_REST_Response(
			array(
				'rsvp_code' => $rsvp_code,
				'status'    => 'confirmed',
			),
			201
		);
	}

	/**
	 * POST /eventflow/v1/checkin
	 */
	public function process_checkin( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$code = sanitize_text_field( (string) $request->get_param( 'code' ) );
		if ( '' === $code ) {
			return new WP_Error( 'efp_missing_code', __( 'Parámetro code obligatorio.', 'eventflow-pro' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$now     = current_time( 'mysql' );
		$t_table = Schema::table( 'tickets' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$t_table}` WHERE ticket_code = %s OR qr_token = %s LIMIT 1", $code, $code ),
			ARRAY_A
		);

		if ( $ticket ) {
			if ( 'checked_in' === $ticket['checkin_status'] ) {
				return new WP_Error( 'efp_already_checked_in', __( 'Ticket ya registrado previamente.', 'eventflow-pro' ), array( 'status' => 409 ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$t_table,
				array( 'checkin_status' => 'checked_in', 'checkin_at' => $now, 'checkin_by' => get_current_user_id() ),
				array( 'id' => (int) $ticket['id'] ),
				array( '%s', '%s', '%d' ),
				array( '%d' )
			);
			return new WP_REST_Response( array( 'checked_in' => true, 'type' => 'ticket', 'attendee' => $ticket['attendee_name'] ), 200 );
		}

		return new WP_Error( 'efp_not_found', __( 'Código no encontrado.', 'eventflow-pro' ), array( 'status' => 404 ) );
	}
}
