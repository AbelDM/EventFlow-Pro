<?php
/**
 * Filters Plus & Real-Time AJAX Search Module.
 *
 * Renders live search input and combinable taxonomy/price/time filters.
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
		return __( 'Buscador AJAX en tiempo real y filtros combinables por categoría, ubicación, organizador y precio.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'content';
	}

	public function boot(): void {
		add_action( 'efp_render_filters_bar', array( $this, 'render_bar' ) );
	}

	/**
	 * Render real-time search & combinable filters toolbar.
	 *
	 * @param array<string, mixed> $ctx Calendar context.
	 */
	public function render_bar( array $ctx ): void {
		$lang       = (string) ( $ctx['lang'] ?? 'L1' );
		$categories = get_terms( array( 'taxonomy' => PostTypes::TAX_TYPE, 'hide_empty' => false ) );
		$locations  = get_terms( array( 'taxonomy' => PostTypes::TAX_LOCATION, 'hide_empty' => false ) );
		$organizers = get_terms( array( 'taxonomy' => PostTypes::TAX_ORGANIZER, 'hide_empty' => false ) );
		?>
		<div class="efp-filters-bar" data-efp-filters>
			<div class="efp-filter-search-wrap">
				<input type="search"
					class="efp-filter-search"
					data-efp-filter="search"
					placeholder="<?php echo esc_attr( Translator::t( 'search_placeholder', 'Buscar eventos, lugares u organizadores...', $lang ) ); ?>" />
			</div>

			<div class="efp-filter-selects">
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

				<select class="efp-filter-select" data-efp-filter="price_filter">
					<option value=""><?php esc_html_e( 'Cualquier precio', 'eventflow-pro' ); ?></option>
					<option value="free"><?php esc_html_e( 'Gratis', 'eventflow-pro' ); ?></option>
					<option value="paid"><?php esc_html_e( 'De pago', 'eventflow-pro' ); ?></option>
				</select>

				<?php do_action( 'efp_render_filters_bar_extras', $ctx ); ?>
			</div>

			<?php if ( is_array( $categories ) && ! empty( $categories ) ) : ?>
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
		</div>
		<?php
	}
}
