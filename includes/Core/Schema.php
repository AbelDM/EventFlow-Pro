<?php
/**
 * Database Schema Manager for EventFlow Pro.
 *
 * Defines and migrates all custom SQL tables used by Ticketing, Bookings,
 * Seat Maps, RSVP, Waitlist, Wishlists, Polls, Points, and Analytics.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema {

	/**
	 * Run database schema creation or upgrade if DB version changed.
	 */
	public static function maybe_upgrade(): void {
		$installed_version = (string) get_option( 'efp_db_version', '' );

		if ( version_compare( $installed_version, EFP_DB_VERSION, '<' ) ) {
			self::create_tables();
			update_option( 'efp_db_version', EFP_DB_VERSION, false );
		}
	}

	/**
	 * Create or update all custom tables via WordPress dbDelta().
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$prefix          = $wpdb->prefix . 'efp_';

		$sql = array();

		// 1. Tickets & QR Check-in records.
		$sql[] = "CREATE TABLE {$prefix}tickets (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			repeat_interval int(11) NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ticket_code varchar(64) NOT NULL,
			qr_token varchar(128) NOT NULL,
			attendee_name varchar(191) NOT NULL DEFAULT '',
			attendee_email varchar(191) NOT NULL DEFAULT '',
			seat_key varchar(64) NOT NULL DEFAULT '',
			booking_slot_id bigint(20) unsigned NOT NULL DEFAULT 0,
			price decimal(12,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT 'USD',
			status varchar(32) NOT NULL DEFAULT 'active',
			checkin_status varchar(20) NOT NULL DEFAULT 'pending',
			checkin_at datetime NULL DEFAULT NULL,
			checkin_by bigint(20) unsigned NOT NULL DEFAULT 0,
			meta longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_ticket_code (ticket_code),
			UNIQUE KEY uniq_qr_token (qr_token),
			KEY idx_event_interval (event_id, repeat_interval),
			KEY idx_order_id (order_id),
			KEY idx_attendee_email (attendee_email),
			KEY idx_checkin_status (event_id, checkin_status)
		) {$charset_collate};";

		// 2. RSVP Registrations.
		$sql[] = "CREATE TABLE {$prefix}rsvps (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			repeat_interval int(11) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			rsvp_code varchar(64) NOT NULL,
			first_name varchar(120) NOT NULL DEFAULT '',
			last_name varchar(120) NOT NULL DEFAULT '',
			email varchar(191) NOT NULL,
			phone varchar(40) NOT NULL DEFAULT '',
			party_size smallint(5) unsigned NOT NULL DEFAULT 1,
			rsvp_status varchar(20) NOT NULL DEFAULT 'yes',
			checkin_status varchar(20) NOT NULL DEFAULT 'pending',
			checkin_at datetime NULL DEFAULT NULL,
			invitee_token varchar(64) NOT NULL DEFAULT '',
			notes text NULL,
			meta longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_rsvp_code (rsvp_code),
			KEY idx_event_status (event_id, repeat_interval, rsvp_status),
			KEY idx_email_event (email, event_id),
			KEY idx_user_id (user_id)
		) {$charset_collate};";

		// 3. RSVP & Ticket Waitlist.
		$sql[] = "CREATE TABLE {$prefix}waitlist (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			repeat_interval int(11) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			full_name varchar(191) NOT NULL DEFAULT '',
			email varchar(191) NOT NULL,
			party_size smallint(5) unsigned NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'waiting',
			notified_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_event_queue (event_id, repeat_interval, status, created_at),
			KEY idx_email (email)
		) {$charset_collate};";

		// 4. Interactive Seat Map Inventory & Holds.
		$sql[] = "CREATE TABLE {$prefix}seats (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			section_id varchar(64) NOT NULL DEFAULT 'general',
			row_label varchar(32) NOT NULL DEFAULT 'A',
			seat_number varchar(32) NOT NULL DEFAULT '1',
			seat_key varchar(64) NOT NULL,
			price decimal(12,2) NOT NULL DEFAULT 0.00,
			status varchar(20) NOT NULL DEFAULT 'available',
			hold_token varchar(64) NOT NULL DEFAULT '',
			hold_expires_at datetime NULL DEFAULT NULL,
			ticket_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coords text NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_event_seat (event_id, seat_key),
			KEY idx_status_hold (event_id, status, hold_expires_at),
			KEY idx_ticket_id (ticket_id)
		) {$charset_collate};";

		// 5. Time-Slot Bookings.
		$sql[] = "CREATE TABLE {$prefix}bookings (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			slot_date date NOT NULL,
			slot_start time NOT NULL,
			slot_end time NOT NULL,
			capacity int(11) unsigned NOT NULL DEFAULT 10,
			booked_count int(11) unsigned NOT NULL DEFAULT 0,
			price decimal(12,2) NOT NULL DEFAULT 0.00,
			status varchar(20) NOT NULL DEFAULT 'open',
			meta text NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_event_date (event_id, slot_date, status)
		) {$charset_collate};";

		// 6. Lightweight Event Analytics (Daily Aggregated).
		$sql[] = "CREATE TABLE {$prefix}analytics (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			metric_type varchar(40) NOT NULL,
			metric_date date NOT NULL,
			metric_count bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_event_metric_day (event_id, metric_type, metric_date),
			KEY idx_metric_date (metric_date)
		) {$charset_collate};";

		// 7. User Event Wishlists.
		$sql[] = "CREATE TABLE {$prefix}wishlists (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_user_event (user_id, event_id),
			KEY idx_event_id (event_id)
		) {$charset_collate};";

		// 8. Event Polls Votes.
		$sql[] = "CREATE TABLE {$prefix}polls_votes (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			poll_id varchar(64) NOT NULL,
			option_key varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			voter_hash varchar(64) NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_poll_voter (event_id, poll_id, voter_hash),
			KEY idx_event_poll (event_id, poll_id, option_key)
		) {$charset_collate};";

		// 9. RSVP Attendance Points & Rewards Ledger.
		$sql[] = "CREATE TABLE {$prefix}rsvp_points (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(191) NOT NULL DEFAULT '',
			event_id bigint(20) unsigned NOT NULL,
			points int(11) NOT NULL DEFAULT 0,
			reason varchar(120) NOT NULL DEFAULT 'checkin',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_user_points (user_id),
			KEY idx_email_points (email),
			KEY idx_event_points (event_id)
		) {$charset_collate};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Helper to get a prefixed EventFlow Pro table name.
	 *
	 * @param string $table Logical table name without prefix (e.g. 'tickets', 'rsvps').
	 */
	public static function table( string $table ): string {
		global $wpdb;

		return $wpdb->prefix . 'efp_' . sanitize_key( $table );
	}
}
