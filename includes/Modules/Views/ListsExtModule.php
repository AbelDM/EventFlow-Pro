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
		?>
		<select class="efp-filter-select" data-efp-filter="time_scope" aria-label="<?php esc_attr_e( 'Período', 'eventflow-pro' ); ?>">
			<option value="all"><?php esc_html_e( 'Todos los eventos', 'eventflow-pro' ); ?></option>
			<option value="upcoming"><?php esc_html_e( 'Solo próximos', 'eventflow-pro' ); ?></option>
			<option value="past"><?php esc_html_e( 'Solo pasados', 'eventflow-pro' ); ?></option>
		</select>
		<select class="efp-filter-select" data-efp-filter="orderby" aria-label="<?php esc_attr_e( 'Ordenar por', 'eventflow-pro' ); ?>">
			<option value="start_ts"><?php esc_html_e( 'Ordenar por fecha de inicio', 'eventflow-pro' ); ?></option>
			<option value="end_ts"><?php esc_html_e( 'Ordenar por fecha/hora de fin', 'eventflow-pro' ); ?></option>
		</select>
		<select class="efp-filter-select" data-efp-filter="order" aria-label="<?php esc_attr_e( 'Orden', 'eventflow-pro' ); ?>">
			<option value="ASC"><?php esc_html_e( 'Ascendente (Próximos primero)', 'eventflow-pro' ); ?></option>
			<option value="DESC"><?php esc_html_e( 'Descendente (Más recientes primero)', 'eventflow-pro' ); ?></option>
		</select>
		<?php
	}
}
