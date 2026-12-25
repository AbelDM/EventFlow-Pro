<?php
/**
 * Dynamic Pricing Module — Early Bird & Role-Based Ticket Pricing.
 *
 * @package EventFlowPro\Modules\Ticketing
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Ticketing;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DynamicPricingModule extends AbstractModule {

	public function get_id(): string {
		return 'dynamic_pricing';
	}

	public function get_name(): string {
		return __( 'Dynamic Pricing', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Precios dinámicos Early Bird por fecha o descuento por rol de usuario.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ticketing';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_metabox' ) );

		if ( class_exists( 'WooCommerce' ) ) {
			add_filter( 'woocommerce_product_get_price', array( $this, 'filter_price' ), 20, 2 );
			add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_price' ), 20, 2 );
		}
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_dynamic_pricing_box',
			__( 'EventFlow Pro — Precios Dinámicos', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_dp_nonce', 'efp_dp_nonce_field' );
		$eb_price = (string) get_post_meta( $post->ID, '_efp_early_bird_price', true );
		$eb_until = (string) get_post_meta( $post->ID, '_efp_early_bird_until', true );
		$role     = (string) get_post_meta( $post->ID, '_efp_member_role', true );
		$role_pct = (string) get_post_meta( $post->ID, '_efp_member_discount_pct', true );
		?>
		<p>
			<label><?php esc_html_e( 'Precio Early Bird:', 'eventflow-pro' ); ?></label>
			<input type="number" step="0.01" min="0" name="efp_early_bird_price" value="<?php echo esc_attr( $eb_price ); ?>" style="width:100%;" />
		</p>
		<p>
			<label><?php esc_html_e( 'Early Bird válido hasta:', 'eventflow-pro' ); ?></label>
			<input type="date" name="efp_early_bird_until" value="<?php echo esc_attr( $eb_until ); ?>" style="width:100%;" />
		</p>
		<p>
			<label><?php esc_html_e( 'Rol con descuento (ej. subscriber):', 'eventflow-pro' ); ?></label>
			<input type="text" name="efp_member_role" value="<?php echo esc_attr( $role ); ?>" style="width:100%;" />
		</p>
		<p>
			<label><?php esc_html_e( '% Descuento para ese rol:', 'eventflow-pro' ); ?></label>
			<input type="number" min="0" max="100" name="efp_member_discount_pct" value="<?php echo esc_attr( $role_pct ); ?>" style="width:100%;" />
		</p>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		if ( ! isset( $_POST['efp_dp_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_dp_nonce_field'] ) ), 'efp_dp_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_efp_early_bird_price', sanitize_text_field( wp_unslash( (string) ( $_POST['efp_early_bird_price'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_early_bird_until', sanitize_text_field( wp_unslash( (string) ( $_POST['efp_early_bird_until'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_member_role', sanitize_key( wp_unslash( (string) ( $_POST['efp_member_role'] ?? '' ) ) ) );
		update_post_meta( $post_id, '_efp_member_discount_pct', min( 100, absint( $_POST['efp_member_discount_pct'] ?? 0 ) ) );
	}

	/**
	 * Adjust WooCommerce product price dynamically based on Early Bird date or user role.
	 *
	 * @param mixed $price   Current price.
	 * @param mixed $product WC_Product instance.
	 * @return mixed
	 */
	public function filter_price( mixed $price, mixed $product ): mixed {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) || '' === (string) $price ) {
			return $price;
		}

		$parent_id = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() > 0
			? (int) $product->get_parent_id()
			: (int) $product->get_id();

		$event_id = (int) get_post_meta( $parent_id, '_efp_linked_event_id', true );
		if ( $event_id <= 0 ) {
			return $price;
		}

		$computed = (float) $price;

		// 1. Early Bird price check.
		$eb_price = (string) get_post_meta( $event_id, '_efp_early_bird_price', true );
		$eb_until = (string) get_post_meta( $event_id, '_efp_early_bird_until', true );
		if ( '' !== $eb_price && '' !== $eb_until && time() <= strtotime( $eb_until . ' 23:59:59' ) ) {
			$computed = (float) $eb_price;
		}

		// 2. Role-based percentage discount.
		$role = (string) get_post_meta( $event_id, '_efp_member_role', true );
		$pct  = (int) get_post_meta( $event_id, '_efp_member_discount_pct', true );
		if ( '' !== $role && $pct > 0 && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( in_array( $role, (array) $user->roles, true ) ) {
				$computed = max( 0.0, round( $computed * ( 1 - ( $pct / 100 ) ), 2 ) );
			}
		}

		return (string) $computed;
	}
}
