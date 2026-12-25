<?php
/**
 * Event Polls Module — Interactive Live Polls inside EventCard.
 *
 * @package EventFlowPro\Modules\Community
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Community;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PollsModule extends AbstractModule {

	public function get_id(): string {
		return 'polls';
	}

	public function get_name(): string {
		return __( 'Event Polls (Encuestas)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Encuestas interactivas en tiempo real dentro del evento.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'community';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_metabox' ) );
		add_action( 'efp_eventcard_block_tickets_rsvp', array( $this, 'render_poll' ), 30, 2 );

		add_action( 'wp_ajax_efp_vote_poll', array( $this, 'ajax_vote_poll' ) );
		add_action( 'wp_ajax_nopriv_efp_vote_poll', array( $this, 'ajax_vote_poll' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_poll_box',
			__( 'EventFlow Pro — Encuesta del Evento (Poll)', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_poll_nonce', 'efp_poll_nonce_field' );
		$question = (string) get_post_meta( $post->ID, '_efp_poll_question', true );
		$options  = (string) get_post_meta( $post->ID, '_efp_poll_options', true );
		?>
		<p>
			<label><?php esc_html_e( 'Pregunta:', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_poll_question" value="<?php echo esc_attr( $question ); ?>" style="width:100%;" placeholder="¿Qué tema te interesa más?" />
		</p>
		<p>
			<label><?php esc_html_e( 'Opciones (una por línea):', 'eventflow-pro' ); ?></label>
			<textarea name="efp_poll_options" rows="4" style="width:100%;" placeholder="Opción A&#10;Opción B&#10;Opción C"><?php echo esc_textarea( $options ); ?></textarea>
		</p>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		if ( ! isset( $_POST['efp_poll_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_poll_nonce_field'] ) ), 'efp_poll_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_efp_poll_question', sanitize_text_field( wp_unslash( (string) ( $_POST['efp_poll_question'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_poll_options', sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_poll_options'] ?? '' ) ) ) );
	}

	public function render_poll( array $event, string $lang ): void {
		$event_id = (int) $event['id'];
		$question = trim( (string) get_post_meta( $event_id, '_efp_poll_question', true ) );
		$raw_opts = trim( (string) get_post_meta( $event_id, '_efp_poll_options', true ) );

		if ( '' === $question || '' === $raw_opts ) {
			return;
		}

		$options = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw_opts ) ?: array() ) ) );
		if ( empty( $options ) ) {
			return;
		}

		$counts = $this->get_counts( $event_id );
		$total  = array_sum( $counts );
		?>
		<div class="efp-card-block efp-poll-widget" data-efp-poll data-event-id="<?php echo esc_attr( (string) $event_id ); ?>">
			<h4>&#128202; <?php echo esc_html( $question ); ?></h4>
			<div class="efp-poll-options">
				<?php foreach ( $options as $idx => $opt ) : ?>
					<?php
					$key = 'opt_' . $idx;
					$c   = $counts[ $key ] ?? 0;
					$pct = $total > 0 ? round( ( $c / $total ) * 100 ) : 0;
					?>
					<button type="button" class="efp-poll-option-btn" data-option-key="<?php echo esc_attr( $key ); ?>">
						<span class="efp-poll-bar" style="width:<?php echo esc_attr( (string) $pct ); ?>%;"></span>
						<span class="efp-poll-label"><?php echo esc_html( $opt ); ?></span>
						<span class="efp-poll-stat"><?php echo esc_html( $pct . '% (' . $c . ')' ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
			<div class="efp-form-feedback" data-efp-poll-msg hidden></div>
		</div>
		<?php
	}

	/**
	 * @return array<string, int>
	 */
	private function get_counts( int $event_id ): array {
		global $wpdb;
		$table = Schema::table( 'polls_votes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT option_key, COUNT(*) AS cnt FROM `{$table}` WHERE event_id = %d AND poll_id = 'main' GROUP BY option_key", $event_id ),
			ARRAY_A
		);

		$map = array();
		foreach ( $rows as $r ) {
			$map[ (string) $r['option_key'] ] = (int) $r['cnt'];
		}
		return $map;
	}

	public function ajax_vote_poll(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id   = absint( $_POST['event_id'] ?? 0 );
		$option_key = sanitize_key( wp_unslash( (string) ( $_POST['option_key'] ?? '' ) ) );

		if ( $event_id <= 0 || '' === $option_key ) {
			wp_send_json_error( array( 'message' => __( 'Opción inválida.', 'eventflow-pro' ) ), 400 );
		}

		$user_id    = get_current_user_id();
		$ip         = sanitize_text_field( (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' ) );
		$voter_hash = hash( 'sha256', $user_id > 0 ? 'u:' . $user_id : 'ip:' . $ip . '|' . wp_salt() );

		global $wpdb;
		$table = Schema::table( 'polls_votes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO `{$table}` (event_id, poll_id, option_key, user_id, voter_hash) VALUES (%d, 'main', %s, %d, %s)",
				$event_id,
				$option_key,
				$user_id,
				$voter_hash
			)
		);

		if ( ! $inserted ) {
			wp_send_json_error( array( 'message' => __( 'Ya emitiste tu voto en esta encuesta.', 'eventflow-pro' ) ), 409 );
		}

		wp_send_json_success(
			array(
				'counts'  => $this->get_counts( $event_id ),
				'message' => __( '¡Gracias por votar!', 'eventflow-pro' ),
			)
		);
	}
}
