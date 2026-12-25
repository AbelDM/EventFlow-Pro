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
				$bg_style = ! empty( $ev['thumbnail'] )
					? 'background-image:linear-gradient(180deg, rgba(15,23,42,0.18) 0%, rgba(15,23,42,0.88) 100%), url(' . esc_url( (string) $ev['thumbnail'] ) . ');'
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
							<strong><?php echo esc_html( gmdate( 'd', (int) $ev['instance']['start_ts'] ) ); ?></strong>
							<small><?php echo esc_html( strtoupper( wp_date( 'M', (int) $ev['instance']['start_ts'] ) ) ); ?></small>
						</span>
						<?php if ( ! empty( $ev['featured'] ) ) : ?>
							<span class="efp-pill-badge efp-pill-featured"><?php echo esc_html( Translator::t( 'featured', 'Destacado', $lang ) ); ?></span>
						<?php endif; ?>
					</div>
					<div class="efp-tile-bottom">
						<h3><?php echo esc_html( (string) $ev['title'] ); ?></h3>
						<p><?php echo esc_html( (string) $ev['instance']['start_time'] . ( ! empty( $ev['location']['name'] ) ? ' · ' . $ev['location']['name'] : '' ) ); ?></p>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
