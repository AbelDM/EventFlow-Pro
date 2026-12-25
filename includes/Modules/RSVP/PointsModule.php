<?php
/**
 * RSVP Points & Attendance Rewards Module for EventFlow Pro.
 *
 * Awards reward points in wp_efp_rsvp_points on RSVP confirmation (+10)
 * and verified Check-in (+25), with [eventflow_my_points] shortcode.
 *
 * @package EventFlowPro\Modules\RSVP
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\RSVP;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PointsModule extends AbstractModule {

	public function get_id(): string {
		return 'rsvp_points';
	}

	public function get_name(): string {
		return __( 'RSVP Points & Recompensas', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Sistema de puntos por confirmación y asistencia verificada.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'rsvp';
	}

	public function boot(): void {
		add_action( 'efp_rsvp_confirmed', array( $this, 'award_rsvp_points' ), 10, 4 );
		add_action( 'efp_checkin_completed', array( $this, 'award_checkin_points' ), 10, 4 );
		add_shortcode( 'eventflow_my_points', array( $this, 'render_my_points_shortcode' ) );
	}

	public function award_rsvp_points( int $event_id, int $user_id, string $email, string $code ): void {
		$this->record_points( $event_id, $user_id, $email, 10, 'rsvp_confirmed' );
	}

	public function award_checkin_points( int $event_id, int $user_id, string $email, string $source ): void {
		$this->record_points( $event_id, $user_id, $email, 25, 'checkin_' . sanitize_key( $source ) );
	}

	private function record_points( int $event_id, int $user_id, string $email, int $points, string $reason ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Schema::table( 'rsvp_points' ),
			array(
				'user_id'  => $user_id,
				'email'    => sanitize_email( $email ),
				'event_id' => $event_id,
				'points'   => $points,
				'reason'   => sanitize_key( $reason ),
			),
			array( '%d', '%s', '%d', '%d', '%s' )
		);
	}

	public function render_my_points_shortcode(): string {
		if ( ! is_user_logged_in() ) {
			return '<div class="efp-notice">' . esc_html__( 'Inicia sesión para consultar tus puntos de asistencia.', 'eventflow-pro' ) . '</div>';
		}

		global $wpdb;
		$table   = Schema::table( 'rsvp_points' );
		$user_id = get_current_user_id();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(points), 0) FROM `{$table}` WHERE user_id = %d", $user_id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE user_id = %d ORDER BY created_at DESC LIMIT 20", $user_id ), ARRAY_A );

		ob_start();
		?>
		<div class="efp-card-block efp-points-summary">
			<h4>&#11088; <?php echo esc_html( sprintf( __( 'Tus Puntos EventFlow: %d pts', 'eventflow-pro' ), $total ) ); ?></h4>
			<?php if ( ! empty( $rows ) ) : ?>
				<ul>
					<?php foreach ( $rows as $row ) : ?>
						<li>+<?php echo esc_html( (string) $row['points'] ); ?> pts — <?php echo esc_html( get_the_title( (int) $row['event_id'] ) ); ?> <small>(<?php echo esc_html( (string) $row['reason'] ); ?>)</small></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
