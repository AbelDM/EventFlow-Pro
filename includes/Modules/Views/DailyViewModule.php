<?php
/**
 * Daily View Module — Interactive Horizontal Day Strip.
 *
 * @package EventFlowPro\Modules\Views
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Views;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Translator;
use EventFlowPro\Frontend\CardRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DailyViewModule extends AbstractModule {

	public function get_id(): string {
		return 'view_daily';
	}

	public function get_name(): string {
		return __( 'Daily View (Vista Diaria)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Franja interactiva por día del mes.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'daily' !== $view ) {
			return $html;
		}

		$month      = max( 1, min( 12, (int) ( $ctx['month'] ?? wp_date( 'n' ) ) ) );
		$year       = max( 1970, (int) ( $ctx['year'] ?? wp_date( 'Y' ) ) );
		$days_total = (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) );
		$lang       = (string) ( $ctx['lang'] ?? 'L1' );

		$by_day = array();
		foreach ( $events as $ev ) {
			$d = (int) gmdate( 'j', (int) $ev['instance']['start_ts'] );
			$by_day[ $d ][] = $ev;
		}

		ob_start();
		?>
		<div class="efp-daily-wrap">
			<div class="efp-daily-strip" role="tablist">
				<button type="button" class="efp-day-pill is-active" data-efp-day="0"><?php esc_html_e( 'Todos', 'eventflow-pro' ); ?></button>
				<?php for ( $d = 1; $d <= $days_total; $d++ ) : ?>
					<?php
					$ts    = gmmktime( 0, 0, 0, $month, $d, $year );
					$dow   = wp_date( 'D', $ts );
					$count = count( $by_day[ $d ] ?? array() );
					?>
					<button type="button"
						class="efp-day-pill <?php echo $count > 0 ? 'has-events' : ''; ?>"
						data-efp-day="<?php echo esc_attr( (string) $d ); ?>">
						<small><?php echo esc_html( $dow ); ?></small>
						<strong><?php echo esc_html( (string) $d ); ?></strong>
						<?php if ( $count > 0 ) : ?>
							<span class="efp-day-count"><?php echo esc_html( (string) $count ); ?></span>
						<?php endif; ?>
					</button>
				<?php endfor; ?>
			</div>

			<div class="efp-events-list efp-daily-list">
				<?php if ( empty( $events ) ) : ?>
					<div class="efp-empty-state"><?php echo esc_html( Translator::t( 'no_events', 'No hay eventos programados para este período.', $lang ) ); ?></div>
				<?php else : ?>
					<?php foreach ( $events as $event ) : ?>
						<div class="efp-day-bucket" data-bucket-day="<?php echo esc_attr( gmdate( 'j', (int) $event['instance']['start_ts'] ) ); ?>">
							<?php echo CardRenderer::render_item( $event, $ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
