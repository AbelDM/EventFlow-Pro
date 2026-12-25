<?php
/**
 * RSVP Waitlist Module for EventFlow Pro.
 *
 * Automatically displays a waitlist signup form when RSVP reaches full capacity
 * and notifies the next person in queue when a spot opens.
 *
 * @package EventFlowPro\Modules\RSVP
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\RSVP;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Schema;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WaitlistModule extends AbstractModule {

	public function get_id(): string {
		return 'rsvp_waitlist';
	}

	public function get_name(): string {
		return __( 'RSVP Waitlist (Lista de Espera)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Lista de espera automática cuando se completa el aforo.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'rsvp';
	}

	public function boot(): void {
		add_action( 'efp_rsvp_full_capacity', array( $this, 'render_waitlist_form' ), 10, 2 );
		add_action( 'efp_rsvp_cancelled', array( $this, 'notify_next_in_queue' ) );
		add_action( 'wp_ajax_efp_join_waitlist', array( $this, 'ajax_join_waitlist' ) );
		add_action( 'wp_ajax_nopriv_efp_join_waitlist', array( $this, 'ajax_join_waitlist' ) );
	}

	public function render_waitlist_form( array $event, string $lang ): void {
		?>
		<form class="efp-ajax-form efp-waitlist-form" data-efp-action="efp_join_waitlist" style="margin-top:10px;">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event['id'] ); ?>" />
			<div class="efp-inline-fields">
				<input type="text" name="full_name" placeholder="<?php esc_attr_e( 'Tu nombre completo', 'eventflow-pro' ); ?>" required />
				<input type="email" name="email" placeholder="<?php esc_attr_e( 'Tu correo electrónico', 'eventflow-pro' ); ?>" required />
				<button type="submit" class="efp-btn efp-btn-outline">
					<?php echo esc_html( Translator::t( 'rsvp_waitlist_join', 'Unirse a la lista de espera', $lang ) ); ?>
				</button>
			</div>
			<div class="efp-form-feedback" hidden></div>
		</form>
		<?php
	}

	public function ajax_join_waitlist(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id  = absint( $_POST['event_id'] ?? 0 );
		$full_name = sanitize_text_field( wp_unslash( (string) ( $_POST['full_name'] ?? '' ) ) );
		$email     = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );

		if ( $event_id <= 0 || '' === $full_name || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Completa nombre y correo válido.', 'eventflow-pro' ) ), 400 );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Schema::table( 'waitlist' ),
			array(
				'event_id'   => $event_id,
				'user_id'    => get_current_user_id(),
				'full_name'  => $full_name,
				'email'      => $email,
				'party_size' => 1,
				'status'     => 'waiting',
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s' )
		);

		wp_send_json_success( array( 'message' => __( 'Te hemos añadido a la lista de espera. Te avisaremos por correo si se libera un cupo.', 'eventflow-pro' ) ) );
	}

	public function notify_next_in_queue( int $event_id ): void {
		global $wpdb;
		$table = Schema::table( 'waitlist' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$next = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE event_id = %d AND status = 'waiting' ORDER BY created_at ASC LIMIT 1", $event_id ),
			ARRAY_A
		);

		if ( ! $next ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'      => 'notified',
				'notified_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $next['id'] ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		wp_mail(
			(string) $next['email'],
			sprintf( __( '¡Se liberó un cupo en %s!', 'eventflow-pro' ), get_the_title( $event_id ) ),
			sprintf(
				__( "Hola %1\$s,\n\nSe ha liberado un cupo para %2\$s. Regístrate cuanto antes aquí: %3\$s", 'eventflow-pro' ),
				$next['full_name'],
				get_the_title( $event_id ),
				get_permalink( $event_id )
			)
		);
	}
}
