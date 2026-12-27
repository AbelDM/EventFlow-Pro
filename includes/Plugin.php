<?php
/**
 * Main Plugin Orchestrator for EventFlow Pro.
 *
 * @package EventFlowPro
 */

declare(strict_types=1);

namespace EventFlowPro;

use EventFlowPro\Core\ModuleManager;
use EventFlowPro\Core\Options;
use EventFlowPro\Core\Schema;
use EventFlowPro\Core\Updater;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/**
	 * Singleton instance.
	 */
	private static ?self $instance = null;

	/**
	 * Whether the plugin has completed booting.
	 */
	private bool $booted = false;

	/**
	 * Core services.
	 */
	private Options $options;
	private ModuleManager $modules;
	private Updater $updater;

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {
		$this->options = new Options();
		$this->modules = new ModuleManager( $this->options );
		$this->updater = new Updater( $this->options );
	}

	/**
	 * Retrieve singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boot all core systems, updater, hooks, and active modules.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'admin_init', array( Schema::class, 'maybe_upgrade' ), 5 );

		// Plugin list row action links & author/support metadata.
		add_filter( 'plugin_action_links_' . EFP_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );

		// Boot GitHub Auto-Updater (filters, manual check action, AJAX check).
		$this->updater->register();

		// Automated past-event cleanup (EventON 5.1+ parity).
		add_action( 'efp_hourly_maintenance', array( $this, 'maybe_cleanup_past_events' ) );

		// Boot Phase 2+ subsystems when available.
		$this->boot_optional_subsystems();

		// Boot all enabled modular addons.
		$this->modules->boot_active_modules();

		/**
		 * Fires after EventFlow Pro core and active modules have booted.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'efp_loaded', $this );
	}

	/**
	 * Automatically move completed past events to draft after configured days (if enabled).
	 */
	public function maybe_cleanup_past_events(): void {
		$days = absint( $this->options->get( 'auto_cleanup_past_days', 0 ) );
		if ( $days <= 0 ) {
			return;
		}

		$cutoff = time() - ( $days * DAY_IN_SECONDS );
		$posts  = get_posts(
			array(
				'post_type'      => \EventFlowPro\Core\PostTypes::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_efp_end_ts',
						'value'   => $cutoff,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $posts as $pid ) {
			wp_update_post(
				array(
					'ID'          => (int) $pid,
					'post_status' => 'draft',
				)
			);
		}
	}

	/**
	 * Load plugin translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'eventflow-pro',
			false,
			dirname( EFP_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Add quick links on the WordPress Plugins screen.
	 *
	 * @param array<int|string, string> $links Existing action links.
	 * @return array<int|string, string>
	 */
	public function plugin_action_links( array $links ): array {
		$settings_url = admin_url( 'admin.php?page=efp-settings' );
		$modules_url  = admin_url( 'admin.php?page=efp-modules' );
		$check_url    = $this->updater->get_manual_check_url();

		$custom_links = array(
			'settings' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $settings_url ),
				esc_html__( 'Ajustes', 'eventflow-pro' )
			),
			'modules'  => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $modules_url ),
				esc_html__( 'Addons', 'eventflow-pro' )
			),
			'updates'  => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $check_url ),
				esc_html__( 'Buscar actualizaciones', 'eventflow-pro' )
			),
			'support'  => sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" style="color:#0a7d44;font-weight:600;">%s</a>',
				esc_url( EFP_SUPPORT_WHATSAPP_URL ),
				esc_html__( 'Soporte WhatsApp', 'eventflow-pro' )
			),
		);

		return array_merge( $custom_links, $links );
	}

	/**
	 * Append author & WhatsApp support links in plugin row meta.
	 *
	 * @param array<int, string> $links Existing meta links.
	 * @param string             $file  Plugin basename being rendered.
	 * @return array<int, string>
	 */
	public function plugin_row_meta( array $links, string $file ): array {
		if ( EFP_PLUGIN_BASENAME !== $file ) {
			return $links;
		}

		$links[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( EFP_SUPPORT_WHATSAPP_URL ),
			esc_html(
				sprintf(
					/* translators: %s: WhatsApp phone number. */
					__( 'Soporte por WhatsApp: %s', 'eventflow-pro' ),
					EFP_SUPPORT_WHATSAPP_NUMBER
				)
			)
		);

		return $links;
	}

	/**
	 * Boot optional subsystems implemented across phases (Core CPT, Admin, Frontend, REST API, Page Builders).
	 */
	private function boot_optional_subsystems(): void {
		$subsystems = array(
			'\\EventFlowPro\\Core\\PostTypes',
			'\\EventFlowPro\\Core\\MetaBoxes',
			'\\EventFlowPro\\Core\\Recurrence',
			'\\EventFlowPro\\Core\\SchemaMarkup',
			'\\EventFlowPro\\Core\\Webhooks',
			'\\EventFlowPro\\Admin\\AdminManager',
			'\\EventFlowPro\\Frontend\\FrontendManager',
			'\\EventFlowPro\\API\\RestController',
			'\\EventFlowPro\\Integrations\\WPBakeryIntegration',
		);

		foreach ( $subsystems as $class ) {
			if ( class_exists( $class ) ) {
				$instance = new $class( $this );
				if ( method_exists( $instance, 'register' ) ) {
					$instance->register();
				}
			}
		}
	}

	/**
	 * Access Options service.
	 */
	public function options(): Options {
		return $this->options;
	}

	/**
	 * Access ModuleManager service.
	 */
	public function modules(): ModuleManager {
		return $this->modules;
	}

	/**
	 * Access GitHub Updater service.
	 */
	public function updater(): Updater {
		return $this->updater;
	}

	/**
	 * Resolve a template path allowing theme overrides in `theme/eventflow-pro/`.
	 *
	 * @param string $template_name Relative path inside templates/ (e.g. 'event-card.php').
	 * @return string Absolute path to template file, or empty string if not found.
	 */
	public function locate_template( string $template_name ): string {
		$clean_name = ltrim( str_replace( array( '..', "\0" ), '', $template_name ), '/' );

		$theme_locations = array(
			trailingslashit( get_stylesheet_directory() ) . 'eventflow-pro/' . $clean_name,
			trailingslashit( get_template_directory() ) . 'eventflow-pro/' . $clean_name,
		);

		foreach ( $theme_locations as $path ) {
			if ( is_readable( $path ) ) {
				return $path;
			}
		}

		$plugin_path = EFP_PLUGIN_DIR . 'templates/' . $clean_name;

		return is_readable( $plugin_path ) ? $plugin_path : '';
	}
}
