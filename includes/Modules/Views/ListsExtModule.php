<?php
/**
 * Event Lists Extended Module — Sort & Past/Upcoming Quick Controls.
 *
 * @package EventFlowPro\Modules\Views
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Views;

use EventFlowPro\Core\AbstractModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ListsExtModule extends AbstractModule {

	public function get_id(): string {
		return 'view_lists_ext';
	}

	public function get_name(): string {
		return __( 'Event Lists Extended', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Controles avanzados de ordenamiento y filtros pasado/futuro.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_action( 'efp_render_filters_bar_extras', array( $this, 'render_list_controls' ) );
	}

	/**
	 * Render past/upcoming toggle and sort order selector inside the filter bar.
	 */
	public function render_list_controls(): void {
		if ( $this->options->get( 'filter_show_time_scope', true ) ) :
			?>
			<div class="efp-filter-chip-field">
				<label><?php esc_html_e( 'Período', 'eventflow-pro' ); ?></label>
				<select class="efp-filter-select" data-efp-filter="time_scope" aria-label="<?php esc_attr_e( 'Período', 'eventflow-pro' ); ?>">
					<option value="all"><?php esc_html_e( 'Todos los eventos', 'eventflow-pro' ); ?></option>
					<option value="upcoming"><?php esc_html_e( 'Solo próximos', 'eventflow-pro' ); ?></option>
					<option value="past"><?php esc_html_e( 'Pasados (mes anterior atrás)', 'eventflow-pro' ); ?></option>
				</select>
			</div>
			<?php
		endif;

		if ( $this->options->get( 'filter_show_orderby', true ) ) :
			?>
			<div class="efp-filter-chip-field">
				<label><?php esc_html_e( 'Ordenar por', 'eventflow-pro' ); ?></label>
				<select class="efp-filter-select" data-efp-filter="orderby" aria-label="<?php esc_attr_e( 'Ordenar por', 'eventflow-pro' ); ?>">
					<option value="start_ts"><?php esc_html_e( 'Fecha de inicio', 'eventflow-pro' ); ?></option>
					<option value="end_ts"><?php esc_html_e( 'Fecha/hora de fin', 'eventflow-pro' ); ?></option>
				</select>
			</div>
			<div class="efp-filter-chip-field">
				<label><?php esc_html_e( 'Dirección', 'eventflow-pro' ); ?></label>
				<select class="efp-filter-select" data-efp-filter="order" aria-label="<?php esc_attr_e( 'Orden', 'eventflow-pro' ); ?>">
					<option value="ASC"><?php esc_html_e( 'Ascendente', 'eventflow-pro' ); ?></option>
					<option value="DESC"><?php esc_html_e( 'Descendente', 'eventflow-pro' ); ?></option>
				</select>
			</div>
			<?php
		endif;
	}
}
