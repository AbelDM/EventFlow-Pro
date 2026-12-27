<?php
/**
 * Event Slider Module — Responsive Touch Carousel View.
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

final class SliderViewModule extends AbstractModule {

	public function get_id(): string {
		return 'view_slider';
	}

	public function get_name(): string {
		return __( 'Event Slider', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Carrusel horizontal táctil y responsivo para eventos.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'slider' !== $view ) {
			return $html;
		}

		$lang = (string) ( $ctx['lang'] ?? 'L1' );
		if ( empty( $events ) ) {
			return '<div class="efp-empty-state">' . esc_html( Translator::t( 'no_events', 'No hay eventos programados para este período.', $lang ) ) . '</div>';
		}

		ob_start();
		?>
		<div class="efp-slider-wrap" data-efp-slider>
			<button type="button" class="efp-slider-nav efp-slider-prev" data-efp-slide-dir="-1" aria-label="<?php esc_attr_e( 'Anterior', 'eventflow-pro' ); ?>">&lsaquo;</button>
			<div class="efp-slider-track" data-efp-slider-track>
				<?php foreach ( $events as $ev ) : ?>
					<article class="efp-slide-card efp-open-modal-trigger"
						role="button"
						tabindex="0"
						data-event-id="<?php echo esc_attr( (string) $ev['id'] ); ?>"
						data-lang="<?php echo esc_attr( $lang ); ?>">
						<div class="efp-slide-media" style="background-color:<?php echo esc_attr( (string) $ev['color'] ); ?>;">
							<?php if ( ! empty( $ev['thumbnail'] ) ) : ?>
								<img src="<?php echo esc_url( (string) $ev['thumbnail'] ); ?>" alt="<?php echo esc_attr( (string) $ev['title'] ); ?>" loading="lazy" />
							<?php endif; ?>
							<span class="efp-slide-date"><?php echo esc_html( (string) ( $ev['instance']['start_date_dmy'] ?? $ev['instance']['start_date'] ) ); ?></span>
						</div>
						<div class="efp-slide-body">
							<h3><?php echo esc_html( (string) $ev['title'] ); ?></h3>
							<p><?php echo esc_html( (string) $ev['excerpt'] ); ?></p>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
			<button type="button" class="efp-slider-nav efp-slider-next" data-efp-slide-dir="1" aria-label="<?php esc_attr_e( 'Siguiente', 'eventflow-pro' ); ?>">&rsaquo;</button>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
