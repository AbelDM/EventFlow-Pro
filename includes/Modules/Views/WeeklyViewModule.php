<?php
/**
 * Weekly View Module — 7-Column Color-Coded Weekly Grid.
 *
 * @package EventFlowPro\Modules\Views
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Views;

use EventFlowPro\Core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WeeklyViewModule extends AbstractModule {

	public function get_id(): string {
		return 'view_weekly';
	}

	public function get_name(): string {
		return __( 'Weekly View (Vista Semanal)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Cuadrícula semanal con pestañas por color.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'weekly' !== $view ) {
			return $html;
		}

		$weekdays = array(
			1 => __( 'Lunes', 'eventflow-pro' ),
			2 => __( 'Martes', 'eventflow-pro' ),
			3 => __( 'Miércoles', 'eventflow-pro' ),
			4 => __( 'Jueves', 'eventflow-pro' ),
			5 => __( 'Viernes', 'eventflow-pro' ),
			6 => __( 'Sábado', 'eventflow-pro' ),
			7 => __( 'Domingo', 'eventflow-pro' ),
		);

		$grouped = array_fill( 1, 7, array() );
		foreach ( $events as $ev ) {
			$dow = (int) gmdate( 'N', (int) $ev['instance']['start_ts'] );
			$grouped[ $dow ][] = $ev;
		}

		ob_start();
		?>
		<div class="efp-weekly-grid">
			<?php foreach ( $weekdays as $dow_num => $dow_label ) : ?>
				<div class="efp-weekly-col">
					<div class="efp-weekly-col-head"><?php echo esc_html( $dow_label ); ?></div>
					<div class="efp-weekly-col-body">
						<?php if ( empty( $grouped[ $dow_num ] ) ) : ?>
							<span class="efp-weekly-empty">—</span>
						<?php else : ?>
							<?php foreach ( $grouped[ $dow_num ] as $ev ) : ?>
								<button type="button"
									class="efp-weekly-chip efp-open-modal-trigger"
									data-event-id="<?php echo esc_attr( (string) $ev['id'] ); ?>"
									data-lang="<?php echo esc_attr( (string) ( $ctx['lang'] ?? 'L1' ) ); ?>"
									style="border-left-color:<?php echo esc_attr( (string) $ev['color'] ); ?>;">
									<small><?php echo esc_html( (string) $ev['instance']['start_time'] ); ?></small>
									<strong><?php echo esc_html( (string) $ev['title'] ); ?></strong>
								</button>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
