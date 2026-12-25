<?php
/**
 * GitHub Auto-Updater for EventFlow Pro.
 *
 * Connects to a public GitHub raw info.json manifest (default:
 * wp-plugins-updates/eventflow-pro/info.json) using wp_remote_get(),
 * caches results for 12 hours in transients, integrates with native
 * WordPress plugin update APIs, and provides manual check endpoints.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Updater {

	public const TRANSIENT_KEY        = 'efp_github_update_info';
	public const CHECK_ACTION         = 'efp_check_updates';
	public const CHECK_NONCE_ACTION   = 'efp_check_updates_nonce';
	public const LAST_CHECK_OPTION    = 'efp_last_update_check';

	private Options $options;

	/**
	 * @param Options $options Options repository.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register WordPress update hooks and manual check handlers.
	 */
	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info_modal' ), 20, 3 );
		add_filter( 'upgrader_post_install', array( $this, 'after_install' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'purge_cache_after_upgrade' ), 10, 2 );

		// Manual "Buscar actualizaciones" actions (plugin row link + Settings button + AJAX).
		add_action( 'admin_post_' . self::CHECK_ACTION, array( $this, 'handle_manual_check' ) );
		add_action( 'wp_ajax_' . self::CHECK_ACTION, array( $this, 'ajax_manual_check' ) );
		add_action( 'admin_notices', array( $this, 'render_manual_check_notice' ) );
	}

	/**
	 * Retrieve configured info.json URL.
	 */
	public function get_info_url(): string {
		$settings = $this->options->get_updater_settings();
		$url      = trim( (string) ( $settings['info_url'] ?? EFP_DEFAULT_UPDATE_INFO_URL ) );

		if ( '' === $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return EFP_DEFAULT_UPDATE_INFO_URL;
		}

		return $url;
	}

	/**
	 * Build nonce-protected URL for the manual "Buscar actualizaciones" action.
	 *
	 * @param string $redirect_to Optional return URL after checking.
	 */
	public function get_manual_check_url( string $redirect_to = '' ): string {
		$args = array(
			'action' => self::CHECK_ACTION,
		);

		if ( '' !== $redirect_to ) {
			$args['redirect_to'] = $redirect_to;
		}

		return wp_nonce_url(
			add_query_arg( $args, admin_url( 'admin-post.php' ) ),
			self::CHECK_NONCE_ACTION
		);
	}

	/**
	 * Fetch remote release metadata from GitHub info.json.
	 *
	 * @param bool $force_refresh Bypass 12-hour transient cache when true.
	 * @return array<string, mixed>|null Decoded remote metadata or null on error.
	 */
	public function fetch_remote_info( bool $force_refresh = false ): ?array {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::TRANSIENT_KEY );
			if ( is_array( $cached ) ) {
				return ! empty( $cached['_error'] ) ? null : $cached;
			}
		}

		$info_url = $this->get_info_url();
		$response = wp_remote_get(
			add_query_arg( 'efp_nocache', time(), $info_url ),
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'EventFlow-Pro/' . EFP_VERSION . '; ' . home_url( '/' ),
				),
			)
		);

		$settings    = $this->options->get_updater_settings();
		$cache_hours = max( 1, (int) ( $settings['cache_hours'] ?? 12 ) );
		$ttl         = $cache_hours * HOUR_IN_SECONDS;

		if ( is_wp_error( $response ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => $response->get_error_message() ), 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $status_code || '' === $body ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => 'HTTP ' . $status_code ), 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) || empty( $decoded['version'] ) || empty( $decoded['download_url'] ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => 'Invalid JSON payload' ), 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$normalized = array(
			'name'         => sanitize_text_field( (string) ( $decoded['name'] ?? 'EventFlow Pro' ) ),
			'slug'         => sanitize_key( (string) ( $decoded['slug'] ?? EFP_SLUG ) ),
			'version'      => sanitize_text_field( (string) $decoded['version'] ),
			'author'       => wp_kses_post( (string) ( $decoded['author'] ?? '<a href="' . esc_url( EFP_SUPPORT_WHATSAPP_URL ) . '">' . esc_html( EFP_AUTHOR_NAME ) . '</a>' ) ),
			'homepage'     => esc_url_raw( (string) ( $decoded['homepage'] ?? EFP_SUPPORT_WHATSAPP_URL ) ),
			'download_url' => esc_url_raw( (string) $decoded['download_url'] ),
			'requires'     => sanitize_text_field( (string) ( $decoded['requires'] ?? EFP_MIN_WP ) ),
			'tested'       => sanitize_text_field( (string) ( $decoded['tested'] ?? get_bloginfo( 'version' ) ) ),
			'requires_php' => sanitize_text_field( (string) ( $decoded['requires_php'] ?? EFP_MIN_PHP ) ),
			'last_updated' => sanitize_text_field( (string) ( $decoded['last_updated'] ?? '' ) ),
			'sections'     => array(
				'description' => wp_kses_post( (string) ( $decoded['sections']['description'] ?? '' ) ),
				'changelog'   => wp_kses_post( (string) ( $decoded['sections']['changelog'] ?? '' ) ),
			),
			'icons'        => is_array( $decoded['icons'] ?? null ) ? array_map( 'esc_url_raw', $decoded['icons'] ) : array(),
			'banners'      => is_array( $decoded['banners'] ?? null ) ? array_map( 'esc_url_raw', $decoded['banners'] ) : array(),
		);

		set_transient( self::TRANSIENT_KEY, $normalized, $ttl );
		update_option(
			self::LAST_CHECK_OPTION,
			array(
				'checked_at' => current_time( 'mysql' ),
				'version'    => $normalized['version'],
				'status'     => version_compare( EFP_VERSION, $normalized['version'], '<' ) ? 'update_available' : 'up_to_date',
			),
			false
		);

		return $normalized;
	}

	/**
	 * Inject available update into WordPress update_plugins transient.
	 *
	 * @param mixed $transient Update transient object.
	 * @return mixed
	 */
	public function inject_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->fetch_remote_info( false );
		if ( null === $remote ) {
			return $transient;
		}

		$wp_compatible  = version_compare( get_bloginfo( 'version' ), (string) $remote['requires'], '>=' );
		$php_compatible = version_compare( PHP_VERSION, (string) $remote['requires_php'], '>=' );
		$has_newer      = version_compare( EFP_VERSION, (string) $remote['version'], '<' );

		$item = (object) array(
			'id'            => EFP_PLUGIN_BASENAME,
			'slug'          => EFP_SLUG,
			'plugin'        => EFP_PLUGIN_BASENAME,
			'new_version'   => $remote['version'],
			'url'           => $remote['homepage'],
			'package'       => $remote['download_url'],
			'icons'         => $remote['icons'],
			'banners'       => $remote['banners'],
			'tested'        => $remote['tested'],
			'requires'      => $remote['requires'],
			'requires_php'  => $remote['requires_php'],
			'compatibility' => new \stdClass(),
		);

		if ( $has_newer && $wp_compatible && $php_compatible ) {
			$transient->response[ EFP_PLUGIN_BASENAME ] = $item;
			unset( $transient->no_update[ EFP_PLUGIN_BASENAME ] );
		} else {
			$transient->no_update[ EFP_PLUGIN_BASENAME ] = $item;
			unset( $transient->response[ EFP_PLUGIN_BASENAME ] );
		}

		return $transient;
	}

	/**
	 * Populate the WordPress "View Details" modal via plugins_api filter.
	 *
	 * @param mixed  $result Default API result.
	 * @param string $action Requested action.
	 * @param object $args   Query args.
	 * @return mixed
	 */
	public function plugin_info_modal( mixed $result, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( empty( $args->slug ) || EFP_SLUG !== $args->slug ) {
			return $result;
		}

		$remote = $this->fetch_remote_info( false );
		if ( null === $remote ) {
			return $result;
		}

		return (object) array(
			'name'           => $remote['name'],
			'slug'           => EFP_SLUG,
			'version'        => $remote['version'],
			'author'         => $remote['author'],
			'author_profile' => EFP_SUPPORT_WHATSAPP_URL,
			'homepage'       => $remote['homepage'],
			'requires'       => $remote['requires'],
			'tested'         => $remote['tested'],
			'requires_php'   => $remote['requires_php'],
			'last_updated'   => $remote['last_updated'],
			'download_link'  => $remote['download_url'],
			'sections'       => $remote['sections'],
			'icons'          => $remote['icons'],
			'banners'        => $remote['banners'],
		);
	}

	/**
	 * Ensure the upgraded folder keeps the canonical plugin directory name.
	 *
	 * @param bool|mixed           $response   Installation response.
	 * @param array<string, mixed> $hook_extra Extra hook arguments.
	 * @param array<string, mixed> $result     Installation result data.
	 * @return array<string, mixed>|bool|mixed
	 */
	public function after_install( mixed $response, array $hook_extra, array $result ): mixed {
		if ( empty( $hook_extra['plugin'] ) || EFP_PLUGIN_BASENAME !== $hook_extra['plugin'] ) {
			return $response;
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$proper_destination = trailingslashit( WP_PLUGIN_DIR ) . dirname( EFP_PLUGIN_BASENAME );
		$current_dest       = untrailingslashit( (string) ( $result['destination'] ?? '' ) );

		if ( '' !== $current_dest && $current_dest !== $proper_destination && $wp_filesystem ) {
			$wp_filesystem->move( $current_dest, $proper_destination, true );
			$result['destination'] = $proper_destination;
		}

		delete_transient( self::TRANSIENT_KEY );

		if ( is_plugin_active( EFP_PLUGIN_BASENAME ) ) {
			activate_plugin( EFP_PLUGIN_BASENAME );
		}

		return $result;
	}

	/**
	 * Purge cached update metadata after any EventFlow Pro upgrade completes.
	 *
	 * @param \WP_Upgrader         $upgrader Upgrader instance.
	 * @param array<string, mixed> $options  Upgrade options.
	 */
	public function purge_cache_after_upgrade( \WP_Upgrader $upgrader, array $options ): void {
		if ( 'update' === ( $options['action'] ?? '' ) && 'plugin' === ( $options['type'] ?? '' ) ) {
			$plugins = $options['plugins'] ?? array();
			if ( is_array( $plugins ) && in_array( EFP_PLUGIN_BASENAME, $plugins, true ) ) {
				delete_transient( self::TRANSIENT_KEY );
			}
		}
	}

	/**
	 * Clear update cache and force an immediate remote check.
	 *
	 * @return array<string, mixed> Structured status payload.
	 */
	public function force_check(): array {
		delete_transient( self::TRANSIENT_KEY );
		delete_site_transient( 'update_plugins' );

		$remote = $this->fetch_remote_info( true );

		// Trigger WordPress to refresh its own update_plugins transient.
		wp_update_plugins();

		if ( null === $remote ) {
			return array(
				'success'          => false,
				'current_version'  => EFP_VERSION,
				'remote_version'   => '',
				'update_available' => false,
				'changelog'        => '',
				'download_url'     => '',
				'last_updated'     => '',
				'checked_at'       => current_time( 'mysql' ),
				'message'          => __( 'No se pudo conectar con el servidor de actualizaciones en GitHub. Verifica la URL de info.json.', 'eventflow-pro' ),
			);
		}

		$update_available = version_compare( EFP_VERSION, (string) $remote['version'], '<' );

		return array(
			'success'          => true,
			'current_version'  => EFP_VERSION,
			'remote_version'   => $remote['version'],
			'update_available' => $update_available,
			'changelog'        => $remote['sections']['changelog'] ?? '',
			'download_url'     => $remote['download_url'],
			'last_updated'     => $remote['last_updated'],
			'checked_at'       => current_time( 'mysql' ),
			'message'          => $update_available
				? sprintf(
					/* translators: %s: Remote version number. */
					__( 'Nueva versión disponible: %s. Puedes actualizar desde Plugins o usando el botón de actualización.', 'eventflow-pro' ),
					$remote['version']
				)
				: sprintf(
					/* translators: %s: Installed version number. */
					__( 'EventFlow Pro está actualizado (versión %s).', 'eventflow-pro' ),
					EFP_VERSION
				),
		);
	}

	/**
	 * Handle manual update check via admin-post.php (e.g. plugin row action link).
	 */
	public function handle_manual_check(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'No tienes permisos para buscar actualizaciones.', 'eventflow-pro' ), 403 );
		}

		check_admin_referer( self::CHECK_NONCE_ACTION );

		$result = $this->force_check();
		set_transient( 'efp_manual_update_notice_' . get_current_user_id(), $result, 60 );

		$redirect_to = isset( $_REQUEST['redirect_to'] )
			? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) )
			: wp_get_referer();

		if ( empty( $redirect_to ) ) {
			$redirect_to = admin_url( 'plugins.php' );
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	/**
	 * Handle manual update check via AJAX inside EventFlow Pro > Ajustes > Actualizaciones.
	 */
	public function ajax_manual_check(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No tienes permisos para buscar actualizaciones.', 'eventflow-pro' ) ),
				403
			);
		}

		$result = $this->force_check();

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}

		wp_send_json_error( $result, 502 );
	}

	/**
	 * Render admin notice after manual check redirect.
	 */
	public function render_manual_check_notice(): void {
		$key    = 'efp_manual_update_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) ) {
			return;
		}

		delete_transient( $key );

		$css_class = empty( $notice['success'] )
			? 'notice-error'
			: ( ! empty( $notice['update_available'] ) ? 'notice-warning' : 'notice-success' );

		printf(
			'<div class="notice %1$s is-dismissible"><p><strong>EventFlow Pro:</strong> %2$s</p></div>',
			esc_attr( $css_class ),
			esc_html( (string) ( $notice['message'] ?? '' ) )
		);
	}
}
