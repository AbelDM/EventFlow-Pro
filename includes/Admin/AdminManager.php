<?php
/**
 * Admin Menu, Pages, EventCard Designer, Modules Panel, Translator,
 * Shortcode Generator, Updates & Author/Support Tab for EventFlow Pro.
 *
 * @package EventFlowPro\Admin
 */

declare(strict_types=1);

namespace EventFlowPro\Admin;

use EventFlowPro\Core\Options;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Recurrence;
use EventFlowPro\Core\Translator;
use EventFlowPro\Core\Updater;
use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminManager {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register admin menus, assets, and form/AJAX handlers.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'parent_file', array( $this, 'highlight_taxonomy_parent_menu' ) );

		// Secure form & AJAX handlers.
		add_action( 'admin_post_efp_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_efp_save_translations', array( $this, 'handle_save_translations' ) );
		add_action( 'wp_ajax_efp_save_designer', array( $this, 'ajax_save_designer' ) );
	}

	/**
	 * Register EventFlow Pro top-level menu and submenus.
	 */
	public function register_menus(): void {
		$cap = 'manage_options';

		add_menu_page(
			__( 'EventFlow Pro', 'eventflow-pro' ),
			__( 'EventFlow Pro', 'eventflow-pro' ),
			'edit_posts',
			'edit.php?post_type=' . PostTypes::CPT,
			'',
			'dashicons-calendar-alt',
			26
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Todos los eventos', 'eventflow-pro' ),
			__( 'Eventos', 'eventflow-pro' ),
			'edit_posts',
			'edit.php?post_type=' . PostTypes::CPT
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Añadir nuevo evento', 'eventflow-pro' ),
			__( 'Añadir evento', 'eventflow-pro' ),
			'edit_posts',
			'post-new.php?post_type=' . PostTypes::CPT
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Categorías', 'eventflow-pro' ),
			__( 'Categorías', 'eventflow-pro' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . PostTypes::TAX_TYPE . '&post_type=' . PostTypes::CPT
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Ubicaciones', 'eventflow-pro' ),
			__( 'Ubicaciones', 'eventflow-pro' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . PostTypes::TAX_LOCATION . '&post_type=' . PostTypes::CPT
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Organizadores', 'eventflow-pro' ),
			__( 'Organizadores', 'eventflow-pro' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . PostTypes::TAX_ORGANIZER . '&post_type=' . PostTypes::CPT
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Proveedores', 'eventflow-pro' ),
			__( 'Proveedores', 'eventflow-pro' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . PostTypes::TAX_VENDOR . '&post_type=' . PostTypes::CPT
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Addons y Extensiones — EventFlow Pro', 'eventflow-pro' ),
			__( 'Addons', 'eventflow-pro' ),
			$cap,
			'efp-modules',
			array( $this, 'render_modules_page' )
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Diseñador EventCard / EventTop', 'eventflow-pro' ),
			__( 'Diseñador Card', 'eventflow-pro' ),
			$cap,
			'efp-designer',
			array( $this, 'render_designer_page' )
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Traductor Integrado', 'eventflow-pro' ),
			__( 'Traductor', 'eventflow-pro' ),
			$cap,
			'efp-translator',
			array( $this, 'render_translator_page' )
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Generador de Shortcodes', 'eventflow-pro' ),
			__( 'Shortcodes', 'eventflow-pro' ),
			'edit_posts',
			'efp-shortcodes',
			array( $this, 'render_shortcode_builder_page' )
		);

		add_submenu_page(
			'edit.php?post_type=' . PostTypes::CPT,
			__( 'Ajustes de EventFlow Pro', 'eventflow-pro' ),
			__( 'Ajustes', 'eventflow-pro' ),
			$cap,
			'efp-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Keep EventFlow Pro parent menu open when editing event taxonomies.
	 */
	public function highlight_taxonomy_parent_menu( string $parent_file ): string {
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->taxonomy, array( PostTypes::TAX_TYPE, PostTypes::TAX_LOCATION, PostTypes::TAX_ORGANIZER, PostTypes::TAX_VENDOR ), true ) ) {
			return 'edit.php?post_type=' . PostTypes::CPT;
		}

		return $parent_file;
	}

	/**
	 * Enqueue admin CSS and JS only on EventFlow Pro screens.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$screen = get_current_screen();
		$is_efp = str_contains( $hook_suffix, 'efp-' )
			|| ( $screen && PostTypes::CPT === $screen->post_type );

		if ( ! $is_efp ) {
			return;
		}

		wp_enqueue_style(
			'efp-admin',
			EFP_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			EFP_VERSION
		);

		if (
			$screen && (
				PostTypes::TAX_LOCATION === $screen->taxonomy
				|| ( PostTypes::CPT === $screen->post_type && in_array( $screen->base, array( 'post', 'post-new' ), true ) )
			)
		) {
			wp_enqueue_style( 'efp-leaflet-admin', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
			wp_enqueue_script( 'efp-leaflet-admin', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
		}

		if (
			$screen && (
				in_array( $screen->base, array( 'post', 'post-new' ), true )
				|| in_array( $screen->taxonomy, array( PostTypes::TAX_ORGANIZER, PostTypes::TAX_VENDOR, PostTypes::TAX_LOCATION ), true )
			)
		) {
			wp_enqueue_media();
		}

		wp_enqueue_script(
			'efp-admin',
			EFP_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			EFP_VERSION,
			true
		);

		wp_localize_script(
			'efp-admin',
			'efpAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'efp_admin_nonce' ),
				'i18n'    => array(
					'saving'      => __( 'Guardando...', 'eventflow-pro' ),
					'saved'       => __( 'Guardado correctamente.', 'eventflow-pro' ),
					'checking'    => __( 'Consultando GitHub...', 'eventflow-pro' ),
					'copied'      => __( 'Shortcode copiado al portapapeles.', 'eventflow-pro' ),
					'error'       => __( 'Ocurrió un error. Intenta nuevamente.', 'eventflow-pro' ),
				),
			)
		);
	}

	/**
	 * Render shared EventFlow Pro admin header with Abel Daza + WhatsApp support button.
	 */
	private function render_header( string $title, string $subtitle = '' ): void {
		?>
		<div class="efp-admin-header">
			<div class="efp-admin-brand">
				<span class="efp-logo-mark">EF</span>
				<div>
					<h1><?php echo esc_html( $title ); ?> <span class="efp-version-pill">v<?php echo esc_html( EFP_VERSION ); ?></span></h1>
					<?php if ( '' !== $subtitle ) : ?>
						<p><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="efp-admin-actions">
				<a href="<?php echo esc_url( $this->plugin->updater()->get_manual_check_url( admin_url( 'admin.php?page=efp-settings&tab=updates' ) ) ); ?>" class="button">
					<?php esc_html_e( 'Buscar actualizaciones', 'eventflow-pro' ); ?>
				</a>
				<a href="<?php echo esc_url( EFP_SUPPORT_WHATSAPP_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button efp-btn-whatsapp">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: WhatsApp number. */
							__( 'Soporte por WhatsApp: %s', 'eventflow-pro' ),
							EFP_SUPPORT_WHATSAPP_NUMBER
						)
					);
					?>
				</a>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// PAGE: Modules / Addons Panel
	// -------------------------------------------------------------------------

	public function render_modules_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'eventflow-pro' ) );
		}

		$manager    = $this->plugin->modules();
		$catalog    = $manager->get_catalog();
		$categories = $manager->get_categories();
		$total_cnt  = count( $catalog );
		$active_cnt = 0;
		foreach ( $catalog as $mid => $_m ) {
			if ( $manager->is_enabled( $mid ) ) {
				++$active_cnt;
			}
		}

		$addon_links = array(
			'checkins'  => admin_url( 'edit.php?post_type=' . PostTypes::CPT . '&page=efp-checkins' ),
			'rsvp'      => admin_url( 'edit.php?post_type=' . PostTypes::CPT . '&page=efp-rsvps' ),
			'ai_assist' => admin_url( 'admin.php?page=efp-settings&tab=automation' ),
		);
		?>
		<div class="wrap efp-wrap">
			<?php
			$this->render_header(
				__( 'Addons de EventFlow Pro', 'eventflow-pro' ),
				__( 'Activa o desactiva cada addon al estilo EventON para ampliar tu calendario sin sacrificar velocidad.', 'eventflow-pro' )
			);
			?>

			<div class="efp-update-summary" style="margin-bottom:18px;justify-content:space-between;align-items:center;">
				<div style="display:flex;flex-wrap:wrap;gap:20px;">
					<div><strong><?php esc_html_e( 'Addons activos:', 'eventflow-pro' ); ?></strong> <span class="efp-status-pill efp-status-live_now"><?php echo esc_html( $active_cnt . ' / ' . $total_cnt ); ?></span></div>
					<div><strong><?php esc_html_e( 'Licencia:', 'eventflow-pro' ); ?></strong> <span class="efp-status-pill efp-status-scheduled"><?php esc_html_e( 'EventFlow Pro — Todos los addons incluidos', 'eventflow-pro' ); ?></span></div>
					<div><strong><?php esc_html_e( 'Versión del ecosistema:', 'eventflow-pro' ); ?></strong> <code>v<?php echo esc_html( EFP_VERSION ); ?></code></div>
				</div>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=efp-settings&tab=updates' ) ); ?>" class="button"><?php esc_html_e( 'Comprobar actualizaciones', 'eventflow-pro' ); ?></a>
			</div>

			<div class="efp-toolbar">
				<div class="efp-filter-pills" data-efp-module-filters>
					<button type="button" class="efp-pill is-active" data-cat="all"><?php echo esc_html( sprintf( __( 'Todos (%d)', 'eventflow-pro' ), $total_cnt ) ); ?></button>
					<?php foreach ( $categories as $cat_slug => $cat_label ) : ?>
						<button type="button" class="efp-pill" data-cat="<?php echo esc_attr( $cat_slug ); ?>"><?php echo esc_html( $cat_label ); ?></button>
					<?php endforeach; ?>
				</div>
				<input type="search" id="efp-module-search" class="efp-search-input" placeholder="<?php esc_attr_e( 'Buscar addon...', 'eventflow-pro' ); ?>" />
			</div>

			<div class="efp-modules-grid" id="efp-modules-grid">
				<?php foreach ( $catalog as $module_id => $meta ) : ?>
					<?php
					$enabled = $manager->is_enabled( $module_id );
					$missing = $manager->get_missing_dependencies( $module_id );
					?>
					<div class="efp-module-card <?php echo $enabled ? 'is-enabled' : ''; ?>"
						data-category="<?php echo esc_attr( (string) $meta['category'] ); ?>"
						data-search="<?php echo esc_attr( strtolower( $meta['name'] . ' ' . $meta['description'] ) ); ?>">
						<div class="efp-module-head">
							<span class="efp-module-cat"><?php echo esc_html( $categories[ $meta['category'] ] ?? $meta['category'] ); ?></span>
							<label class="efp-switch">
								<input type="checkbox"
									class="efp-module-toggle"
									data-module-id="<?php echo esc_attr( $module_id ); ?>"
									<?php checked( $enabled ); ?>
									<?php disabled( ! $enabled && ! empty( $missing ) ); ?> />
								<span class="efp-slider"></span>
							</label>
						</div>
						<h3><?php echo esc_html( (string) $meta['name'] ); ?></h3>
						<p><?php echo esc_html( (string) $meta['description'] ); ?></p>
						<div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#64748b;">
							<span><code>v<?php echo esc_html( EFP_VERSION ); ?></code> &middot; <?php echo $enabled ? '<strong style="color:#15803d;">' . esc_html__( 'Activo', 'eventflow-pro' ) . '</strong>' : esc_html__( 'Inactivo', 'eventflow-pro' ); ?></span>
							<?php if ( isset( $addon_links[ $module_id ] ) && $enabled ) : ?>
								<a href="<?php echo esc_url( $addon_links[ $module_id ] ); ?>" class="button button-small"><?php esc_html_e( 'Abrir', 'eventflow-pro' ); ?></a>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $missing ) ) : ?>
							<div class="efp-module-dep-warn">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: Dependency names. */
										__( 'Requiere: %s', 'eventflow-pro' ),
										implode( ', ', $missing )
									)
								);
								?>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// PAGE: EventTop & EventCard Drag & Drop Designer
	// -------------------------------------------------------------------------

	public function render_designer_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'eventflow-pro' ) );
		}

		$stored   = get_option( Options::DESIGNER_OPTION, array() );
		$defaults = Options::default_designer();
		$designer = array(
			'eventtop'  => ! empty( $stored['eventtop'] ) && is_array( $stored['eventtop'] ) ? $stored['eventtop'] : $defaults['eventtop'],
			'eventcard' => ! empty( $stored['eventcard'] ) && is_array( $stored['eventcard'] ) ? $stored['eventcard'] : $defaults['eventcard'],
		);
		?>
		<div class="wrap efp-wrap">
			<?php
			$this->render_header(
				__( 'Diseñador de EventTop y EventCard', 'eventflow-pro' ),
				__( 'Arrastra y suelta los bloques para definir el orden y visibilidad de cada sección del evento.', 'eventflow-pro' )
			);
			?>

			<div class="efp-designer-grid">
				<div class="efp-panel">
					<h2><?php esc_html_e( 'EventTop (Cabecera Compacta)', 'eventflow-pro' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Bloques visibles antes de desplegar la tarjeta del evento.', 'eventflow-pro' ); ?></p>
					<ul class="efp-sortable-list" data-zone="eventtop">
						<?php foreach ( $designer['eventtop'] as $block ) : ?>
							<li class="efp-sortable-item" draggable="true" data-id="<?php echo esc_attr( (string) $block['id'] ); ?>" data-label="<?php echo esc_attr( (string) $block['label'] ); ?>">
								<span class="efp-drag-handle" aria-hidden="true">&#9776;</span>
								<label>
									<input type="checkbox" <?php checked( ! empty( $block['enabled'] ) ); ?> />
									<span><?php echo esc_html( (string) $block['label'] ); ?></span>
								</label>
								<code><?php echo esc_html( (string) $block['id'] ); ?></code>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>

				<div class="efp-panel">
					<h2><?php esc_html_e( 'EventCard (Tarjeta Desplegable / Modal)', 'eventflow-pro' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Bloques visibles al expandir el evento en acordeón, lightbox o página individual.', 'eventflow-pro' ); ?></p>
					<ul class="efp-sortable-list" data-zone="eventcard">
						<?php foreach ( $designer['eventcard'] as $block ) : ?>
							<li class="efp-sortable-item" draggable="true" data-id="<?php echo esc_attr( (string) $block['id'] ); ?>" data-label="<?php echo esc_attr( (string) $block['label'] ); ?>">
								<span class="efp-drag-handle" aria-hidden="true">&#9776;</span>
								<label>
									<input type="checkbox" <?php checked( ! empty( $block['enabled'] ) ); ?> />
									<span><?php echo esc_html( (string) $block['label'] ); ?></span>
								</label>
								<code><?php echo esc_html( (string) $block['id'] ); ?></code>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>

			<div class="efp-designer-footer">
				<button type="button" class="button button-primary button-large" id="efp-save-designer"><?php esc_html_e( 'Guardar diseño de tarjeta', 'eventflow-pro' ); ?></button>
				<span id="efp-designer-status" class="efp-inline-status"></span>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler to persist EventTop & EventCard designer layout.
	 */
	public function ajax_save_designer(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'eventflow-pro' ) ), 403 );
		}

		$raw = isset( $_POST['layout'] ) ? wp_unslash( (string) $_POST['layout'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) || ! isset( $decoded['eventtop'], $decoded['eventcard'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Datos de diseño inválidos.', 'eventflow-pro' ) ), 400 );
		}

		$clean = array(
			'eventtop'  => array(),
			'eventcard' => array(),
		);

		foreach ( array( 'eventtop', 'eventcard' ) as $zone ) {
			if ( ! is_array( $decoded[ $zone ] ) ) {
				continue;
			}
			foreach ( $decoded[ $zone ] as $item ) {
				if ( ! is_array( $item ) || empty( $item['id'] ) ) {
					continue;
				}
				$clean[ $zone ][] = array(
					'id'      => sanitize_key( (string) $item['id'] ),
					'label'   => sanitize_text_field( (string) ( $item['label'] ?? $item['id'] ) ),
					'enabled' => ! empty( $item['enabled'] ),
				);
			}
		}

		update_option( Options::DESIGNER_OPTION, $clean, false );

		wp_send_json_success( array( 'message' => __( 'Diseño de EventTop y EventCard guardado.', 'eventflow-pro' ) ) );
	}

	// -------------------------------------------------------------------------
	// PAGE: Built-in 3-Language Translator (L1 / L2 / L3)
	// -------------------------------------------------------------------------

	public function render_translator_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'eventflow-pro' ) );
		}

		$slot    = isset( $_GET['slot'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['slot'] ) ) : 'L1';
		$slot    = in_array( $slot, Translator::SLOTS, true ) ? $slot : 'L1';
		$strings = Translator::get_slot( $slot );
		$saved   = ! empty( $_GET['updated'] );
		?>
		<div class="wrap efp-wrap">
			<?php
			$this->render_header(
				__( 'Traductor Integrado (hasta 3 idiomas)', 'eventflow-pro' ),
				__( 'Personaliza todos los textos visibles del calendario sin depender de archivos .po/.mo. Usa [eventflow_calendar lang="L2"] para alternar idiomas.', 'eventflow-pro' )
			);
			?>

			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Traducciones guardadas correctamente.', 'eventflow-pro' ); ?></p></div>
			<?php endif; ?>

			<div class="efp-tabs-bar">
				<?php foreach ( Translator::SLOTS as $s ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=efp-translator&slot=' . $s ) ); ?>"
						class="efp-tab-link <?php echo $s === $slot ? 'is-active' : ''; ?>">
						<?php echo esc_html( sprintf( __( 'Idioma %s', 'eventflow-pro' ), $s ) ); ?>
					</a>
				<?php endforeach; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="efp-panel" id="efp-translator-form">
				<input type="hidden" name="action" value="efp_save_translations" />
				<input type="hidden" name="slot" value="<?php echo esc_attr( $slot ); ?>" />
				<?php wp_nonce_field( 'efp_save_translations_nonce' ); ?>

				<div class="efp-toolbar" style="margin-bottom:14px;">
					<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
						<input type="text" id="efp-ai-target-lang" placeholder="<?php esc_attr_e( 'Idioma destino IA (ej. English, Português)', 'eventflow-pro' ); ?>" style="min-width:240px;" />
						<button type="button" class="button button-primary" id="efp-btn-ai-translate" data-slot="<?php echo esc_attr( $slot ); ?>"><?php esc_html_e( 'Traducir todo con IA', 'eventflow-pro' ); ?></button>
						<span id="efp-ai-translate-status" class="efp-inline-status"></span>
					</div>
					<div style="display:flex;gap:8px;">
						<button type="button" class="button" id="efp-btn-next-string"><?php esc_html_e( 'Siguiente cadena →', 'eventflow-pro' ); ?></button>
						<button type="button" class="button" id="efp-btn-clear-strings"><?php esc_html_e( 'Limpiar cadenas', 'eventflow-pro' ); ?></button>
					</div>
				</div>

				<div class="efp-translator-list">
					<?php foreach ( $strings as $key => $value ) : ?>
						<div class="efp-translator-row">
							<label for="efp_tr_<?php echo esc_attr( $key ); ?>"><code><?php echo esc_html( $key ); ?></code></label>
							<input type="text" id="efp_tr_<?php echo esc_attr( $key ); ?>" name="strings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" class="regular-text efp-tr-input" />
						</div>
					<?php endforeach; ?>
				</div>

				<p class="submit">
					<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Guardar traducciones', 'eventflow-pro' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle saving translator slot form.
	 */
	public function handle_save_translations(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'eventflow-pro' ), 403 );
		}

		check_admin_referer( 'efp_save_translations_nonce' );

		$slot    = isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['slot'] ) ) : 'L1';
		$strings = isset( $_POST['strings'] ) && is_array( $_POST['strings'] ) ? wp_unslash( $_POST['strings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		Translator::save_slot( $slot, $strings );

		wp_safe_redirect( admin_url( 'admin.php?page=efp-translator&slot=' . rawurlencode( $slot ) . '&updated=1' ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// PAGE: Interactive Shortcode Builder
	// -------------------------------------------------------------------------

	public function render_shortcode_builder_page(): void {
		$categories = get_terms( array( 'taxonomy' => PostTypes::TAX_TYPE, 'hide_empty' => false ) );
		?>
		<div class="wrap efp-wrap">
			<?php
			$this->render_header(
				__( 'Generador Interactivo de Shortcodes', 'eventflow-pro' ),
				__( 'Configura visualmente los parámetros de [eventflow_calendar] y cópialo en cualquier página o bloque.', 'eventflow-pro' )
			);
			?>

			<div class="efp-panel" id="efp-shortcode-builder">
				<div class="efp-field-grid">
					<div class="efp-field">
						<label for="sc_view"><?php esc_html_e( 'Vista del calendario', 'eventflow-pro' ); ?></label>
						<select id="sc_view" data-sc-param="view">
							<option value="list"><?php esc_html_e( 'Lista Minimalista (Por defecto)', 'eventflow-pro' ); ?></option>
							<option value="fullcal">FullCal (Cuadrícula mensual)</option>
							<option value="weekly">Weekly View (Semanal)</option>
							<option value="daily">Daily View (Diaria)</option>
							<option value="yearly">Yearly View (Anual)</option>
							<option value="tile">Tile / Grid View</option>
							<option value="slider">Event Slider</option>
							<option value="map">Events Map (OSM/Google)</option>
						</select>
					</div>
					<div class="efp-field">
						<label for="sc_category"><?php esc_html_e( 'Categoría (slug)', 'eventflow-pro' ); ?></label>
						<select id="sc_category" data-sc-param="category">
							<option value=""><?php esc_html_e( 'Todas las categorías', 'eventflow-pro' ); ?></option>
							<?php if ( is_array( $categories ) ) : ?>
								<?php foreach ( $categories as $cat ) : ?>
									<option value="<?php echo esc_attr( $cat->slug ); ?>"><?php echo esc_html( $cat->name ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
					</div>
					<div class="efp-field">
						<label for="sc_lang"><?php esc_html_e( 'Idioma (Traductor)', 'eventflow-pro' ); ?></label>
						<select id="sc_lang" data-sc-param="lang">
							<option value="L1">L1</option>
							<option value="L2">L2</option>
							<option value="L3">L3</option>
						</select>
					</div>
					<div class="efp-field">
						<label for="sc_limit"><?php esc_html_e( 'Eventos por página', 'eventflow-pro' ); ?></label>
						<input type="number" id="sc_limit" data-sc-param="limit" value="10" min="1" max="100" />
					</div>
					<div class="efp-field">
						<label><input type="checkbox" data-sc-param="filters" value="yes" checked /> <?php esc_html_e( 'Mostrar barra de filtros y búsqueda AJAX', 'eventflow-pro' ); ?></label>
					</div>
					<div class="efp-field">
						<label><input type="checkbox" data-sc-param="featured_only" value="yes" /> <?php esc_html_e( 'Solo eventos destacados', 'eventflow-pro' ); ?></label>
					</div>
					<div class="efp-field">
						<label><input type="checkbox" data-sc-param="hide_past" value="yes" /> <?php esc_html_e( 'Ocultar eventos pasados', 'eventflow-pro' ); ?></label>
					</div>
					<div class="efp-field">
						<label><input type="checkbox" data-sc-param="happening_now" value="yes" /> <?php esc_html_e( 'Eventos sucediendo ahora (día y hora actual)', 'eventflow-pro' ); ?></label>
					</div>
					<div class="efp-field">
						<label><input type="checkbox" data-sc-param="past_only" value="yes" /> <?php esc_html_e( 'Solo eventos pasados (mes anterior atrás)', 'eventflow-pro' ); ?></label>
					</div>
					<div class="efp-field">
						<label><input type="checkbox" data-sc-param="members_only" value="yes" /> <?php esc_html_e( 'Solo usuarios conectados', 'eventflow-pro' ); ?></label>
					</div>
				</div>

				<div class="efp-shortcode-output-box">
					<code id="efp-shortcode-output">[eventflow_calendar view="list" lang="L1" limit="10" filters="yes"]</code>
					<button type="button" class="button button-primary" id="efp-copy-shortcode"><?php esc_html_e( 'Copiar Shortcode', 'eventflow-pro' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// PAGE: Settings (General, Integrations, Updates, Author & Support)
	// -------------------------------------------------------------------------

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'eventflow-pro' ) );
		}

		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'general';
		$settings = $this->plugin->options()->all();
		$updater  = $this->plugin->options()->get_updater_settings();
		$saved    = ! empty( $_GET['updated'] );

		$tabs = array(
			'general'      => __( 'General y Apariencia', 'eventflow-pro' ),
			'typography'   => __( 'Tipografía y Textos', 'eventflow-pro' ),
			'single_event' => __( 'Página de Evento', 'eventflow-pro' ),
			'integrations' => __( 'Mapas y Virtuales', 'eventflow-pro' ),
			'automation'   => __( 'Webhooks e IA', 'eventflow-pro' ),
			'updates'      => __( 'Actualizaciones', 'eventflow-pro' ),
			'support'      => __( 'Autor y Soporte', 'eventflow-pro' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'general';
		}
		?>
		<div class="wrap efp-wrap">
			<?php
			$this->render_header(
				__( 'Ajustes de EventFlow Pro', 'eventflow-pro' ),
				__( 'Configura apariencia, tipografía de textos, página de evento, inscripción, zonas horarias, integraciones, webhooks, IA, actualizaciones y soporte técnico.', 'eventflow-pro' )
			);
			?>

			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Ajustes guardados correctamente.', 'eventflow-pro' ); ?></p></div>
			<?php endif; ?>

			<div class="efp-toolbar" style="margin-bottom:14px;">
				<div class="efp-tabs-bar" style="margin-bottom:0;">
					<?php foreach ( $tabs as $slug => $label ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=efp-settings&tab=' . $slug ) ); ?>"
							class="efp-tab-link <?php echo $slug === $tab ? 'is-active' : ''; ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</div>
				<input type="search" id="efp-settings-search" class="efp-search-input" placeholder="<?php esc_attr_e( 'Buscar un ajuste en esta página...', 'eventflow-pro' ); ?>" />
			</div>

			<?php if ( in_array( $tab, array( 'general', 'typography', 'single_event', 'integrations', 'automation' ), true ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="efp-panel" id="efp-settings-form">
					<input type="hidden" name="action" value="efp_save_settings" />
					<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
					<?php wp_nonce_field( 'efp_save_settings_nonce' ); ?>

					<?php if ( 'general' === $tab ) : ?>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="primary_color"><?php esc_html_e( 'Color primario', 'eventflow-pro' ); ?></label>
								<input type="color" id="primary_color" name="efp_settings[primary_color]" value="<?php echo esc_attr( (string) $settings['primary_color'] ); ?>" />
							</div>
							<div class="efp-field">
								<label for="secondary_color"><?php esc_html_e( 'Color secundario', 'eventflow-pro' ); ?></label>
								<input type="color" id="secondary_color" name="efp_settings[secondary_color]" value="<?php echo esc_attr( (string) $settings['secondary_color'] ); ?>" />
							</div>
							<div class="efp-field">
								<label for="accent_gradient_start"><?php esc_html_e( 'Inicio de degradado', 'eventflow-pro' ); ?></label>
								<input type="color" id="accent_gradient_start" name="efp_settings[accent_gradient_start]" value="<?php echo esc_attr( (string) $settings['accent_gradient_start'] ); ?>" />
							</div>
							<div class="efp-field">
								<label for="accent_gradient_end"><?php esc_html_e( 'Fin de degradado', 'eventflow-pro' ); ?></label>
								<input type="color" id="accent_gradient_end" name="efp_settings[accent_gradient_end]" value="<?php echo esc_attr( (string) $settings['accent_gradient_end'] ); ?>" />
							</div>
							<div class="efp-field">
								<label for="default_interaction"><?php esc_html_e( 'Interacción por defecto de eventos', 'eventflow-pro' ); ?></label>
								<select id="default_interaction" name="efp_settings[default_interaction]">
									<option value="accordion" <?php selected( $settings['default_interaction'], 'accordion' ); ?>><?php esc_html_e( 'Acordeón desplegable', 'eventflow-pro' ); ?></option>
									<option value="modal" <?php selected( $settings['default_interaction'], 'modal' ); ?>><?php esc_html_e( 'Modal / Lightbox', 'eventflow-pro' ); ?></option>
									<option value="single" <?php selected( $settings['default_interaction'], 'single' ); ?>><?php esc_html_e( 'Página individual', 'eventflow-pro' ); ?></option>
									<option value="external" <?php selected( $settings['default_interaction'], 'external' ); ?>><?php esc_html_e( 'Enlace externo', 'eventflow-pro' ); ?></option>
								</select>
							</div>
							<div class="efp-field">
								<label for="default_timezone"><?php esc_html_e( 'Zona horaria por defecto', 'eventflow-pro' ); ?></label>
								<select id="default_timezone" name="efp_settings[default_timezone]">
									<?php echo wp_timezone_choice( (string) $settings['default_timezone'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</select>
							</div>
							<div class="efp-field">
								<label for="active_language_slot"><?php esc_html_e( 'Idioma activo por defecto', 'eventflow-pro' ); ?></label>
								<select id="active_language_slot" name="efp_settings[active_language_slot]">
									<option value="L1" <?php selected( $settings['active_language_slot'], 'L1' ); ?>>L1</option>
									<option value="L2" <?php selected( $settings['active_language_slot'], 'L2' ); ?>>L2</option>
									<option value="L3" <?php selected( $settings['active_language_slot'], 'L3' ); ?>>L3</option>
								</select>
							</div>
							<div class="efp-field">
								<label for="auto_cleanup_past_days"><?php esc_html_e( 'Archivar automáticamente eventos pasados tras (días, 0 = desactivado)', 'eventflow-pro' ); ?></label>
								<input type="number" min="0" max="3650" id="auto_cleanup_past_days" name="efp_settings[auto_cleanup_past_days]" value="<?php echo esc_attr( (string) ( $settings['auto_cleanup_past_days'] ?? 0 ) ); ?>" />
							</div>
							<div class="efp-field efp-field-checkbox">
								<label><input type="checkbox" name="efp_settings[show_local_timezone_btn]" value="1" <?php checked( ! empty( $settings['show_local_timezone_btn'] ) ); ?> /> <?php esc_html_e( 'Mostrar botón "Ver en mi hora local"', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[auto_local_timezone]" value="1" <?php checked( ! empty( $settings['auto_local_timezone'] ) ); ?> /> <?php esc_html_e( 'Cargar hora local del visitante automáticamente al abrir', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[show_event_duration]" value="1" <?php checked( ! empty( $settings['show_event_duration'] ) ); ?> /> <?php esc_html_e( 'Mostrar duración del evento en EventTop y EventCard', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[show_category_icons]" value="1" <?php checked( ! empty( $settings['show_category_icons'] ) ); ?> /> <?php esc_html_e( 'Mostrar íconos de categoría en EventTop', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[hide_single_event_title]" value="1" <?php checked( ! empty( $settings['hide_single_event_title'] ) ); ?> /> <?php esc_html_e( 'Ocultar título principal en páginas individuales de evento', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[enable_schema_jsonld]" value="1" <?php checked( ! empty( $settings['enable_schema_jsonld'] ) ); ?> /> <?php esc_html_e( 'Activar SEO Schema.org / JSON-LD automático', 'eventflow-pro' ); ?></label>
							</div>
						</div>

						<hr class="efp-divider" />
						<h3><?php esc_html_e( 'Vista de Lista: Imagen Destacada y Fondo (Contraste Automático)', 'eventflow-pro' ); ?></h3>
						<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Si eliges un color de fondo oscuro para las tarjetas de la vista en lista, el texto cambiará automáticamente a claro para mantener máxima legibilidad.', 'eventflow-pro' ); ?></p>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="list_card_bg_color"><?php esc_html_e( 'Color de fondo de tarjetas en vista de lista', 'eventflow-pro' ); ?></label>
								<input type="color" id="list_card_bg_color" name="efp_settings[list_card_bg_color]" value="<?php echo esc_attr( (string) ( $settings['list_card_bg_color'] ?? '#ffffff' ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="org_sponsor_logo_size"><?php esc_html_e( 'Tamaño de logos de Organizadores y Auspiciadores (px)', 'eventflow-pro' ); ?></label>
								<input type="number" min="36" max="140" id="org_sponsor_logo_size" name="efp_settings[org_sponsor_logo_size]" value="<?php echo esc_attr( (string) ( $settings['org_sponsor_logo_size'] ?? 64 ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="livenow_bg_color"><?php esc_html_e( 'Color de fondo de "Eventos sucediendo ahora" (Live Now)', 'eventflow-pro' ); ?></label>
								<input type="color" id="livenow_bg_color" name="efp_settings[livenow_bg_color]" value="<?php echo esc_attr( (string) ( $settings['livenow_bg_color'] ?? '#0f172a' ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="livenow_title_text"><?php esc_html_e( 'Texto del encabezado "Eventos sucediendo ahora" (Live Now)', 'eventflow-pro' ); ?></label>
								<input type="text" id="livenow_title_text" name="efp_settings[livenow_title_text]" value="<?php echo esc_attr( (string) ( $settings['livenow_title_text'] ?? 'Eventos sucediendo ahora' ) ); ?>" placeholder="Eventos sucediendo ahora" />
							</div>
							<div class="efp-field efp-field-checkbox">
								<label><input type="checkbox" name="efp_settings[list_show_featured_image]" value="1" <?php checked( ! empty( $settings['list_show_featured_image'] ) ); ?> /> <?php esc_html_e( 'Mostrar miniatura de imagen destacada en la vista de lista', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[list_apply_event_color_bg]" value="1" <?php checked( ! isset( $settings['list_apply_event_color_bg'] ) || ! empty( $settings['list_apply_event_color_bg'] ) ); ?> /> <?php esc_html_e( 'Aplicar el color propio de cada evento al fondo de su tarjeta en la lista (con contraste automático)', 'eventflow-pro' ); ?></label>
							</div>
						</div>

						<hr class="efp-divider" />
						<h3><?php esc_html_e( 'Inscripción / Registro por defecto (Boletín WP o formulario personalizado)', 'eventflow-pro' ); ?></h3>
						<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Configura el texto por defecto del botón de inscripción y un shortcode de formulario global (por ejemplo de Boletín WP) para abrirlo al hacer clic en "REGISTRARSE AQUÍ". Cada evento también puede usar su propio shortcode o un enlace externo.', 'eventflow-pro' ); ?></p>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="default_reg_btn_text"><?php esc_html_e( 'Texto por defecto del botón de inscripción', 'eventflow-pro' ); ?></label>
								<input type="text" id="default_reg_btn_text" name="efp_settings[default_reg_btn_text]" value="<?php echo esc_attr( (string) ( $settings['default_reg_btn_text'] ?? 'REGISTRARSE AQUÍ' ) ); ?>" placeholder="REGISTRARSE AQUÍ" />
							</div>
							<div class="efp-field">
								<label for="default_reg_helper_text"><?php esc_html_e( 'Texto informativo junto al botón de inscripción', 'eventflow-pro' ); ?></label>
								<input type="text" id="default_reg_helper_text" name="efp_settings[default_reg_helper_text]" value="<?php echo esc_attr( (string) ( $settings['default_reg_helper_text'] ?? 'Para participar en este evento es necesario que se registre con sus datos.' ) ); ?>" placeholder="Para participar en este evento es necesario que se registre con sus datos." />
							</div>
							<div class="efp-field">
								<label for="default_reg_shortcode"><?php esc_html_e( 'Shortcode de formulario global (ej. Boletín WP)', 'eventflow-pro' ); ?></label>
								<input type="text" id="default_reg_shortcode" name="efp_settings[default_reg_shortcode]" value="<?php echo esc_attr( (string) ( $settings['default_reg_shortcode'] ?? '' ) ); ?>" placeholder="[boletin_wp_form] o vacío para formulario integrado" />
							</div>
						</div>

						<hr class="efp-divider" />
						<h3><?php esc_html_e( 'Filtros Visibles en el Calendario', 'eventflow-pro' ); ?></h3>
						<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Activa o desactiva exactamente qué filtros deseas mostrar en la barra de filtros estilo EventON.', 'eventflow-pro' ); ?></p>
						<div class="efp-field-grid">
							<div class="efp-field efp-field-checkbox">
								<label><input type="checkbox" name="efp_settings[filter_show_search]" value="1" <?php checked( ! empty( $settings['filter_show_search'] ) ); ?> /> <?php esc_html_e( 'Buscador AJAX en tiempo real', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[filter_show_category]" value="1" <?php checked( ! empty( $settings['filter_show_category'] ) ); ?> /> <?php esc_html_e( 'Filtro por Categoría', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[filter_show_location]" value="1" <?php checked( ! empty( $settings['filter_show_location'] ) ); ?> /> <?php esc_html_e( 'Filtro por Ubicación', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[filter_show_organizer]" value="1" <?php checked( ! empty( $settings['filter_show_organizer'] ) ); ?> /> <?php esc_html_e( 'Filtro por Organizador', 'eventflow-pro' ); ?></label>
							</div>
							<div class="efp-field efp-field-checkbox">
								<label><input type="checkbox" name="efp_settings[filter_show_price]" value="1" <?php checked( ! empty( $settings['filter_show_price'] ) ); ?> /> <?php esc_html_e( 'Filtro por Precio (Gratuitos / De pago)', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[filter_show_time_scope]" value="1" <?php checked( ! empty( $settings['filter_show_time_scope'] ) ); ?> /> <?php esc_html_e( 'Filtro por Rango Temporal (Todos / Próximos / Pasados)', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[filter_show_orderby]" value="1" <?php checked( ! empty( $settings['filter_show_orderby'] ) ); ?> /> <?php esc_html_e( 'Selector de Orden (Fecha / Título)', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[filter_show_color_pills]" value="1" <?php checked( ! empty( $settings['filter_show_color_pills'] ) ); ?> /> <?php esc_html_e( 'Píldoras de colores rápidos por categoría', 'eventflow-pro' ); ?></label>
							</div>
						</div>
						<div class="efp-field" style="margin-top:16px;">
							<label for="custom_css"><?php esc_html_e( 'CSS Personalizado', 'eventflow-pro' ); ?></label>
							<textarea id="custom_css" name="efp_settings[custom_css]" rows="5" class="code" style="width:100%;"><?php echo esc_textarea( (string) $settings['custom_css'] ); ?></textarea>
						</div>

						<hr class="efp-divider" />
						<h3><?php esc_html_e( 'Exportación masiva de eventos', 'eventflow-pro' ); ?></h3>
						<p>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=efp_export_csv' ), 'efp_export_csv_nonce' ) ); ?>" class="button"><?php esc_html_e( 'Exportar todos los eventos (CSV)', 'eventflow-pro' ); ?></a>
							<a href="<?php echo esc_url( Recurrence::get_ics_url( 0 ) ); ?>" class="button"><?php esc_html_e( 'Descargar calendario completo (.ICS)', 'eventflow-pro' ); ?></a>
						</p>
					<?php elseif ( 'typography' === $tab ) : ?>
						<?php
						$weights = array(
							'400' => '400 — Normal',
							'500' => '500 — Medio',
							'600' => '600 — Semi-negrita',
							'700' => '700 — Negrita',
							'800' => '800 — Extra negrita',
						);
						$typo_groups = array(
							'filters'     => array( 'label' => __( 'Textos de Filtros y Búsqueda', 'eventflow-pro' ), 'def_size' => 13, 'def_weight' => '600' ),
							'list_title'  => array( 'label' => __( 'Lista de Eventos — Títulos', 'eventflow-pro' ), 'def_size' => 17, 'def_weight' => '700' ),
							'list_meta'   => array( 'label' => __( 'Lista de Eventos — Subtítulos, Fechas y Metadatos', 'eventflow-pro' ), 'def_size' => 13, 'def_weight' => '500' ),
							'btn'         => array( 'label' => __( 'Botones (Calendario, Filtros y Acciones)', 'eventflow-pro' ), 'def_size' => 13, 'def_weight' => '600' ),
							'popup_title'   => array( 'label' => __( 'Popups — Título principal del evento (Cabecera)', 'eventflow-pro' ), 'def_size' => 22, 'def_weight' => '700' ),
							'popup_heading' => array( 'label' => __( 'Popups / EventCard — Encabezados de Sección (Detalle del evento, Fecha y Hora, Ubicación, Organizado por, Guardar en calendario, etc.)', 'eventflow-pro' ), 'def_size' => 15, 'def_weight' => '700' ),
							'popup_body'    => array( 'label' => __( 'Popups / EventCard — Textos y Descripciones', 'eventflow-pro' ), 'def_size' => 14, 'def_weight' => '400' ),
						);
						?>
						<h2><?php esc_html_e( 'Tipografía y Textos Configurables', 'eventflow-pro' ); ?></h2>
						<p class="description" style="margin-bottom:16px;"><?php esc_html_e( 'Personaliza el color (déjalo vacío para contraste automático), tamaño en píxeles y grosor de fuente para filtros, lista de eventos, botones y popups.', 'eventflow-pro' ); ?></p>
						<?php foreach ( $typo_groups as $gk => $gmeta ) : ?>
							<?php
							$col_key = 'typo_' . $gk . '_color';
							$sz_key  = 'typo_' . $gk . '_size';
							$wt_key  = 'typo_' . $gk . '_weight';
							$cur_col = (string) ( $settings[ $col_key ] ?? '' );
							$cur_sz  = (int) ( $settings[ $sz_key ] ?? $gmeta['def_size'] );
							$cur_wt  = (string) ( $settings[ $wt_key ] ?? $gmeta['def_weight'] );
							?>
							<h3 style="margin:18px 0 8px;"><?php echo esc_html( $gmeta['label'] ); ?></h3>
							<div class="efp-field-grid">
								<div class="efp-field">
									<label for="<?php echo esc_attr( $col_key ); ?>"><?php esc_html_e( 'Color del texto (hex o vacío = auto)', 'eventflow-pro' ); ?></label>
									<div style="display:flex;gap:8px;align-items:center;">
										<input type="text" id="<?php echo esc_attr( $col_key ); ?>" name="efp_settings[<?php echo esc_attr( $col_key ); ?>]" value="<?php echo esc_attr( $cur_col ); ?>" placeholder="Auto (ej. #0f172a)" style="flex:1;" />
										<input type="color" value="<?php echo esc_attr( '' !== $cur_col ? $cur_col : '#0f172a' ); ?>" onchange="document.getElementById('<?php echo esc_js( $col_key ); ?>').value=this.value;" style="width:40px;height:34px;padding:2px;cursor:pointer;" />
									</div>
								</div>
								<div class="efp-field">
									<label for="<?php echo esc_attr( $sz_key ); ?>"><?php esc_html_e( 'Tamaño de fuente (px)', 'eventflow-pro' ); ?></label>
									<input type="number" min="10" max="42" id="<?php echo esc_attr( $sz_key ); ?>" name="efp_settings[<?php echo esc_attr( $sz_key ); ?>]" value="<?php echo esc_attr( (string) $cur_sz ); ?>" />
								</div>
								<div class="efp-field">
									<label for="<?php echo esc_attr( $wt_key ); ?>"><?php esc_html_e( 'Grosor (font-weight)', 'eventflow-pro' ); ?></label>
									<select id="<?php echo esc_attr( $wt_key ); ?>" name="efp_settings[<?php echo esc_attr( $wt_key ); ?>]">
										<?php foreach ( $weights as $wv => $wl ) : ?>
											<option value="<?php echo esc_attr( $wv ); ?>" <?php selected( $cur_wt, $wv ); ?>><?php echo esc_html( $wl ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
						<?php endforeach; ?>

						<hr class="efp-divider" />
						<h3 style="margin:14px 0 8px;"><?php esc_html_e( 'Botón de Inscripción / Registro (REGISTRARSE AQUÍ)', 'eventflow-pro' ); ?></h3>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="reg_btn_bg_color"><?php esc_html_e( 'Color de fondo del botón', 'eventflow-pro' ); ?></label>
								<input type="color" id="reg_btn_bg_color" name="efp_settings[reg_btn_bg_color]" value="<?php echo esc_attr( (string) ( $settings['reg_btn_bg_color'] ?? '#2563eb' ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="reg_btn_text_color"><?php esc_html_e( 'Color del texto del botón', 'eventflow-pro' ); ?></label>
								<input type="color" id="reg_btn_text_color" name="efp_settings[reg_btn_text_color]" value="<?php echo esc_attr( (string) ( $settings['reg_btn_text_color'] ?? '#ffffff' ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="reg_btn_font_size"><?php esc_html_e( 'Tamaño de texto (px)', 'eventflow-pro' ); ?></label>
								<input type="number" min="11" max="32" id="reg_btn_font_size" name="efp_settings[reg_btn_font_size]" value="<?php echo esc_attr( (string) ( $settings['reg_btn_font_size'] ?? 14 ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="reg_btn_font_weight"><?php esc_html_e( 'Grosor del texto (font-weight)', 'eventflow-pro' ); ?></label>
								<select id="reg_btn_font_weight" name="efp_settings[reg_btn_font_weight]">
									<?php foreach ( $weights as $wv => $wl ) : ?>
										<option value="<?php echo esc_attr( $wv ); ?>" <?php selected( (string) ( $settings['reg_btn_font_weight'] ?? '700' ), $wv ); ?>><?php echo esc_html( $wl ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					<?php elseif ( 'single_event' === $tab ) : ?>
						<h2><?php esc_html_e( 'Configuración de Página de un Solo Evento (Single Event)', 'eventflow-pro' ); ?></h2>
						<p class="description" style="margin-bottom:16px;"><?php esc_html_e( 'Personaliza el diseño, cabecera, barra lateral, compartir en redes sociales y comentarios en la vista individual de cada evento.', 'eventflow-pro' ); ?></p>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="single_layout"><?php esc_html_e( 'Diseño de página individual', 'eventflow-pro' ); ?></label>
								<select id="single_layout" name="efp_settings[single_layout]">
									<option value="two_columns" <?php selected( (string) ( $settings['single_layout'] ?? 'two_columns' ), 'two_columns' ); ?>><?php esc_html_e( 'Dos columnas (Contenido + Barra lateral de acciones)', 'eventflow-pro' ); ?></option>
									<option value="modern_card" <?php selected( (string) ( $settings['single_layout'] ?? '' ), 'modern_card' ); ?>><?php esc_html_e( 'Tarjeta moderna centrada (1 columna)', 'eventflow-pro' ); ?></option>
									<option value="minimal" <?php selected( (string) ( $settings['single_layout'] ?? '' ), 'minimal' ); ?>><?php esc_html_e( 'Minimalista limpio', 'eventflow-pro' ); ?></option>
								</select>
							</div>
							<div class="efp-field">
								<label for="single_max_width"><?php esc_html_e( 'Ancho máximo del contenedor (px)', 'eventflow-pro' ); ?></label>
								<input type="number" min="560" max="1600" id="single_max_width" name="efp_settings[single_max_width]" value="<?php echo esc_attr( (string) ( $settings['single_max_width'] ?? 1040 ) ); ?>" />
							</div>
							<div class="efp-field">
								<label for="single_back_to_calendar_url"><?php esc_html_e( 'URL del botón "Volver al calendario" (opcional)', 'eventflow-pro' ); ?></label>
								<input type="url" id="single_back_to_calendar_url" name="efp_settings[single_back_to_calendar_url]" value="<?php echo esc_attr( (string) ( $settings['single_back_to_calendar_url'] ?? '' ) ); ?>" placeholder="https://tusitio.com/eventos/" />
							</div>
							<div class="efp-field efp-field-checkbox">
								<label><input type="checkbox" name="efp_settings[single_show_hero]" value="1" <?php checked( ! empty( $settings['single_show_hero'] ) ); ?> /> <?php esc_html_e( 'Mostrar cabecera Hero con degradado del color del evento', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[single_show_sidebar]" value="1" <?php checked( ! empty( $settings['single_show_sidebar'] ) ); ?> /> <?php esc_html_e( 'Mostrar barra lateral con resumen y botones Google Calendar / ICS', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[single_show_share_buttons]" value="1" <?php checked( ! empty( $settings['single_show_share_buttons'] ) ); ?> /> <?php esc_html_e( 'Mostrar botones para compartir (WhatsApp, Facebook, X, LinkedIn)', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[hide_single_event_title]" value="1" <?php checked( ! empty( $settings['hide_single_event_title'] ) ); ?> /> <?php esc_html_e( 'Ocultar el título nativo del tema (recomendado si activas cabecera Hero)', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[single_enable_comments]" value="1" <?php checked( ! empty( $settings['single_enable_comments'] ) ); ?> /> <?php esc_html_e( 'Habilitar comentarios de WordPress en eventos', 'eventflow-pro' ); ?></label>
								<label><input type="checkbox" name="efp_settings[single_show_related]" value="1" <?php checked( ! empty( $settings['single_show_related'] ) ); ?> /> <?php esc_html_e( 'Mostrar eventos relacionados en la página individual', 'eventflow-pro' ); ?></label>
							</div>
						</div>
					<?php elseif ( 'integrations' === $tab ) : ?>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="map_provider"><?php esc_html_e( 'Proveedor de mapas', 'eventflow-pro' ); ?></label>
								<select id="map_provider" name="efp_settings[map_provider]">
									<option value="osm" <?php selected( $settings['map_provider'], 'osm' ); ?>>OpenStreetMap + Leaflet.js (Gratuito / Por defecto)</option>
									<option value="google" <?php selected( $settings['map_provider'], 'google' ); ?>>Google Maps / Places API</option>
								</select>
							</div>
							<div class="efp-field">
								<label for="google_maps_api_key"><?php esc_html_e( 'Google Maps API Key (opcional)', 'eventflow-pro' ); ?></label>
								<input type="password" id="google_maps_api_key" name="efp_settings[google_maps_api_key]" value="" placeholder="<?php echo ! empty( $settings['google_maps_api_key'] ) ? '•••••••• (guardada en servidor)' : 'AIza...'; ?>" autocomplete="new-password" />
							</div>
							<div class="efp-field">
								<label for="google_maps_lang"><?php esc_html_e( 'Idioma de Google Maps (código ISO)', 'eventflow-pro' ); ?></label>
								<input type="text" id="google_maps_lang" name="efp_settings[google_maps_lang]" value="<?php echo esc_attr( (string) ( $settings['google_maps_lang'] ?? 'es' ) ); ?>" placeholder="es, en, pt-BR" />
							</div>
							<div class="efp-field">
								<label for="jitsi_domain"><?php esc_html_e( 'Dominio Jitsi Meet', 'eventflow-pro' ); ?></label>
								<input type="text" id="jitsi_domain" name="efp_settings[jitsi_domain]" value="<?php echo esc_attr( (string) $settings['jitsi_domain'] ); ?>" placeholder="meet.jit.si" />
							</div>
							<div class="efp-field">
								<label for="zoom_account_id"><?php esc_html_e( 'Zoom Account ID (Server-to-Server OAuth)', 'eventflow-pro' ); ?></label>
								<input type="text" id="zoom_account_id" name="efp_settings[zoom_account_id]" value="<?php echo esc_attr( (string) $settings['zoom_account_id'] ); ?>" />
							</div>
							<div class="efp-field">
								<label for="zoom_client_id"><?php esc_html_e( 'Zoom Client ID', 'eventflow-pro' ); ?></label>
								<input type="text" id="zoom_client_id" name="efp_settings[zoom_client_id]" value="<?php echo esc_attr( (string) $settings['zoom_client_id'] ); ?>" />
							</div>
							<div class="efp-field">
								<label for="zoom_client_secret"><?php esc_html_e( 'Zoom Client Secret (oculto en HTML)', 'eventflow-pro' ); ?></label>
								<input type="password" id="zoom_client_secret" name="efp_settings[zoom_client_secret]" value="" placeholder="<?php echo ! empty( $settings['zoom_client_secret'] ) ? '•••••••• (guardado en servidor)' : ''; ?>" autocomplete="new-password" />
							</div>
							<div class="efp-field efp-field-checkbox">
								<label>
									<input type="checkbox" name="efp_settings[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> />
									<?php esc_html_e( 'Eliminar todas las tablas y opciones al desinstalar el plugin', 'eventflow-pro' ); ?>
								</label>
							</div>
						</div>
					<?php else : ?>
						<?php
						$wh_log = get_option( \EventFlowPro\Core\Webhooks::LOG_OPTION, array() );
						$ai_log = get_option( \EventFlowPro\Modules\AI\AiAssistModule::USAGE_LOG_OPTION, array() );
						$wh_tr  = is_array( $settings['webhook_triggers'] ?? null ) ? $settings['webhook_triggers'] : array();
						?>
						<h2><?php esc_html_e( 'Webhooks Salientes (EventON 5.1)', 'eventflow-pro' ); ?></h2>
						<div class="efp-field-grid">
							<div class="efp-field efp-field-checkbox">
								<label><input type="checkbox" name="efp_settings[webhooks_enabled]" value="1" <?php checked( ! empty( $settings['webhooks_enabled'] ) ); ?> /> <strong><?php esc_html_e( 'Activar envío de Webhooks JSON', 'eventflow-pro' ); ?></strong></label>
							</div>
							<div class="efp-field">
								<label for="webhook_secret"><?php esc_html_e( 'Secreto HMAC-SHA256 (opcional, oculto en HTML)', 'eventflow-pro' ); ?></label>
								<input type="password" id="webhook_secret" name="efp_settings[webhook_secret]" value="" placeholder="<?php echo ! empty( $settings['webhook_secret'] ) ? '•••••••• (guardado)' : ''; ?>" autocomplete="new-password" />
							</div>
						</div>
						<div class="efp-field" style="margin-top:12px;">
							<label for="webhook_urls"><?php esc_html_e( 'URLs de destino (una por línea)', 'eventflow-pro' ); ?></label>
							<textarea id="webhook_urls" name="efp_settings[webhook_urls]" rows="3" placeholder="https://hooks.zapier.com/...&#10;https://tu-servidor.com/webhook"><?php echo esc_textarea( (string) ( $settings['webhook_urls'] ?? '' ) ); ?></textarea>
						</div>
						<div class="efp-field efp-field-checkbox" style="margin-top:12px;">
							<label><strong><?php esc_html_e( 'Disparadores activos:', 'eventflow-pro' ); ?></strong></label>
							<?php
							$trigger_labels = array(
								'event_published'   => __( 'Evento publicado', 'eventflow-pro' ),
								'event_updated'     => __( 'Evento actualizado', 'eventflow-pro' ),
								'rsvp_confirmed'    => __( 'Confirmación RSVP', 'eventflow-pro' ),
								'ticket_created'    => __( 'Ticket emitido (WooCommerce)', 'eventflow-pro' ),
								'checkin_completed' => __( 'Check-in QR registrado', 'eventflow-pro' ),
							);
							foreach ( $trigger_labels as $tk => $tl ) :
								?>
								<label><input type="checkbox" name="efp_settings[webhook_triggers][]" value="<?php echo esc_attr( $tk ); ?>" <?php checked( in_array( $tk, $wh_tr, true ) ); ?> /> <?php echo esc_html( $tl ); ?></label>
							<?php endforeach; ?>
						</div>

						<hr class="efp-divider" />
						<h3><?php esc_html_e( 'Registro de Uso de IA — AI Usage Data (EventON 5.1.3)', 'eventflow-pro' ); ?></h3>
						<table class="widefat striped" style="margin-bottom:20px;">
							<thead><tr><th><?php esc_html_e( 'Fecha', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Proveedor', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Modelo', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Tarea', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Chars In/Out', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Estado', 'eventflow-pro' ); ?></th></tr></thead>
							<tbody>
								<?php if ( empty( $ai_log ) || ! is_array( $ai_log ) ) : ?>
									<tr><td colspan="6"><?php esc_html_e( 'Aún no se han registrado llamadas a proveedores de IA.', 'eventflow-pro' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( array_slice( $ai_log, 0, 15 ) as $entry ) : ?>
										<tr>
											<td><?php echo esc_html( (string) ( $entry['time'] ?? '' ) ); ?></td>
											<td><code><?php echo esc_html( (string) ( $entry['provider'] ?? '' ) ); ?></code></td>
											<td><?php echo esc_html( (string) ( $entry['model'] ?? '' ) ); ?></td>
											<td><?php echo esc_html( (string) ( $entry['task'] ?? '' ) ); ?></td>
											<td><?php echo esc_html( (string) ( $entry['in_chars'] ?? 0 ) . ' / ' . (string) ( $entry['out_chars'] ?? 0 ) ); ?></td>
											<td><?php echo esc_html( (string) ( $entry['status'] ?? '' ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>

						<?php if ( is_array( $wh_log ) && ! empty( $wh_log ) ) : ?>
							<h3><?php esc_html_e( 'Últimas entregas de Webhooks', 'eventflow-pro' ); ?></h3>
							<table class="widefat striped">
								<thead><tr><th><?php esc_html_e( 'Fecha', 'eventflow-pro' ); ?></th><th><?php esc_html_e( 'Evento', 'eventflow-pro' ); ?></th><th>URL</th><th><?php esc_html_e( 'Estado', 'eventflow-pro' ); ?></th></tr></thead>
								<tbody>
									<?php foreach ( array_slice( $wh_log, 0, 10 ) as $wl ) : ?>
										<tr>
											<td><?php echo esc_html( (string) ( $wl['time'] ?? '' ) ); ?></td>
											<td><code><?php echo esc_html( (string) ( $wl['trigger'] ?? '' ) ); ?></code></td>
											<td><?php echo esc_html( (string) ( $wl['url'] ?? '' ) ); ?></td>
											<td><?php echo esc_html( (string) ( $wl['status'] ?? '' ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					<?php endif; ?>

					<p class="submit">
						<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Guardar cambios', 'eventflow-pro' ); ?></button>
					</p>
				</form>

			<?php elseif ( 'updates' === $tab ) : ?>
				<?php
				$remote     = $this->plugin->updater()->fetch_remote_info( false );
				$last_check = get_option( Updater::LAST_CHECK_OPTION, array() );
				?>
				<div class="efp-panel">
					<h2><?php esc_html_e( 'Actualizador Automático desde GitHub', 'eventflow-pro' ); ?></h2>
					<div class="efp-update-summary">
						<div><strong><?php esc_html_e( 'Versión instalada:', 'eventflow-pro' ); ?></strong> <code>v<?php echo esc_html( EFP_VERSION ); ?></code></div>
						<div><strong><?php esc_html_e( 'Última versión en GitHub:', 'eventflow-pro' ); ?></strong> <code id="efp-remote-version"><?php echo esc_html( $remote ? 'v' . $remote['version'] : '—' ); ?></code></div>
						<div><strong><?php esc_html_e( 'Última comprobación:', 'eventflow-pro' ); ?></strong> <span id="efp-last-checked"><?php echo esc_html( (string) ( $last_check['checked_at'] ?? __( 'Nunca', 'eventflow-pro' ) ) ); ?></span></div>
					</div>

					<p style="margin-top:16px;">
						<button type="button" class="button button-primary button-large" id="efp-btn-check-updates">
							<?php esc_html_e( 'Buscar actualizaciones ahora', 'eventflow-pro' ); ?>
						</button>
						<span id="efp-update-status-msg" class="efp-inline-status"></span>
					</p>

					<div id="efp-changelog-box" class="efp-changelog-box" <?php echo empty( $remote['sections']['changelog'] ) ? 'style="display:none;"' : ''; ?>>
						<h3><?php esc_html_e( 'Registro de cambios (Changelog)', 'eventflow-pro' ); ?></h3>
						<div id="efp-changelog-content">
							<?php echo wp_kses_post( (string) ( $remote['sections']['changelog'] ?? '' ) ); ?>
						</div>
					</div>

					<hr class="efp-divider" />
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="efp_save_settings" />
						<input type="hidden" name="tab" value="updates" />
						<?php wp_nonce_field( 'efp_save_settings_nonce' ); ?>
						<div class="efp-field-grid">
							<div class="efp-field">
								<label for="updater_info_url"><?php esc_html_e( 'URL de info.json en GitHub', 'eventflow-pro' ); ?></label>
								<input type="url" id="updater_info_url" name="efp_updater[info_url]" value="<?php echo esc_attr( (string) $updater['info_url'] ); ?>" class="regular-text" style="width:100%;" />
							</div>
							<div class="efp-field">
								<label for="updater_cache_hours"><?php esc_html_e( 'Caché de comprobación (horas)', 'eventflow-pro' ); ?></label>
								<input type="number" id="updater_cache_hours" name="efp_updater[cache_hours]" value="<?php echo esc_attr( (string) $updater['cache_hours'] ); ?>" min="1" max="72" />
							</div>
						</div>
						<p class="submit">
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Guardar configuración del actualizador', 'eventflow-pro' ); ?></button>
						</p>
					</form>
				</div>

			<?php elseif ( 'support' === $tab ) : ?>
				<div class="efp-panel efp-support-card">
					<div class="efp-support-hero">
						<span class="efp-logo-mark efp-logo-lg">EF</span>
						<div>
							<h2>EventFlow Pro <span class="efp-version-pill">v<?php echo esc_html( EFP_VERSION ); ?></span></h2>
							<p><?php esc_html_e( 'Desarrollado con arquitectura modular empresarial para WordPress.', 'eventflow-pro' ); ?></p>
							<p><strong><?php esc_html_e( 'Autor:', 'eventflow-pro' ); ?></strong> <?php echo esc_html( EFP_AUTHOR_NAME ); ?></p>
						</div>
					</div>

					<div class="efp-support-actions">
						<a href="<?php echo esc_url( EFP_SUPPORT_WHATSAPP_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-large efp-btn-whatsapp">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: WhatsApp number. */
									__( 'Soporte por WhatsApp: %s', 'eventflow-pro' ),
									EFP_SUPPORT_WHATSAPP_NUMBER
								)
							);
							?>
						</a>
						<a href="<?php echo esc_url( $this->plugin->updater()->get_manual_check_url( admin_url( 'admin.php?page=efp-settings&tab=updates' ) ) ); ?>" class="button button-large">
							<?php esc_html_e( 'Buscar actualizaciones', 'eventflow-pro' ); ?>
						</a>
					</div>

					<hr class="efp-divider" />
					<h3><?php esc_html_e( 'Información del entorno', 'eventflow-pro' ); ?></h3>
					<table class="widefat striped" style="max-width:680px;">
						<tbody>
							<tr><th><?php esc_html_e( 'Versión del Plugin', 'eventflow-pro' ); ?></th><td><?php echo esc_html( EFP_VERSION ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Versión de Base de Datos', 'eventflow-pro' ); ?></th><td><?php echo esc_html( (string) get_option( 'efp_db_version', EFP_DB_VERSION ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Versión de PHP', 'eventflow-pro' ); ?></th><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Versión de WordPress', 'eventflow-pro' ); ?></th><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
							<tr><th><?php esc_html_e( 'WooCommerce', 'eventflow-pro' ); ?></th><td><?php echo class_exists( 'WooCommerce' ) ? esc_html__( 'Activo', 'eventflow-pro' ) : esc_html__( 'No instalado', 'eventflow-pro' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'Canal de actualizaciones', 'eventflow-pro' ); ?></th><td><code><?php echo esc_html( $this->plugin->updater()->get_info_url() ); ?></code></td></tr>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Persist settings form submissions securely.
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'eventflow-pro' ), 403 );
		}

		check_admin_referer( 'efp_save_settings_nonce' );

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : 'general';

		if ( 'updates' === $tab && isset( $_POST['efp_updater'] ) && is_array( $_POST['efp_updater'] ) ) {
			$raw_u = wp_unslash( $_POST['efp_updater'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$this->plugin->options()->update_updater_settings(
				array(
					'info_url'    => esc_url_raw( (string) ( $raw_u['info_url'] ?? EFP_DEFAULT_UPDATE_INFO_URL ) ),
					'cache_hours' => max( 1, min( 72, absint( $raw_u['cache_hours'] ?? 12 ) ) ),
				)
			);
			delete_transient( Updater::TRANSIENT_KEY );
		} elseif ( isset( $_POST['efp_settings'] ) && is_array( $_POST['efp_settings'] ) ) {
			$raw   = wp_unslash( $_POST['efp_settings'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean = array();

			if ( 'general' === $tab ) {
				$clean['primary_color']           = sanitize_hex_color( (string) ( $raw['primary_color'] ?? '#2563eb' ) ) ?: '#2563eb';
				$clean['secondary_color']         = sanitize_hex_color( (string) ( $raw['secondary_color'] ?? '#0f172a' ) ) ?: '#0f172a';
				$clean['accent_gradient_start']   = sanitize_hex_color( (string) ( $raw['accent_gradient_start'] ?? '#2563eb' ) ) ?: '#2563eb';
				$clean['accent_gradient_end']     = sanitize_hex_color( (string) ( $raw['accent_gradient_end'] ?? '#7c3aed' ) ) ?: '#7c3aed';
				$clean['default_interaction']     = sanitize_key( (string) ( $raw['default_interaction'] ?? 'accordion' ) );
				$clean['default_timezone']        = sanitize_text_field( (string) ( $raw['default_timezone'] ?? wp_timezone_string() ) );
				$clean['active_language_slot']    = in_array( (string) ( $raw['active_language_slot'] ?? 'L1' ), Translator::SLOTS, true ) ? (string) $raw['active_language_slot'] : 'L1';
				$clean['auto_cleanup_past_days']  = min( 3650, absint( $raw['auto_cleanup_past_days'] ?? 0 ) );
				$clean['show_local_timezone_btn'] = ! empty( $raw['show_local_timezone_btn'] );
				$clean['auto_local_timezone']     = ! empty( $raw['auto_local_timezone'] );
				$clean['show_event_duration']     = ! empty( $raw['show_event_duration'] );
				$clean['show_category_icons']     = ! empty( $raw['show_category_icons'] );
				$clean['hide_single_event_title']  = ! empty( $raw['hide_single_event_title'] );
				$clean['enable_schema_jsonld']     = ! empty( $raw['enable_schema_jsonld'] );
				$clean['list_card_bg_color']        = sanitize_hex_color( (string) ( $raw['list_card_bg_color'] ?? '#ffffff' ) ) ?: '#ffffff';
				$clean['org_sponsor_logo_size']     = max( 36, min( 140, absint( $raw['org_sponsor_logo_size'] ?? 64 ) ) );
				$clean['livenow_bg_color']          = sanitize_hex_color( (string) ( $raw['livenow_bg_color'] ?? '#0f172a' ) ) ?: '#0f172a';
				$clean['livenow_title_text']        = sanitize_text_field( (string) ( $raw['livenow_title_text'] ?? 'Eventos sucediendo ahora' ) );
				$clean['list_show_featured_image']  = ! empty( $raw['list_show_featured_image'] );
				$clean['list_apply_event_color_bg'] = ! empty( $raw['list_apply_event_color_bg'] );
				$clean['default_reg_btn_text']      = sanitize_text_field( (string) ( $raw['default_reg_btn_text'] ?? 'REGISTRARSE AQUÍ' ) );
				$clean['default_reg_helper_text']   = sanitize_text_field( (string) ( $raw['default_reg_helper_text'] ?? 'Para participar en este evento es necesario que se registre con sus datos.' ) );
				$clean['default_reg_shortcode']     = sanitize_text_field( (string) ( $raw['default_reg_shortcode'] ?? '' ) );
				$clean['filter_show_search']        = ! empty( $raw['filter_show_search'] );
				$clean['filter_show_category']      = ! empty( $raw['filter_show_category'] );
				$clean['filter_show_location']      = ! empty( $raw['filter_show_location'] );
				$clean['filter_show_organizer']     = ! empty( $raw['filter_show_organizer'] );
				$clean['filter_show_price']         = ! empty( $raw['filter_show_price'] );
				$clean['filter_show_time_scope']    = ! empty( $raw['filter_show_time_scope'] );
				$clean['filter_show_orderby']       = ! empty( $raw['filter_show_orderby'] );
				$clean['filter_show_color_pills']   = ! empty( $raw['filter_show_color_pills'] );
				$clean['custom_css']                = wp_strip_all_tags( (string) ( $raw['custom_css'] ?? '' ) );
			} elseif ( 'typography' === $tab ) {
				$allowed_weights = array( '400', '500', '600', '700', '800' );
				foreach ( array( 'filters', 'list_title', 'list_meta', 'btn', 'popup_title', 'popup_heading', 'popup_body' ) as $gk ) {
					$col = trim( (string) ( $raw[ 'typo_' . $gk . '_color' ] ?? '' ) );
					$clean[ 'typo_' . $gk . '_color' ]  = '' !== $col ? ( sanitize_hex_color( $col ) ?: '' ) : '';
					$clean[ 'typo_' . $gk . '_size' ]   = max( 10, min( 42, absint( $raw[ 'typo_' . $gk . '_size' ] ?? 14 ) ) );
					$wt                                 = (string) ( $raw[ 'typo_' . $gk . '_weight' ] ?? '400' );
					$clean[ 'typo_' . $gk . '_weight' ] = in_array( $wt, $allowed_weights, true ) ? $wt : '400';
				}
				$clean['reg_btn_bg_color']    = sanitize_hex_color( (string) ( $raw['reg_btn_bg_color'] ?? '#2563eb' ) ) ?: '#2563eb';
				$clean['reg_btn_text_color']  = sanitize_hex_color( (string) ( $raw['reg_btn_text_color'] ?? '#ffffff' ) ) ?: '#ffffff';
				$clean['reg_btn_font_size']   = max( 11, min( 32, absint( $raw['reg_btn_font_size'] ?? 14 ) ) );
				$reg_wt                       = (string) ( $raw['reg_btn_font_weight'] ?? '700' );
				$clean['reg_btn_font_weight'] = in_array( $reg_wt, $allowed_weights, true ) ? $reg_wt : '700';
			} elseif ( 'single_event' === $tab ) {
				$clean['single_layout']               = in_array( (string) ( $raw['single_layout'] ?? 'two_columns' ), array( 'two_columns', 'modern_card', 'minimal' ), true ) ? (string) $raw['single_layout'] : 'two_columns';
				$clean['single_max_width']            = max( 560, min( 1600, absint( $raw['single_max_width'] ?? 1040 ) ) );
				$clean['single_back_to_calendar_url'] = esc_url_raw( (string) ( $raw['single_back_to_calendar_url'] ?? '' ) );
				$clean['single_show_hero']            = ! empty( $raw['single_show_hero'] );
				$clean['single_show_sidebar']         = ! empty( $raw['single_show_sidebar'] );
				$clean['single_show_share_buttons']   = ! empty( $raw['single_show_share_buttons'] );
				$clean['hide_single_event_title']     = ! empty( $raw['hide_single_event_title'] );
				$clean['single_enable_comments']      = ! empty( $raw['single_enable_comments'] );
				$clean['single_show_related']         = ! empty( $raw['single_show_related'] );
			} elseif ( 'integrations' === $tab ) {
				$clean['map_provider']             = in_array( (string) ( $raw['map_provider'] ?? 'osm' ), array( 'osm', 'google' ), true ) ? (string) $raw['map_provider'] : 'osm';
				$clean['google_maps_lang']         = sanitize_text_field( (string) ( $raw['google_maps_lang'] ?? 'es' ) );
				$clean['jitsi_domain']             = sanitize_text_field( (string) ( $raw['jitsi_domain'] ?? 'meet.jit.si' ) );
				$clean['zoom_account_id']          = sanitize_text_field( (string) ( $raw['zoom_account_id'] ?? '' ) );
				$clean['zoom_client_id']           = sanitize_text_field( (string) ( $raw['zoom_client_id'] ?? '' ) );
				$clean['delete_data_on_uninstall'] = ! empty( $raw['delete_data_on_uninstall'] );
				// Keep stored secret keys intact when hidden input is submitted empty (EventON 5.1.3 security).
				if ( '' !== trim( (string) ( $raw['google_maps_api_key'] ?? '' ) ) ) {
					$clean['google_maps_api_key'] = sanitize_text_field( (string) $raw['google_maps_api_key'] );
				}
				if ( '' !== trim( (string) ( $raw['zoom_client_secret'] ?? '' ) ) ) {
					$clean['zoom_client_secret'] = sanitize_text_field( (string) $raw['zoom_client_secret'] );
				}
			} elseif ( 'automation' === $tab ) {
				$clean['webhooks_enabled'] = ! empty( $raw['webhooks_enabled'] );
				$clean['webhook_urls']     = sanitize_textarea_field( (string) ( $raw['webhook_urls'] ?? '' ) );
				$clean['webhook_triggers'] = isset( $raw['webhook_triggers'] ) && is_array( $raw['webhook_triggers'] )
					? array_values( array_map( 'sanitize_key', $raw['webhook_triggers'] ) )
					: array();
				if ( '' !== trim( (string) ( $raw['webhook_secret'] ?? '' ) ) ) {
					$clean['webhook_secret'] = sanitize_text_field( (string) $raw['webhook_secret'] );
				}
			}

			if ( ! empty( $clean ) ) {
				$this->plugin->options()->update( $clean );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=efp-settings&tab=' . rawurlencode( $tab ) . '&updated=1' ) );
		exit;
	}
}
