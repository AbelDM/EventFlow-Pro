<?php
/**
 * Uninstall routine for EventFlow Pro.
 *
 * Only removes database tables and options when the administrator has explicitly
 * opted in via EventFlow Pro > Ajustes > Avanzado ("Eliminar datos al desinstalar").
 *
 * @package EventFlowPro
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'efp_settings', array() );
$delete_data = is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] );

if ( ! $delete_data ) {
	return;
}

global $wpdb;

$tables = array(
	$wpdb->prefix . 'efp_tickets',
	$wpdb->prefix . 'efp_rsvps',
	$wpdb->prefix . 'efp_waitlist',
	$wpdb->prefix . 'efp_seats',
	$wpdb->prefix . 'efp_bookings',
	$wpdb->prefix . 'efp_analytics',
	$wpdb->prefix . 'efp_wishlists',
	$wpdb->prefix . 'efp_polls_votes',
	$wpdb->prefix . 'efp_rsvp_points',
);

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
}

$options = array(
	'efp_settings',
	'efp_modules',
	'efp_db_version',
	'efp_installed_at',
	'efp_card_designer',
	'efp_translations',
	'efp_updater_settings',
	'efp_last_update_check',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// Clean up updater and cache transients.
delete_transient( 'efp_github_update_info' );
delete_site_transient( 'efp_github_update_info' );
