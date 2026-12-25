<?php
/**
 * RSVP Events Module for EventFlow Pro.
 *
 * Free event attendance confirmations (name, email, party size) with capacity
 * enforcement, backend attendee management table, and CSV export.
 *
 * @package EventFlowPro\Modules\RSVP
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\RSVP;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Schema;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RsvpModule extends AbstractModule {

	public function get_id(): string {
		return 'rsvp';
	}

	public function get_name(): string {
		return __( 'RSVP Events', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Confirmación gratuita de asistencia con aforo y panel de asistentes.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'rsvp';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_metabox' ) );
		add_action( 'admin_menu', array( $this, 'register_submenu' ), 21 );
		add_action( 'efp_eventcard_block_tickets_rsvp', array( $this, 'render_rsvp_form' ), 20, 2 );

		add_action( 'wp_ajax_efp_submit_rsvp', array( $this, 'ajax_submit_rsvp' ) );
		add_action( 'wp_ajax_nopriv_efp_submit_rsvp', array( $this, 'ajax_submit_rsvp' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_rsvp_settings_box',
			__( 'EventFlow Pro — Configuración RSVP', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_rsvp_meta_nonce', 'efp_rsvp_meta_nonce_field' );
		$enabled   = (bool) get_post_meta( $post->ID, '_efp_rsvp_enabled', true );
		$capacity  = (int) get_post_meta( $post->ID, '_efp_rsvp_capacity', true );
		$max_party = max( 1, (int) get_post_meta( $post->ID, '_efp_rsvp_max_party', true ) ?: 5 );
		?>
		<p>
			<label><input type="checkbox" name="efp_rsvp_enabled" value="1" <?php checked( $enabled ); ?> /> <strong><?php esc_html_e( 'Activar confirmación RSVP', 'eventflow-pro' ); ?></strong></label>
		</p>
		<p>
			<label><?php esc_html_e( 'Aforo máximo (0 = ilimitado):', 'eventflow-pro' ); ?></label>
			<input type="number" min="0" name="efp_rsvp_capacity" value="<?php echo esc_attr( (string) $capacity ); ?>" style="width:100%;" />
		</p>
		<p>
			<label><?php esc_html_e( 'Cupos máx. por persona:', 'eventflow-pro' ); ?></label>
			<input type="number" min="1" max="20" name="efp_rsvp_max_party" value="<?php echo esc_attr( (string) $max_party ); ?>" style="width:100%;" />
		</p>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		if ( ! isset( $_POST['efp_rsvp_meta_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_rsvp_meta_nonce_field'] ) ), 'efp_rsvp_meta_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_efp_rsvp_enabled', ! empty( $_POST['efp_rsvp_enabled'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_efp_rsvp_capacity', absint( $_POST['efp_rsvp_capacity'] ?? 0 ) );
		update_post_meta( $post_id, '_efp_rsvp_max_party', max( 1, min( 20, absint( $_POST['efp_rsvp_max_party'] ?? 5 ) ) ) );
	}

	public static function get_confirmed_count( int $event_id ): int {
		global $wpdb;
		$table = Schema::table( 'rsvps' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(party_size), 0) FROM `{$table}` WHERE event_id = %d AND rsvp_status = 'yes'", $event_id )
		);
	}

	public function render_rsvp_form( array $event, string $lang ): void {
		$event_id = (int) $event['id'];
		if ( ! get_post_meta( $event_id, '_efp_rsvp_enabled', true ) ) {
			return;
		}

		$capacity  = (int) get_post_meta( $event_id, '_efp_rsvp_capacity', true );
		$confirmed = self::get_confirmed_count( $event_id );
		$max_party = max( 1, (int) get_post_meta( $event_id, '_efp_rsvp_max_party', true ) ?: 5 );
		$is_full   = $capacity > 0 && $confirmed >= $capacity;
		?>
		<div class="efp-card-block efp-rsvp-box">
			<h4>&#9989; <?php echo esc_html( Translator::t( 'rsvp_button', 'Confirmar asistencia (RSVP)', $lang ) ); ?></h4>
			<?php if ( $capacity > 0 ) : ?>
				<p class="efp-rsvp-meter">
					<?php echo esc_html( sprintf( __( '%1$d / %2$d cupos confirmados', 'eventflow-pro' ), $confirmed, $capacity ) ); ?>
				</p>
			<?php endif; ?>

			<?php if ( $is_full ) : ?>
				<p class="efp-pill-badge efp-pill-status-cancelled"><?php esc_html_e( 'Aforo completo', 'eventflow-pro' ); ?></p>
				<?php do_action( 'efp_rsvp_full_capacity', $event, $lang ); ?>
			<?php else : ?>
				<form class="efp-ajax-form" data-efp-action="efp_submit_rsvp">
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event_id ); ?>" />
					<div class="efp-inline-fields">
						<input type="text" name="first_name" placeholder="<?php esc_attr_e( 'Nombre', 'eventflow-pro' ); ?>" required />
						<input type="text" name="last_name" placeholder="<?php esc_attr_e( 'Apellido', 'eventflow-pro' ); ?>" required />
						<input type="email" name="email" placeholder="<?php esc_attr_e( 'Correo electrónico', 'eventflow-pro' ); ?>" required />
						<input type="number" name="party_size" value="1" min="1" max="<?php echo esc_attr( (string) $max_party ); ?>" title="<?php esc_attr_e( 'Cantidad de cupos', 'eventflow-pro' ); ?>" />
						<button type="submit" class="efp-btn efp-btn-primary"><?php echo esc_html( Translator::t( 'rsvp_button', 'Confirmar asistencia (RSVP)', $lang ) ); ?></button>
					</div>
					<div class="efp-form-feedback" hidden></div>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	public function ajax_submit_rsvp(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id   = absint( $_POST['event_id'] ?? 0 );
		$first_name = sanitize_text_field( wp_unslash( (string) ( $_POST['first_name'] ?? '' ) ) );
		$last_name  = sanitize_text_field( wp_unslash( (string) ( $_POST['last_name'] ?? '' ) ) );
		$email      = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
		$party_size = max( 1, min( 20, absint( $_POST['party_size'] ?? 1 ) ) );

		if ( $event_id <= 0 || '' === $first_name || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Completa tu nombre y correo electrónico válido.', 'eventflow-pro' ) ), 400 );
		}

		$capacity = (int) get_post_meta( $event_id, '_efp_rsvp_capacity', true );
		if ( $capacity > 0 && ( self::get_confirmed_count( $event_id ) + $party_size ) > $capacity ) {
			wp_send_json_error( array( 'message' => __( 'No quedan suficientes cupos disponibles para este evento.', 'eventflow-pro' ) ), 409 );
		}

		global $wpdb;
		$table = Schema::table( 'rsvps' );

		// Prevent duplicate email RSVP for the same event.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM `{$table}` WHERE event_id = %d AND email = %s AND rsvp_status = 'yes' LIMIT 1", $event_id, $email )
		);
		if ( $exists > 0 ) {
			wp_send_json_error( array( 'message' => __( 'Este correo ya tiene una confirmación registrada para este evento.', 'eventflow-pro' ) ), 409 );
		}

		$rsvp_code = 'RSVP-' . strtoupper( wp_generate_password( 8, false, false ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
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

		wp_send_json_success(
			array(
				'code'    => $rsvp_code,
				'message' => sprintf(
					/* translators: %s: RSVP confirmation code. */
					__( '¡Asistencia confirmada! Tu código RSVP para Check-in es: %s', 'eventflow-pro' ),
					$rsvp_code
				),
			)
		);
	}

	public function register_submenu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Asistentes RSVP', 'eventflow-pro' ),
			__( 'Asistentes RSVP', 'eventflow-pro' ),
			'edit_posts',
			'efp-rsvps',
			array( $this, 'render_admin_list' )
		);
	}

	public function render_admin_list(): void {
		global $wpdb;
		$table = Schema::table( 'rsvps' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY created_at DESC LIMIT 100", ARRAY_A );
		?>
		<div class="wrap efp-wrap">
			<h1><?php esc_html_e( 'Gestión de Asistentes RSVP', 'eventflow-pro' ); ?></h1>
			<table class="widefat striped" style="margin-top:16px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Código', 'eventflow-pro' ); ?></th>
						<th><?php esc_html_e( 'Evento', 'eventflow-pro' ); ?></th>
						<th><?php esc_html_e( 'Nombre', 'eventflow-pro' ); ?></th>
						<th><?php esc_html_e( 'Email', 'eventflow-pro' ); ?></th>
						<th><?php esc_html_e( 'Cupos', 'eventflow-pro' ); ?></th>
						<th><?php esc_html_e( 'Check-in', 'eventflow-pro' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'Aún no hay confirmaciones RSVP registradas.', 'eventflow-pro' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $r ) : ?>
							<tr>
								<td><code><?php echo esc_html( (string) $r['rsvp_code'] ); ?></code></td>
								<td><?php echo esc_html( get_the_title( (int) $r['event_id'] ) ); ?></td>
								<td><?php echo esc_html( trim( (string) $r['first_name'] . ' ' . (string) $r['last_name'] ) ); ?></td>
								<td><?php echo esc_html( (string) $r['email'] ); ?></td>
								<td><?php echo esc_html( (string) $r['party_size'] ); ?></td>
								<td><?php echo esc_html( (string) $r['checkin_status'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
