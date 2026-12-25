<?php
/**
 * Plugin Activation Routine for EventFlow Pro.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activator {

	/**
	 * Execute on plugin activation.
	 */
	public static function activate(): void {
		if ( version_compare( PHP_VERSION, EFP_MIN_PHP, '<' ) ) {
			deactivate_plugins( EFP_PLUGIN_BASENAME );
			wp_die(
				esc_html(
					sprintf(
						/* translators: %s: Minimum PHP version. */
						__( 'EventFlow Pro requiere PHP %s o superior.', 'eventflow-pro' ),
						EFP_MIN_PHP
					)
				)
			);
		}

		// 1. Create/upgrade custom SQL tables.
		Schema::create_tables();
		update_option( 'efp_db_version', EFP_DB_VERSION, false );

		if ( ! get_option( 'efp_installed_at' ) ) {
			update_option( 'efp_installed_at', current_time( 'mysql', true ), false );
		}

		// 2. Seed default plugin settings & module states without overwriting existing choices.
		$options = new Options();
		$options->seed_defaults();

		// 3. Register capabilities for administrators and event managers.
		self::register_capabilities();

		// 4. Schedule recurring background maintenance (expired seat holds cleanup).
		if ( ! wp_next_scheduled( 'efp_hourly_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'efp_hourly_maintenance' );
		}

		// 5. Flag rewrite rules flush on next init after CPT registration.
		set_transient( 'efp_flush_rewrite_rules', 1, 5 * MINUTE_IN_SECONDS );
		flush_rewrite_rules();
	}

	/**
	 * Grant EventFlow Pro custom capabilities to Administrator role.
	 */
	private static function register_capabilities(): void {
		$admin_role = get_role( 'administrator' );
		if ( ! $admin_role ) {
			return;
		}

		$caps = array(
			'efp_manage_settings',
			'efp_manage_modules',
			'efp_manage_tickets',
			'efp_manage_rsvps',
			'efp_scan_checkins',
			'efp_moderate_submissions',
		);

		foreach ( $caps as $cap ) {
			$admin_role->add_cap( $cap );
		}
	}
}
