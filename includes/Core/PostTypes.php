<?php
/**
 * Custom Post Type (efp_event) and Custom Taxonomies for EventFlow Pro.
 *
 * Registers:
 * - CPT: efp_event
 * - Taxonomies: efp_event_type, efp_event_location, efp_event_organizer, efp_event_vendor
 * Plus custom term meta fields (colors, icons, coordinates, contact info) and admin list columns.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PostTypes {

	public const CPT           = 'efp_event';
	public const TAX_TYPE      = 'efp_event_type';
	public const TAX_LOCATION  = 'efp_event_location';
	public const TAX_ORGANIZER = 'efp_event_organizer';
	public const TAX_VENDOR    = 'efp_event_vendor';

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register hooks for CPT, taxonomies, term meta, and admin list columns.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
		add_action( 'init', array( $this, 'register_taxonomies' ), 6 );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 20 );

		// Term meta fields: Event Type (color + icon).
		add_action( self::TAX_TYPE . '_add_form_fields', array( $this, 'render_type_add_fields' ) );
		add_action( self::TAX_TYPE . '_edit_form_fields', array( $this, 'render_type_edit_fields' ), 10, 2 );
		add_action( 'created_' . self::TAX_TYPE, array( $this, 'save_type_meta' ) );
		add_action( 'edited_' . self::TAX_TYPE, array( $this, 'save_type_meta' ) );

		// Term meta fields: Location (address, lat, lng, gallery).
		add_action( self::TAX_LOCATION . '_add_form_fields', array( $this, 'render_location_add_fields' ) );
		add_action( self::TAX_LOCATION . '_edit_form_fields', array( $this, 'render_location_edit_fields' ), 10, 2 );
		add_action( 'created_' . self::TAX_LOCATION, array( $this, 'save_location_meta' ) );
		add_action( 'edited_' . self::TAX_LOCATION, array( $this, 'save_location_meta' ) );

		// Term meta fields: Organizer (email, phone, website, avatar).
		add_action( self::TAX_ORGANIZER . '_add_form_fields', array( $this, 'render_organizer_add_fields' ) );
		add_action( self::TAX_ORGANIZER . '_edit_form_fields', array( $this, 'render_organizer_edit_fields' ), 10, 2 );
		add_action( 'created_' . self::TAX_ORGANIZER, array( $this, 'save_organizer_meta' ) );
		add_action( 'edited_' . self::TAX_ORGANIZER, array( $this, 'save_organizer_meta' ) );

		// Term meta fields: Vendor (website, contact).
		add_action( self::TAX_VENDOR . '_add_form_fields', array( $this, 'render_vendor_add_fields' ) );
		add_action( self::TAX_VENDOR . '_edit_form_fields', array( $this, 'render_vendor_edit_fields' ), 10, 2 );
		add_action( 'created_' . self::TAX_VENDOR, array( $this, 'save_vendor_meta' ) );
		add_action( 'edited_' . self::TAX_VENDOR, array( $this, 'save_vendor_meta' ) );

		// Admin list table columns for efp_event.
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'admin_columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'render_admin_column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::CPT . '_sortable_columns', array( $this, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'handle_column_sorting' ) );
	}

	/**
	 * Register the efp_event Custom Post Type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Eventos', 'Post type general name', 'eventflow-pro' ),
			'singular_name'         => _x( 'Evento', 'Post type singular name', 'eventflow-pro' ),
			'menu_name'             => _x( 'EventFlow Pro', 'Admin Menu text', 'eventflow-pro' ),
			'name_admin_bar'        => _x( 'Evento', 'Add New on Toolbar', 'eventflow-pro' ),
			'add_new'               => __( 'Añadir nuevo', 'eventflow-pro' ),
			'add_new_item'          => __( 'Añadir nuevo evento', 'eventflow-pro' ),
			'new_item'              => __( 'Nuevo evento', 'eventflow-pro' ),
			'edit_item'             => __( 'Editar evento', 'eventflow-pro' ),
			'view_item'             => __( 'Ver evento', 'eventflow-pro' ),
			'all_items'             => __( 'Todos los eventos', 'eventflow-pro' ),
			'search_items'          => __( 'Buscar eventos', 'eventflow-pro' ),
			'not_found'             => __( 'No se encontraron eventos.', 'eventflow-pro' ),
			'not_found_in_trash'    => __( 'No hay eventos en la papelera.', 'eventflow-pro' ),
			'featured_image'        => __( 'Imagen del evento', 'eventflow-pro' ),
			'set_featured_image'    => __( 'Establecer imagen del evento', 'eventflow-pro' ),
			'remove_featured_image' => __( 'Quitar imagen del evento', 'eventflow-pro' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => false, // Managed under EventFlow Pro top-level menu.
			'show_in_admin_bar'  => true,
			'show_in_rest'       => true,
			'rest_base'          => 'efp-events',
			'query_var'          => true,
			'rewrite'            => array(
				'slug'       => 'eventos',
				'with_front' => false,
			),
			'capability_type'    => 'post',
			'has_archive'        => true,
			'hierarchical'       => false,
			'supports'           => array_values(
				array_filter(
					array(
						'title',
						'editor',
						'author',
						'thumbnail',
						'excerpt',
						'revisions',
						'custom-fields',
						$this->plugin->options()->get( 'single_enable_comments', false ) ? 'comments' : null,
					)
				)
			),
		);

		register_post_type( self::CPT, $args );
	}

	/**
	 * Register custom event taxonomies.
	 */
	public function register_taxonomies(): void {
		// 1. Event Categories (efp_event_type).
		register_taxonomy(
			self::TAX_TYPE,
			array( self::CPT ),
			array(
				'hierarchical'      => true,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'tipo-evento' ),
				'labels'            => array(
					'name'          => __( 'Categorías de Eventos', 'eventflow-pro' ),
					'singular_name' => __( 'Categoría de Evento', 'eventflow-pro' ),
					'add_new_item'  => __( 'Añadir nueva categoría', 'eventflow-pro' ),
					'edit_item'     => __( 'Editar categoría', 'eventflow-pro' ),
					'search_items'  => __( 'Buscar categorías', 'eventflow-pro' ),
				),
			)
		);

		// 2. Event Locations (efp_event_location).
		register_taxonomy(
			self::TAX_LOCATION,
			array( self::CPT ),
			array(
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'ubicacion-evento' ),
				'labels'            => array(
					'name'          => __( 'Ubicaciones', 'eventflow-pro' ),
					'singular_name' => __( 'Ubicación', 'eventflow-pro' ),
					'add_new_item'  => __( 'Añadir nueva ubicación', 'eventflow-pro' ),
					'edit_item'     => __( 'Editar ubicación', 'eventflow-pro' ),
					'search_items'  => __( 'Buscar ubicaciones', 'eventflow-pro' ),
				),
			)
		);

		// 3. Event Organizers (efp_event_organizer).
		register_taxonomy(
			self::TAX_ORGANIZER,
			array( self::CPT ),
			array(
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'organizador-evento' ),
				'labels'            => array(
					'name'          => __( 'Organizadores', 'eventflow-pro' ),
					'singular_name' => __( 'Organizador', 'eventflow-pro' ),
					'add_new_item'  => __( 'Añadir nuevo organizador', 'eventflow-pro' ),
					'edit_item'     => __( 'Editar organizador', 'eventflow-pro' ),
					'search_items'  => __( 'Buscar organizadores', 'eventflow-pro' ),
				),
			)
		);

		// 4. Event Vendors / Sponsors (efp_event_vendor).
		register_taxonomy(
			self::TAX_VENDOR,
			array( self::CPT ),
			array(
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => false,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'proveedor-evento' ),
				'labels'            => array(
					'name'          => __( 'Proveedores / Sponsors', 'eventflow-pro' ),
					'singular_name' => __( 'Proveedor', 'eventflow-pro' ),
					'add_new_item'  => __( 'Añadir nuevo proveedor', 'eventflow-pro' ),
					'edit_item'     => __( 'Editar proveedor', 'eventflow-pro' ),
					'search_items'  => __( 'Buscar proveedores', 'eventflow-pro' ),
				),
			)
		);
	}

	/**
	 * Flush rewrite rules once after activation when CPT & taxonomies are registered.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( get_transient( 'efp_flush_rewrite_rules' ) ) {
			delete_transient( 'efp_flush_rewrite_rules' );
			flush_rewrite_rules();
		}
	}

	// -------------------------------------------------------------------------
	// Term Meta: Event Type (Color + Icon)
	// -------------------------------------------------------------------------

	public function render_type_add_fields(): void {
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<div class="form-field">
			<label for="efp_term_color"><?php esc_html_e( 'Color de categoría', 'eventflow-pro' ); ?></label>
			<input type="color" name="efp_term_color" id="efp_term_color" value="#2563eb" />
			<p class="description"><?php esc_html_e( 'Color identificativo en etiquetas, bordes y calendario.', 'eventflow-pro' ); ?></p>
		</div>
		<div class="form-field">
			<label for="efp_term_icon"><?php esc_html_e( 'Ícono (Dashicon o clase CSS/SVG)', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_term_icon" id="efp_term_icon" value="dashicons-calendar-alt" placeholder="dashicons-tickets-alt" />
		</div>
		<?php
	}

	public function render_type_edit_fields( \WP_Term $term ): void {
		$color = (string) get_term_meta( $term->term_id, '_efp_color', true ) ?: '#2563eb';
		$icon  = (string) get_term_meta( $term->term_id, '_efp_icon', true );
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="efp_term_color"><?php esc_html_e( 'Color de categoría', 'eventflow-pro' ); ?></label></th>
			<td><input type="color" name="efp_term_color" id="efp_term_color" value="<?php echo esc_attr( $color ); ?>" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_term_icon"><?php esc_html_e( 'Ícono (Dashicon o clase CSS)', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_term_icon" id="efp_term_icon" value="<?php echo esc_attr( $icon ); ?>" class="regular-text" /></td>
		</tr>
		<?php
	}

	public function save_type_meta( int $term_id ): void {
		if ( ! $this->verify_term_nonce() ) {
			return;
		}
		if ( isset( $_POST['efp_term_color'] ) ) {
			$color = sanitize_hex_color( wp_unslash( (string) $_POST['efp_term_color'] ) );
			update_term_meta( $term_id, '_efp_color', $color ?: '#2563eb' );
		}
		if ( isset( $_POST['efp_term_icon'] ) ) {
			update_term_meta( $term_id, '_efp_icon', sanitize_text_field( wp_unslash( (string) $_POST['efp_term_icon'] ) ) );
		}
	}

	// -------------------------------------------------------------------------
	// Term Meta: Event Location (Address, Lat/Lng, Link, Gallery IDs)
	// -------------------------------------------------------------------------

	public function render_location_add_fields(): void {
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<div class="form-field">
			<label for="efp_loc_address"><?php esc_html_e( 'Dirección completa', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_loc_address" id="efp_loc_address" placeholder="Av. Javier Prado Este 123, Lima" />
		</div>
		<div class="form-field">
			<label for="efp_loc_phone"><?php esc_html_e( 'Teléfono de la ubicación (enlace clicable)', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_loc_phone" id="efp_loc_phone" placeholder="+51 1 234 5678" />
		</div>
		<div class="form-field">
			<label><?php esc_html_e( 'Seleccionar ubicación en el mapa (haz clic o arrastra el puntero)', 'eventflow-pro' ); ?></label>
			<div style="display:flex;gap:6px;margin-top:6px;">
				<input type="text" id="efp-loc-map-search" placeholder="<?php esc_attr_e( 'Buscar dirección o lugar en OpenStreetMap...', 'eventflow-pro' ); ?>" />
				<button type="button" class="button" id="efp-loc-map-search-btn"><?php esc_html_e( 'Buscar', 'eventflow-pro' ); ?></button>
			</div>
			<div id="efp-loc-map-picker" data-lat="-12.046374" data-lng="-77.042793" style="height:240px;border-radius:8px;border:1px solid #cbd5e1;margin-top:8px;"></div>
		</div>
		<div class="form-field">
			<label for="efp_loc_lat"><?php esc_html_e( 'Latitud (OSM / Google Maps)', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_loc_lat" id="efp_loc_lat" placeholder="-12.046374" />
		</div>
		<div class="form-field">
			<label for="efp_loc_lng"><?php esc_html_e( 'Longitud (OSM / Google Maps)', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_loc_lng" id="efp_loc_lng" placeholder="-77.042793" />
		</div>
		<div class="form-field">
			<label for="efp_loc_link"><?php esc_html_e( 'Enlace externo / Google Maps', 'eventflow-pro' ); ?></label>
			<input type="url" name="efp_loc_link" id="efp_loc_link" placeholder="https://maps.google.com/..." />
		</div>
		<div class="form-field">
			<label for="efp_loc_gallery"><?php esc_html_e( 'Galería (IDs de medios separados por coma)', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_loc_gallery" id="efp_loc_gallery" placeholder="12,15,28" />
		</div>
		<?php
	}

	public function render_location_edit_fields( \WP_Term $term ): void {
		$address = (string) get_term_meta( $term->term_id, '_efp_address', true );
		$phone   = (string) get_term_meta( $term->term_id, '_efp_phone', true );
		$lat     = (string) get_term_meta( $term->term_id, '_efp_lat', true );
		$lng     = (string) get_term_meta( $term->term_id, '_efp_lng', true );
		$link    = (string) get_term_meta( $term->term_id, '_efp_link', true );
		$gallery = (string) get_term_meta( $term->term_id, '_efp_gallery', true );
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="efp_loc_address"><?php esc_html_e( 'Dirección completa', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_loc_address" id="efp_loc_address" value="<?php echo esc_attr( $address ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_loc_phone"><?php esc_html_e( 'Teléfono de la ubicación', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_loc_phone" id="efp_loc_phone" value="<?php echo esc_attr( $phone ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label><?php esc_html_e( 'Seleccionar en mapa (Leaflet / OSM)', 'eventflow-pro' ); ?></label></th>
			<td>
				<div style="display:flex;gap:6px;max-width:540px;margin-bottom:8px;">
					<input type="text" id="efp-loc-map-search" placeholder="<?php esc_attr_e( 'Buscar dirección en OpenStreetMap...', 'eventflow-pro' ); ?>" />
					<button type="button" class="button" id="efp-loc-map-search-btn"><?php esc_html_e( 'Buscar', 'eventflow-pro' ); ?></button>
				</div>
				<div id="efp-loc-map-picker" data-lat="<?php echo esc_attr( '' !== $lat ? $lat : '-12.046374' ); ?>" data-lng="<?php echo esc_attr( '' !== $lng ? $lng : '-77.042793' ); ?>" style="height:260px;max-width:540px;border-radius:8px;border:1px solid #cbd5e1;"></div>
				<p class="description"><?php esc_html_e( 'Haz clic en el mapa o arrastra el puntero azul para actualizar automáticamente Latitud y Longitud.', 'eventflow-pro' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_loc_lat"><?php esc_html_e( 'Latitud', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_loc_lat" id="efp_loc_lat" value="<?php echo esc_attr( $lat ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_loc_lng"><?php esc_html_e( 'Longitud', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_loc_lng" id="efp_loc_lng" value="<?php echo esc_attr( $lng ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_loc_link"><?php esc_html_e( 'Enlace externo / Mapa', 'eventflow-pro' ); ?></label></th>
			<td><input type="url" name="efp_loc_link" id="efp_loc_link" value="<?php echo esc_attr( $link ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_loc_gallery"><?php esc_html_e( 'Galería (IDs separados por coma)', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_loc_gallery" id="efp_loc_gallery" value="<?php echo esc_attr( $gallery ); ?>" class="regular-text" /></td>
		</tr>
		<?php
	}

	public function save_location_meta( int $term_id ): void {
		if ( ! $this->verify_term_nonce() ) {
			return;
		}
		$map = array(
			'efp_loc_address' => array( '_efp_address', 'sanitize_text_field' ),
			'efp_loc_phone'   => array( '_efp_phone', 'sanitize_text_field' ),
			'efp_loc_lat'     => array( '_efp_lat', 'sanitize_text_field' ),
			'efp_loc_lng'     => array( '_efp_lng', 'sanitize_text_field' ),
			'efp_loc_link'    => array( '_efp_link', 'esc_url_raw' ),
			'efp_loc_gallery' => array( '_efp_gallery', 'sanitize_text_field' ),
		);
		foreach ( $map as $post_key => $cfg ) {
			if ( isset( $_POST[ $post_key ] ) ) {
				$raw = wp_unslash( (string) $_POST[ $post_key ] );
				update_term_meta( $term_id, $cfg[0], call_user_func( $cfg[1], $raw ) );
			}
		}
	}

	// -------------------------------------------------------------------------
	// Term Meta: Event Organizer (Email, Phone, Website, Logo via WP Media)
	// -------------------------------------------------------------------------

	public function render_organizer_add_fields(): void {
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<div class="form-field">
			<label for="efp_org_email"><?php esc_html_e( 'Correo electrónico', 'eventflow-pro' ); ?></label>
			<input type="email" name="efp_org_email" id="efp_org_email" />
		</div>
		<div class="form-field">
			<label for="efp_org_phone"><?php esc_html_e( 'Teléfono / WhatsApp', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_org_phone" id="efp_org_phone" />
		</div>
		<div class="form-field">
			<label for="efp_org_website"><?php esc_html_e( 'Sitio web', 'eventflow-pro' ); ?></label>
			<input type="url" name="efp_org_website" id="efp_org_website" />
		</div>
		<div class="form-field">
			<label for="efp_org_avatar"><?php esc_html_e( 'Logo del organizador (desde Medios)', 'eventflow-pro' ); ?></label>
			<div class="efp-media-field">
				<img src="" alt="" class="efp-media-preview" id="efp_org_avatar_preview" style="display:none;max-height:64px;border-radius:8px;margin-bottom:8px;border:1px solid #cbd5e1;" />
				<div style="display:flex;gap:6px;">
					<input type="url" name="efp_org_avatar" id="efp_org_avatar" placeholder="https://..." />
					<button type="button" class="button efp-media-upload-btn" data-target="#efp_org_avatar" data-preview="#efp_org_avatar_preview"><?php esc_html_e( 'Subir logo', 'eventflow-pro' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_organizer_edit_fields( \WP_Term $term ): void {
		$email   = (string) get_term_meta( $term->term_id, '_efp_email', true );
		$phone   = (string) get_term_meta( $term->term_id, '_efp_phone', true );
		$website = (string) get_term_meta( $term->term_id, '_efp_website', true );
		$avatar  = (string) get_term_meta( $term->term_id, '_efp_avatar', true );
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="efp_org_email"><?php esc_html_e( 'Correo electrónico', 'eventflow-pro' ); ?></label></th>
			<td><input type="email" name="efp_org_email" id="efp_org_email" value="<?php echo esc_attr( $email ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_org_phone"><?php esc_html_e( 'Teléfono / WhatsApp', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_org_phone" id="efp_org_phone" value="<?php echo esc_attr( $phone ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_org_website"><?php esc_html_e( 'Sitio web', 'eventflow-pro' ); ?></label></th>
			<td><input type="url" name="efp_org_website" id="efp_org_website" value="<?php echo esc_attr( $website ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_org_avatar"><?php esc_html_e( 'Logo del organizador', 'eventflow-pro' ); ?></label></th>
			<td>
				<img src="<?php echo esc_url( $avatar ); ?>" alt="" class="efp-media-preview" id="efp_org_avatar_preview" style="<?php echo '' === $avatar ? 'display:none;' : ''; ?>max-height:72px;border-radius:8px;margin-bottom:8px;border:1px solid #cbd5e1;display:block;" />
				<input type="url" name="efp_org_avatar" id="efp_org_avatar" value="<?php echo esc_attr( $avatar ); ?>" class="regular-text" />
				<button type="button" class="button efp-media-upload-btn" data-target="#efp_org_avatar" data-preview="#efp_org_avatar_preview"><?php esc_html_e( 'Seleccionar de Medios', 'eventflow-pro' ); ?></button>
			</td>
		</tr>
		<?php
	}

	public function save_organizer_meta( int $term_id ): void {
		if ( ! $this->verify_term_nonce() ) {
			return;
		}
		$map = array(
			'efp_org_email'   => array( '_efp_email', 'sanitize_email' ),
			'efp_org_phone'   => array( '_efp_phone', 'sanitize_text_field' ),
			'efp_org_website' => array( '_efp_website', 'esc_url_raw' ),
			'efp_org_avatar'  => array( '_efp_avatar', 'esc_url_raw' ),
		);
		foreach ( $map as $post_key => $cfg ) {
			if ( isset( $_POST[ $post_key ] ) ) {
				$raw = wp_unslash( (string) $_POST[ $post_key ] );
				update_term_meta( $term_id, $cfg[0], call_user_func( $cfg[1], $raw ) );
			}
		}
	}

	// -------------------------------------------------------------------------
	// Term Meta: Event Vendor / Sponsor (Website, Logo via WP Media, Email, Phone)
	// -------------------------------------------------------------------------

	public function render_vendor_add_fields(): void {
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<div class="form-field">
			<label for="efp_vendor_email"><?php esc_html_e( 'Correo de contacto', 'eventflow-pro' ); ?></label>
			<input type="email" name="efp_vendor_email" id="efp_vendor_email" />
		</div>
		<div class="form-field">
			<label for="efp_vendor_phone"><?php esc_html_e( 'Teléfono de contacto', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_vendor_phone" id="efp_vendor_phone" />
		</div>
		<div class="form-field">
			<label for="efp_vendor_website"><?php esc_html_e( 'Sitio web del sponsor / proveedor', 'eventflow-pro' ); ?></label>
			<input type="url" name="efp_vendor_website" id="efp_vendor_website" />
		</div>
		<div class="form-field">
			<label for="efp_vendor_logo"><?php esc_html_e( 'Logo del sponsor / proveedor (desde Medios)', 'eventflow-pro' ); ?></label>
			<div class="efp-media-field">
				<img src="" alt="" class="efp-media-preview" id="efp_vendor_logo_preview" style="display:none;max-height:64px;border-radius:8px;margin-bottom:8px;border:1px solid #cbd5e1;" />
				<div style="display:flex;gap:6px;">
					<input type="url" name="efp_vendor_logo" id="efp_vendor_logo" placeholder="https://..." />
					<button type="button" class="button efp-media-upload-btn" data-target="#efp_vendor_logo" data-preview="#efp_vendor_logo_preview"><?php esc_html_e( 'Subir logo', 'eventflow-pro' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_vendor_edit_fields( \WP_Term $term ): void {
		$email   = (string) get_term_meta( $term->term_id, '_efp_email', true );
		$phone   = (string) get_term_meta( $term->term_id, '_efp_phone', true );
		$website = (string) get_term_meta( $term->term_id, '_efp_website', true );
		$logo    = (string) get_term_meta( $term->term_id, '_efp_logo', true );
		wp_nonce_field( 'efp_term_meta_nonce', 'efp_term_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="efp_vendor_email"><?php esc_html_e( 'Correo de contacto', 'eventflow-pro' ); ?></label></th>
			<td><input type="email" name="efp_vendor_email" id="efp_vendor_email" value="<?php echo esc_attr( $email ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_vendor_phone"><?php esc_html_e( 'Teléfono de contacto', 'eventflow-pro' ); ?></label></th>
			<td><input type="text" name="efp_vendor_phone" id="efp_vendor_phone" value="<?php echo esc_attr( $phone ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_vendor_website"><?php esc_html_e( 'Sitio web del sponsor / proveedor', 'eventflow-pro' ); ?></label></th>
			<td><input type="url" name="efp_vendor_website" id="efp_vendor_website" value="<?php echo esc_attr( $website ); ?>" class="regular-text" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="efp_vendor_logo"><?php esc_html_e( 'Logo del sponsor / proveedor', 'eventflow-pro' ); ?></label></th>
			<td>
				<img src="<?php echo esc_url( $logo ); ?>" alt="" class="efp-media-preview" id="efp_vendor_logo_preview" style="<?php echo '' === $logo ? 'display:none;' : ''; ?>max-height:72px;border-radius:8px;margin-bottom:8px;border:1px solid #cbd5e1;display:block;" />
				<input type="url" name="efp_vendor_logo" id="efp_vendor_logo" value="<?php echo esc_attr( $logo ); ?>" class="regular-text" />
				<button type="button" class="button efp-media-upload-btn" data-target="#efp_vendor_logo" data-preview="#efp_vendor_logo_preview"><?php esc_html_e( 'Seleccionar de Medios', 'eventflow-pro' ); ?></button>
			</td>
		</tr>
		<?php
	}

	public function save_vendor_meta( int $term_id ): void {
		if ( ! $this->verify_term_nonce() ) {
			return;
		}
		if ( isset( $_POST['efp_vendor_email'] ) ) {
			update_term_meta( $term_id, '_efp_email', sanitize_email( wp_unslash( (string) $_POST['efp_vendor_email'] ) ) );
		}
		if ( isset( $_POST['efp_vendor_phone'] ) ) {
			update_term_meta( $term_id, '_efp_phone', sanitize_text_field( wp_unslash( (string) $_POST['efp_vendor_phone'] ) ) );
		}
		if ( isset( $_POST['efp_vendor_website'] ) ) {
			update_term_meta( $term_id, '_efp_website', esc_url_raw( wp_unslash( (string) $_POST['efp_vendor_website'] ) ) );
		}
		if ( isset( $_POST['efp_vendor_logo'] ) ) {
			update_term_meta( $term_id, '_efp_logo', esc_url_raw( wp_unslash( (string) $_POST['efp_vendor_logo'] ) ) );
		}
	}

	/**
	 * Verify term meta nonce safely.
	 */
	private function verify_term_nonce(): bool {
		return isset( $_POST['efp_term_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_term_nonce'] ) ), 'efp_term_meta_nonce' );
	}

	// -------------------------------------------------------------------------
	// Admin List Columns for efp_event
	// -------------------------------------------------------------------------

	/**
	 * Customize columns in the Events admin table.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public function admin_columns( array $columns ): array {
		return array(
			'cb'             => $columns['cb'] ?? '<input type="checkbox" />',
			'title'          => __( 'Evento', 'eventflow-pro' ),
			'efp_datetime'   => __( 'Fecha y Hora', 'eventflow-pro' ),
			'efp_status'     => __( 'Estado', 'eventflow-pro' ),
			'efp_categories' => __( 'Categorías', 'eventflow-pro' ),
			'efp_location'   => __( 'Ubicación / Modalidad', 'eventflow-pro' ),
			'efp_featured'   => __( 'Destacado', 'eventflow-pro' ),
			'date'           => __( 'Publicado', 'eventflow-pro' ),
		);
	}

	/**
	 * Render custom column values.
	 */
	public function render_admin_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'efp_datetime':
				$start = (string) get_post_meta( $post_id, '_efp_start_datetime', true );
				$tz    = (string) get_post_meta( $post_id, '_efp_timezone', true ) ?: wp_timezone_string();
				$rep   = (string) get_post_meta( $post_id, '_efp_repeat_type', true );
				if ( '' !== $start ) {
					echo '<strong>' . esc_html( $start ) . '</strong><br><small>' . esc_html( $tz ) . '</small>';
					if ( '' !== $rep && 'none' !== $rep ) {
						echo ' <span class="efp-badge efp-badge-repeat">' . esc_html( strtoupper( $rep ) ) . '</span>';
					}
				} else {
					echo '—';
				}
				break;

			case 'efp_status':
				$status = (string) get_post_meta( $post_id, '_efp_event_status', true ) ?: 'scheduled';
				$labels = self::get_status_labels();
				$label  = $labels[ $status ] ?? $status;
				printf(
					'<span class="efp-status-pill efp-status-%1$s">%2$s</span>',
					esc_attr( $status ),
					esc_html( $label )
				);
				break;

			case 'efp_categories':
				$terms = get_the_terms( $post_id, self::TAX_TYPE );
				if ( is_array( $terms ) && ! empty( $terms ) ) {
					foreach ( $terms as $term ) {
						$color = (string) get_term_meta( $term->term_id, '_efp_color', true ) ?: '#2563eb';
						printf(
							'<span class="efp-cat-chip" style="background:%1$s;">%2$s</span> ',
							esc_attr( $color ),
							esc_html( $term->name )
						);
					}
				} else {
					echo '—';
				}
				break;

			case 'efp_location':
				$mode  = (string) get_post_meta( $post_id, '_efp_attendance_mode', true ) ?: 'in_person';
				$terms = get_the_terms( $post_id, self::TAX_LOCATION );
				$names = is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
				if ( ! empty( $names ) ) {
					echo esc_html( implode( ', ', $names ) ) . '<br>';
				}
				$mode_labels = array(
					'in_person' => __( 'Presencial', 'eventflow-pro' ),
					'online'    => __( 'Virtual', 'eventflow-pro' ),
					'hybrid'    => __( 'Híbrido', 'eventflow-pro' ),
				);
				echo '<small>' . esc_html( $mode_labels[ $mode ] ?? $mode ) . '</small>';
				break;

			case 'efp_featured':
				$featured = (bool) get_post_meta( $post_id, '_efp_featured', true );
				echo $featured ? '<span style="color:#f59e0b;font-size:16px;" title="Destacado">&#9733;</span>' : '—';
				break;
		}
	}

	/**
	 * Mark start datetime column as sortable.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string>
	 */
	public function sortable_columns( array $columns ): array {
		$columns['efp_datetime'] = 'efp_start_ts';

		return $columns;
	}

	/**
	 * Apply sorting by _efp_start_ts in admin event list.
	 */
	public function handle_column_sorting( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( self::CPT !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( 'efp_start_ts' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_efp_start_ts' );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/**
	 * Canonical event status labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_status_labels(): array {
		return array(
			'scheduled'    => __( 'Programado', 'eventflow-pro' ),
			'live_now'     => __( 'Live Now', 'eventflow-pro' ),
			'postponed'    => __( 'Pospuesto', 'eventflow-pro' ),
			'rescheduled'  => __( 'Reprogramado', 'eventflow-pro' ),
			'moved_online' => __( 'Movido Online', 'eventflow-pro' ),
			'cancelled'    => __( 'Cancelado', 'eventflow-pro' ),
		);
	}
}
