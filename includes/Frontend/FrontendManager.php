<?php
/**
 * Frontend Engine: Shortcode [eventflow_calendar], Gutenberg Block,
 * AJAX Pagination/Filters/Modal, Asset Enqueue & View Dispatcher.
 *
 * @package EventFlowPro\Frontend
 */

declare(strict_types=1);

namespace EventFlowPro\Frontend;

use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Translator;
use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FrontendManager {

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register shortcodes, Gutenberg block, AJAX endpoints, and assets.
	 */
	public function register(): void {
		add_shortcode( 'eventflow_calendar', array( $this, 'render_shortcode' ) );
		add_shortcode( 'eventflow_data', array( $this, 'render_data_shortcode' ) );
		add_action( 'init', array( $this, 'register_gutenberg_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_filter( 'the_content', array( $this, 'enhance_single_event_content' ) );
		add_filter( 'the_title', array( $this, 'maybe_hide_single_event_title' ), 10, 2 );

		// Public & logged-in AJAX endpoints.
		add_action( 'wp_ajax_efp_load_calendar', array( $this, 'ajax_load_calendar' ) );
		add_action( 'wp_ajax_nopriv_efp_load_calendar', array( $this, 'ajax_load_calendar' ) );

		add_action( 'wp_ajax_efp_get_event_modal', array( $this, 'ajax_get_event_modal' ) );
		add_action( 'wp_ajax_nopriv_efp_get_event_modal', array( $this, 'ajax_get_event_modal' ) );

		add_action( 'wp_ajax_efp_get_registration_form', array( $this, 'ajax_get_registration_form' ) );
		add_action( 'wp_ajax_nopriv_efp_get_registration_form', array( $this, 'ajax_get_registration_form' ) );

		add_action( 'wp_ajax_efp_submit_event_registration', array( $this, 'ajax_submit_event_registration' ) );
		add_action( 'wp_ajax_nopriv_efp_submit_event_registration', array( $this, 'ajax_submit_event_registration' ) );
	}

	/**
	 * Hide event title on single event page when enabled globally or per event (EventON 5.1).
	 */
	public function maybe_hide_single_event_title( string $title, int $post_id ): string {
		if ( ! is_singular( PostTypes::CPT ) || ! in_the_loop() || get_queried_object_id() !== $post_id ) {
			return $title;
		}

		if ( $this->plugin->options()->get( 'hide_single_event_title', false ) || get_post_meta( $post_id, '_efp_hide_single_title', true ) ) {
			return '';
		}

		return $title;
	}

	/**
	 * Dynamic event counts & stats shortcode [eventflow_data] (EventON 5.1 [add_eventon_data] parity).
	 *
	 * Usage: [eventflow_data type="upcoming_count|total_events|past_count|featured_count|category_count|rsvp_count|tickets_count" category="slug"]
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_data_shortcode( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'type'     => 'upcoming_count',
				'category' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'eventflow_data'
		);

		$type = sanitize_key( (string) $atts['type'] );
		$cat  = sanitize_title( (string) $atts['category'] );

		if ( 'rsvp_count' === $type ) {
			global $wpdb;
			$t = \EventFlowPro\Core\Schema::table( 'rsvps' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$val = (int) $wpdb->get_var( "SELECT COALESCE(SUM(party_size),0) FROM `{$t}` WHERE rsvp_status = 'yes'" );
			return '<span class="efp-data-count">' . esc_html( (string) $val ) . '</span>';
		}

		if ( 'tickets_count' === $type ) {
			global $wpdb;
			$t = \EventFlowPro\Core\Schema::table( 'tickets' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$val = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE status = 'active'" );
			return '<span class="efp-data-count">' . esc_html( (string) $val ) . '</span>';
		}

		$q_args = array(
			'limit'    => 1,
			'category' => $cat,
		);
		if ( 'upcoming_count' === $type ) {
			$q_args['hide_past'] = true;
		} elseif ( 'past_count' === $type ) {
			$q_args['past_only'] = true;
		} elseif ( 'featured_count' === $type ) {
			$q_args['featured_only'] = true;
		}

		$res = EventQuery::query( $q_args );

		return '<span class="efp-data-count">' . esc_html( (string) $res['total'] ) . '</span>';
	}

	/**
	 * Register frontend styles & scripts (loaded on demand when calendar or single event renders).
	 */
	public function register_assets(): void {
		wp_register_style(
			'efp-leaflet',
			'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
			array(),
			'1.9.4'
		);

		wp_register_script(
			'efp-leaflet',
			'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
			array(),
			'1.9.4',
			true
		);

		wp_register_style(
			'efp-frontend',
			EFP_PLUGIN_URL . 'assets/css/frontend.css',
			array( 'dashicons' ),
			EFP_VERSION
		);

		wp_register_script(
			'efp-frontend',
			EFP_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			EFP_VERSION,
			true
		);

		$settings   = $this->plugin->options()->all();
		$logo_size  = max( 36, min( 140, absint( $settings['org_sponsor_logo_size'] ?? 64 ) ) );
		$typo_vars  = '';
		foreach ( array( 'filters', 'list_title', 'list_meta', 'btn', 'popup_title', 'popup_heading', 'popup_body' ) as $gk ) {
			$css_k = str_replace( '_', '-', $gk );
			$col   = trim( (string) ( $settings[ 'typo_' . $gk . '_color' ] ?? '' ) );
			$sz    = absint( $settings[ 'typo_' . $gk . '_size' ] ?? 0 );
			$wt    = preg_replace( '/[^0-9]/', '', (string) ( $settings[ 'typo_' . $gk . '_weight' ] ?? '' ) );
			if ( '' !== $col ) {
				$typo_vars .= '--efp-typo-' . $css_k . '-color:' . esc_attr( $col ) . ';';
			}
			if ( $sz > 0 ) {
				$typo_vars .= '--efp-typo-' . $css_k . '-size:' . $sz . 'px;';
			}
			if ( '' !== $wt ) {
				$typo_vars .= '--efp-typo-' . $css_k . '-weight:' . $wt . ';';
			}
		}

		$reg_bg     = sanitize_hex_color( (string) ( $settings['reg_btn_bg_color'] ?? '#2563eb' ) ) ?: '#2563eb';
		$reg_tx     = sanitize_hex_color( (string) ( $settings['reg_btn_text_color'] ?? '#ffffff' ) ) ?: '#ffffff';
		$reg_sz     = max( 11, min( 32, absint( $settings['reg_btn_font_size'] ?? 14 ) ) );
		$reg_wt     = preg_replace( '/[^0-9]/', '', (string) ( $settings['reg_btn_font_weight'] ?? '700' ) ) ?: '700';
		$livenow_bg = sanitize_hex_color( (string) ( $settings['livenow_bg_color'] ?? '#0f172a' ) ) ?: '#0f172a';
		$typo_vars .= sprintf(
			'--efp-reg-btn-bg:%1$s;--efp-reg-btn-color:%2$s;--efp-reg-btn-size:%3$dpx;--efp-reg-btn-weight:%4$s;--efp-livenow-bg:%5$s;',
			esc_attr( $reg_bg ),
			esc_attr( $reg_tx ),
			$reg_sz,
			esc_attr( $reg_wt ),
			esc_attr( $livenow_bg )
		);

		$inline_css = sprintf(
			':root{--efp-primary:%1$s;--efp-secondary:%2$s;--efp-grad-start:%3$s;--efp-grad-end:%4$s;--efp-brand-logo-size:%5$dpx;%6$s}%7$s',
			esc_attr( (string) $settings['primary_color'] ),
			esc_attr( (string) $settings['secondary_color'] ),
			esc_attr( (string) $settings['accent_gradient_start'] ),
			esc_attr( (string) $settings['accent_gradient_end'] ),
			$logo_size,
			$typo_vars,
			(string) $settings['custom_css']
		);
		wp_add_inline_style( 'efp-frontend', $inline_css );

		wp_localize_script(
			'efp-frontend',
			'efpFront',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'efp_front_nonce' ),
				'mapProvider' => (string) $settings['map_provider'],
				'googleKey'   => (string) $settings['google_maps_api_key'],
			)
		);
	}

	/**
	 * Enqueue frontend assets (including Leaflet when map view or mini-maps are used).
	 */
	public function enqueue_frontend_assets( bool $needs_map = true ): void {
		wp_enqueue_style( 'efp-frontend' );
		wp_enqueue_script( 'efp-frontend' );

		if ( $needs_map && 'osm' === (string) $this->plugin->options()->get( 'map_provider', 'osm' ) ) {
			wp_enqueue_style( 'efp-leaflet' );
			wp_enqueue_script( 'efp-leaflet' );
		}
	}

	/**
	 * Register native Gutenberg block `eventflow-pro/calendar`.
	 */
	public function register_gutenberg_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'efp-gutenberg-block',
			EFP_PLUGIN_URL . 'assets/js/gutenberg-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			EFP_VERSION,
			true
		);

		register_block_type(
			'eventflow-pro/calendar',
			array(
				'editor_script'   => 'efp-gutenberg-block',
				'render_callback' => array( $this, 'render_shortcode' ),
				'attributes'      => array(
					'view'          => array( 'type' => 'string', 'default' => 'list' ),
					'category'      => array( 'type' => 'string', 'default' => '' ),
					'location'      => array( 'type' => 'string', 'default' => '' ),
					'organizer'     => array( 'type' => 'string', 'default' => '' ),
					'lang'          => array( 'type' => 'string', 'default' => 'L1' ),
					'limit'         => array( 'type' => 'number', 'default' => 10 ),
					'filters'       => array( 'type' => 'string', 'default' => 'yes' ),
					'featured_only' => array( 'type' => 'string', 'default' => 'no' ),
					'hide_past'     => array( 'type' => 'string', 'default' => 'no' ),
					'members_only'  => array( 'type' => 'string', 'default' => 'no' ),
				),
			)
		);
	}

	/**
	 * Render [eventflow_calendar] shortcode or Gutenberg block.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_shortcode( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'view'          => 'list',
				'category'      => '',
				'location'      => '',
				'organizer'     => '',
				'lang'          => (string) $this->plugin->options()->get( 'active_language_slot', 'L1' ),
				'limit'         => 10,
				'filters'       => 'yes',
				'featured_only' => 'no',
				'happening_now' => 'no',
				'hide_past'     => 'no',
				'past_only'     => 'no',
				'members_only'  => 'no',
				'month'         => 0,
				'year'          => 0,
				'orderby'       => 'start_ts',
				'order'         => 'ASC',
				'exclude_ids'   => '',
				'interaction'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			'eventflow_calendar'
		);

		if ( 'yes' === $atts['members_only'] && ! is_user_logged_in() ) {
			return '<div class="efp-notice">' . esc_html__( 'Debes iniciar sesión para ver este calendario de eventos.', 'eventflow-pro' ) . '</div>';
		}

		$this->enqueue_frontend_assets( true );

		$view          = sanitize_key( (string) $atts['view'] );
		$lang          = sanitize_text_field( (string) $atts['lang'] );
		$current_month = (int) $atts['month'] > 0 ? (int) $atts['month'] : (int) wp_date( 'n' );
		$current_year  = (int) $atts['year'] > 0 ? (int) $atts['year'] : (int) wp_date( 'Y' );
		$is_now        = 'yes' === $atts['happening_now'];
		$is_past       = 'yes' === $atts['past_only'];

		// Scope list, tile, and calendar grid views strictly to the active month/year unless happening_now or past_only.
		$month_scoped_views = array( 'list', 'tile', 'fullcal', 'daily', 'weekly' );
		$query_month        = ( ! $is_now && ! $is_past && in_array( $view, $month_scoped_views, true ) ) ? $current_month : (int) $atts['month'];
		$query_year         = ( ! $is_now && ! $is_past && in_array( $view, array_merge( $month_scoped_views, array( 'yearly' ) ), true ) ) ? $current_year : (int) $atts['year'];

		$result = EventQuery::query(
			array(
				'month'         => $query_month,
				'year'          => $query_year,
				'category'      => (string) $atts['category'],
				'location'      => (string) $atts['location'],
				'organizer'     => (string) $atts['organizer'],
				'featured_only' => 'yes' === $atts['featured_only'],
				'happening_now' => $is_now,
				'hide_past'     => 'yes' === $atts['hide_past'],
				'past_only'     => $is_past,
				'exclude_ids'   => (string) $atts['exclude_ids'],
				'limit'         => 'yearly' === $view || 'fullcal' === $view || 'map' === $view ? 100 : (int) $atts['limit'],
				'page'          => 1,
				'orderby'       => (string) $atts['orderby'],
				'order'         => $is_past ? 'DESC' : (string) $atts['order'],
			)
		);

		$ctx = array(
			'view'          => $view,
			'lang'          => $lang,
			'month'         => $current_month,
			'year'          => $current_year,
			'limit'         => (int) $atts['limit'],
			'category'      => (string) $atts['category'],
			'location'      => (string) $atts['location'],
			'organizer'     => (string) $atts['organizer'],
			'featured_only' => 'yes' === $atts['featured_only'] ? 'yes' : 'no',
			'happening_now' => $is_now ? 'yes' : 'no',
			'hide_past'     => 'yes' === $atts['hide_past'] ? 'yes' : 'no',
			'past_only'     => $is_past ? 'yes' : 'no',
			'exclude_ids'   => (string) $atts['exclude_ids'],
			'orderby'       => (string) $atts['orderby'],
			'order'         => (string) $atts['order'],
			'interaction'   => (string) $atts['interaction'],
		);

		$cal_id = 'efp-cal-' . wp_unique_id();

		ob_start();
		?>
		<div class="efp-calendar-wrap" id="<?php echo esc_attr( $cal_id ); ?>"
			data-efp-calendar
			data-config="<?php echo esc_attr( (string) wp_json_encode( $ctx ) ); ?>">

			<?php if ( ! $is_now ) : ?>
				<!-- Top Navigation Bar: Month Jumper & View Switcher -->
				<div class="efp-cal-header">
					<div class="efp-month-nav">
						<button type="button" class="efp-nav-btn" data-efp-prev aria-label="<?php esc_attr_e( 'Mes anterior', 'eventflow-pro' ); ?>">&lsaquo;</button>
						<div class="efp-month-jumper">
							<select class="efp-jumper-month" aria-label="<?php echo esc_attr( Translator::t( 'month_jumper_label', 'Ir al mes', $lang ) ); ?>">
								<?php for ( $m = 1; $m <= 12; $m++ ) : ?>
									<option value="<?php echo esc_attr( (string) $m ); ?>" <?php selected( $current_month, $m ); ?>>
										<?php echo esc_html( date_i18n( 'F', gmmktime( 0, 0, 0, $m, 1, $current_year ) ) ); ?>
									</option>
								<?php endfor; ?>
							</select>
							<select class="efp-jumper-year" aria-label="<?php esc_attr_e( 'Año', 'eventflow-pro' ); ?>">
								<?php for ( $y = $current_year - 2; $y <= $current_year + 3; $y++ ) : ?>
									<option value="<?php echo esc_attr( (string) $y ); ?>" <?php selected( $current_year, $y ); ?>><?php echo esc_html( (string) $y ); ?></option>
								<?php endfor; ?>
							</select>
						</div>
						<button type="button" class="efp-nav-btn" data-efp-next aria-label="<?php esc_attr_e( 'Mes siguiente', 'eventflow-pro' ); ?>">&rsaquo;</button>
						<button type="button" class="efp-btn efp-btn-ghost efp-btn-sm" data-efp-today><?php echo esc_html( Translator::t( 'today', 'Hoy', $lang ) ); ?></button>
						<button type="button" class="efp-btn efp-btn-ghost efp-btn-sm efp-past-toggle-btn <?php echo $is_past ? 'is-active' : ''; ?>" data-efp-toggle-past>
							&#128337; <?php echo esc_html( Translator::t( 'view_past_events', 'Ver eventos pasados', $lang ) ); ?>
						</button>
					</div>

					<div class="efp-view-switcher">
						<?php
						$available_views = $this->get_available_views();
						foreach ( $available_views as $v_slug => $v_label ) :
							?>
							<button type="button" class="efp-view-btn <?php echo $v_slug === $view ? 'is-active' : ''; ?>" data-efp-view="<?php echo esc_attr( $v_slug ); ?>">
								<?php echo esc_html( $v_label ); ?>
							</button>
						<?php endforeach; ?>
					</div>
				</div>

				<?php
				// Filters Plus bar (hooked by FiltersPlusModule when enabled).
				if ( 'yes' === $atts['filters'] ) {
					do_action( 'efp_render_filters_bar', $ctx );
				}
				?>
			<?php endif; ?>

			<!-- Dynamic Calendar Body -->
			<div class="efp-cal-body" data-efp-body>
				<?php echo $this->render_view_html( $view, $result['events'], $ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>

			<!-- Load More Pagination -->
			<div class="efp-cal-footer" data-efp-footer <?php echo ! $result['has_more'] ? 'hidden' : ''; ?>>
				<button type="button" class="efp-btn efp-btn-outline efp-load-more-btn" data-efp-load-more data-page="1">
					<?php echo esc_html( Translator::t( 'load_more', 'Cargar más eventos', $lang ) ); ?>
				</button>
			</div>

			<!-- Shared Lightbox / Modal Container -->
			<div class="efp-modal" data-efp-modal hidden role="dialog" aria-modal="true">
				<div class="efp-modal-backdrop" data-efp-modal-close></div>
				<div class="efp-modal-shell">
					<button type="button" class="efp-modal-close" data-efp-modal-close aria-label="<?php esc_attr_e( 'Cerrar', 'eventflow-pro' ); ?>">&times;</button>
					<div class="efp-modal-dialog">
						<div class="efp-modal-content" data-efp-modal-content></div>
					</div>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * List enabled calendar views for the view switcher.
	 *
	 * @return array<string, string>
	 */
	public function get_available_views(): array {
		$views = array(
			'list' => __( 'Lista', 'eventflow-pro' ),
		);

		$map = array(
			'view_fullcal' => array( 'fullcal', __( 'Mes', 'eventflow-pro' ) ),
			'view_weekly'  => array( 'weekly', __( 'Semana', 'eventflow-pro' ) ),
			'view_daily'   => array( 'daily', __( 'Día', 'eventflow-pro' ) ),
			'view_yearly'  => array( 'yearly', __( 'Año', 'eventflow-pro' ) ),
			'view_tile'    => array( 'tile', __( 'Tarjetas', 'eventflow-pro' ) ),
			'view_slider'  => array( 'slider', __( 'Slider', 'eventflow-pro' ) ),
			'view_map'     => array( 'map', __( 'Mapa', 'eventflow-pro' ) ),
		);

		foreach ( $map as $module_id => $cfg ) {
			if ( $this->plugin->modules()->is_enabled( $module_id ) ) {
				$views[ $cfg[0] ] = $cfg[1];
			}
		}

		return $views;
	}

	/**
	 * Dispatch view rendering to the appropriate View module or default list renderer.
	 *
	 * @param string                          $view   View slug.
	 * @param array<int, array<string,mixed>> $events Hydrated events.
	 * @param array<string, mixed>            $ctx    Calendar context.
	 */
	public function render_view_html( string $view, array $events, array $ctx ): string {
		if ( 'yes' === (string) ( $ctx['happening_now'] ?? 'no' ) ) {
			return $this->render_live_now_calendar( $events, $ctx );
		}

		$custom = apply_filters( 'efp_render_calendar_view', '', $view, $events, $ctx );
		if ( '' !== $custom ) {
			return (string) $custom;
		}

		// Default minimalist EventON-style list view.
		if ( empty( $events ) ) {
			return '<div class="efp-empty-state">' . esc_html( Translator::t( 'no_events', 'No hay eventos programados para este período.', (string) ( $ctx['lang'] ?? 'L1' ) ) ) . '</div>';
		}

		$html = '<div class="efp-events-list">';
		foreach ( $events as $event ) {
			$html .= CardRenderer::render_item( $event, $ctx );
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render EventON-style Live Now Calendar view with active events and "Próximo evento en <contador>".
	 *
	 * @param array<int, array<string, mixed>> $live_events Currently happening events.
	 * @param array<string, mixed>             $ctx         Calendar context.
	 */
	private function render_live_now_calendar( array $live_events, array $ctx ): string {
		$lang       = (string) ( $ctx['lang'] ?? 'L1' );
		$next_event = EventQuery::query_next_upcoming( $ctx );
		$opts       = $this->plugin->options();
		$live_bg    = sanitize_hex_color( (string) $opts->get( 'livenow_bg_color', '#0f172a' ) ) ?: '#0f172a';
		$live_mode  = CardRenderer::is_dark_color( $live_bg ) ? 'is-dark-bg' : 'is-light-bg';
		$live_title = trim( (string) $opts->get( 'livenow_title_text', 'Eventos sucediendo ahora' ) );
		if ( '' === $live_title ) {
			$live_title = Translator::t( 'happening_now', 'Eventos sucediendo ahora', $lang );
		}

		ob_start();
		?>
		<div class="efp-livenow-wrap">
			<div class="efp-livenow-banner <?php echo esc_attr( $live_mode ); ?>" style="--efp-livenow-bg:<?php echo esc_attr( $live_bg ); ?>;background:<?php echo esc_attr( $live_bg ); ?>;">
				<div class="efp-livenow-status">
					<span class="efp-live-pulse" aria-hidden="true"></span>
					<span class="efp-livenow-badge-text"><?php echo esc_html( $live_title ); ?></span>
				</div>
			</div>

			<div class="efp-livenow-current">
				<?php if ( ! empty( $live_events ) ) : ?>
					<div class="efp-events-list">
						<?php
						foreach ( $live_events as $ev ) {
							echo CardRenderer::render_item( $ev, $ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						?>
					</div>
				<?php else : ?>
					<div class="efp-livenow-empty">
						<p><?php esc_html_e( 'No hay eventos sucediendo en este momento.', 'eventflow-pro' ); ?></p>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( null !== $next_event ) : ?>
				<?php
				$n_inst  = $next_event['instance'];
				$n_ts    = (int) $n_inst['start_ts'];
				$n_range = (string) ( $n_inst['formatted_range'] ?? \EventFlowPro\Core\Recurrence::format_event_range( $n_inst ) );
				$n_mode  = (string) ( $next_event['attendance_mode'] ?? 'in_person' );
				$n_mlab  = match ( $n_mode ) {
					'online' => Translator::t( 'virtual_event', 'Evento Virtual', $lang ),
					'hybrid' => Translator::t( 'hybrid_event', 'Híbrido', $lang ),
					default  => __( 'Presencial', 'eventflow-pro' ),
				};
				?>
				<div class="efp-livenow-next-card efp-open-modal-trigger"
					role="button"
					tabindex="0"
					data-event-id="<?php echo esc_attr( (string) $next_event['id'] ); ?>"
					data-lang="<?php echo esc_attr( $lang ); ?>"
					style="--efp-event-color:<?php echo esc_attr( (string) $next_event['color'] ); ?>;">
					<div class="efp-livenow-next-top">
						<span class="efp-livenow-next-kicker"><?php esc_html_e( 'Próximo evento en', 'eventflow-pro' ); ?></span>
						<div class="efp-livenow-next-timer" data-efp-countdown="<?php echo esc_attr( (string) $n_ts ); ?>">
							<div class="efp-countdown-units">
								<span><strong data-unit="d">00</strong><small><?php esc_html_e( 'días', 'eventflow-pro' ); ?></small></span>
								<span><strong data-unit="h">00</strong><small><?php esc_html_e( 'hrs', 'eventflow-pro' ); ?></small></span>
								<span><strong data-unit="m">00</strong><small><?php esc_html_e( 'min', 'eventflow-pro' ); ?></small></span>
								<span><strong data-unit="s">00</strong><small><?php esc_html_e( 'seg', 'eventflow-pro' ); ?></small></span>
							</div>
						</div>
					</div>
					<div class="efp-livenow-next-body">
						<?php if ( ! empty( $next_event['thumbnail'] ) ) : ?>
							<div class="efp-livenow-next-thumb">
								<img src="<?php echo esc_url( (string) $next_event['thumbnail'] ); ?>" alt="<?php echo esc_attr( (string) $next_event['title'] ); ?>" loading="lazy" />
							</div>
						<?php endif; ?>
						<div class="efp-livenow-next-info">
							<h4><?php echo esc_html( (string) $next_event['title'] ); ?></h4>
							<div class="efp-livenow-next-meta">
								<span class="efp-pill-badge efp-pill-mode efp-pill-mode-<?php echo esc_attr( $n_mode ); ?>"><?php echo esc_html( $n_mlab ); ?></span>
								<span>&#128197; <?php echo esc_html( $n_range ); ?></span>
								<?php if ( ! empty( $next_event['location']['name'] ) ) : ?>
									<span>&#128205; <?php echo esc_html( (string) $next_event['location']['name'] ); ?></span>
								<?php endif; ?>
							</div>
						</div>
						<span class="efp-livenow-next-cta"><?php esc_html_e( 'Ver detalles', 'eventflow-pro' ); ?> &rsaquo;</span>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX endpoint for dynamic calendar filtering, month jumper, view switching, and Load More.
	 */
	public function ajax_load_calendar(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$view          = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( (string) $_POST['view'] ) ) : 'list';
		$lang          = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['lang'] ) ) : 'L1';
		$month         = isset( $_POST['month'] ) ? absint( $_POST['month'] ) : 0;
		$year          = isset( $_POST['year'] ) ? absint( $_POST['year'] ) : 0;
		$day           = isset( $_POST['day'] ) ? absint( $_POST['day'] ) : 0;
		$page          = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$limit         = isset( $_POST['limit'] ) ? max( 1, min( 100, absint( $_POST['limit'] ) ) ) : 10;
		$category      = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['category'] ) ) : '';
		$location      = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['location'] ) ) : '';
		$organizer     = isset( $_POST['organizer'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['organizer'] ) ) : '';
		$search        = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['search'] ) ) : '';
		$price_filter  = isset( $_POST['price_filter'] ) ? sanitize_key( wp_unslash( (string) $_POST['price_filter'] ) ) : '';
		$time_scope    = isset( $_POST['time_scope'] ) ? sanitize_key( wp_unslash( (string) $_POST['time_scope'] ) ) : 'all';
		$orderby       = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( (string) $_POST['orderby'] ) ) : 'start_ts';
		$order         = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['order'] ) ) : 'ASC';
		$exclude_ids   = isset( $_POST['exclude_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['exclude_ids'] ) ) : '';
		$featured_only = isset( $_POST['featured_only'] ) && 'yes' === sanitize_key( wp_unslash( (string) $_POST['featured_only'] ) );
		$happening_now = isset( $_POST['happening_now'] ) && 'yes' === sanitize_key( wp_unslash( (string) $_POST['happening_now'] ) );
		$past_only     = ( isset( $_POST['past_only'] ) && 'yes' === sanitize_key( wp_unslash( (string) $_POST['past_only'] ) ) ) || 'past' === $time_scope;
		$hide_past     = ! $past_only && ( ( isset( $_POST['hide_past'] ) && 'yes' === sanitize_key( wp_unslash( (string) $_POST['hide_past'] ) ) ) || 'upcoming' === $time_scope );
		$interaction   = isset( $_POST['interaction'] ) ? sanitize_key( wp_unslash( (string) $_POST['interaction'] ) ) : '';

		// When browsing past events (previous month backwards) or happening_now, ignore month/year grid bounds.
		if ( $past_only || $happening_now ) {
			$month = 0;
			$year  = 0;
		}

		$result = EventQuery::query(
			array(
				'month'         => $month,
				'year'          => $year,
				'day'           => $day,
				'category'      => $category,
				'location'      => $location,
				'organizer'     => $organizer,
				'search'        => $search,
				'price_filter'  => $price_filter,
				'featured_only' => $featured_only,
				'happening_now' => $happening_now,
				'hide_past'     => $hide_past,
				'past_only'     => $past_only,
				'exclude_ids'   => $exclude_ids,
				'limit'         => in_array( $view, array( 'fullcal', 'yearly', 'map' ), true ) ? 100 : $limit,
				'page'          => $page,
				'orderby'       => $orderby,
				'order'         => $past_only ? 'DESC' : $order,
			)
		);

		$ctx = array(
			'view'          => $view,
			'lang'          => $lang,
			'month'         => $month > 0 ? $month : (int) wp_date( 'n' ),
			'year'          => $year > 0 ? $year : (int) wp_date( 'Y' ),
			'category'      => $category,
			'location'      => $location,
			'organizer'     => $organizer,
			'exclude_ids'   => $exclude_ids,
			'happening_now' => $happening_now ? 'yes' : 'no',
			'interaction'   => $interaction,
		);

		$append_mode = ! empty( $_POST['append'] ) && 'list' === $view;
		if ( $append_mode ) {
			$html = '';
			foreach ( $result['events'] as $event ) {
				$html .= CardRenderer::render_item( $event, $ctx );
			}
		} else {
			$html = $this->render_view_html( $view, $result['events'], $ctx );
		}

		wp_send_json_success(
			array(
				'html'     => $html,
				'total'    => $result['total'],
				'has_more' => $result['has_more'],
				'page'     => $result['page'],
			)
		);
	}

	/**
	 * AJAX endpoint to fetch full EventCard markup for Lightbox/Modal view.
	 */
	public function ajax_get_event_modal(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$lang     = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['lang'] ) ) : 'L1';

		$post = get_post( $event_id );
		if ( ! $post || PostTypes::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
			wp_send_json_error( array( 'message' => __( 'Evento no encontrado.', 'eventflow-pro' ) ), 404 );
		}

		$event      = EventQuery::hydrate( $post );
		$fin_badge  = ! empty( $event['is_finished'] )
			? '<span class="efp-pill-badge efp-pill-finished" style="margin-bottom:6px;display:inline-block;">' . esc_html( Translator::t( 'status_finished', 'FINALIZADO', $lang ) ) . '</span>'
			: '';
		$hdr_mode   = CardRenderer::resolve_is_dark( (string) $event['color'], (string) ( $event['color_scheme'] ?? 'auto' ) ) ? 'is-dark-bg' : 'is-light-bg';
		$header_txt = ! empty( $event['subtitle'] )
			? (string) $event['subtitle']
			: ( ! empty( $event['excerpt'] ) ? (string) $event['excerpt'] : '' );
		$desc_html  = '' !== $header_txt ? '<p>' . esc_html( $header_txt ) . '</p>' : '';

		$html = '<div class="efp-modal-header ' . esc_attr( $hdr_mode ) . '" style="--efp-event-color:' . esc_attr( (string) $event['color'] ) . ';background:' . esc_attr( (string) $event['color'] ) . ';">'
			. $fin_badge
			. '<h2>' . esc_html( (string) $event['title'] ) . '</h2>'
			. $desc_html
			. '</div><div class="efp-eventcard-inner">' . CardRenderer::render_card_body( $event, $lang ) . '</div>';

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * AJAX endpoint to render the event registration modal (Boletin WP / custom shortcode or built-in form).
	 */
	public function ajax_get_registration_form(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$post     = get_post( $event_id );
		if ( ! $post || PostTypes::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
			wp_send_json_error( array( 'message' => __( 'Evento no encontrado.', 'eventflow-pro' ) ), 404 );
		}

		$event      = EventQuery::hydrate( $post );
		$opts       = $this->plugin->options();
		$shortcode  = '' !== (string) $event['reg_shortcode']
			? (string) $event['reg_shortcode']
			: trim( (string) $opts->get( 'default_reg_shortcode', '' ) );
		$btn_text   = '' !== (string) $event['reg_btn_text']
			? (string) $event['reg_btn_text']
			: ( (string) $opts->get( 'default_reg_btn_text', 'REGISTRARSE AQUÍ' ) ?: 'REGISTRARSE AQUÍ' );
		$capacity   = (int) ( $event['reg_capacity'] ?? 0 );
		$range_str  = (string) ( $event['instance']['formatted_range'] ?? '' );
		$hdr_mode   = CardRenderer::resolve_is_dark( (string) $event['color'], (string) ( $event['color_scheme'] ?? 'auto' ) ) ? 'is-dark-bg' : 'is-light-bg';

		ob_start();
		?>
		<div class="efp-modal-header <?php echo esc_attr( $hdr_mode ); ?>" style="--efp-event-color:<?php echo esc_attr( (string) $event['color'] ); ?>;background:<?php echo esc_attr( (string) $event['color'] ); ?>;">
			<h2><?php echo esc_html( (string) $event['title'] ); ?></h2>
			<p><?php echo esc_html( $range_str ); ?></p>
		</div>
		<div class="efp-eventcard-inner efp-reg-modal-body">
			<?php if ( '' !== $shortcode ) : ?>
				<div class="efp-reg-shortcode-wrap">
					<?php echo do_shortcode( $shortcode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php else : ?>
				<?php
				$remaining_txt = '';
				if ( $capacity > 0 ) {
					global $wpdb;
					$r_table = \EventFlowPro\Core\Schema::table( 'rsvps' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$used      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(party_size),0) FROM `{$r_table}` WHERE event_id = %d AND rsvp_status = 'yes'", $event_id ) );
					$remaining = max( 0, $capacity - $used );
					$remaining_txt = sprintf(
						/* translators: 1: remaining seats, 2: total capacity */
						__( 'Cupos disponibles: %1$d de %2$d', 'eventflow-pro' ),
						$remaining,
						$capacity
					);
				}
				?>
				<form class="efp-ajax-form efp-reg-form" data-efp-action="efp_submit_event_registration">
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event_id ); ?>" />
					<?php if ( '' !== $remaining_txt ) : ?>
						<p class="efp-reg-capacity-pill"><strong><?php echo esc_html( $remaining_txt ); ?></strong></p>
					<?php endif; ?>
					<div class="efp-form-row">
						<label><?php esc_html_e( 'Nombre completo *', 'eventflow-pro' ); ?></label>
						<input type="text" name="attendee_name" required placeholder="<?php esc_attr_e( 'Tu nombre y apellidos', 'eventflow-pro' ); ?>" />
					</div>
					<div class="efp-form-row">
						<label><?php esc_html_e( 'Correo electrónico *', 'eventflow-pro' ); ?></label>
						<input type="email" name="attendee_email" required placeholder="tu@correo.com" />
					</div>
					<div class="efp-form-row">
						<label><?php esc_html_e( 'Teléfono / WhatsApp', 'eventflow-pro' ); ?></label>
						<input type="tel" name="attendee_phone" placeholder="+51 999 999 999" />
					</div>
					<div class="efp-form-row">
						<label><?php esc_html_e( 'Número de cupos', 'eventflow-pro' ); ?></label>
						<input type="number" name="party_size" min="1" max="10" value="1" />
					</div>
					<button type="submit" class="efp-btn efp-btn-primary" style="width:100%;margin-top:8px;">
						<?php echo esc_html( $btn_text ); ?>
					</button>
					<div class="efp-form-feedback" hidden></div>
				</form>
			<?php endif; ?>
		</div>
		<?php
		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}

	/**
	 * AJAX handler for built-in Event Registration form with capacity control.
	 */
	public function ajax_submit_event_registration(): void {
		check_ajax_referer( 'efp_front_nonce', 'nonce' );

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$name     = isset( $_POST['attendee_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['attendee_name'] ) ) : '';
		$email    = isset( $_POST['attendee_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['attendee_email'] ) ) : '';
		$phone    = isset( $_POST['attendee_phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['attendee_phone'] ) ) : '';
		$party    = max( 1, min( 10, absint( $_POST['party_size'] ?? 1 ) ) );

		if ( $event_id <= 0 || '' === $name || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Por favor completa tu nombre y un correo electrónico válido.', 'eventflow-pro' ) ), 400 );
		}

		global $wpdb;
		$r_table  = \EventFlowPro\Core\Schema::table( 'rsvps' );
		$capacity = absint( get_post_meta( $event_id, '_efp_reg_capacity', true ) );

		if ( $capacity > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(party_size),0) FROM `{$r_table}` WHERE event_id = %d AND rsvp_status = 'yes'", $event_id ) );
			if ( ( $used + $party ) > $capacity ) {
				wp_send_json_error( array( 'message' => __( 'Lo sentimos, no quedan suficientes cupos disponibles para este evento.', 'eventflow-pro' ) ), 409 );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$r_table,
			array(
				'event_id'       => $event_id,
				'user_id'        => get_current_user_id(),
				'attendee_name'  => $name,
				'attendee_email' => $email,
				'rsvp_status'    => 'yes',
				'party_size'     => $party,
				'notes'          => '' !== $phone ? 'Tel: ' . $phone : '',
				'created_at'     => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		wp_send_json_success( array( 'message' => __( '¡Inscripción registrada con éxito! Te esperamos en el evento.', 'eventflow-pro' ) ) );
	}

	/**
	 * Render configurable Single Event Page layout on singular `efp_event` pages.
	 */
	public function enhance_single_event_content( string $content ): string {
		if ( ! is_singular( PostTypes::CPT ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return $content;
		}

		$this->enqueue_frontend_assets( true );

		$opts        = $this->plugin->options();
		$event       = EventQuery::hydrate( $post );
		$lang        = (string) $opts->get( 'active_language_slot', 'L1' );
		$layout      = sanitize_key( (string) $opts->get( 'single_layout', 'two_columns' ) );
		$max_width   = max( 560, min( 1600, absint( $opts->get( 'single_max_width', 1040 ) ) ) );
		$show_hero   = (bool) $opts->get( 'single_show_hero', true );
		$show_side   = (bool) $opts->get( 'single_show_sidebar', true ) && 'two_columns' === $layout;
		$show_share  = (bool) $opts->get( 'single_show_share_buttons', true );
		$back_url    = trim( (string) $opts->get( 'single_back_to_calendar_url', '' ) );
		$inst        = $event['instance'];
		$start_dmy   = (string) ( $inst['start_date_dmy'] ?? $inst['start_date'] );
		$end_dmy     = (string) ( $inst['end_date_dmy'] ?? $inst['end_date'] );
		$share_url   = rawurlencode( (string) $event['permalink'] );
		$share_title = rawurlencode( (string) $event['title'] );

		ob_start();
		?>
		<div class="efp-single-event-wrap efp-single-layout-<?php echo esc_attr( $layout ); ?>"
			style="max-width:<?php echo esc_attr( (string) $max_width ); ?>px;--efp-event-color:<?php echo esc_attr( (string) $event['color'] ); ?>;">

			<?php if ( '' !== $back_url ) : ?>
				<div class="efp-single-backbar">
					<a href="<?php echo esc_url( $back_url ); ?>" class="efp-btn efp-btn-ghost efp-btn-sm">&larr; <?php esc_html_e( 'Volver al calendario', 'eventflow-pro' ); ?></a>
				</div>
			<?php endif; ?>

			<?php if ( $show_hero ) : ?>
				<header class="efp-single-hero">
					<div class="efp-single-hero-meta">
						<?php if ( ! empty( $event['is_finished'] ) ) : ?>
							<span class="efp-pill-badge efp-pill-finished"><?php echo esc_html( Translator::t( 'status_finished', 'FINALIZADO', $lang ) ); ?></span>
						<?php else : ?>
							<span class="efp-pill-badge efp-pill-status-<?php echo esc_attr( (string) $event['status'] ); ?>">
								<?php echo esc_html( Translator::t( 'status_' . $event['status'], ucfirst( (string) $event['status'] ), $lang ) ); ?>
							</span>
						<?php endif; ?>
						<?php if ( ! empty( $event['duration_human'] ) ) : ?>
							<span class="efp-version-pill"><?php echo esc_html( (string) $event['duration_human'] ); ?></span>
						<?php endif; ?>
					</div>
					<h1 class="efp-single-hero-title"><?php echo esc_html( (string) $event['title'] ); ?></h1>
					<?php if ( ! empty( $event['subtitle'] ) ) : ?>
						<p class="efp-single-hero-sub"><?php echo esc_html( (string) $event['subtitle'] ); ?></p>
					<?php endif; ?>
				</header>
			<?php endif; ?>

			<div class="efp-single-grid <?php echo $show_side ? 'has-sidebar' : ''; ?>">
				<div class="efp-single-main">
					<?php echo CardRenderer::render_card_body( $event, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>

				<?php if ( $show_side ) : ?>
					<aside class="efp-single-sidebar">
						<div class="efp-card-block">
							<h4>&#128197; <?php esc_html_e( 'Resumen del Evento', 'eventflow-pro' ); ?></h4>
							<p><strong><?php esc_html_e( 'Inicio:', 'eventflow-pro' ); ?></strong> <?php echo esc_html( $start_dmy . ' ' . $inst['start_time'] ); ?></p>
							<p><strong><?php esc_html_e( 'Fin:', 'eventflow-pro' ); ?></strong> <?php echo esc_html( $end_dmy . ' ' . $inst['end_time'] ); ?></p>
							<p><strong><?php esc_html_e( 'Zona horaria:', 'eventflow-pro' ); ?></strong> <?php echo esc_html( (string) $inst['timezone'] ); ?></p>
							<?php if ( ! empty( $event['location']['name'] ) ) : ?>
								<p><strong><?php esc_html_e( 'Ubicación:', 'eventflow-pro' ); ?></strong> <?php echo esc_html( (string) $event['location']['name'] ); ?></p>
							<?php endif; ?>
							<div class="efp-single-side-actions">
								<?php if ( ! empty( $event['gcal_url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $event['gcal_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-primary" style="width:100%;"><?php echo esc_html( Translator::t( 'add_google_calendar', 'Añadir a Google Calendar', $lang ) ); ?></a>
								<?php endif; ?>
								<?php if ( ! empty( $event['ics_url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $event['ics_url'] ); ?>" class="efp-btn efp-btn-outline" style="width:100%;"><?php echo esc_html( Translator::t( 'download_ics', 'Descargar ICS', $lang ) ); ?></a>
								<?php endif; ?>
							</div>
						</div>

						<?php if ( $show_share ) : ?>
							<div class="efp-card-block efp-single-share">
								<h4>&#128279; <?php esc_html_e( 'Compartir evento', 'eventflow-pro' ); ?></h4>
								<div class="efp-share-links">
									<a href="https://wa.me/?text=<?php echo esc_attr( $share_title . '%20' . $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">WhatsApp</a>
									<a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo esc_attr( $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">Facebook</a>
									<a href="https://twitter.com/intent/tweet?text=<?php echo esc_attr( $share_title ); ?>&url=<?php echo esc_attr( $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">X</a>
									<a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo esc_attr( $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">LinkedIn</a>
								</div>
							</div>
						<?php endif; ?>
					</aside>
				<?php endif; ?>
			</div>

			<?php if ( $show_share && ! $show_side ) : ?>
				<div class="efp-card-block efp-single-share" style="margin-top:16px;">
					<h4>&#128279; <?php esc_html_e( 'Compartir evento', 'eventflow-pro' ); ?></h4>
					<div class="efp-share-links">
						<a href="https://wa.me/?text=<?php echo esc_attr( $share_title . '%20' . $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">WhatsApp</a>
						<a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo esc_attr( $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">Facebook</a>
						<a href="https://twitter.com/intent/tweet?text=<?php echo esc_attr( $share_title ); ?>&url=<?php echo esc_attr( $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">X</a>
						<a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo esc_attr( $share_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline efp-btn-sm">LinkedIn</a>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
