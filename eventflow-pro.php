<?php
/**
 * Plugin Name:       EventFlow Pro
 * Plugin URI:        https://wa.me/51994447715
 * Description:       Plataforma empresarial de gestión de eventos para WordPress con arquitectura modular, vistas avanzadas, ticketing WooCommerce, RSVP, mapas interactivos, check-in QR, API REST y actualizaciones automáticas desde GitHub.
 * Version:           1.10.1
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eventflow-pro
 * Domain Path:       /languages
 *
 * @package EventFlowPro
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EFP_VERSION', '1.10.1' );
define( 'EFP_DB_VERSION', '1.0.0' );
define( 'EFP_MIN_PHP', '8.2' );
define( 'EFP_MIN_WP', '6.4' );
define( 'EFP_PLUGIN_FILE', __FILE__ );
define( 'EFP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'EFP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EFP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'EFP_SLUG', 'eventflow-pro' );

// Author & Support metadata.
define( 'EFP_AUTHOR_NAME', 'Abel Daza' );
define( 'EFP_SUPPORT_WHATSAPP_NUMBER', '+51 994 447 715' );
define( 'EFP_SUPPORT_WHATSAPP_URL', 'https://wa.me/51994447715' );
define( 'EFP_DEFAULT_UPDATE_INFO_URL', 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/eventflow-pro/info.json' );

/**
 * Verify minimum PHP requirement before loading typed PHP 8.2 classes.
 */
if ( version_compare( PHP_VERSION, EFP_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$message = sprintf(
				/* translators: 1: Minimum PHP version, 2: Current PHP version. */
				esc_html__( 'EventFlow Pro requiere PHP %1$s o superior. Tu servidor ejecuta PHP %2$s.', 'eventflow-pro' ),
				EFP_MIN_PHP,
				PHP_VERSION
			);
			echo '<div class="notice notice-error"><p><strong>EventFlow Pro:</strong> ' . $message . '</p></div>';
		}
	);
	return;
}

// Load Composer autoloader if available, otherwise register built-in PSR-4 autoloader.
$efp_composer_autoload = EFP_PLUGIN_DIR . 'vendor/autoload.php';
if ( file_exists( $efp_composer_autoload ) ) {
	require_once $efp_composer_autoload;
} else {
	require_once EFP_PLUGIN_DIR . 'includes/Autoloader.php';
	\EventFlowPro\Autoloader::register();
}

// Lifecycle hooks.
register_activation_hook( __FILE__, array( \EventFlowPro\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \EventFlowPro\Core\Deactivator::class, 'deactivate' ) );

/**
 * Main accessor for the EventFlow Pro plugin singleton.
 *
 * @return \EventFlowPro\Plugin
 */
function efp(): \EventFlowPro\Plugin {
	return \EventFlowPro\Plugin::instance();
}

// Bootstrap plugin on plugins_loaded to guarantee WordPress & third-party plugins (e.g. WooCommerce) are loaded.
add_action(
	'plugins_loaded',
	static function (): void {
		efp()->boot();
	},
	10
);
