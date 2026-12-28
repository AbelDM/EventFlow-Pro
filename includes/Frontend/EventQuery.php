<?php
/**
 * Event Query & Hydration Engine for EventFlow Pro.
 *
 * @package EventFlowPro\Frontend
 */

declare(strict_types=1);

namespace EventFlowPro\Frontend;

use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Recurrence;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EventQuery {

	/**
	 * Query events using normalized shortcode/AJAX parameters.
	 *
	 * @param array<string, mixed> $args Filter & pagination parameters.
	 * @return array{events: array<int, array<string, mixed>>, total: int, has_more: bool, page: int}
	 */
	public static function query( array $args = array() ): array {
		$defaults = array(
			'month'         => 0,
			'year'          => 0,
			'day'           => 0,
			'category'      => '',
			'location'      => '',
			'organizer'     => '',
			'search'        => '',
			'featured_only' => false,
			'happening_now' => false,
			'hide_past'     => false,
			'past_only'     => false,
			'price_filter'  => '', // '' | 'free' | 'paid'
			'exclude_ids'   => '',
			'limit'         => 10,
			'page'          => 1,
			'orderby'       => 'start_ts', // start_ts | end_ts
			'order'         => 'ASC',
		);

		$args     = wp_parse_args( $args, $defaults );
		$limit    = max( 1, min( 100, (int) $args['limit'] ) );
		$page     = max( 1, (int) $args['page'] );
		$order    = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$meta_key = 'end_ts' === sanitize_key( (string) $args['orderby'] ) ? '_efp_end_ts' : '_efp_start_ts';

		$tax_query  = array();
		$meta_query = array();

		if ( '' !== (string) $args['category'] ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_TYPE,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', (string) $args['category'] ) ),
			);
		}

		if ( '' !== (string) $args['location'] ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_LOCATION,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', (string) $args['location'] ) ),
			);
		}

		if ( '' !== (string) $args['organizer'] ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_ORGANIZER,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', (string) $args['organizer'] ) ),
			);
		}

		if ( ! empty( $args['featured_only'] ) ) {
			$meta_query[] = array(
				'key'   => '_efp_featured',
				'value' => '1',
			);
		}

		$now = time();
		if ( ! empty( $args['happening_now'] ) ) {
			// Events currently happening right now (active on current day and time).
			$meta_query[] = array(
				'key'     => '_efp_start_ts',
				'value'   => $now,
				'compare' => '<=',
				'type'    => 'NUMERIC',
			);
			$meta_query[] = array(
				'key'     => '_efp_end_ts',
				'value'   => $now,
				'compare' => '>=',
				'type'    => 'NUMERIC',
			);
		} elseif ( ! empty( $args['hide_past'] ) ) {
			$meta_query[] = array(
				'key'     => '_efp_end_ts',
				'value'   => $now,
				'compare' => '>=',
				'type'    => 'NUMERIC',
			);
		} elseif ( ! empty( $args['past_only'] ) ) {
			// Past events = strictly from the previous month backwards in site timezone (e.g. in December -> November and earlier only).
			$site_tz             = wp_timezone();
			$first_of_this_month = ( new \DateTimeImmutable( 'first day of this month 00:00:00', $site_tz ) )->getTimestamp();
			$meta_query[]        = array(
				'key'     => '_efp_start_ts',
				'value'   => array( 1, $first_of_this_month - 1 ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
			$meta_query[]        = array(
				'key'     => '_efp_end_ts',
				'value'   => array( 1, $first_of_this_month - 1 ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
		}

		$year  = (int) $args['year'];
		$month = (int) $args['month'];
		$day   = (int) $args['day'];

		if ( $year > 0 && $month >= 1 && $month <= 12 ) {
			if ( $day >= 1 && $day <= 31 ) {
				$range_start = gmmktime( 0, 0, 0, $month, $day, $year );
				$range_end   = gmmktime( 23, 59, 59, $month, $day, $year );
			} else {
				$range_start = gmmktime( 0, 0, 0, $month, 1, $year );
				$range_end   = gmmktime( 23, 59, 59, $month, (int) gmdate( 't', $range_start ), $year );
			}

			$meta_query[] = array(
				'key'     => '_efp_start_ts',
				'value'   => array( $range_start, $range_end ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
		} elseif ( $year > 0 ) {
			$meta_query[] = array(
				'key'     => '_efp_start_ts',
				'value'   => array( gmmktime( 0, 0, 0, 1, 1, $year ), gmmktime( 23, 59, 59, 12, 31, $year ) ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
		}

		// Security (EventON 5.1.3): strictly publish-only, exclude private/drafts and excluded IDs.
		$exclude = array_values( array_filter( array_map( 'absint', explode( ',', (string) $args['exclude_ids'] ) ) ) );

		$query_args = array(
			'post_type'      => PostTypes::CPT,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => $limit,
			'paged'          => $page,
			's'              => sanitize_text_field( (string) $args['search'] ),
			'meta_key'       => $meta_key,
			'orderby'        => 'meta_value_num',
			'order'          => $order,
		);

		if ( ! empty( $exclude ) ) {
			$query_args['post__not_in'] = $exclude;
		}

		if ( ! empty( $tax_query ) ) {
			$tax_query['relation']   = 'AND';
			$query_args['tax_query'] = $tax_query;
		}
		if ( ! empty( $meta_query ) ) {
			$meta_query['relation']   = 'AND';
			$query_args['meta_query'] = $meta_query;
		}

		$wp_query = new \WP_Query( $query_args );
		$events   = array();

		foreach ( $wp_query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$hydrated = self::hydrate( $post );

			// Apply optional price filter (free / paid).
			if ( 'free' === $args['price_filter'] && ! $hydrated['is_free'] ) {
				continue;
			}
			if ( 'paid' === $args['price_filter'] && $hydrated['is_free'] ) {
				continue;
			}

			$events[] = $hydrated;
		}

		$total    = (int) $wp_query->found_posts;
		$has_more = ( $page * $limit ) < $total;

		return array(
			'events'   => $events,
			'total'    => $total,
			'has_more' => $has_more,
			'page'     => $page,
		);
	}

	/**
	 * Fetch the single next upcoming event starting strictly after the current time.
	 * Used by the EventON-style Live Now Calendar ("Próximo evento en <contador>").
	 *
	 * @param array<string, mixed> $args Optional taxonomy/exclusion filters.
	 * @return array<string, mixed>|null
	 */
	public static function query_next_upcoming( array $args = array() ): ?array {
		$tax_query = array();
		if ( ! empty( $args['category'] ) ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_TYPE,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', (string) $args['category'] ) ),
			);
		}
		if ( ! empty( $args['location'] ) ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_LOCATION,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', (string) $args['location'] ) ),
			);
		}
		if ( ! empty( $args['organizer'] ) ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_ORGANIZER,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', (string) $args['organizer'] ) ),
			);
		}

		$exclude = ! empty( $args['exclude_ids'] )
			? array_values( array_filter( array_map( 'absint', explode( ',', (string) $args['exclude_ids'] ) ) ) )
			: array();

		$q_args = array(
			'post_type'      => PostTypes::CPT,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => 1,
			'meta_key'       => '_efp_start_ts',
			'orderby'        => 'meta_value_num',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_efp_start_ts',
					'value'   => time(),
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		);

		if ( ! empty( $exclude ) ) {
			$q_args['post__not_in'] = $exclude;
		}
		if ( ! empty( $tax_query ) ) {
			$tax_query['relation'] = 'AND';
			$q_args['tax_query']   = $tax_query;
		}

		$wp_q = new \WP_Query( $q_args );
		if ( empty( $wp_q->posts ) || ! $wp_q->posts[0] instanceof \WP_Post ) {
			return null;
		}

		return self::hydrate( $wp_q->posts[0] );
	}

	/**
	 * Hydrate a single WP_Post into a normalized, view-ready event array.
	 *
	 * @return array<string, mixed>
	 */
	public static function hydrate( \WP_Post $post ): array {
		$id        = $post->ID;
		$instances = Recurrence::get_instances( $id, 12 );
		$primary   = $instances[0] ?? array(
			'repeat_interval' => 0,
			'start_ts'        => (int) get_post_meta( $id, '_efp_start_ts', true ) ?: strtotime( $post->post_date_gmt ),
			'end_ts'          => (int) get_post_meta( $id, '_efp_end_ts', true ) ?: ( strtotime( $post->post_date_gmt ) + HOUR_IN_SECONDS ),
			'start_iso'       => gmdate( DATE_ATOM, strtotime( $post->post_date_gmt ) ),
			'end_iso'         => gmdate( DATE_ATOM, strtotime( $post->post_date_gmt ) + HOUR_IN_SECONDS ),
			'start_date'      => gmdate( 'Y-m-d', strtotime( $post->post_date_gmt ) ),
			'start_time'      => gmdate( 'H:i', strtotime( $post->post_date_gmt ) ),
			'end_date'        => gmdate( 'Y-m-d', strtotime( $post->post_date_gmt ) ),
			'end_time'        => gmdate( 'H:i', strtotime( $post->post_date_gmt ) + HOUR_IN_SECONDS ),
			'timezone'        => (string) get_post_meta( $id, '_efp_timezone', true ) ?: wp_timezone_string(),
			'duration_mode'   => (string) get_post_meta( $id, '_efp_duration_mode', true ) ?: 'standard',
		);

		$categories = array();
		$cat_terms  = get_the_terms( $id, PostTypes::TAX_TYPE );
		if ( is_array( $cat_terms ) ) {
			foreach ( $cat_terms as $t ) {
				$categories[] = array(
					'id'    => $t->term_id,
					'name'  => $t->name,
					'slug'  => $t->slug,
					'color' => (string) get_term_meta( $t->term_id, '_efp_color', true ) ?: '#2563eb',
					'icon'  => (string) get_term_meta( $t->term_id, '_efp_icon', true ),
				);
			}
		}

		$location  = null;
		$loc_terms = get_the_terms( $id, PostTypes::TAX_LOCATION );
		if ( is_array( $loc_terms ) && ! empty( $loc_terms ) ) {
			$loc      = $loc_terms[0];
			$location = array(
				'id'      => $loc->term_id,
				'name'    => $loc->name,
				'slug'    => $loc->slug,
				'address' => (string) get_term_meta( $loc->term_id, '_efp_address', true ),
				'phone'   => (string) get_term_meta( $loc->term_id, '_efp_phone', true ),
				'lat'     => (string) get_term_meta( $loc->term_id, '_efp_lat', true ),
				'lng'     => (string) get_term_meta( $loc->term_id, '_efp_lng', true ),
				'link'    => (string) get_term_meta( $loc->term_id, '_efp_link', true ),
			);
		}

		// Event-level exact pinned location (Leaflet map picker inside Event editor).
		$ev_loc_name = trim( (string) get_post_meta( $id, '_efp_location_name', true ) );
		$ev_loc_addr = trim( (string) get_post_meta( $id, '_efp_location_address', true ) );
		$ev_loc_tel  = trim( (string) get_post_meta( $id, '_efp_location_phone', true ) );
		$ev_loc_lat  = trim( (string) get_post_meta( $id, '_efp_location_lat', true ) );
		$ev_loc_lng  = trim( (string) get_post_meta( $id, '_efp_location_lng', true ) );

		if ( '' !== $ev_loc_lat || '' !== $ev_loc_lng || '' !== $ev_loc_name || '' !== $ev_loc_addr ) {
			if ( null === $location ) {
				$location = array(
					'id'      => 0,
					'name'    => '' !== $ev_loc_name ? $ev_loc_name : ( '' !== $ev_loc_addr ? $ev_loc_addr : __( 'Ubicación del evento', 'eventflow-pro' ) ),
					'slug'    => '',
					'address' => $ev_loc_addr,
					'phone'   => $ev_loc_tel,
					'lat'     => $ev_loc_lat,
					'lng'     => $ev_loc_lng,
					'link'    => '',
				);
			} else {
				if ( '' !== $ev_loc_name ) {
					$location['name'] = $ev_loc_name;
				}
				if ( '' !== $ev_loc_addr ) {
					$location['address'] = $ev_loc_addr;
				}
				if ( '' !== $ev_loc_tel ) {
					$location['phone'] = $ev_loc_tel;
				}
				if ( '' !== $ev_loc_lat && '' !== $ev_loc_lng ) {
					$location['lat'] = $ev_loc_lat;
					$location['lng'] = $ev_loc_lng;
				}
			}
		}

		$organizers = array();
		$org_terms  = get_the_terms( $id, PostTypes::TAX_ORGANIZER );
		if ( is_array( $org_terms ) ) {
			foreach ( $org_terms as $o ) {
				$organizers[] = array(
					'id'      => $o->term_id,
					'name'    => $o->name,
					'email'   => (string) get_term_meta( $o->term_id, '_efp_email', true ),
					'phone'   => (string) get_term_meta( $o->term_id, '_efp_phone', true ),
					'website' => (string) get_term_meta( $o->term_id, '_efp_website', true ),
					'avatar'  => (string) get_term_meta( $o->term_id, '_efp_avatar', true ),
				);
			}
		}
		$direct_orgs = get_post_meta( $id, '_efp_event_organizers_logos', true );
		if ( is_array( $direct_orgs ) ) {
			foreach ( $direct_orgs as $do ) {
				if ( ! is_array( $do ) || ( empty( $do['logo'] ) && empty( $do['name'] ) ) ) {
					continue;
				}
				$organizers[] = array(
					'id'      => 0,
					'name'    => (string) ( $do['name'] ?? '' ),
					'email'   => '',
					'phone'   => '',
					'website' => (string) ( $do['url'] ?? '' ),
					'avatar'  => (string) ( $do['logo'] ?? '' ),
				);
			}
		}

		$vendors      = array();
		$vendor_terms = get_the_terms( $id, PostTypes::TAX_VENDOR );
		if ( is_array( $vendor_terms ) ) {
			foreach ( $vendor_terms as $v ) {
				$vendors[] = array(
					'id'      => $v->term_id,
					'name'    => $v->name,
					'email'   => (string) get_term_meta( $v->term_id, '_efp_email', true ),
					'phone'   => (string) get_term_meta( $v->term_id, '_efp_phone', true ),
					'website' => (string) get_term_meta( $v->term_id, '_efp_website', true ),
					'logo'    => (string) get_term_meta( $v->term_id, '_efp_logo', true ),
				);
			}
		}
		$direct_sponsors = get_post_meta( $id, '_efp_event_sponsors_logos', true );
		if ( is_array( $direct_sponsors ) ) {
			foreach ( $direct_sponsors as $ds ) {
				if ( ! is_array( $ds ) || ( empty( $ds['logo'] ) && empty( $ds['name'] ) ) ) {
					continue;
				}
				$vendors[] = array(
					'id'      => 0,
					'name'    => (string) ( $ds['name'] ?? '' ),
					'email'   => '',
					'phone'   => '',
					'website' => (string) ( $ds['url'] ?? '' ),
					'logo'    => (string) ( $ds['logo'] ?? '' ),
				);
			}
		}

		$price_display = trim( (string) get_post_meta( $id, '_efp_price_display', true ) );
		$numeric_price = (float) preg_replace( '/[^0-9.]/', '', $price_display );
		$is_free       = '' === $price_display || 0.0 === $numeric_price || str_contains( strtolower( $price_display ), 'gratis' ) || str_contains( strtolower( $price_display ), 'free' );

		$color = (string) get_post_meta( $id, '_efp_color', true );
		if ( '' === $color && ! empty( $categories[0]['color'] ) ) {
			$color = (string) $categories[0]['color'];
		}
		if ( '' === $color ) {
			$color = '#2563eb';
		}

		$faqs        = get_post_meta( $id, '_efp_faqs', true );
		$highlights  = get_post_meta( $id, '_efp_highlights', true );
		$related     = get_post_meta( $id, '_efp_related_events', true );
		$custom_meta = get_post_meta( $id, '_efp_custom_meta', true );

		$now_ts         = time();
		$start_ts_val   = (int) $primary['start_ts'];
		$end_ts_val     = (int) $primary['end_ts'];
		$dur_seconds    = max( 0, $end_ts_val - $start_ts_val );
		$duration_human = self::format_duration( $dur_seconds );
		$is_finished    = $end_ts_val > 0 && $end_ts_val < $now_ts;
		$is_now         = $start_ts_val > 0 && $start_ts_val <= $now_ts && $end_ts_val >= $now_ts;

		if ( empty( $primary['start_date_dmy'] ) ) {
			$primary['start_date_dmy'] = Recurrence::format_dmy( $start_ts_val, (string) $primary['timezone'], false );
		}
		if ( empty( $primary['end_date_dmy'] ) ) {
			$primary['end_date_dmy'] = Recurrence::format_dmy( $end_ts_val, (string) $primary['timezone'], false );
		}
		if ( empty( $primary['start_time_ampm'] ) ) {
			$primary['start_time_ampm'] = Recurrence::format_time_ampm( $start_ts_val, (string) $primary['timezone'] );
		}
		if ( empty( $primary['end_time_ampm'] ) ) {
			$primary['end_time_ampm'] = Recurrence::format_time_ampm( $end_ts_val, (string) $primary['timezone'] );
		}
		if ( empty( $primary['formatted_range'] ) ) {
			$primary['formatted_range'] = Recurrence::format_event_range( $primary );
		}

		$reg_enabled = (bool) get_post_meta( $id, '_efp_reg_enabled', true );
		$reg_mode    = (string) get_post_meta( $id, '_efp_reg_mode', true ) ?: 'form_modal';
		$reg_btn     = trim( (string) get_post_meta( $id, '_efp_reg_btn_text', true ) );
		$reg_sc      = trim( (string) get_post_meta( $id, '_efp_reg_shortcode', true ) );
		$reg_url     = trim( (string) get_post_meta( $id, '_efp_reg_external_url', true ) );
		$reg_cap     = absint( get_post_meta( $id, '_efp_reg_capacity', true ) );

		return array(
			'id'                  => $id,
			'title'               => get_the_title( $id ),
			'subtitle'            => (string) get_post_meta( $id, '_efp_subtitle', true ),
			'permalink'           => (string) get_permalink( $id ),
			'excerpt'             => wp_strip_all_tags( (string) ( $post->post_excerpt ?: wp_trim_words( $post->post_content, 28 ) ) ),
			'content'             => apply_filters( 'the_content', $post->post_content ),
			'thumbnail'           => (string) get_the_post_thumbnail_url( $id, 'large' ),
			'thumbnail_full'      => (string) get_the_post_thumbnail_url( $id, 'full' ),
			'custom_thumb'        => (string) get_post_meta( $id, '_efp_custom_thumb_url', true ),
			'color'               => $color,
			'color_scheme'        => (string) get_post_meta( $id, '_efp_color_scheme', true ) ?: 'auto',
			'eventtop_text_color' => (string) get_post_meta( $id, '_efp_eventtop_text_color', true ),
			'hide_single_title'   => (bool) get_post_meta( $id, '_efp_hide_single_title', true ),
			'countdown_enabled'   => (bool) get_post_meta( $id, '_efp_countdown_enabled', true ),
			'checkin_time'        => (string) get_post_meta( $id, '_efp_checkin_time', true ),
			'duration_human'      => $duration_human,
			'is_finished'         => $is_finished,
			'is_happening_now'    => $is_now,
			'featured'            => (bool) get_post_meta( $id, '_efp_featured', true ),
			'status'              => (string) get_post_meta( $id, '_efp_event_status', true ) ?: 'scheduled',
			'status_reason'       => (string) get_post_meta( $id, '_efp_status_reason', true ),
			'interaction'         => (string) get_post_meta( $id, '_efp_interaction', true ) ?: 'default',
			'external_url'        => (string) get_post_meta( $id, '_efp_external_url', true ),
			'price_display'       => $price_display,
			'is_free'             => $is_free,
			'attendance_mode'     => (string) get_post_meta( $id, '_efp_attendance_mode', true ) ?: 'in_person',
			'virtual_platform'    => (string) get_post_meta( $id, '_efp_virtual_platform', true ) ?: 'zoom',
			'virtual_url'         => (string) get_post_meta( $id, '_efp_virtual_url', true ),
			'virtual_passcode'    => (string) get_post_meta( $id, '_efp_virtual_passcode', true ),
			'virtual_access'      => (string) get_post_meta( $id, '_efp_virtual_access', true ) ?: 'public',
			'reg_enabled'         => $reg_enabled,
			'reg_mode'            => $reg_mode,
			'reg_btn_text'        => $reg_btn,
			'reg_shortcode'       => $reg_sc,
			'reg_external_url'    => $reg_url,
			'reg_capacity'        => $reg_cap,
			'highlights'          => is_array( $highlights ) ? $highlights : array(),
			'health_notes'        => (string) get_post_meta( $id, '_efp_health_notes', true ),
			'faqs'                => is_array( $faqs ) ? $faqs : array(),
			'custom_meta'         => is_array( $custom_meta ) ? $custom_meta : array(),
			'related_ids'         => is_array( $related ) ? array_map( 'intval', $related ) : array(),
			'categories'          => $categories,
			'location'            => $location,
			'organizers'          => $organizers,
			'vendors'             => $vendors,
			'instance'            => $primary,
			'instances'           => $instances,
			'ics_url'             => Recurrence::get_ics_url( $id, (int) $primary['repeat_interval'] ),
			'gcal_url'            => Recurrence::get_google_calendar_url( $id, (int) $primary['repeat_interval'] ),
		);
	}

	/**
	 * Convert seconds into a concise human-readable duration (e.g. "2h 30m", "3 días").
	 */
	public static function format_duration( int $seconds ): string {
		if ( $seconds <= 0 ) {
			return '';
		}
		$days    = intdiv( $seconds, DAY_IN_SECONDS );
		$seconds %= DAY_IN_SECONDS;
		$hours   = intdiv( $seconds, HOUR_IN_SECONDS );
		$mins    = intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS );

		$parts = array();
		if ( $days > 0 ) {
			$parts[] = $days . 'd';
		}
		if ( $hours > 0 ) {
			$parts[] = $hours . 'h';
		}
		if ( $mins > 0 && $days === 0 ) {
			$parts[] = $mins . 'm';
		}

		return implode( ' ', $parts );
	}
}
