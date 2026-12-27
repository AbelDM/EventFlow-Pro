<?php
/**
 * Events Map Module — Interactive OpenStreetMap (Leaflet.js) & Optional Google Maps
 * with Grouped Numeric Location Markers.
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

final class MapViewModule extends AbstractModule {

	public function get_id(): string {
		return 'view_map';
	}

	public function get_name(): string {
		return __( 'Events Map (OSM / Google Maps)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Mapa interactivo con marcadores numéricos agrupados.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'views';
	}

	public function boot(): void {
		add_filter( 'efp_render_calendar_view', array( $this, 'render' ), 10, 4 );
	}

	public function render( string $html, string $view, array $events, array $ctx ): string {
		if ( 'map' !== $view ) {
			return $html;
		}

		$lang   = (string) ( $ctx['lang'] ?? 'L1' );
		$groups = array();

		foreach ( $events as $ev ) {
			$loc = $ev['location'] ?? null;
			if ( ! is_array( $loc ) || '' === (string) $loc['lat'] || '' === (string) $loc['lng'] ) {
				continue;
			}
			$key = round( (float) $loc['lat'], 4 ) . ',' . round( (float) $loc['lng'], 4 );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'lat'      => (float) $loc['lat'],
					'lng'      => (float) $loc['lng'],
					'location' => (string) $loc['name'],
					'address'  => (string) $loc['address'],
					'events'   => array(),
				);
			}
			$groups[ $key ]['events'][] = array(
				'id'    => (int) $ev['id'],
				'title' => (string) $ev['title'],
				'date'  => (string) ( $ev['instance']['start_date_dmy'] ?? $ev['instance']['start_date'] ) . ' ' . (string) $ev['instance']['start_time'],
				'url'   => (string) $ev['permalink'],
				'color' => (string) $ev['color'],
			);
		}

		$markers = array_values( $groups );

		if ( empty( $markers ) ) {
			return '<div class="efp-empty-state">' . esc_html__( 'No hay eventos con coordenadas de ubicación (latitud/longitud) configuradas para mostrar en el mapa.', 'eventflow-pro' ) . '</div>';
		}

		ob_start();
		?>
		<div class="efp-map-view-wrap">
			<div class="efp-events-map-canvas"
				data-efp-map
				data-markers="<?php echo esc_attr( (string) wp_json_encode( $markers ) ); ?>"
				data-lang="<?php echo esc_attr( $lang ); ?>">
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
