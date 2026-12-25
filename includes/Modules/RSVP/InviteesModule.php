<?php
/**
 * RSVP Invitees Module — Private Guest Lists & Personalized Invitation Links.
 *
 * @package EventFlowPro\Modules\RSVP
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\RSVP;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InviteesModule extends AbstractModule {

	public function get_id(): string {
		return 'rsvp_invitees';
	}

	public function get_name(): string {
		return __( 'RSVP Invitees', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Lista de invitados privados con envío de invitaciones por correo.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'rsvp';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_and_send_invites' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_rsvp_invitees_box',
			__( 'EventFlow Pro — Invitados Privados (RSVP Invitees)', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_invitees_nonce', 'efp_invitees_nonce_field' );
		$list = (string) get_post_meta( $post->ID, '_efp_invitees_emails', true );
		?>
		<p>
			<label for="efp_invitees_emails"><?php esc_html_e( 'Correos de invitados (uno por línea):', 'eventflow-pro' ); ?></label>
			<textarea id="efp_invitees_emails" name="efp_invitees_emails" rows="4" style="width:100%;" placeholder="invitado1@dominio.com&#10;invitado2@dominio.com"><?php echo esc_textarea( $list ); ?></textarea>
		</p>
		<p>
			<label><input type="checkbox" name="efp_send_invites_now" value="1" /> <?php esc_html_e( 'Enviar invitación por correo al guardar', 'eventflow-pro' ); ?></label>
		</p>
		<?php
	}

	public function save_and_send_invites( int $post_id ): void {
		if ( ! isset( $_POST['efp_invitees_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_invitees_nonce_field'] ) ), 'efp_invitees_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw = sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_invitees_emails'] ?? '' ) ) );
		update_post_meta( $post_id, '_efp_invitees_emails', $raw );

		if ( empty( $_POST['efp_send_invites_now'] ) || '' === $raw ) {
			return;
		}

		$emails = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ?: array() ) );
		$title  = get_the_title( $post_id );

		foreach ( $emails as $email ) {
			if ( ! is_email( $email ) ) {
				continue;
			}
			$token = substr( hash( 'sha256', $post_id . '|' . $email . '|' . wp_salt() ), 0, 16 );
			$url   = add_query_arg( 'efp_invite', $token, (string) get_permalink( $post_id ) );
			wp_mail(
				$email,
				sprintf( __( 'Estás invitado a %s', 'eventflow-pro' ), $title ),
				sprintf( __( "Has sido invitado a %1\$s.\n\nConfirma tu asistencia aquí: %2\$s", 'eventflow-pro' ), $title, $url )
			);
		}
	}
}
