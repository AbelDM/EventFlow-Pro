<?php
/**
 * Plugin Deactivation Routine for EventFlow Pro.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Deactivator {

	/**
	 * Execute on plugin deactivation.
	 */
	public static function deactivate(): void {
		// Unschedule background maintenance jobs.
		$timestamp = wp_next_scheduled( 'efp_hourly_maintenance' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'efp_hourly_maintenance' );
		}

		// Clear temporary runtime transients (keep user data & settings intact).
		delete_transient( 'efp_flush_rewrite_rules' );
		delete_transient( Updater::TRANSIENT_KEY );

		flush_rewrite_rules();
	}
}
