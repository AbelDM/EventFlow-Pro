<?php
/**
 * Interactive Seat Map Module for EventFlow Pro.
 *
 * Generates section/row/seat grids in wp_efp_seats, renders a selectable
 * visual seat map inside EventCard, and handles temporary 15-minute seat holds.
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

final class SeatMapModule extends AbstractModule {

	public function get_id(): string {
		return 'seat_map';
	}

	public function get_name(): string {
		return __( 'Seat Map (Mapa de Asientos)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Mapa interactivo de asientos con reserva temporal en frontend.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ticketing';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_seats' ) );
		add_action( 'efp_eventcard_block_tickets_rsvp', array( $this, 'render_seat_map' ), 18, 2 );
		add_action( 'efp_hourly_maintenance', array( $this, 'release_expired_holds' ) );

		add_action( 'wp_ajax_efp_hold_seat', array( $this, 'ajax_hold_seat' ) );
		add_action( 'wp_ajax_nopriv_efp_hold_seat', array( $this, 'ajax_hold_seat' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_seat_map_box',
			__( 'EventFlow Pro — Generador de Mapa de Asientos', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'normal',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		global $wpdb;
		$table = Schema::table( 'seats' );
		wp_nonce_field( 'efp_seats_nonce', 'efp_seats_nonce_field' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE event_id = %d", $post->ID ) );
		?>
		<p><strong><?php echo esc_html( sprintf( __( 'Asientos configurados actualmente: %d', 'eventflow-pro' ), $count ) ); ?></strong></p>
		<div class="efp-field-grid">
			<div class="efp-field"><label><?php esc_html_e( 'Sección', 'eventflow-pro' ); ?></label><input type="text" name="efp_seat_gen[section]" placeholder="VIP o Platea" /></div>
			<div class="efp-field"><label><?php esc_html_e( 'Filas (ej. 5)', 'eventflow-pro' ); ?></label><input type="number" name="efp_seat_gen[rows]" min="1" max="26" value="0" /></div>
			<div class="efp-field"><label><?php esc_html_e( 'Asientos por fila (ej. 10)', 'eventflow-pro' ); ?></label><input type="number" name="efp_seat_gen[cols]" min="1" max="30" value="0" /></div>
			<div class="efp-field"><label><?php esc_html_e( 'Precio por asiento', 'eventflow-pro' ); ?></label><input type="number" step="0.01" min="0" name="efp_seat_gen[price]" value="25.00" /></div>
		</div>
		<p class="description"><?php esc_html_e( 'Completa filas y columnas > 0 y guarda el evento para generar la cuadrícula de asientos.', 'eventflow-pro' ); ?></p>
		<?php
	}

	public function save_seats( int $post_id ): void {
		if ( ! isset( $_POST['efp_seats_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_seats_nonce_field'] ) ), 'efp_seats_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || empty( $_POST['efp_seat_gen'] ) || ! is_array( $_POST['efp_seat_gen'] ) ) {
			return;
		}

		$gen     = wp_unslash( $_POST['efp_seat_gen'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$section = sanitize_key( (string) ( $gen['section'] ?? 'general' ) ) ?: 'general';
		$rows    = min( 26, absint( $gen['rows'] ?? 0 ) );
		$cols    = min( 30, absint( $gen['cols'] ?? 0 ) );
		$price   = max( 0.0, (float) ( $gen['price'] ?? 0 ) );

		if ( $rows <= 0 || $cols <= 0 ) {
			return;
		}

		global $wpdb;
		$table = Schema::table( 'seats' );

		for ( $r = 0; $r < $rows; $r++ ) {
			$row_label = chr( 65 + $r ); // A, B, C...
			for ( $c = 1; $c <= $cols; $c++ ) {
				$seat_key = strtoupper( $section ) . '-' . $row_label . $c;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->query(
					$wpdb->prepare(
						"INSERT IGNORE INTO `{$table}` (event_id, section_id, row_label, seat_number, seat_key, price, status) VALUES (%d, %s, %s, %s, %s, %f, 'available')",
						$post_id,
						$section,
						$row_label,
						(string) $c,
						$seat_key,
						$price
					)
				);
			}
		}
	}

	public function render_seat_map( array $event, string $lang ): void {
		$this->release_expired_holds();

		global $wpdb;
		$table = Schema::table( 'seats' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$seats = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE event_id = %d ORDER BY section_id ASC, row_label ASC, CAST(seat_number AS UNSIGNED) ASC", (int) $event['id'] ),
			ARRAY_A
		);

		if ( empty( $seats ) ) {
			return;
		}

		$by_row = array();
		foreach ( $seats as $s ) {
			$by_row[ $s['section_id'] . ' · ' . $s['row_label'] ][] = $s;
		}
		?>
		<div class="efp-card-block efp-seatmap-wrap" data-efp-seatmap data-event-id="<?php echo esc_attr( (string) $event['id'] ); ?>">
			<h4>&#128186; <?php esc_html_e( 'Selección de Asientos', 'eventflow-pro' ); ?></h4>
			<div class="efp-seatmap-stage"><?php esc_html_e( 'ESCENARIO / PANTALLA', 'eventflow-pro' ); ?></div>
			<div class="efp-seatmap-rows">
				<?php foreach ( $by_row as $row_name => $row_seats ) : ?>
					<div class="efp-seat-row">
						<span class="efp-seat-row-label"><?php echo esc_html( strtoupper( (string) $row_name ) ); ?></span>
						<div class="efp-seat-row-grid">
							<?php foreach ( $row_seats as $seat ) : ?>
								<?php $st = (string) $seat['status']; ?>
								<button type="button"
									class="efp-seat-btn efp-seat-<?php echo esc_attr( $st ); ?>"
									data-seat-key="<?php echo esc_attr( (string) $seat['seat_key'] ); ?>"
									title="<?php echo esc_attr( $seat['seat_key'] . ' - $' . number_format( (float) $seat['price'], 2 ) ); ?>"
									<?php disabled( 'available' !== $st ); ?>>
									<?php echo esc_html( (string) $seat['seat_number'] ); ?>
								</button>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="efp-seatmap-legend">
				<span><i class="efp-seat-dot is-available"></i> <?php esc_html_e( 'Disponible', 'eventflow-pro' ); ?></span>
				<span><i class="efp-seat-dot is-held"></i> <?php esc_html_e( 'Reservado temporal', 'eventflow-pro' ); ?></span>
				<span><i class="efp-seat-dot is-sold"></i> <?php esc_html_e( 'Ocupado', 'eventflow-pro' ); ?></span>
			</div>
			<div class="efp-form-feedback" data-efp-seat-msg hidden></div>
		</div>
		<?php
	}

	public function ajax_hold_seat(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id = absint( $_POST['event_id'] ?? 0 );
		$seat_key = sanitize_text_field( wp_unslash( (string) ( $_POST['seat_key'] ?? '' ) ) );

		if ( $event_id <= 0 || '' === $seat_key ) {
			wp_send_json_error( array( 'message' => __( 'Asiento inválido.', 'eventflow-pro' ) ), 400 );
		}

		$this->release_expired_holds();

		global $wpdb;
		$table      = Schema::table( 'seats' );
		$hold_token = wp_generate_password( 16, false, false );
		$expires_at = gmdate( 'Y-m-d H:i:s', time() + ( 15 * MINUTE_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET status = 'held', hold_token = %s, hold_expires_at = %s, user_id = %d WHERE event_id = %d AND seat_key = %s AND status = 'available'",
				$hold_token,
				$expires_at,
				get_current_user_id(),
				$event_id,
				$seat_key
			)
		);

		if ( ! $updated ) {
			wp_send_json_error( array( 'message' => __( 'Este asiento ya fue seleccionado por otro usuario.', 'eventflow-pro' ) ), 409 );
		}

		wp_send_json_success(
			array(
				'seat_key'   => $seat_key,
				'hold_token' => $hold_token,
				'message'    => sprintf(
					/* translators: %s: Seat key. */
					__( 'Asiento %s bloqueado por 15 minutos para completar tu compra.', 'eventflow-pro' ),
					$seat_key
				),
			)
		);
	}

	/**
	 * Release seats whose 15-minute hold expired.
	 */
	public function release_expired_holds(): void {
		global $wpdb;
		$table = Schema::table( 'seats' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET status = 'available', hold_token = '', hold_expires_at = NULL WHERE status = 'held' AND hold_expires_at IS NOT NULL AND hold_expires_at < %s",
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}
}
