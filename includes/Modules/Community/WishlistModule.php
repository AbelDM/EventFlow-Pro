<?php
/**
 * Event Wishlist (Saved Favorites) Module for EventFlow Pro.
 *
 * Adds a heart toggle button on EventTop and provides [eventflow_wishlist].
 *
 * @package EventFlowPro\Modules\Community
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Community;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Schema;
use EventFlowPro\Core\Translator;
use EventFlowPro\Frontend\CardRenderer;
use EventFlowPro\Frontend\EventQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WishlistModule extends AbstractModule {

	public function get_id(): string {
		return 'wishlist';
	}

	public function get_name(): string {
		return __( 'Event Wishlist (Favoritos)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Permite guardar eventos favoritos por usuario.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'community';
	}

	public function boot(): void {
		add_action( 'efp_eventtop_actions', array( $this, 'render_heart_button' ), 10, 2 );
		add_action( 'wp_ajax_efp_toggle_wishlist', array( $this, 'ajax_toggle_wishlist' ) );
		add_shortcode( 'eventflow_wishlist', array( $this, 'render_wishlist_shortcode' ) );
	}

	public function render_heart_button( array $event, string $lang ): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$saved = $this->is_saved( get_current_user_id(), (int) $event['id'] );
		$label = $saved
			? Translator::t( 'saved_wishlist', 'Guardado en favoritos', $lang )
			: Translator::t( 'save_wishlist', 'Guardar en favoritos', $lang );
		?>
		<button type="button"
			class="efp-wishlist-btn <?php echo $saved ? 'is-saved' : ''; ?>"
			data-efp-wishlist="<?php echo esc_attr( (string) $event['id'] ); ?>"
			aria-label="<?php echo esc_attr( $label ); ?>"
			title="<?php echo esc_attr( $label ); ?>">
			<?php echo $saved ? '&#9829;' : '&#9825;'; ?>
		</button>
		<?php
	}

	private function is_saved( int $user_id, int $event_id ): bool {
		global $wpdb;
		$table = Schema::table( 'wishlists' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM `{$table}` WHERE user_id = %d AND event_id = %d LIMIT 1", $user_id, $event_id )
		) > 0;
	}

	public function ajax_toggle_wishlist(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Inicia sesión para guardar favoritos.', 'eventflow-pro' ) ), 401 );
		}

		$event_id = absint( $_POST['event_id'] ?? 0 );
		$user_id  = get_current_user_id();

		if ( $event_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Evento inválido.', 'eventflow-pro' ) ), 400 );
		}

		global $wpdb;
		$table = Schema::table( 'wishlists' );

		if ( $this->is_saved( $user_id, $event_id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table, array( 'user_id' => $user_id, 'event_id' => $event_id ), array( '%d', '%d' ) );
			wp_send_json_success( array( 'saved' => false ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'user_id'  => $user_id,
				'event_id' => $event_id,
			),
			array( '%d', '%d' )
		);

		wp_send_json_success( array( 'saved' => true ) );
	}

	public function render_wishlist_shortcode(): string {
		if ( ! is_user_logged_in() ) {
			return '<div class="efp-notice">' . esc_html__( 'Inicia sesión para ver tus eventos guardados.', 'eventflow-pro' ) . '</div>';
		}

		global $wpdb;
		$table = Schema::table( 'wishlists' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT event_id FROM `{$table}` WHERE user_id = %d ORDER BY created_at DESC", get_current_user_id() )
		);

		if ( empty( $ids ) ) {
			return '<div class="efp-empty-state">' . esc_html__( 'Aún no tienes eventos guardados en tu lista de favoritos.', 'eventflow-pro' ) . '</div>';
		}

		wp_enqueue_style( 'efp-frontend' );
		wp_enqueue_script( 'efp-frontend' );

		$html = '<div class="efp-events-list">';
		foreach ( $ids as $eid ) {
			$post = get_post( (int) $eid );
			if ( $post && 'publish' === $post->post_status ) {
				$html .= CardRenderer::render_item( EventQuery::hydrate( $post ), array( 'lang' => 'L1' ) );
			}
		}
		$html .= '</div>';

		return $html;
	}
}
