<?php
/**
 * Comprehensive Tabbed MetaBoxes for efp_event Post Type.
 *
 * Manages date/time, timezone, recurrence, status/featured, virtual access
 * (Zoom/Jitsi), health/accessibility highlights, FAQs repeater, and related events.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use DateTimeImmutable;
use EventFlowPro\Plugin;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MetaBoxes {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register meta box hooks.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_meta' ), 10, 2 );
	}

	/**
	 * Register main EventFlow Pro configuration metabox and EventON-style Color side metabox.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'efp_event_details',
			__( 'EventFlow Pro — Configuración del Evento', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'normal',
			'high'
		);

		add_meta_box(
			'efp_event_color_box',
			__( 'Color del Evento (EventFlow Pro)', 'eventflow-pro' ),
			array( $this, 'render_color_metabox' ),
			PostTypes::CPT,
			'side',
			'high'
		);
	}

	/**
	 * Render EventON-style Event Color side metabox with curated swatches, picker, and Light/Dark mode.
	 */
	public function render_color_metabox( \WP_Post $post ): void {
		$event_color  = (string) get_post_meta( $post->ID, '_efp_color', true ) ?: '#2563eb';
		$color_scheme = (string) get_post_meta( $post->ID, '_efp_color_scheme', true ) ?: 'auto';
		$swatches     = array(
			'#2563eb', '#1d4ed8', '#0284c7', '#0891b2',
			'#059669', '#16a34a', '#65a30d', '#facc15',
			'#ea580c', '#dc2626', '#e11d48', '#f472b6',
			'#9333ea', '#e2e8f0', '#334155', '#0f172a',
		);
		?>
		<div class="efp-color-box-wrap">
			<div class="efp-color-preview-bar" id="efp-color-preview-bar" style="background:<?php echo esc_attr( $event_color ); ?>;color:#fff;padding:10px 12px;border-radius:8px;margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;font-weight:700;border:1px solid rgba(15,23,42,0.12);">
				<span><?php esc_html_e( 'Color distintivo', 'eventflow-pro' ); ?></span>
				<code id="efp-color-hex-label" style="background:rgba(0,0,0,0.18);color:inherit;padding:2px 6px;border-radius:4px;"><?php echo esc_html( strtoupper( $event_color ) ); ?></code>
			</div>
			<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
				<input type="color" id="efp_color" name="efp_color" value="<?php echo esc_attr( $event_color ); ?>" style="width:48px;height:36px;padding:2px;cursor:pointer;" />
				<span class="description"><?php esc_html_e( 'Elige un color o selecciona de la paleta:', 'eventflow-pro' ); ?></span>
			</div>
			<div class="efp-color-swatches" style="display:grid;grid-template-columns:repeat(8,1fr);gap:6px;margin-bottom:12px;">
				<?php foreach ( $swatches as $hex ) : ?>
					<button type="button"
						class="efp-color-swatch <?php echo strtolower( $event_color ) === $hex ? 'is-selected' : ''; ?>"
						data-efp-swatch="<?php echo esc_attr( $hex ); ?>"
						title="<?php echo esc_attr( strtoupper( $hex ) ); ?>"
						style="width:100%;aspect-ratio:1/1;border-radius:6px;border:2px solid <?php echo strtolower( $event_color ) === $hex ? '#0f172a' : 'rgba(15,23,42,0.12)'; ?>;background:<?php echo esc_attr( $hex ); ?>;cursor:pointer;padding:0;"></button>
				<?php endforeach; ?>
			</div>
			<div class="efp-field">
				<label for="efp_color_scheme" style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Modo de contraste (Light / Dark)', 'eventflow-pro' ); ?></label>
				<select id="efp_color_scheme" name="efp_color_scheme" style="width:100%;">
					<option value="auto" <?php selected( $color_scheme, 'auto' ); ?>><?php esc_html_e( 'Automático (detectar según color)', 'eventflow-pro' ); ?></option>
					<option value="dark" <?php selected( $color_scheme, 'dark' ); ?>><?php esc_html_e( 'Dark — Fondo oscuro (texto blanco)', 'eventflow-pro' ); ?></option>
					<option value="light" <?php selected( $color_scheme, 'light' ); ?>><?php esc_html_e( 'Light — Fondo claro (texto oscuro)', 'eventflow-pro' ); ?></option>
				</select>
			</div>
		</div>
		<?php
	}

	/**
	 * Render tabbed event configuration metabox.
	 */
	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_save_event_meta', 'efp_event_meta_nonce' );

		$start_dt      = (string) get_post_meta( $post->ID, '_efp_start_datetime', true );
		$end_dt        = (string) get_post_meta( $post->ID, '_efp_end_datetime', true );
		$checkin_time  = (string) get_post_meta( $post->ID, '_efp_checkin_time', true );
		$duration_mode = (string) get_post_meta( $post->ID, '_efp_duration_mode', true ) ?: 'standard';
		$timezone      = (string) get_post_meta( $post->ID, '_efp_timezone', true ) ?: (string) $this->plugin->options()->get( 'default_timezone', wp_timezone_string() );
		$repeat_type   = (string) get_post_meta( $post->ID, '_efp_repeat_type', true ) ?: 'none';
		$repeat_every  = max( 1, (int) get_post_meta( $post->ID, '_efp_repeat_every', true ) ?: 1 );
		$repeat_count  = max( 1, (int) get_post_meta( $post->ID, '_efp_repeat_count', true ) ?: 5 );
		$repeat_until  = (string) get_post_meta( $post->ID, '_efp_repeat_until', true );
		$custom_dates  = (string) get_post_meta( $post->ID, '_efp_repeat_custom_dates', true );

		$loc_name      = (string) get_post_meta( $post->ID, '_efp_location_name', true );
		$loc_address   = (string) get_post_meta( $post->ID, '_efp_location_address', true );
		$loc_phone     = (string) get_post_meta( $post->ID, '_efp_location_phone', true );
		$loc_lat       = (string) get_post_meta( $post->ID, '_efp_location_lat', true );
		$loc_lng       = (string) get_post_meta( $post->ID, '_efp_location_lng', true );

		$subtitle      = (string) get_post_meta( $post->ID, '_efp_subtitle', true );
		$top_text_col  = (string) get_post_meta( $post->ID, '_efp_eventtop_text_color', true );
		$custom_thumb  = (string) get_post_meta( $post->ID, '_efp_custom_thumb_url', true );
		$hide_s_title  = (bool) get_post_meta( $post->ID, '_efp_hide_single_title', true );
		$featured      = (bool) get_post_meta( $post->ID, '_efp_featured', true );
		$event_status  = (string) get_post_meta( $post->ID, '_efp_event_status', true ) ?: 'scheduled';
		$status_reason = (string) get_post_meta( $post->ID, '_efp_status_reason', true );
		$interaction   = (string) get_post_meta( $post->ID, '_efp_interaction', true ) ?: 'default';
		$external_url  = (string) get_post_meta( $post->ID, '_efp_external_url', true );
		$price_display = (string) get_post_meta( $post->ID, '_efp_price_display', true );

		$att_mode      = (string) get_post_meta( $post->ID, '_efp_attendance_mode', true ) ?: 'in_person';
		$v_platform    = (string) get_post_meta( $post->ID, '_efp_virtual_platform', true ) ?: 'zoom';
		$v_url         = (string) get_post_meta( $post->ID, '_efp_virtual_url', true );
		$v_passcode    = (string) get_post_meta( $post->ID, '_efp_virtual_passcode', true );
		$v_access      = (string) get_post_meta( $post->ID, '_efp_virtual_access', true ) ?: 'public';

		$highlights    = get_post_meta( $post->ID, '_efp_highlights', true );
		$highlights    = is_array( $highlights ) ? $highlights : array();
		$health_notes  = (string) get_post_meta( $post->ID, '_efp_health_notes', true );

		$faqs          = get_post_meta( $post->ID, '_efp_faqs', true );
		$faqs          = is_array( $faqs ) ? $faqs : array();

		$custom_meta   = get_post_meta( $post->ID, '_efp_custom_meta', true );
		$custom_meta   = is_array( $custom_meta ) ? $custom_meta : array();

		$org_logos     = get_post_meta( $post->ID, '_efp_event_organizers_logos', true );
		$org_logos     = is_array( $org_logos ) ? $org_logos : array();

		$sponsor_logos = get_post_meta( $post->ID, '_efp_event_sponsors_logos', true );
		$sponsor_logos = is_array( $sponsor_logos ) ? $sponsor_logos : array();

		$reg_enabled   = (bool) get_post_meta( $post->ID, '_efp_reg_enabled', true );
		$reg_mode      = (string) get_post_meta( $post->ID, '_efp_reg_mode', true ) ?: 'form_modal';
		$reg_btn_text  = (string) get_post_meta( $post->ID, '_efp_reg_btn_text', true );
		$reg_shortcode = (string) get_post_meta( $post->ID, '_efp_reg_shortcode', true );
		$reg_ext_url   = (string) get_post_meta( $post->ID, '_efp_reg_external_url', true );
		$reg_capacity  = absint( get_post_meta( $post->ID, '_efp_reg_capacity', true ) );

		$related_ids   = get_post_meta( $post->ID, '_efp_related_events', true );
		$related_ids   = is_array( $related_ids ) ? array_map( 'intval', $related_ids ) : array();

		$instances     = Recurrence::get_instances( $post->ID, 10 );

		$all_events    = get_posts(
			array(
				'post_type'      => PostTypes::CPT,
				'post_status'    => array( 'publish', 'draft', 'future' ),
				'posts_per_page' => 100,
				'exclude'        => array( $post->ID ),
			)
		);

		$highlight_catalog = array(
			'wheelchair'  => __( 'Acceso para silla de ruedas', 'eventflow-pro' ),
			'wifi'        => __( 'Wi-Fi gratuito', 'eventflow-pro' ),
			'parking'     => __( 'Estacionamiento disponible', 'eventflow-pro' ),
			'certificate' => __( 'Incluye certificado', 'eventflow-pro' ),
			'livestream'  => __( 'Transmisión en vivo', 'eventflow-pro' ),
			'family'      => __( 'Apto para familias', 'eventflow-pro' ),
			'mask_opt'    => __( 'Protocolo sanitario activo', 'eventflow-pro' ),
			'catering'    => __( 'Coffee break / Refrigerio', 'eventflow-pro' ),
		);
		?>
		<div class="efp-metabox-wrap" data-efp-tabs>
			<ul class="efp-metabox-nav" role="tablist">
				<li><button type="button" class="efp-tab-btn is-active" data-tab="datetime"><?php esc_html_e( 'Fecha y Recurrencia', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="location"><?php esc_html_e( 'Ubicación (Mapa)', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="registration"><?php esc_html_e( 'Inscripción / Registro', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="general"><?php esc_html_e( 'Estado y Estilo', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="org_sponsors"><?php esc_html_e( 'Organizadores y Sponsors', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="virtual"><?php esc_html_e( 'Evento Virtual', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="highlights"><?php esc_html_e( 'Highlights y Salud', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="faqs"><?php esc_html_e( 'FAQs', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="custom_meta"><?php esc_html_e( 'Campos + Archivos', 'eventflow-pro' ); ?></button></li>
				<li><button type="button" class="efp-tab-btn" data-tab="related"><?php esc_html_e( 'Relacionados', 'eventflow-pro' ); ?></button></li>
			</ul>

			<div class="efp-metabox-panels">
				<!-- TAB 1: Fecha, Hora, Zona Horaria y Recurrencia -->
				<div class="efp-tab-panel is-active" data-panel="datetime">
					<div class="efp-field-grid">
						<div class="efp-field">
							<label for="efp_start_datetime"><?php esc_html_e( 'Fecha y hora de inicio', 'eventflow-pro' ); ?></label>
							<input type="datetime-local" id="efp_start_datetime" name="efp_start_datetime" value="<?php echo esc_attr( $start_dt ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_end_datetime"><?php esc_html_e( 'Fecha y hora de fin', 'eventflow-pro' ); ?></label>
							<input type="datetime-local" id="efp_end_datetime" name="efp_end_datetime" value="<?php echo esc_attr( $end_dt ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_duration_mode"><?php esc_html_e( 'Modo de duración', 'eventflow-pro' ); ?></label>
							<select id="efp_duration_mode" name="efp_duration_mode">
								<option value="standard" <?php selected( $duration_mode, 'standard' ); ?>><?php esc_html_e( 'Estándar (un día o múltiples días)', 'eventflow-pro' ); ?></option>
								<option value="all_day" <?php selected( $duration_mode, 'all_day' ); ?>><?php esc_html_e( 'Todo el día', 'eventflow-pro' ); ?></option>
								<option value="month_long" <?php selected( $duration_mode, 'month_long' ); ?>><?php esc_html_e( 'Mes completo', 'eventflow-pro' ); ?></option>
								<option value="year_long" <?php selected( $duration_mode, 'year_long' ); ?>><?php esc_html_e( 'Año completo', 'eventflow-pro' ); ?></option>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_timezone"><?php esc_html_e( 'Zona horaria del evento', 'eventflow-pro' ); ?></label>
							<select id="efp_timezone" name="efp_timezone">
								<?php echo wp_timezone_choice( $timezone ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_checkin_time"><?php esc_html_e( 'Hora de Check-in / Apertura de puertas', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_checkin_time" name="efp_checkin_time" value="<?php echo esc_attr( $checkin_time ); ?>" placeholder="Ej. 08:30 AM (30 min antes)" />
						</div>
					</div>

					<hr class="efp-divider" />
					<h4><?php esc_html_e( 'Repetición / Recurrencia', 'eventflow-pro' ); ?></h4>
					<div class="efp-field-grid">
						<div class="efp-field">
							<label for="efp_repeat_type"><?php esc_html_e( 'Frecuencia', 'eventflow-pro' ); ?></label>
							<select id="efp_repeat_type" name="efp_repeat_type">
								<option value="none" <?php selected( $repeat_type, 'none' ); ?>><?php esc_html_e( 'Sin repetición', 'eventflow-pro' ); ?></option>
								<option value="daily" <?php selected( $repeat_type, 'daily' ); ?>><?php esc_html_e( 'Diaria', 'eventflow-pro' ); ?></option>
								<option value="weekly" <?php selected( $repeat_type, 'weekly' ); ?>><?php esc_html_e( 'Semanal', 'eventflow-pro' ); ?></option>
								<option value="monthly" <?php selected( $repeat_type, 'monthly' ); ?>><?php esc_html_e( 'Mensual', 'eventflow-pro' ); ?></option>
								<option value="yearly" <?php selected( $repeat_type, 'yearly' ); ?>><?php esc_html_e( 'Anual', 'eventflow-pro' ); ?></option>
								<option value="custom" <?php selected( $repeat_type, 'custom' ); ?>><?php esc_html_e( 'Fechas personalizadas', 'eventflow-pro' ); ?></option>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_repeat_every"><?php esc_html_e( 'Repetir cada (intervalo)', 'eventflow-pro' ); ?></label>
							<input type="number" min="1" max="52" id="efp_repeat_every" name="efp_repeat_every" value="<?php echo esc_attr( (string) $repeat_every ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_repeat_count"><?php esc_html_e( 'Número de instancias', 'eventflow-pro' ); ?></label>
							<input type="number" min="1" max="50" id="efp_repeat_count" name="efp_repeat_count" value="<?php echo esc_attr( (string) $repeat_count ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_repeat_until"><?php esc_html_e( 'Repetir hasta (opcional)', 'eventflow-pro' ); ?></label>
							<input type="date" id="efp_repeat_until" name="efp_repeat_until" value="<?php echo esc_attr( $repeat_until ); ?>" />
						</div>
					</div>
					<div class="efp-field">
						<label for="efp_repeat_custom_dates"><?php esc_html_e( 'Fechas personalizadas (YYYY-MM-DD HH:MM separadas por coma)', 'eventflow-pro' ); ?></label>
						<textarea id="efp_repeat_custom_dates" name="efp_repeat_custom_dates" rows="2" placeholder="2026-05-10 18:00, 2026-05-24 18:00"><?php echo esc_textarea( $custom_dates ); ?></textarea>
					</div>

					<?php if ( count( $instances ) > 1 ) : ?>
						<div class="efp-instances-preview">
							<strong><?php esc_html_e( 'Próximas instancias generadas:', 'eventflow-pro' ); ?></strong>
							<ul>
								<?php foreach ( $instances as $inst ) : ?>
									<li>#<?php echo esc_html( (string) ( $inst['repeat_interval'] + 1 ) ); ?> — <?php echo esc_html( ( $inst['start_date_dmy'] ?? $inst['start_date'] ) . ' ' . $inst['start_time'] . ' (' . $inst['timezone'] . ')' ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				</div>

				<!-- TAB 1B: Ubicación Exacta con Mapa Interactivo Leaflet (OpenStreetMap) -->
				<div class="efp-tab-panel" data-panel="location">
					<p class="description" style="margin-bottom:12px;">
						<?php esc_html_e( 'Busca una dirección o haz clic / arrastra el puntero en el mapa OpenStreetMap (Leaflet) para fijar la ubicación exacta (latitud y longitud) de este evento.', 'eventflow-pro' ); ?>
					</p>
					<div class="efp-field-grid">
						<div class="efp-field">
							<label for="efp_location_name"><?php esc_html_e( 'Nombre del lugar / Sede', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_location_name" name="efp_location_name" value="<?php echo esc_attr( $loc_name ); ?>" placeholder="Ej. Centro de Convenciones de Lima" />
						</div>
						<div class="efp-field">
							<label for="efp_location_address"><?php esc_html_e( 'Dirección exacta', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_location_address" name="efp_location_address" value="<?php echo esc_attr( $loc_address ); ?>" placeholder="Ej. Av. Arqueología 160, San Borja, Lima, Perú" />
						</div>
						<div class="efp-field">
							<label for="efp_location_phone"><?php esc_html_e( 'Teléfono de contacto del lugar (opcional)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_location_phone" name="efp_location_phone" value="<?php echo esc_attr( $loc_phone ); ?>" placeholder="+51 1 555-0199" />
						</div>
					</div>

					<div style="display:flex;gap:8px;margin:14px 0 8px;">
						<input type="text" id="efp-event-map-search" class="regular-text" style="flex:1;" placeholder="<?php esc_attr_e( 'Buscar dirección en OpenStreetMap (ej. Plaza Mayor, Lima, Perú)...', 'eventflow-pro' ); ?>" />
						<button type="button" class="button button-secondary" id="efp-event-map-search-btn"><?php esc_html_e( 'Buscar en mapa', 'eventflow-pro' ); ?></button>
					</div>

					<div id="efp-event-map-picker"
						data-lat="<?php echo esc_attr( '' !== $loc_lat ? $loc_lat : '-12.046374' ); ?>"
						data-lng="<?php echo esc_attr( '' !== $loc_lng ? $loc_lng : '-77.042793' ); ?>"
						style="height:310px;width:100%;border-radius:10px;border:1px solid #cbd5e1;margin-bottom:12px;"></div>

					<div class="efp-field-grid">
						<div class="efp-field">
							<label for="efp_event_lat"><?php esc_html_e( 'Latitud (exacta)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_event_lat" name="efp_location_lat" value="<?php echo esc_attr( $loc_lat ); ?>" placeholder="-12.046374" />
						</div>
						<div class="efp-field">
							<label for="efp_event_lng"><?php esc_html_e( 'Longitud (exacta)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_event_lng" name="efp_location_lng" value="<?php echo esc_attr( $loc_lng ); ?>" placeholder="-77.042793" />
						</div>
					</div>
				</div>

				<!-- TAB 1C: Inscripción / Registro (Boletín WP, Formulario Integrado o Enlace Externo) -->
				<div class="efp-tab-panel" data-panel="registration">
					<p class="description" style="margin-bottom:12px;">
						<?php esc_html_e( 'Activa un botón de inscripción para eventos con control de aforo o registro previo. Puedes abrir un formulario en ventana emergente (conectado a Boletín WP u otro plugin mediante shortcode, o el formulario integrado de EventFlow Pro) o redirigir a un enlace externo.', 'eventflow-pro' ); ?>
					</p>
					<div class="efp-field-grid">
						<div class="efp-field efp-field-checkbox">
							<label>
								<input type="checkbox" name="efp_reg_enabled" value="1" <?php checked( $reg_enabled ); ?> />
								<strong><?php esc_html_e( 'Habilitar botón de inscripción para este evento', 'eventflow-pro' ); ?></strong>
							</label>
						</div>
						<div class="efp-field">
							<label for="efp_reg_btn_text"><?php esc_html_e( 'Texto del botón (configurable)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_reg_btn_text" name="efp_reg_btn_text" value="<?php echo esc_attr( $reg_btn_text ); ?>" placeholder="<?php echo esc_attr( (string) $this->plugin->options()->get( 'default_reg_btn_text', 'REGISTRARSE AQUÍ' ) ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_reg_mode"><?php esc_html_e( 'Acción al hacer clic en el botón', 'eventflow-pro' ); ?></label>
							<select id="efp_reg_mode" name="efp_reg_mode">
								<option value="form_modal" <?php selected( $reg_mode, 'form_modal' ); ?>><?php esc_html_e( 'Abrir formulario en ventana emergente (Boletín WP / Shortcode / Integrado)', 'eventflow-pro' ); ?></option>
								<option value="external_link" <?php selected( $reg_mode, 'external_link' ); ?>><?php esc_html_e( 'Abrir enlace externo en nueva pestaña', 'eventflow-pro' ); ?></option>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_reg_capacity"><?php esc_html_e( 'Aforo máximo (0 = ilimitado, para formulario integrado)', 'eventflow-pro' ); ?></label>
							<input type="number" min="0" max="100000" id="efp_reg_capacity" name="efp_reg_capacity" value="<?php echo esc_attr( (string) $reg_capacity ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_reg_shortcode"><?php esc_html_e( 'Shortcode de formulario (ej. Boletín WP — opcional, vacío usa global o integrado)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_reg_shortcode" name="efp_reg_shortcode" value="<?php echo esc_attr( $reg_shortcode ); ?>" placeholder="[boletin_wp_form]" />
						</div>
						<div class="efp-field">
							<label for="efp_reg_external_url"><?php esc_html_e( 'URL externa de inscripción (si elegiste enlace externo)', 'eventflow-pro' ); ?></label>
							<input type="url" id="efp_reg_external_url" name="efp_reg_external_url" value="<?php echo esc_attr( $reg_ext_url ); ?>" placeholder="https://forms.gle/... o https://tulink.com/registro" />
						</div>
					</div>
				</div>

				<!-- TAB 2: Estado, Destacado, Color e Interacción -->
				<div class="efp-tab-panel" data-panel="general">
					<div class="efp-field-grid">
						<div class="efp-field">
							<label for="efp_subtitle"><?php esc_html_e( 'Subtítulo del evento', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_subtitle" name="efp_subtitle" value="<?php echo esc_attr( $subtitle ); ?>" placeholder="Ej. Conferencia internacional 2026" />
						</div>
						<div class="efp-field">
							<label for="efp_event_status"><?php esc_html_e( 'Estado del evento', 'eventflow-pro' ); ?></label>
							<select id="efp_event_status" name="efp_event_status">
								<?php foreach ( PostTypes::get_status_labels() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $event_status, $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_status_reason"><?php esc_html_e( 'Nota / Motivo del estado', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_status_reason" name="efp_status_reason" value="<?php echo esc_attr( $status_reason ); ?>" placeholder="Opcional (ej. Reprogramado por clima)" />
						</div>
						<div class="efp-field">
							<label for="efp_eventtop_text_color"><?php esc_html_e( 'Color de texto EventTop (opcional)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_eventtop_text_color" name="efp_eventtop_text_color" value="<?php echo esc_attr( $top_text_col ); ?>" placeholder="#0f172a o vacío (auto)" />
						</div>
						<div class="efp-field">
							<label for="efp_custom_thumb_url"><?php esc_html_e( 'Miniatura personalizada EventTop (URL)', 'eventflow-pro' ); ?></label>
							<input type="url" id="efp_custom_thumb_url" name="efp_custom_thumb_url" value="<?php echo esc_attr( $custom_thumb ); ?>" placeholder="https://..." />
						</div>
						<div class="efp-field">
							<label for="efp_interaction"><?php esc_html_e( 'Interacción al hacer clic', 'eventflow-pro' ); ?></label>
							<select id="efp_interaction" name="efp_interaction">
								<option value="default" <?php selected( $interaction, 'default' ); ?>><?php esc_html_e( 'Usar ajuste global', 'eventflow-pro' ); ?></option>
								<option value="accordion" <?php selected( $interaction, 'accordion' ); ?>><?php esc_html_e( 'Acordeón desplegable (Slide-down)', 'eventflow-pro' ); ?></option>
								<option value="modal" <?php selected( $interaction, 'modal' ); ?>><?php esc_html_e( 'Modal / Lightbox', 'eventflow-pro' ); ?></option>
								<option value="single" <?php selected( $interaction, 'single' ); ?>><?php esc_html_e( 'Página individual del evento', 'eventflow-pro' ); ?></option>
								<option value="external" <?php selected( $interaction, 'external' ); ?>><?php esc_html_e( 'Enlace externo', 'eventflow-pro' ); ?></option>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_external_url"><?php esc_html_e( 'URL externa (si aplica)', 'eventflow-pro' ); ?></label>
							<input type="url" id="efp_external_url" name="efp_external_url" value="<?php echo esc_attr( $external_url ); ?>" placeholder="https://..." />
						</div>
						<div class="efp-field">
							<label for="efp_price_display"><?php esc_html_e( 'Precio referencial / Etiqueta (para filtros)', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_price_display" name="efp_price_display" value="<?php echo esc_attr( $price_display ); ?>" placeholder="Gratis o 49.00" />
						</div>
						<div class="efp-field efp-field-checkbox">
							<label>
								<input type="checkbox" name="efp_featured" value="1" <?php checked( $featured ); ?> />
								<strong><?php esc_html_e( 'Marcar como evento destacado', 'eventflow-pro' ); ?></strong>
							</label>
							<label>
								<input type="checkbox" name="efp_hide_single_title" value="1" <?php checked( $hide_s_title ); ?> />
								<?php esc_html_e( 'Ocultar título en la página individual', 'eventflow-pro' ); ?>
							</label>
						</div>
					</div>
				</div>

				<!-- TAB 2B: Organizadores y Sponsors (Logos visuales ilimitados) -->
				<div class="efp-tab-panel" data-panel="org_sponsors">
					<h4><?php esc_html_e( 'Logos de Organizadores del Evento', 'eventflow-pro' ); ?></h4>
					<p class="description"><?php esc_html_e( 'Añade tantos organizadores como necesites subiendo su logo desde Medios. Puedes configurar el tamaño de los logos en EventFlow Pro > Ajustes > General y Apariencia.', 'eventflow-pro' ); ?></p>
					<div id="efp-org-logos-repeater" class="efp-repeater" style="margin-top:10px;">
						<?php
						if ( empty( $org_logos ) ) {
							$org_logos = array( array( 'name' => '', 'logo' => '', 'url' => '' ) );
						}
						foreach ( $org_logos as $idx => $ol ) :
							$ol_logo = (string) ( $ol['logo'] ?? '' );
							?>
							<div class="efp-repeater-row efp-logo-row" style="grid-template-columns:1fr 1.2fr auto auto 1fr auto;align-items:center;">
								<input type="text" name="efp_org_logos[<?php echo esc_attr( (string) $idx ); ?>][name]" value="<?php echo esc_attr( (string) ( $ol['name'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Nombre del organizador', 'eventflow-pro' ); ?>" />
								<input type="url" name="efp_org_logos[<?php echo esc_attr( (string) $idx ); ?>][logo]" value="<?php echo esc_attr( $ol_logo ); ?>" class="efp-logo-url-input" placeholder="<?php esc_attr_e( 'URL del logo...', 'eventflow-pro' ); ?>" />
								<?php if ( '' !== $ol_logo ) : ?>
									<img src="<?php echo esc_url( $ol_logo ); ?>" alt="" class="efp-logo-mini-preview" style="height:34px;width:58px;object-fit:contain;border:1px solid #d1d5db;border-radius:4px;background:#fff;padding:2px;" />
								<?php endif; ?>
								<button type="button" class="button efp-row-media-btn"><?php esc_html_e( 'Subir logo', 'eventflow-pro' ); ?></button>
								<input type="url" name="efp_org_logos[<?php echo esc_attr( (string) $idx ); ?>][url]" value="<?php echo esc_attr( (string) ( $ol['url'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Sitio web (opcional)', 'eventflow-pro' ); ?>" />
								<button type="button" class="button efp-remove-row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button button-secondary" id="efp-add-org-logo"><?php esc_html_e( '+ Añadir organizador con logo', 'eventflow-pro' ); ?></button>

					<hr class="efp-divider" />
					<h4><?php esc_html_e( 'Logos de Auspiciadores / Sponsors del Evento', 'eventflow-pro' ); ?></h4>
					<p class="description"><?php esc_html_e( 'Añade tantos auspiciadores/sponsors como necesites subiendo su logo desde Medios.', 'eventflow-pro' ); ?></p>
					<div id="efp-sponsor-logos-repeater" class="efp-repeater" style="margin-top:10px;">
						<?php
						if ( empty( $sponsor_logos ) ) {
							$sponsor_logos = array( array( 'name' => '', 'logo' => '', 'url' => '' ) );
						}
						foreach ( $sponsor_logos as $idx => $sl ) :
							$sl_logo = (string) ( $sl['logo'] ?? '' );
							?>
							<div class="efp-repeater-row efp-logo-row" style="grid-template-columns:1fr 1.2fr auto auto 1fr auto;align-items:center;">
								<input type="text" name="efp_sponsor_logos[<?php echo esc_attr( (string) $idx ); ?>][name]" value="<?php echo esc_attr( (string) ( $sl['name'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Nombre del auspiciador / sponsor', 'eventflow-pro' ); ?>" />
								<input type="url" name="efp_sponsor_logos[<?php echo esc_attr( (string) $idx ); ?>][logo]" value="<?php echo esc_attr( $sl_logo ); ?>" class="efp-logo-url-input" placeholder="<?php esc_attr_e( 'URL del logo...', 'eventflow-pro' ); ?>" />
								<?php if ( '' !== $sl_logo ) : ?>
									<img src="<?php echo esc_url( $sl_logo ); ?>" alt="" class="efp-logo-mini-preview" style="height:34px;width:58px;object-fit:contain;border:1px solid #d1d5db;border-radius:4px;background:#fff;padding:2px;" />
								<?php endif; ?>
								<button type="button" class="button efp-row-media-btn"><?php esc_html_e( 'Subir logo', 'eventflow-pro' ); ?></button>
								<input type="url" name="efp_sponsor_logos[<?php echo esc_attr( (string) $idx ); ?>][url]" value="<?php echo esc_attr( (string) ( $sl['url'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Sitio web (opcional)', 'eventflow-pro' ); ?>" />
								<button type="button" class="button efp-remove-row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button button-secondary" id="efp-add-sponsor-logo"><?php esc_html_e( '+ Añadir auspiciador / sponsor', 'eventflow-pro' ); ?></button>
				</div>

				<!-- TAB 3: Evento Virtual (Zoom / Jitsi / Híbrido) -->
				<div class="efp-tab-panel" data-panel="virtual">
					<div class="efp-field-grid">
						<div class="efp-field">
							<label for="efp_attendance_mode"><?php esc_html_e( 'Modo de asistencia', 'eventflow-pro' ); ?></label>
							<select id="efp_attendance_mode" name="efp_attendance_mode">
								<option value="in_person" <?php selected( $att_mode, 'in_person' ); ?>><?php esc_html_e( 'Presencial', 'eventflow-pro' ); ?></option>
								<option value="online" <?php selected( $att_mode, 'online' ); ?>><?php esc_html_e( 'Virtual / Online', 'eventflow-pro' ); ?></option>
								<option value="hybrid" <?php selected( $att_mode, 'hybrid' ); ?>><?php esc_html_e( 'Híbrido (Presencial + Online)', 'eventflow-pro' ); ?></option>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_virtual_platform"><?php esc_html_e( 'Plataforma virtual', 'eventflow-pro' ); ?></label>
							<select id="efp_virtual_platform" name="efp_virtual_platform">
								<option value="zoom" <?php selected( $v_platform, 'zoom' ); ?>>Zoom</option>
								<option value="jitsi" <?php selected( $v_platform, 'jitsi' ); ?>>Jitsi Meet</option>
								<option value="youtube" <?php selected( $v_platform, 'youtube' ); ?>>YouTube Live</option>
								<option value="custom" <?php selected( $v_platform, 'custom' ); ?>><?php esc_html_e( 'Enlace personalizado', 'eventflow-pro' ); ?></option>
							</select>
						</div>
						<div class="efp-field">
							<label for="efp_virtual_url"><?php esc_html_e( 'URL de reunión / Sala Jitsi', 'eventflow-pro' ); ?></label>
							<input type="url" id="efp_virtual_url" name="efp_virtual_url" value="<?php echo esc_attr( $v_url ); ?>" placeholder="https://meet.jit.si/eventflow-sala" />
						</div>
						<div class="efp-field">
							<label for="efp_virtual_passcode"><?php esc_html_e( 'Código de acceso / Passcode', 'eventflow-pro' ); ?></label>
							<input type="text" id="efp_virtual_passcode" name="efp_virtual_passcode" value="<?php echo esc_attr( $v_passcode ); ?>" />
						</div>
						<div class="efp-field">
							<label for="efp_virtual_access"><?php esc_html_e( 'Control de acceso al enlace virtual', 'eventflow-pro' ); ?></label>
							<select id="efp_virtual_access" name="efp_virtual_access">
								<option value="public" <?php selected( $v_access, 'public' ); ?>><?php esc_html_e( 'Público (visible para todos)', 'eventflow-pro' ); ?></option>
								<option value="registered" <?php selected( $v_access, 'registered' ); ?>><?php esc_html_e( 'Solo usuarios registrados en WordPress', 'eventflow-pro' ); ?></option>
								<option value="ticket_or_rsvp" <?php selected( $v_access, 'ticket_or_rsvp' ); ?>><?php esc_html_e( 'Solo tras compra de ticket o confirmación RSVP', 'eventflow-pro' ); ?></option>
							</select>
						</div>
					</div>
				</div>

				<!-- TAB 4: Highlights, Salud y Accesibilidad -->
				<div class="efp-tab-panel" data-panel="highlights">
					<p class="description"><?php esc_html_e( 'Selecciona las características y protocolos visibles en la tarjeta del evento:', 'eventflow-pro' ); ?></p>
					<div class="efp-highlights-grid">
						<?php foreach ( $highlight_catalog as $key => $label ) : ?>
							<label class="efp-check-pill">
								<input type="checkbox" name="efp_highlights[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $highlights, true ) ); ?> />
								<span><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<div class="efp-field" style="margin-top:14px;">
						<label for="efp_health_notes"><?php esc_html_e( 'Protocolos de salud / indicaciones adicionales', 'eventflow-pro' ); ?></label>
						<textarea id="efp_health_notes" name="efp_health_notes" rows="3"><?php echo esc_textarea( $health_notes ); ?></textarea>
					</div>
				</div>

				<!-- TAB 5: FAQs del Evento -->
				<div class="efp-tab-panel" data-panel="faqs">
					<div id="efp-faqs-repeater" class="efp-repeater">
						<?php
						if ( empty( $faqs ) ) {
							$faqs = array( array( 'q' => '', 'a' => '' ) );
						}
						foreach ( $faqs as $idx => $faq ) :
							?>
							<div class="efp-repeater-row">
								<input type="text" name="efp_faqs[<?php echo esc_attr( (string) $idx ); ?>][q]" value="<?php echo esc_attr( (string) ( $faq['q'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Pregunta frecuente...', 'eventflow-pro' ); ?>" />
								<textarea name="efp_faqs[<?php echo esc_attr( (string) $idx ); ?>][a]" rows="2" placeholder="<?php esc_attr_e( 'Respuesta...', 'eventflow-pro' ); ?>"><?php echo esc_textarea( (string) ( $faq['a'] ?? '' ) ); ?></textarea>
								<button type="button" class="button efp-remove-row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button button-secondary" id="efp-add-faq"><?php esc_html_e( '+ Añadir pregunta FAQ', 'eventflow-pro' ); ?></button>
				</div>

				<!-- TAB 6: Campos Personalizados + Archivos Adjuntos (EventON 5.1) -->
				<div class="efp-tab-panel" data-panel="custom_meta">
					<p class="description"><?php esc_html_e( 'Agrega campos personalizados (texto, enlace o archivo descargable PDF/guía) y define en qué momento serán visibles en la tarjeta del evento:', 'eventflow-pro' ); ?></p>
					<div id="efp-custom-meta-repeater" class="efp-repeater" style="margin-top:10px;">
						<?php
						if ( empty( $custom_meta ) ) {
							$custom_meta = array( array( 'label' => '', 'type' => 'text', 'value' => '', 'visibility' => 'always' ) );
						}
						foreach ( $custom_meta as $idx => $cm ) :
							?>
							<div class="efp-repeater-row efp-custom-meta-row" style="grid-template-columns:1fr 110px 1.4fr 140px auto;">
								<input type="text" name="efp_custom_meta[<?php echo esc_attr( (string) $idx ); ?>][label]" value="<?php echo esc_attr( (string) ( $cm['label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Etiqueta (ej. Brochure PDF)', 'eventflow-pro' ); ?>" />
								<select name="efp_custom_meta[<?php echo esc_attr( (string) $idx ); ?>][type]">
									<option value="text" <?php selected( (string) ( $cm['type'] ?? 'text' ), 'text' ); ?>><?php esc_html_e( 'Texto', 'eventflow-pro' ); ?></option>
									<option value="link" <?php selected( (string) ( $cm['type'] ?? '' ), 'link' ); ?>><?php esc_html_e( 'Enlace', 'eventflow-pro' ); ?></option>
									<option value="file" <?php selected( (string) ( $cm['type'] ?? '' ), 'file' ); ?>><?php esc_html_e( 'Archivo / PDF', 'eventflow-pro' ); ?></option>
								</select>
								<input type="text" name="efp_custom_meta[<?php echo esc_attr( (string) $idx ); ?>][value]" value="<?php echo esc_attr( (string) ( $cm['value'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Valor o URL del archivo...', 'eventflow-pro' ); ?>" />
								<select name="efp_custom_meta[<?php echo esc_attr( (string) $idx ); ?>][visibility]">
									<option value="always" <?php selected( (string) ( $cm['visibility'] ?? 'always' ), 'always' ); ?>><?php esc_html_e( 'Siempre visible', 'eventflow-pro' ); ?></option>
									<option value="before_event" <?php selected( (string) ( $cm['visibility'] ?? '' ), 'before_event' ); ?>><?php esc_html_e( 'Antes del evento', 'eventflow-pro' ); ?></option>
									<option value="during_event" <?php selected( (string) ( $cm['visibility'] ?? '' ), 'during_event' ); ?>><?php esc_html_e( 'Durante el evento', 'eventflow-pro' ); ?></option>
									<option value="after_event" <?php selected( (string) ( $cm['visibility'] ?? '' ), 'after_event' ); ?>><?php esc_html_e( 'Después del evento', 'eventflow-pro' ); ?></option>
									<option value="logged_in" <?php selected( (string) ( $cm['visibility'] ?? '' ), 'logged_in' ); ?>><?php esc_html_e( 'Solo registrados', 'eventflow-pro' ); ?></option>
								</select>
								<button type="button" class="button efp-remove-row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button button-secondary" id="efp-add-custom-meta"><?php esc_html_e( '+ Añadir campo personalizado', 'eventflow-pro' ); ?></button>
				</div>

				<!-- TAB 7: Eventos Relacionados -->
				<div class="efp-tab-panel" data-panel="related">
					<div class="efp-field">
						<label for="efp_related_events"><?php esc_html_e( 'Selecciona eventos relacionados', 'eventflow-pro' ); ?></label>
						<select id="efp_related_events" name="efp_related_events[]" multiple size="8" style="width:100%;">
							<?php foreach ( $all_events as $rel ) : ?>
								<option value="<?php echo esc_attr( (string) $rel->ID ); ?>" <?php selected( in_array( $rel->ID, $related_ids, true ) ); ?>>
									<?php echo esc_html( $rel->post_title . ' (#' . $rel->ID . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Usa Ctrl/Cmd + clic para seleccionar varios eventos.', 'eventflow-pro' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Persist sanitized event meta fields.
	 */
	public function save_meta( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['efp_event_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_event_meta_nonce'] ) ), 'efp_save_event_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$start_dt = isset( $_POST['efp_start_datetime'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['efp_start_datetime'] ) ) : '';
		$end_dt   = isset( $_POST['efp_end_datetime'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['efp_end_datetime'] ) ) : '';
		$timezone = isset( $_POST['efp_timezone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['efp_timezone'] ) ) : wp_timezone_string();

		update_post_meta( $post_id, '_efp_start_datetime', $start_dt );
		update_post_meta( $post_id, '_efp_end_datetime', $end_dt );
		update_post_meta( $post_id, '_efp_timezone', $timezone );

		// Store numeric UTC timestamps for fast SQL sorting and date range queries.
		$tz = Recurrence::resolve_timezone( $timezone );
		try {
			$start_ts = '' !== $start_dt ? ( new DateTimeImmutable( $start_dt, $tz ) )->getTimestamp() : 0;
		} catch ( Throwable ) {
			$start_ts = 0;
		}
		try {
			$end_ts = '' !== $end_dt ? ( new DateTimeImmutable( $end_dt, $tz ) )->getTimestamp() : ( $start_ts > 0 ? $start_ts + HOUR_IN_SECONDS : 0 );
		} catch ( Throwable ) {
			$end_ts = $start_ts;
		}
		update_post_meta( $post_id, '_efp_start_ts', $start_ts );
		update_post_meta( $post_id, '_efp_end_ts', $end_ts );

		$text_fields = array(
			'efp_location_name'       => '_efp_location_name',
			'efp_location_address'    => '_efp_location_address',
			'efp_location_phone'      => '_efp_location_phone',
			'efp_location_lat'        => '_efp_location_lat',
			'efp_location_lng'        => '_efp_location_lng',
			'efp_checkin_time'        => '_efp_checkin_time',
			'efp_duration_mode'       => '_efp_duration_mode',
			'efp_repeat_type'         => '_efp_repeat_type',
			'efp_repeat_until'        => '_efp_repeat_until',
			'efp_subtitle'            => '_efp_subtitle',
			'efp_event_status'        => '_efp_event_status',
			'efp_status_reason'       => '_efp_status_reason',
			'efp_interaction'         => '_efp_interaction',
			'efp_price_display'       => '_efp_price_display',
			'efp_attendance_mode'     => '_efp_attendance_mode',
			'efp_virtual_platform'    => '_efp_virtual_platform',
			'efp_virtual_passcode'    => '_efp_virtual_passcode',
			'efp_virtual_access'      => '_efp_virtual_access',
		);

		foreach ( $text_fields as $post_key => $meta_key ) {
			if ( isset( $_POST[ $post_key ] ) ) {
				update_post_meta( $post_id, $meta_key, sanitize_text_field( wp_unslash( (string) $_POST[ $post_key ] ) ) );
			}
		}

		update_post_meta( $post_id, '_efp_repeat_every', max( 1, absint( $_POST['efp_repeat_every'] ?? 1 ) ) );
		update_post_meta( $post_id, '_efp_repeat_count', max( 1, min( 50, absint( $_POST['efp_repeat_count'] ?? 1 ) ) ) );
		update_post_meta( $post_id, '_efp_repeat_custom_dates', sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_repeat_custom_dates'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_color', sanitize_hex_color( wp_unslash( (string) ( $_POST['efp_color'] ?? '#2563eb' ) ) ) ?: '#2563eb' );
		$c_scheme = sanitize_key( wp_unslash( (string) ( $_POST['efp_color_scheme'] ?? 'auto' ) ) );
		update_post_meta( $post_id, '_efp_color_scheme', in_array( $c_scheme, array( 'auto', 'dark', 'light' ), true ) ? $c_scheme : 'auto' );
		update_post_meta( $post_id, '_efp_eventtop_text_color', sanitize_hex_color( wp_unslash( (string) ( $_POST['efp_eventtop_text_color'] ?? '' ) ) ) ?: '' );
		update_post_meta( $post_id, '_efp_custom_thumb_url', esc_url_raw( wp_unslash( (string) ( $_POST['efp_custom_thumb_url'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_featured', ! empty( $_POST['efp_featured'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_efp_hide_single_title', ! empty( $_POST['efp_hide_single_title'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_efp_external_url', esc_url_raw( wp_unslash( (string) ( $_POST['efp_external_url'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_virtual_url', esc_url_raw( wp_unslash( (string) ( $_POST['efp_virtual_url'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_health_notes', sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_health_notes'] ?? '' ) ) ) );

		// Registration CTA settings (Boletin WP / custom form shortcode / external link).
		update_post_meta( $post_id, '_efp_reg_enabled', ! empty( $_POST['efp_reg_enabled'] ) ? 1 : 0 );
		$reg_mode = sanitize_key( wp_unslash( (string) ( $_POST['efp_reg_mode'] ?? 'form_modal' ) ) );
		update_post_meta( $post_id, '_efp_reg_mode', in_array( $reg_mode, array( 'form_modal', 'external_link' ), true ) ? $reg_mode : 'form_modal' );
		update_post_meta( $post_id, '_efp_reg_btn_text', sanitize_text_field( wp_unslash( (string) ( $_POST['efp_reg_btn_text'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_reg_shortcode', sanitize_text_field( wp_unslash( (string) ( $_POST['efp_reg_shortcode'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_reg_external_url', esc_url_raw( wp_unslash( (string) ( $_POST['efp_reg_external_url'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_reg_capacity', absint( $_POST['efp_reg_capacity'] ?? 0 ) );

		// Highlights.
		$highlights = isset( $_POST['efp_highlights'] ) && is_array( $_POST['efp_highlights'] )
			? array_values( array_map( 'sanitize_key', wp_unslash( $_POST['efp_highlights'] ) ) )
			: array();
		update_post_meta( $post_id, '_efp_highlights', $highlights );

		// FAQs repeater.
		$clean_faqs = array();
		if ( isset( $_POST['efp_faqs'] ) && is_array( $_POST['efp_faqs'] ) ) {
			foreach ( wp_unslash( $_POST['efp_faqs'] ) as $item ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( ! is_array( $item ) ) {
					continue;
				}
				$q = sanitize_text_field( (string) ( $item['q'] ?? '' ) );
				$a = sanitize_textarea_field( (string) ( $item['a'] ?? '' ) );
				if ( '' !== $q || '' !== $a ) {
					$clean_faqs[] = array( 'q' => $q, 'a' => $a );
				}
			}
		}
		update_post_meta( $post_id, '_efp_faqs', $clean_faqs );

		// Custom Meta Fields + File attachments with visibility timing.
		$clean_cm = array();
		if ( isset( $_POST['efp_custom_meta'] ) && is_array( $_POST['efp_custom_meta'] ) ) {
			foreach ( wp_unslash( $_POST['efp_custom_meta'] ) as $item ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( ! is_array( $item ) ) {
					continue;
				}
				$label = sanitize_text_field( (string) ( $item['label'] ?? '' ) );
				$type  = in_array( (string) ( $item['type'] ?? 'text' ), array( 'text', 'link', 'file' ), true ) ? (string) $item['type'] : 'text';
				$val   = 'text' === $type ? sanitize_text_field( (string) ( $item['value'] ?? '' ) ) : esc_url_raw( (string) ( $item['value'] ?? '' ) );
				$vis   = in_array( (string) ( $item['visibility'] ?? 'always' ), array( 'always', 'before_event', 'during_event', 'after_event', 'logged_in' ), true ) ? (string) $item['visibility'] : 'always';
				if ( '' !== $label && '' !== $val ) {
					$clean_cm[] = array(
						'label'      => $label,
						'type'       => $type,
						'value'      => $val,
						'visibility' => $vis,
					);
				}
			}
		}
		update_post_meta( $post_id, '_efp_custom_meta', $clean_cm );

		// Organizers & Sponsors direct logos.
		foreach ( array( 'efp_org_logos' => '_efp_event_organizers_logos', 'efp_sponsor_logos' => '_efp_event_sponsors_logos' ) as $post_key => $meta_key ) {
			$clean_logos = array();
			if ( isset( $_POST[ $post_key ] ) && is_array( $_POST[ $post_key ] ) ) {
				foreach ( wp_unslash( $_POST[ $post_key ] ) as $item ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					if ( ! is_array( $item ) ) {
						continue;
					}
					$name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
					$logo = esc_url_raw( (string) ( $item['logo'] ?? '' ) );
					$url  = esc_url_raw( (string) ( $item['url'] ?? '' ) );
					if ( '' !== $logo || '' !== $name ) {
						$clean_logos[] = array( 'name' => $name, 'logo' => $logo, 'url' => $url );
					}
				}
			}
			update_post_meta( $post_id, $meta_key, $clean_logos );
		}

		// Related events.
		$related = isset( $_POST['efp_related_events'] ) && is_array( $_POST['efp_related_events'] )
			? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['efp_related_events'] ) ) ) )
			: array();
		update_post_meta( $post_id, '_efp_related_events', $related );
	}
}
