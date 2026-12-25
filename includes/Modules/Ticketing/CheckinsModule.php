<?php
/**
 * Check-ins App & Live QR Scanner Module for EventFlow Pro.
 *
 * Provides a mobile-ready admin check-in console with browser camera QR scanning
 * (BarcodeDetector API) and manual ticket/RSVP code validation in real time.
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

final class CheckinsModule extends AbstractModule {

	public function get_id(): string {
		return 'checkins';
	}

	public function get_name(): string {
		return __( 'Check-ins App & Escáner QR', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Escáner QR y registro de asistencia en tiempo real.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ticketing';
	}

	public function boot(): void {
		add_action( 'admin_menu', array( $this, 'register_submenu' ), 20 );
		add_action( 'wp_ajax_efp_process_checkin', array( $this, 'ajax_process_checkin' ) );
	}

	public function register_submenu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Check-ins QR en Vivo', 'eventflow-pro' ),
			__( 'Check-ins QR', 'eventflow-pro' ),
			'edit_posts',
			'efp-checkins',
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'efp_scan_checkins' ) ) {
			wp_die( esc_html__( 'Sin permisos para registrar asistencia.', 'eventflow-pro' ) );
		}

		global $wpdb;
		$t_table = Schema::table( 'tickets' );
		$r_table = Schema::table( 'rsvps' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_tickets = $wpdb->get_results( "SELECT id, event_id, ticket_code, attendee_name, attendee_email, checkin_status, checkin_at FROM `{$t_table}` ORDER BY id DESC LIMIT 25", ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_rsvps   = $wpdb->get_results( "SELECT id, event_id, rsvp_code, first_name, last_name, email, checkin_status, checkin_at FROM `{$r_table}` ORDER BY id DESC LIMIT 25", ARRAY_A );
		?>
		<div class="wrap efp-wrap">
			<div class="efp-admin-header">
				<div class="efp-admin-brand">
					<span class="efp-logo-mark">QR</span>
					<div>
						<h1><?php esc_html_e( 'Check-ins App & Escáner QR', 'eventflow-pro' ); ?></h1>
						<p><?php esc_html_e( 'Escanea el código QR con la cámara o ingresa manualmente el código de Ticket / RSVP.', 'eventflow-pro' ); ?></p>
					</div>
				</div>
			</div>

			<div class="efp-panel" style="margin-bottom:20px;">
				<div class="efp-field-grid">
					<div class="efp-field">
						<label for="efp-checkin-code"><?php esc_html_e( 'Código de Ticket, RSVP o Token QR', 'eventflow-pro' ); ?></label>
						<input type="text" id="efp-checkin-code" placeholder="EFP-XXXXXXXX o RSVP-XXXXXXXX" autocomplete="off" />
					</div>
					<div class="efp-field" style="display:flex;align-items:flex-end;gap:8px;">
						<button type="button" class="button button-primary button-large" id="efp-btn-checkin-submit"><?php esc_html_e( 'Registrar Check-in', 'eventflow-pro' ); ?></button>
						<button type="button" class="button button-secondary button-large" id="efp-btn-start-camera"><?php esc_html_e( 'Abrir Cámara QR', 'eventflow-pro' ); ?></button>
					</div>
				</div>
				<video id="efp-qr-video" style="display:none;width:100%;max-width:420px;margin-top:14px;border-radius:10px;border:2px solid #2563eb;" playsinline></video>
				<div id="efp-checkin-result" style="margin-top:14px;font-weight:600;"></div>
			</div>

			<div class="efp-panel">
				<h2><?php esc_html_e( 'Últimos Tickets y Confirmaciones RSVP', 'eventflow-pro' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Tipo', 'eventflow-pro' ); ?></th>
							<th><?php esc_html_e( 'Código', 'eventflow-pro' ); ?></th>
							<th><?php esc_html_e( 'Evento', 'eventflow-pro' ); ?></th>
							<th><?php esc_html_e( 'Asistente', 'eventflow-pro' ); ?></th>
							<th><?php esc_html_e( 'Check-in', 'eventflow-pro' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $recent_tickets as $row ) : ?>
							<tr>
								<td><strong>Ticket</strong></td>
								<td><code><?php echo esc_html( (string) $row['ticket_code'] ); ?></code></td>
								<td><?php echo esc_html( get_the_title( (int) $row['event_id'] ) ); ?></td>
								<td><?php echo esc_html( (string) $row['attendee_name'] . ' (' . (string) $row['attendee_email'] . ')' ); ?></td>
								<td><?php echo 'checked_in' === $row['checkin_status'] ? '<span class="efp-status-pill efp-status-live_now">Ingresó ' . esc_html( (string) $row['checkin_at'] ) . '</span>' : '<span class="efp-status-pill">Pendiente</span>'; ?></td>
							</tr>
						<?php endforeach; ?>
						<?php foreach ( $recent_rsvps as $row ) : ?>
							<tr>
								<td><strong>RSVP</strong></td>
								<td><code><?php echo esc_html( (string) $row['rsvp_code'] ); ?></code></td>
								<td><?php echo esc_html( get_the_title( (int) $row['event_id'] ) ); ?></td>
								<td><?php echo esc_html( trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] ) . ' (' . (string) $row['email'] . ')' ); ?></td>
								<td><?php echo 'checked_in' === $row['checkin_status'] ? '<span class="efp-status-pill efp-status-live_now">Ingresó ' . esc_html( (string) $row['checkin_at'] ) . '</span>' : '<span class="efp-status-pill">Pendiente</span>'; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<script>
		(function(){
			const input = document.getElementById('efp-checkin-code');
			const submitBtn = document.getElementById('efp-btn-checkin-submit');
			const camBtn = document.getElementById('efp-btn-start-camera');
			const video = document.getElementById('efp-qr-video');
			const result = document.getElementById('efp-checkin-result');

			async function submitCode(code){
				if(!code) return;
				result.textContent = 'Validando...';
				const body = new URLSearchParams({ action: 'efp_process_checkin', nonce: window.efpAdmin.nonce, code });
				const res = await fetch(window.efpAdmin.ajaxUrl, { method: 'POST', body });
				const json = await res.json();
				result.style.color = json.success ? '#15803d' : '#b91c1c';
				result.textContent = (json.data && json.data.message) || 'Error';
				if(json.success) input.value = '';
			}

			submitBtn?.addEventListener('click', () => submitCode(input.value.trim()));
			input?.addEventListener('keydown', (e) => { if(e.key === 'Enter'){ e.preventDefault(); submitCode(input.value.trim()); }});

			camBtn?.addEventListener('click', async () => {
				if(!('BarcodeDetector' in window) || !navigator.mediaDevices){
					result.style.color = '#b45309';
					result.textContent = 'Tu navegador no soporta BarcodeDetector nativo. Ingresa el código manualmente o usa un lector USB.';
					return;
				}
				const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
				video.srcObject = stream;
				video.style.display = 'block';
				await video.play();
				const detector = new BarcodeDetector({ formats: ['qr_code'] });
				const scan = async () => {
					if(video.paused || video.ended) return;
					const codes = await detector.detect(video);
					if(codes.length){
						stream.getTracks().forEach(t => t.stop());
						video.style.display = 'none';
						submitCode(codes[0].rawValue);
						return;
					}
					requestAnimationFrame(scan);
				};
				scan();
			});
		})();
		</script>
		<?php
	}

	/**
	 * AJAX check-in validator for both Tickets and RSVPs.
	 */
	public function ajax_process_checkin(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'efp_scan_checkins' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'eventflow-pro' ) ), 403 );
		}

		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['code'] ) ) : '';
		if ( '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Ingresa o escanea un código.', 'eventflow-pro' ) ), 400 );
		}

		global $wpdb;
		$now     = current_time( 'mysql' );
		$user_id = get_current_user_id();

		// 1. Check Tickets table first.
		$t_table = Schema::table( 'tickets' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$t_table}` WHERE ticket_code = %s OR qr_token = %s LIMIT 1", $code, $code ),
			ARRAY_A
		);

		if ( $ticket ) {
			if ( 'checked_in' === $ticket['checkin_status'] ) {
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: 1: Attendee name, 2: Check-in timestamp. */
							__( 'ATENCIÓN: %1$s ya registró ingreso el %2$s.', 'eventflow-pro' ),
							$ticket['attendee_name'],
							$ticket['checkin_at']
						),
					),
					409
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$t_table,
				array(
					'checkin_status' => 'checked_in',
					'checkin_at'     => $now,
					'checkin_by'     => $user_id,
				),
				array( 'id' => (int) $ticket['id'] ),
				array( '%s', '%s', '%d' ),
				array( '%d' )
			);

			do_action( 'efp_checkin_completed', (int) $ticket['event_id'], (int) $ticket['user_id'], (string) $ticket['attendee_email'], 'ticket' );

			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: Attendee name, 2: Event title. */
						__( 'Check-in confirmado (Ticket): %1$s — %2$s.', 'eventflow-pro' ),
						$ticket['attendee_name'],
						get_the_title( (int) $ticket['event_id'] )
					),
				)
			);
		}

		// 2. Check RSVPs table.
		$r_table = Schema::table( 'rsvps' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rsvp = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$r_table}` WHERE rsvp_code = %s LIMIT 1", $code ),
			ARRAY_A
		);

		if ( $rsvp ) {
			if ( 'checked_in' === $rsvp['checkin_status'] ) {
				wp_send_json_error( array( 'message' => __( 'Este RSVP ya realizó check-in previamente.', 'eventflow-pro' ) ), 409 );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$r_table,
				array(
					'checkin_status' => 'checked_in',
					'checkin_at'     => $now,
				),
				array( 'id' => (int) $rsvp['id'] ),
				array( '%s', '%s' ),
				array( '%d' )
			);

			do_action( 'efp_checkin_completed', (int) $rsvp['event_id'], (int) $rsvp['user_id'], (string) $rsvp['email'], 'rsvp' );

			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: Attendee full name, 2: Event title. */
						__( 'Check-in confirmado (RSVP): %1$s — %2$s.', 'eventflow-pro' ),
						trim( $rsvp['first_name'] . ' ' . $rsvp['last_name'] ),
						get_the_title( (int) $rsvp['event_id'] )
					),
				)
			);
		}

		wp_send_json_error( array( 'message' => __( 'Código no encontrado en Tickets ni en RSVP.', 'eventflow-pro' ) ), 404 );
	}
}
