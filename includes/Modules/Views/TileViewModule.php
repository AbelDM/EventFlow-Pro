<?php
/**
 * Tile / Grid View Module — Modern Visual Event Cards.
 *
 * @package EventFlowPro\Modules\Views
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Views;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TileViewModule extends AbstractModule {

	public function get_id(): string {
		return 'view_tile';
	}

	public function get_name(): string {
		return __( 'Tile / Grid View', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Tarjetas visuales en cuadrícula moderna.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'tile' !== $view ) {
			return $html;
		}

		$lang = (string) ( $ctx['lang'] ?? 'L1' );
		if ( empty( $events ) ) {
			return '<div class="efp-empty-state">' . esc_html( Translator::t( 'no_events', 'No hay eventos programados para este período.', $lang ) ) . '</div>';
		}

		ob_start();
		?>
		<div class="efp-tile-grid">
			<?php foreach ( $events as $ev ) : ?>
				<?php
				$inst       = $ev['instance'];
				$start_ts   = (int) $inst['start_ts'];
				$day_num    = gmdate( 'd', $start_ts );
				$mon_abbr   = strtoupper( wp_date( 'M', $start_ts ) );
				$year_num   = gmdate( 'Y', $start_ts );
				$range_str  = (string) ( $inst['formatted_range'] ?? \EventFlowPro\Core\Recurrence::format_event_range( $inst ) );
				$mode       = (string) ( $ev['attendance_mode'] ?? 'in_person' );
				$mode_label = match ( $mode ) {
					'online' => Translator::t( 'virtual_event', 'Evento Virtual', $lang ),
					'hybrid' => Translator::t( 'hybrid_event', 'Híbrido', $lang ),
					default  => __( 'Presencial', 'eventflow-pro' ),
				};
				$bg_style = ! empty( $ev['thumbnail'] )
					? 'background-image:linear-gradient(180deg, rgba(15,23,42,0.22) 0%, rgba(15,23,42,0.90) 100%), url(' . esc_url( (string) $ev['thumbnail'] ) . ');'
					: 'background:linear-gradient(135deg, ' . esc_attr( (string) $ev['color'] ) . ' 0%, #0f172a 100%);';
				?>
				<article class="efp-tile-card efp-open-modal-trigger"
					role="button"
					tabindex="0"
					data-event-id="<?php echo esc_attr( (string) $ev['id'] ); ?>"
					data-lang="<?php echo esc_attr( $lang ); ?>"
					style="<?php echo esc_attr( $bg_style ); ?>">
					<div class="efp-tile-top">
						<span class="efp-tile-date">
							<strong class="efp-tile-day"><?php echo esc_html( $day_num ); ?></strong>
							<small class="efp-tile-mon"><?php echo esc_html( $mon_abbr ); ?></small>
							<small class="efp-tile-year"><?php echo esc_html( $year_num ); ?></small>
						</span>
						<div class="efp-tile-badges">
							<span class="efp-pill-badge efp-pill-mode efp-pill-mode-<?php echo esc_attr( $mode ); ?>"><?php echo esc_html( $mode_label ); ?></span>
							<?php if ( ! empty( $ev['is_finished'] ) ) : ?>
								<span class="efp-pill-badge efp-pill-finished"><?php echo esc_html( Translator::t( 'status_finished', 'FINALIZADO', $lang ) ); ?></span>
							<?php elseif ( ! empty( $ev['featured'] ) ) : ?>
								<span class="efp-pill-badge efp-pill-featured"><?php echo esc_html( Translator::t( 'featured', 'Destacado', $lang ) ); ?></span>
							<?php endif; ?>
						</div>
					</div>
					<div class="efp-tile-bottom">
						<h3><?php echo esc_html( (string) $ev['title'] ); ?></h3>
						<p class="efp-tile-datetime">&#128197; <?php echo esc_html( $range_str ); ?></p>
						<?php if ( ! empty( $ev['location']['name'] ) ) : ?>
							<p class="efp-tile-loc">&#128205; <?php echo esc_html( (string) $ev['location']['name'] ); ?></p>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
