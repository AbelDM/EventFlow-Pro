<?php
/**
 * Event Photos Plus Module — Optimized Image Gallery with Native Lightbox.
 *
 * @package EventFlowPro\Modules\Content
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Content;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PhotosPlusModule extends AbstractModule {

	public function get_id(): string {
		return 'photos_plus';
	}

	public function get_name(): string {
		return __( 'Event Photos Plus', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Galería de imágenes optimizada con visor lightbox.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'content';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_metabox' ) );
		add_action( 'efp_eventcard_block_gallery', array( $this, 'render_gallery' ), 10, 2 );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_photos_plus_box',
			__( 'EventFlow Pro — Galería de Fotos (Photos Plus)', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_photos_nonce', 'efp_photos_nonce_field' );
		$raw = (string) get_post_meta( $post->ID, '_efp_gallery_items', true );
		?>
		<p>
			<label for="efp_gallery_items"><?php esc_html_e( 'IDs de medios o URLs de imagen (separados por coma o línea):', 'eventflow-pro' ); ?></label>
			<textarea id="efp_gallery_items" name="efp_gallery_items" rows="3" style="width:100%;" placeholder="45, 46, https://..."><?php echo esc_textarea( $raw ); ?></textarea>
		</p>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		if ( ! isset( $_POST['efp_photos_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_photos_nonce_field'] ) ), 'efp_photos_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_efp_gallery_items', sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_gallery_items'] ?? '' ) ) ) );
	}

	public function render_gallery( array $event, string $lang ): void {
		$raw = trim( (string) get_post_meta( (int) $event['id'], '_efp_gallery_items', true ) );
		if ( '' === $raw ) {
			return;
		}

		$tokens = array_filter( array_map( 'trim', preg_split( '/[,\r\n]+/', $raw ) ?: array() ) );
		$images = array();

		foreach ( $tokens as $token ) {
			if ( ctype_digit( $token ) ) {
				$thumb = wp_get_attachment_image_url( (int) $token, 'medium' );
				$full  = wp_get_attachment_image_url( (int) $token, 'full' );
				if ( $thumb && $full ) {
					$images[] = array( 'thumb' => $thumb, 'full' => $full );
				}
			} elseif ( filter_var( $token, FILTER_VALIDATE_URL ) ) {
				$images[] = array( 'thumb' => $token, 'full' => $token );
			}
		}

		if ( empty( $images ) ) {
			return;
		}
		?>
		<div class="efp-card-block efp-gallery-block">
			<h4>&#128247; <?php esc_html_e( 'Galería de Fotos', 'eventflow-pro' ); ?></h4>
			<div class="efp-gallery-grid">
				<?php foreach ( $images as $img ) : ?>
					<button type="button" class="efp-gallery-thumb" data-efp-lightbox="<?php echo esc_url( $img['full'] ); ?>">
						<img src="<?php echo esc_url( $img['thumb'] ); ?>" alt="<?php echo esc_attr( (string) $event['title'] ); ?>" loading="lazy" />
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
