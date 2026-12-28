<?php
/**
 * Filters Plus & Real-Time AJAX Search Module (EventON-style Aesthetic + Configurable Visibility).
 *
 * Renders an aesthetic EventON-inspired search & filter bar where admins can
 * choose exactly which filters are visible in EventFlow Pro > Ajustes.
 *
 * @package EventFlowPro\Modules\Content
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Content;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FiltersPlusModule extends AbstractModule {

	public function get_id(): string {
		return 'filters_plus';
	}

	public function get_name(): string {
		return __( 'Filters Plus & Búsqueda AJAX', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Buscador AJAX y filtros estéticos configurables estilo EventON.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'content';
	}

	public function boot(): void {
		add_action( 'efp_render_filters_bar', array( $this, 'render_bar' ) );
	}

	/**
	 * Render aesthetic EventON-style search & configurable filters toolbar.
	 *
	 * @param array<string, mixed> $ctx Calendar context.
	 */
	public function render_bar( array $ctx ): void {
		$lang       = (string) ( $ctx['lang'] ?? 'L1' );
		$show_srch  = (bool) $this->options->get( 'filter_show_search', true );
		$show_cat   = (bool) $this->options->get( 'filter_show_category', true );
		$show_loc   = (bool) $this->options->get( 'filter_show_location', true );
		$show_org   = (bool) $this->options->get( 'filter_show_organizer', true );
		$show_price = (bool) $this->options->get( 'filter_show_price', true );
		$show_pills = (bool) $this->options->get( 'filter_show_color_pills', true );

		$categories = ( $show_cat || $show_pills ) ? get_terms( array( 'taxonomy' => PostTypes::TAX_TYPE, 'hide_empty' => false ) ) : array();
		$locations  = $show_loc ? get_terms( array( 'taxonomy' => PostTypes::TAX_LOCATION, 'hide_empty' => false ) ) : array();
		$organizers = $show_org ? get_terms( array( 'taxonomy' => PostTypes::TAX_ORGANIZER, 'hide_empty' => false ) ) : array();

		$has_dropdowns = $show_cat || $show_loc || $show_org || $show_price
			|| (bool) $this->options->get( 'filter_show_time_scope', true )
			|| (bool) $this->options->get( 'filter_show_orderby', true );

		if ( ! $show_srch && ! $has_dropdowns && ! $show_pills ) {
			return;
		}
		?>
		<div class="efp-filters-bar efp-filters-evo" data-efp-filters>
			<div class="efp-filters-toprow">
				<?php if ( $show_srch ) : ?>
					<div class="efp-filter-search-wrap">
						<span class="efp-search-icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
						</span>
						<input type="search"
							class="efp-filter-search"
							data-efp-filter="search"
							placeholder="<?php echo esc_attr( Translator::t( 'search_placeholder', 'Buscar eventos, lugares u organizadores...', $lang ) ); ?>" />
					</div>
				<?php endif; ?>

				<?php if ( $has_dropdowns ) : ?>
					<button type="button" class="efp-evo-filter-toggle" data-efp-toggle-filters aria-expanded="false">
						<span aria-hidden="true">&#9776;</span>
						<?php esc_html_e( 'Filtros', 'eventflow-pro' ); ?>
					</button>
				<?php endif; ?>
			</div>

			<?php if ( $show_pills && is_array( $categories ) && ! empty( $categories ) ) : ?>
				<div class="efp-color-cat-pills" role="group" aria-label="<?php esc_attr_e( 'Filtrar por categoría', 'eventflow-pro' ); ?>">
					<button type="button" class="efp-color-pill <?php echo empty( $ctx['category'] ) ? 'is-active' : ''; ?>" data-efp-cat-pill="" style="--efp-pill-color:#0f172a;">
						<?php echo esc_html( Translator::t( 'all_categories', 'Todas', $lang ) ); ?>
					</button>
					<?php foreach ( $categories as $term ) : ?>
						<?php $c = (string) get_term_meta( $term->term_id, '_efp_color', true ) ?: '#2563eb'; ?>
						<button type="button"
							class="efp-color-pill <?php echo ( (string) ( $ctx['category'] ?? '' ) === $term->slug ) ? 'is-active' : ''; ?>"
							data-efp-cat-pill="<?php echo esc_attr( $term->slug ); ?>"
							style="--efp-pill-color:<?php echo esc_attr( $c ); ?>;">
							<i class="efp-pill-dot"></i>
							<?php echo esc_html( $term->name ); ?>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( $has_dropdowns ) : ?>
				<div class="efp-filter-selects efp-filters-drawer" data-efp-filters-drawer hidden>
					<?php if ( $show_cat ) : ?>
						<div class="efp-filter-chip-field">
							<label><?php esc_html_e( 'Categoría', 'eventflow-pro' ); ?></label>
							<select class="efp-filter-select" data-efp-filter="category">
								<option value=""><?php echo esc_html( Translator::t( 'all_categories', 'Todas las categorías', $lang ) ); ?></option>
								<?php if ( is_array( $categories ) ) : ?>
									<?php foreach ( $categories as $term ) : ?>
										<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( (string) ( $ctx['category'] ?? '' ), $term->slug ); ?>>
											<?php echo esc_html( $term->name ); ?>
										</option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</div>
					<?php endif; ?>

					<?php if ( $show_loc ) : ?>
						<div class="efp-filter-chip-field">
							<label><?php esc_html_e( 'Ubicación', 'eventflow-pro' ); ?></label>
							<select class="efp-filter-select" data-efp-filter="location">
								<option value=""><?php echo esc_html( Translator::t( 'all_locations', 'Todas las ubicaciones', $lang ) ); ?></option>
								<?php if ( is_array( $locations ) ) : ?>
									<?php foreach ( $locations as $term ) : ?>
										<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( (string) ( $ctx['location'] ?? '' ), $term->slug ); ?>>
											<?php echo esc_html( $term->name ); ?>
										</option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</div>
					<?php endif; ?>

					<?php if ( $show_org ) : ?>
						<div class="efp-filter-chip-field">
							<label><?php esc_html_e( 'Organizador', 'eventflow-pro' ); ?></label>
							<select class="efp-filter-select" data-efp-filter="organizer">
								<option value=""><?php echo esc_html( Translator::t( 'all_organizers', 'Todos los organizadores', $lang ) ); ?></option>
								<?php if ( is_array( $organizers ) ) : ?>
									<?php foreach ( $organizers as $term ) : ?>
										<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( (string) ( $ctx['organizer'] ?? '' ), $term->slug ); ?>>
											<?php echo esc_html( $term->name ); ?>
										</option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</div>
					<?php endif; ?>

					<?php if ( $show_price ) : ?>
						<div class="efp-filter-chip-field">
							<label><?php esc_html_e( 'Precio', 'eventflow-pro' ); ?></label>
							<select class="efp-filter-select" data-efp-filter="price_filter">
								<option value=""><?php esc_html_e( 'Cualquier precio', 'eventflow-pro' ); ?></option>
								<option value="free"><?php esc_html_e( 'Gratis', 'eventflow-pro' ); ?></option>
								<option value="paid"><?php esc_html_e( 'De pago', 'eventflow-pro' ); ?></option>
							</select>
						</div>
					<?php endif; ?>

					<?php do_action( 'efp_render_filters_bar_extras', $ctx ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
