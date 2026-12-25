<?php
/**
 * FullCal Module — Minimalist Monthly Grid Calendar View.
 *
 * @package EventFlowPro\Modules\Views
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Views;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Frontend\CardRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FullCalModule extends AbstractModule {

	public function get_id(): string {
		return 'view_fullcal';
	}

	public function get_name(): string {
		return __( 'FullCal (Cuadrícula Mensual)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Cuadrícula mensual interactiva minimalista.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	/**
	 * Render monthly grid with interactive day cells and color dots.
	 *
	 * @param string                          $html   Current HTML.
	 * @param string                          $view   Active view slug.
	 * @param array<int, array<string,mixed>> $events Hydrated events.
	 * @param array<string, mixed>            $ctx    Calendar context.
	 */
	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'fullcal' !== $view ) {
			return $html;
		}

		$month      = max( 1, min( 12, (int) ( $ctx['month'] ?? wp_date( 'n' ) ) ) );
		$year       = max( 1970, (int) ( $ctx['year'] ?? wp_date( 'Y' ) ) );
		$first_ts   = gmmktime( 0, 0, 0, $month, 1, $year );
		$days_total = (int) gmdate( 't', $first_ts );
		$start_dow  = (int) gmdate( 'N', $first_ts ); // 1=Mon .. 7=Sun

		$by_day = array();
		foreach ( $events as $ev ) {
			$d = (int) gmdate( 'j', (int) $ev['instance']['start_ts'] );
			$by_day[ $d ][] = $ev;
		}

		$weekdays = array( 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom' );

		ob_start();
		?>
		<div class="efp-fullcal-wrap">
			<div class="efp-fullcal-grid">
				<?php foreach ( $weekdays as $wd ) : ?>
					<div class="efp-fullcal-dow"><?php echo esc_html( $wd ); ?></div>
				<?php endforeach; ?>

				<?php for ( $blank = 1; $blank < $start_dow; $blank++ ) : ?>
					<div class="efp-fullcal-cell is-empty"></div>
				<?php endfor; ?>

				<?php for ( $day = 1; $day <= $days_total; $day++ ) : ?>
					<?php $day_events = $by_day[ $day ] ?? array(); ?>
					<button type="button"
						class="efp-fullcal-cell <?php echo ! empty( $day_events ) ? 'has-events' : ''; ?>"
						data-efp-day="<?php echo esc_attr( (string) $day ); ?>">
						<span class="efp-fullcal-daynum"><?php echo esc_html( (string) $day ); ?></span>
						<?php if ( ! empty( $day_events ) ) : ?>
							<span class="efp-fullcal-dots">
								<?php foreach ( array_slice( $day_events, 0, 4 ) as $de ) : ?>
									<i style="background:<?php echo esc_attr( (string) $de['color'] ); ?>;"></i>
								<?php endforeach; ?>
							</span>
						<?php endif; ?>
					</button>
				<?php endfor; ?>
			</div>

			<div class="efp-fullcal-day-events">
				<?php foreach ( $events as $event ) : ?>
					<div class="efp-day-bucket" data-bucket-day="<?php echo esc_attr( gmdate( 'j', (int) $event['instance']['start_ts'] ) ); ?>">
						<?php echo CardRenderer::render_item( $event, $ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
