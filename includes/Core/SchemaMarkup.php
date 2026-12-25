<?php
/**
 * Automatic Schema.org / JSON-LD Event Structured Data for SEO.
 *
 * Outputs rich Event JSON-LD in wp_head on single efp_event pages.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use EventFlowPro\Frontend\EventQuery;
use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SchemaMarkup {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'wp_head', array( $this, 'output_jsonld' ), 30 );
	}

	/**
	 * Output Schema.org Event JSON-LD for singular efp_event views.
	 */
	public function output_jsonld(): void {
		if ( ! $this->plugin->options()->get( 'enable_schema_jsonld', true ) ) {
			return;
		}

		if ( ! is_singular( PostTypes::CPT ) ) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$event = EventQuery::hydrate( $post );
		$inst  = $event['instance'];

		$status_map = array(
			'scheduled'    => 'https://schema.org/EventScheduled',
			'live_now'     => 'https://schema.org/EventScheduled',
			'cancelled'    => 'https://schema.org/EventCancelled',
			'postponed'    => 'https://schema.org/EventPostponed',
			'rescheduled'  => 'https://schema.org/EventRescheduled',
			'moved_online' => 'https://schema.org/EventMovedOnline',
		);

		$mode_map = array(
			'in_person' => 'https://schema.org/OfflineEventAttendanceMode',
			'online'    => 'https://schema.org/OnlineEventAttendanceMode',
			'hybrid'    => 'https://schema.org/MixedEventAttendanceMode',
		);

		$schema = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => $event['title'],
			'description'         => $event['excerpt'],
			'url'                 => $event['permalink'],
			'startDate'           => $inst['start_iso'],
			'endDate'             => $inst['end_iso'],
			'eventStatus'         => $status_map[ $event['status'] ] ?? 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => $mode_map[ $event['attendance_mode'] ] ?? 'https://schema.org/OfflineEventAttendanceMode',
		);

		if ( ! empty( $event['thumbnail'] ) ) {
			$schema['image'] = array( $event['thumbnail'] );
		}

		// Location (Place and/or VirtualLocation).
		$locations = array();
		if ( ! empty( $event['location'] ) && 'online' !== $event['attendance_mode'] ) {
			$loc   = $event['location'];
			$place = array(
				'@type' => 'Place',
				'name'  => $loc['name'],
			);
			if ( ! empty( $loc['address'] ) ) {
				$place['address'] = array(
					'@type'         => 'PostalAddress',
					'streetAddress' => $loc['address'],
				);
			}
			if ( '' !== $loc['lat'] && '' !== $loc['lng'] ) {
				$place['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $loc['lat'],
					'longitude' => (float) $loc['lng'],
				);
			}
			$locations[] = $place;
		}
		if ( in_array( $event['attendance_mode'], array( 'online', 'hybrid' ), true ) ) {
			$locations[] = array(
				'@type' => 'VirtualLocation',
				'url'   => ! empty( $event['virtual_url'] ) ? $event['virtual_url'] : $event['permalink'],
			);
		}
		if ( count( $locations ) === 1 ) {
			$schema['location'] = $locations[0];
		} elseif ( count( $locations ) > 1 ) {
			$schema['location'] = $locations;
		}

		if ( ! empty( $event['organizers'] ) ) {
			$org                 = $event['organizers'][0];
			$schema['organizer'] = array(
				'@type' => 'Organization',
				'name'  => $org['name'],
				'url'   => ! empty( $org['website'] ) ? $org['website'] : home_url( '/' ),
			);
		}

		if ( ! empty( $event['price_display'] ) ) {
			$numeric          = (float) preg_replace( '/[^0-9.]/', '', (string) $event['price_display'] );
			$schema['offers'] = array(
				'@type'         => 'Offer',
				'url'           => $event['permalink'],
				'price'         => $event['is_free'] ? '0' : number_format( $numeric, 2, '.', '' ),
				'priceCurrency' => 'USD',
				'availability'  => 'https://schema.org/InStock',
			);
		}

		printf(
			"\n<script type=\"application/ld+json\">%s</script>\n",
			wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		);
	}
}
