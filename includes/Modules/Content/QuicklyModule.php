<?php
/**
 * Quickly Editor Module — Instant Event Creation Modal in WordPress Admin Bar.
 *
 * Allows administrators/editors to create an event from any WP Admin or frontend
 * screen via the top toolbar without leaving the current page.
 *
 * @package EventFlowPro\Modules\Content
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Content;

use DateTimeImmutable;
use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Recurrence;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QuicklyModule extends AbstractModule {

	public function get_id(): string {
		return 'quickly';
	}

	public function get_name(): string {
		return __( 'Quickly Editor', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Creación rápida de eventos desde modal en la barra superior de WordPress.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'content';
	}

	public function boot(): void {
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_node' ), 95 );
		add_action( 'admin_footer', array( $this, 'render_modal' ) );
		add_action( 'wp_footer', array( $this, 'render_modal' ) );
		add_action( 'wp_ajax_efp_quickly_save', array( $this, 'ajax_quickly_save' ) );
	}

	public function add_admin_bar_node( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'efp-quickly-trigger',
				'title' => '<span class="ab-icon dashicons dashicons-calendar-alt"></span><span class="ab-label">' . esc_html__( '+ Evento Rápido', 'eventflow-pro' ) . '</span>',
				'href'  => '#efp-quickly',
			)
		);
	}

	public function render_modal(): void {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$nonce = wp_create_nonce( 'efp_quickly_nonce' );
		?>
		<div id="efp-quickly-modal" style="display:none;position:fixed;inset:0;z-index:100001;background:rgba(15,23,42,.65);align-items:center;justify-content:center;padding:44px 16px 16px;">
			<div style="position:relative;max-width:480px;width:100%;">
				<button type="button" id="efp-quickly-close" aria-label="<?php esc_attr_e( 'Cerrar', 'eventflow-pro' ); ?>" style="position:absolute;top:-34px;right:0;width:26px;height:26px;border-radius:50%;border:1px solid rgba(255,255,255,.35);background:rgba(15,23,42,.9);color:#fff;font-size:15px;line-height:1;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;">&times;</button>
				<div style="background:#fff;border-radius:14px;width:100%;padding:22px;box-shadow:0 20px 50px rgba(0,0,0,.25);font-family:system-ui,sans-serif;">
				<div style="margin-bottom:14px;">
					<h3 style="margin:0;font-size:17px;color:#0f172a;"><?php esc_html_e( 'EventFlow Pro — Quickly Editor', 'eventflow-pro' ); ?></h3>
				</div>
				<form id="efp-quickly-form">
					<input type="hidden" name="action" value="efp_quickly_save" />
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>" />
					<p style="margin:0 0 10px;">
						<label style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Título del evento *', 'eventflow-pro' ); ?></label>
						<input type="text" name="title" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;" />
					</p>
					<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;">
						<div>
							<label style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Inicio *', 'eventflow-pro' ); ?></label>
							<input type="datetime-local" name="start_datetime" required style="width:100%;padding:7px;border:1px solid #cbd5e1;border-radius:8px;" />
						</div>
						<div>
							<label style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Fin', 'eventflow-pro' ); ?></label>
							<input type="datetime-local" name="end_datetime" style="width:100%;padding:7px;border:1px solid #cbd5e1;border-radius:8px;" />
						</div>
					</div>
					<p style="margin:0 0 12px;">
						<label style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Resumen / Descripción', 'eventflow-pro' ); ?></label>
						<textarea name="content" rows="3" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;"></textarea>
					</p>
					<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
						<select name="post_status" style="padding:7px;border:1px solid #cbd5e1;border-radius:8px;">
							<option value="publish"><?php esc_html_e( 'Publicar ahora', 'eventflow-pro' ); ?></option>
							<option value="draft"><?php esc_html_e( 'Guardar como borrador', 'eventflow-pro' ); ?></option>
						</select>
						<button type="submit" style="padding:9px 16px;border:0;border-radius:8px;background:#2563eb;color:#fff;font-weight:600;cursor:pointer;"><?php esc_html_e( 'Crear evento', 'eventflow-pro' ); ?></button>
					</div>
					<div id="efp-quickly-msg" style="margin-top:10px;font-size:13px;font-weight:600;"></div>
				</form>
				</div>
			</div>
		</div>
		<script>
		(function(){
			const modal = document.getElementById('efp-quickly-modal');
			const trigger = document.querySelector('#wp-admin-bar-efp-quickly-trigger a');
			const closeBtn = document.getElementById('efp-quickly-close');
			const form = document.getElementById('efp-quickly-form');
			const msg = document.getElementById('efp-quickly-msg');
			if(!modal || !trigger || !form) return;

			trigger.addEventListener('click', (e) => { e.preventDefault(); modal.style.display = 'flex'; });
			closeBtn?.addEventListener('click', () => { modal.style.display = 'none'; });
			modal.addEventListener('click', (e) => { if(e.target === modal) modal.style.display = 'none'; });

			form.addEventListener('submit', async (e) => {
				e.preventDefault();
				msg.textContent = 'Guardando...';
				const res = await fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', body: new FormData(form) });
				const json = await res.json();
				msg.style.color = json.success ? '#15803d' : '#b91c1c';
				msg.innerHTML = (json.data && json.data.message) || 'Error';
				if(json.success) form.reset();
			});
		})();
		</script>
		<?php
	}

	public function ajax_quickly_save(): void {
		check_ajax_referer( 'efp_quickly_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'eventflow-pro' ) ), 403 );
		}

		$title    = sanitize_text_field( wp_unslash( (string) ( $_POST['title'] ?? '' ) ) );
		$content  = wp_kses_post( wp_unslash( (string) ( $_POST['content'] ?? '' ) ) );
		$start_dt = sanitize_text_field( wp_unslash( (string) ( $_POST['start_datetime'] ?? '' ) ) );
		$end_dt   = sanitize_text_field( wp_unslash( (string) ( $_POST['end_datetime'] ?? '' ) ) );
		$status   = 'draft' === sanitize_key( wp_unslash( (string) ( $_POST['post_status'] ?? 'publish' ) ) ) ? 'draft' : 'publish';

		if ( '' === $title || '' === $start_dt ) {
			wp_send_json_error( array( 'message' => __( 'Título y fecha de inicio son obligatorios.', 'eventflow-pro' ) ), 400 );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => PostTypes::CPT,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => $status,
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => $post_id->get_error_message() ), 500 );
		}

		$tz = Recurrence::resolve_timezone( wp_timezone_string() );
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

		wp_send_json_success(
			array(
				'post_id' => $post_id,
				'message' => sprintf(
					/* translators: %s: Edit URL. */
					__( '¡Evento creado! <a href="%s" target="_blank">Editar evento completo</a>', 'eventflow-pro' ),
					esc_url( (string) get_edit_post_link( $post_id ) )
				),
			)
		);
	}
}
