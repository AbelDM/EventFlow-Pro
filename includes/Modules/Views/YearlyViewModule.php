<?php
/**
 * Yearly View Module — 12-Month Overview with Clickable Months.
 *
 * @package EventFlowPro\Modules\Views
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Views;

use EventFlowPro\Core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class YearlyViewModule extends AbstractModule {

	public function get_id(): string {
		return 'view_yearly';
	}

	public function get_name(): string {
		return __( 'Yearly View (Vista Anual)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Vista anual con 12 meses clicables.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'yearly' !== $view ) {
			return $html;
		}

		$year     = max( 1970, (int) ( $ctx['year'] ?? wp_date( 'Y' ) ) );
		$by_month = array_fill( 1, 12, array() );

		foreach ( $events as $ev ) {
			$m = (int) gmdate( 'n', (int) $ev['instance']['start_ts'] );
			if ( isset( $by_month[ $m ] ) ) {
				$by_month[ $m ][] = $ev;
			}
		}

		ob_start();
		?>
		<div class="efp-yearly-grid">
			<?php for ( $m = 1; $m <= 12; $m++ ) : ?>
				<?php
				$month_name = date_i18n( 'F', gmmktime( 0, 0, 0, $m, 1, $year ) );
				$m_events   = $by_month[ $m ];
				?>
				<button type="button"
					class="efp-yearly-card <?php echo ! empty( $m_events ) ? 'has-events' : ''; ?>"
					data-efp-jump-month="<?php echo esc_attr( (string) $m ); ?>"
					data-efp-jump-year="<?php echo esc_attr( (string) $year ); ?>">
					<div class="efp-yearly-card-head">
						<strong><?php echo esc_html( ucfirst( $month_name ) ); ?></strong>
						<span class="efp-yearly-count"><?php echo esc_html( (string) count( $m_events ) ); ?></span>
					</div>
					<div class="efp-yearly-preview">
						<?php foreach ( array_slice( $m_events, 0, 3 ) as $ev ) : ?>
							<div class="efp-yearly-line" style="--efp-dot:<?php echo esc_attr( (string) $ev['color'] ); ?>;">
								<?php echo esc_html( (string) $ev['title'] ); ?>
							</div>
						<?php endforeach; ?>
					</div>
				</button>
			<?php endfor; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
