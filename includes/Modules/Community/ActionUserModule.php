<?php
/**
 * Action User Module — Frontend Event Submission with Moderation & Role Permissions.
 *
 * Shortcode: [eventflow_submit_event]
 *
 * @package EventFlowPro\Modules\Community
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Community;

use DateTimeImmutable;
use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Recurrence;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ActionUserModule extends AbstractModule {

	public function get_id(): string {
		return 'action_user';
	}

	public function get_name(): string {
		return __( 'Action User (Envío Frontend)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Formulario frontend para que usuarios envíen eventos con moderación.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'community';
	}

	public function boot(): void {
		add_shortcode( 'eventflow_submit_event', array( $this, 'render_form_shortcode' ) );
		add_action( 'wp_ajax_efp_submit_frontend_event', array( $this, 'ajax_submit_event' ) );
		add_action( 'wp_ajax_nopriv_efp_submit_frontend_event', array( $this, 'ajax_submit_event' ) );
	}

	/**
	 * Render frontend submission form.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes (require_login="yes", auto_publish="no").
	 */
	public function render_form_shortcode( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'require_login' => 'yes',
				'auto_publish'  => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			'eventflow_submit_event'
		);

		if ( 'yes' === $atts['require_login'] && ! is_user_logged_in() ) {
			return '<div class="efp-notice">' . esc_html__( 'Inicia sesión para enviar un evento.', 'eventflow-pro' ) . '</div>';
		}

		wp_enqueue_style( 'efp-frontend' );
		wp_enqueue_script( 'efp-frontend' );

		$categories = get_terms( array( 'taxonomy' => PostTypes::TAX_TYPE, 'hide_empty' => false ) );

		ob_start();
		?>
		<form class="efp-card-block efp-ajax-form efp-submit-event-form" data-efp-action="efp_submit_frontend_event">
			<h3><?php esc_html_e( 'Enviar un nuevo evento', 'eventflow-pro' ); ?></h3>
			<input type="hidden" name="auto_publish" value="<?php echo esc_attr( (string) $atts['auto_publish'] ); ?>" />

			<div class="efp-field-grid">
				<div class="efp-field">
					<label><?php esc_html_e( 'Título del evento *', 'eventflow-pro' ); ?></label>
					<input type="text" name="title" required />
				</div>
				<div class="efp-field">
					<label><?php esc_html_e( 'Categoría', 'eventflow-pro' ); ?></label>
					<select name="category">
						<option value=""><?php esc_html_e( 'Seleccionar...', 'eventflow-pro' ); ?></option>
						<?php if ( is_array( $categories ) ) : ?>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( (string) $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</div>
				<div class="efp-field">
					<label><?php esc_html_e( 'Inicio *', 'eventflow-pro' ); ?></label>
					<input type="datetime-local" name="start_datetime" required />
				</div>
				<div class="efp-field">
					<label><?php esc_html_e( 'Fin *', 'eventflow-pro' ); ?></label>
					<input type="datetime-local" name="end_datetime" required />
				</div>
				<div class="efp-field">
					<label><?php esc_html_e( 'Modalidad', 'eventflow-pro' ); ?></label>
					<select name="attendance_mode">
						<option value="in_person"><?php esc_html_e( 'Presencial', 'eventflow-pro' ); ?></option>
						<option value="online"><?php esc_html_e( 'Virtual / Online', 'eventflow-pro' ); ?></option>
						<option value="hybrid"><?php esc_html_e( 'Híbrido', 'eventflow-pro' ); ?></option>
					</select>
				</div>
				<div class="efp-field">
					<label><?php esc_html_e( 'Enlace virtual (si aplica)', 'eventflow-pro' ); ?></label>
					<input type="url" name="virtual_url" placeholder="https://..." />
				</div>
			</div>

			<div class="efp-field" style="margin-top:10px;">
				<label><?php esc_html_e( 'Descripción del evento *', 'eventflow-pro' ); ?></label>
				<textarea name="description" rows="4" required></textarea>
			</div>

			<p style="margin-top:12px;">
				<button type="submit" class="efp-btn efp-btn-primary"><?php esc_html_e( 'Enviar evento', 'eventflow-pro' ); ?></button>
			</p>
			<div class="efp-form-feedback" hidden></div>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	public function ajax_submit_event(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$title    = sanitize_text_field( wp_unslash( (string) ( $_POST['title'] ?? '' ) ) );
		$desc     = wp_kses_post( wp_unslash( (string) ( $_POST['description'] ?? '' ) ) );
		$start_dt = sanitize_text_field( wp_unslash( (string) ( $_POST['start_datetime'] ?? '' ) ) );
		$end_dt   = sanitize_text_field( wp_unslash( (string) ( $_POST['end_datetime'] ?? '' ) ) );
		$cat_id   = absint( $_POST['category'] ?? 0 );
		$mode     = sanitize_key( wp_unslash( (string) ( $_POST['attendance_mode'] ?? 'in_person' ) ) );
		$v_url    = esc_url_raw( wp_unslash( (string) ( $_POST['virtual_url'] ?? '' ) ) );

		if ( '' === $title || '' === $desc || '' === $start_dt ) {
			wp_send_json_error( array( 'message' => __( 'Completa todos los campos obligatorios.', 'eventflow-pro' ) ), 400 );
		}

		$can_publish = current_user_can( 'publish_posts' ) || ( 'yes' === sanitize_key( wp_unslash( (string) ( $_POST['auto_publish'] ?? 'no' ) ) ) && is_user_logged_in() );
		$post_status = $can_publish ? 'publish' : 'pending';

		$post_id = wp_insert_post(
			array(
				'post_type'    => PostTypes::CPT,
				'post_title'   => $title,
				'post_content' => $desc,
				'post_status'  => $post_status,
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
		update_post_meta( $post_id, '_efp_attendance_mode', $mode );
		update_post_meta( $post_id, '_efp_virtual_url', $v_url );

		if ( $cat_id > 0 ) {
			wp_set_object_terms( $post_id, array( $cat_id ), PostTypes::TAX_TYPE );
		}

		wp_send_json_success(
			array(
				'post_id' => $post_id,
				'message' => 'publish' === $post_status
					? __( '¡Evento publicado correctamente!', 'eventflow-pro' )
					: __( '¡Evento enviado! Queda pendiente de revisión por un administrador.', 'eventflow-pro' ),
			)
		);
	}
}
