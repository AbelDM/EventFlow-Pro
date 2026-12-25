<?php
/**
 * Bookings (Time-Slots) Module for EventFlow Pro.
 *
 * Manages per-event time-slot schedules with individual capacity tracking
 * in wp_efp_bookings and AJAX slot reservation inside EventCard.
 *
 * @package EventFlowPro\Modules\Ticketing
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Ticketing;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BookingsModule extends AbstractModule {

	public function get_id(): string {
		return 'bookings_slots';
	}

	public function get_name(): string {
		return __( 'Bookings (Time-Slots)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Reservas por franjas horarias y capacidad por bloque.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ticketing';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_slots' ) );
		add_action( 'efp_eventcard_block_tickets_rsvp', array( $this, 'render_booking_widget' ), 15, 2 );

		add_action( 'wp_ajax_efp_book_slot', array( $this, 'ajax_book_slot' ) );
		add_action( 'wp_ajax_nopriv_efp_book_slot', array( $this, 'ajax_book_slot' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_bookings_slots_box',
			__( 'EventFlow Pro — Franjas Horarias (Bookings)', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'normal',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		global $wpdb;
		$table = Schema::table( 'bookings' );
		wp_nonce_field( 'efp_bookings_nonce', 'efp_bookings_nonce_field' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$slots = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE event_id = %d ORDER BY slot_date ASC, slot_start ASC", $post->ID ),
			ARRAY_A
		);
		?>
		<p class="description"><?php esc_html_e( 'Añade una nueva franja horaria reservable para este evento:', 'eventflow-pro' ); ?></p>
		<div class="efp-field-grid">
			<div class="efp-field"><label><?php esc_html_e( 'Fecha', 'eventflow-pro' ); ?></label><input type="date" name="efp_new_slot[date]" /></div>
			<div class="efp-field"><label><?php esc_html_e( 'Hora inicio', 'eventflow-pro' ); ?></label><input type="time" name="efp_new_slot[start]" /></div>
			<div class="efp-field"><label><?php esc_html_e( 'Hora fin', 'eventflow-pro' ); ?></label><input type="time" name="efp_new_slot[end]" /></div>
			<div class="efp-field"><label><?php esc_html_e( 'Capacidad', 'eventflow-pro' ); ?></label><input type="number" name="efp_new_slot[capacity]" value="10" min="1" /></div>
		</div>
		<?php if ( ! empty( $slots ) ) : ?>
			<table class="widefat striped" style="margin-top:12px;">
				<thead><tr><th><?php esc_html_e( 'Fecha', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Horario', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Reservados / Capacidad', 'eventflow-pro' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $slots as $slot ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $slot['slot_date'] ); ?></td>
							<td><?php echo esc_html( substr( (string) $slot['slot_start'], 0, 5 ) . ' - ' . substr( (string) $slot['slot_end'], 0, 5 ) ); ?></td>
							<td><strong><?php echo esc_html( (string) $slot['booked_count'] . ' / ' . (string) $slot['capacity'] ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	public function save_slots( int $post_id ): void {
		if ( ! isset( $_POST['efp_bookings_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_bookings_nonce_field'] ) ), 'efp_bookings_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || empty( $_POST['efp_new_slot'] ) || ! is_array( $_POST['efp_new_slot'] ) ) {
			return;
		}

		$raw   = wp_unslash( $_POST['efp_new_slot'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$date  = sanitize_text_field( (string) ( $raw['date'] ?? '' ) );
		$start = sanitize_text_field( (string) ( $raw['start'] ?? '' ) );
		$end   = sanitize_text_field( (string) ( $raw['end'] ?? '' ) );
		$cap   = max( 1, absint( $raw['capacity'] ?? 10 ) );

		if ( '' === $date || '' === $start || '' === $end ) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Schema::table( 'bookings' ),
			array(
				'event_id'     => $post_id,
				'slot_date'    => $date,
				'slot_start'   => $start . ':00',
				'slot_end'     => $end . ':00',
				'capacity'     => $cap,
				'booked_count' => 0,
				'status'       => 'open',
			),
			array( '%d', '%s', '%s', '%s', '%d', '%d', '%s' )
		);
	}

	public function render_booking_widget( array $event, string $lang ): void {
		global $wpdb;
		$table = Schema::table( 'bookings' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$slots = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE event_id = %d AND status = 'open' ORDER BY slot_date ASC, slot_start ASC", (int) $event['id'] ),
			ARRAY_A
		);

		if ( empty( $slots ) ) {
			return;
		}
		?>
		<div class="efp-card-block efp-bookings-widget">
			<h4>&#128337; <?php esc_html_e( 'Reserva por Franja Horaria', 'eventflow-pro' ); ?></h4>
			<form class="efp-ajax-form" data-efp-action="efp_book_slot">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event['id'] ); ?>" />
				<div class="efp-slots-list">
					<?php foreach ( $slots as $slot ) : ?>
						<?php $avail = max( 0, (int) $slot['capacity'] - (int) $slot['booked_count'] ); ?>
						<label class="efp-slot-option <?php echo 0 === $avail ? 'is-full' : ''; ?>">
							<input type="radio" name="slot_id" value="<?php echo esc_attr( (string) $slot['id'] ); ?>" <?php disabled( 0 === $avail ); ?> required />
							<span>
								<strong><?php echo esc_html( (string) $slot['slot_date'] ); ?></strong>
								(<?php echo esc_html( substr( (string) $slot['slot_start'], 0, 5 ) . ' - ' . substr( (string) $slot['slot_end'], 0, 5 ) ); ?>)
								&middot; <?php echo esc_html( sprintf( __( '%d cupos libres', 'eventflow-pro' ), $avail ) ); ?>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="efp-inline-fields">
					<input type="text" name="name" placeholder="<?php esc_attr_e( 'Tu nombre completo', 'eventflow-pro' ); ?>" required />
					<input type="email" name="email" placeholder="<?php esc_attr_e( 'Tu correo electrónico', 'eventflow-pro' ); ?>" required />
					<button type="submit" class="efp-btn efp-btn-primary"><?php esc_html_e( 'Reservar franja', 'eventflow-pro' ); ?></button>
				</div>
				<div class="efp-form-feedback" hidden></div>
			</form>
		</div>
		<?php
	}

	public function ajax_book_slot(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id = absint( $_POST['event_id'] ?? 0 );
		$slot_id  = absint( $_POST['slot_id'] ?? 0 );
		$name     = sanitize_text_field( wp_unslash( (string) ( $_POST['name'] ?? '' ) ) );
		$email    = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );

		if ( $event_id <= 0 || $slot_id <= 0 || '' === $name || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Completa todos los campos de reserva.', 'eventflow-pro' ) ), 400 );
		}

		global $wpdb;
		$table = Schema::table( 'bookings' );

		// Atomic capacity increment to prevent overbooking race conditions.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET booked_count = booked_count + 1 WHERE id = %d AND event_id = %d AND status = 'open' AND booked_count < capacity",
				$slot_id,
				$event_id
			)
		);

		if ( ! $updated ) {
			wp_send_json_error( array( 'message' => __( 'Esta franja horaria ya no tiene cupos disponibles.', 'eventflow-pro' ) ), 409 );
		}

		$code = 'EFP-BK-' . strtoupper( wp_generate_password( 6, false, false ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Schema::table( 'tickets' ),
			array(
				'event_id'        => $event_id,
				'booking_slot_id' => $slot_id,
				'user_id'         => get_current_user_id(),
				'ticket_code'     => $code,
				'qr_token'        => hash( 'sha256', $code . '|' . wp_generate_password( 12, true, true ) ),
				'attendee_name'   => $name,
				'attendee_email'  => $email,
				'status'          => 'active',
				'checkin_status'  => 'pending',
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		wp_send_json_success(
			array(
				'code'    => $code,
				'message' => sprintf(
					/* translators: %s: Booking confirmation code. */
					__( '¡Franja reservada con éxito! Tu código de reserva es %s.', 'eventflow-pro' ),
					$code
				),
			)
		);
	}
}
