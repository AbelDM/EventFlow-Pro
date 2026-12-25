<?php
/**
 * Event Tickets (WooCommerce) Module for EventFlow Pro.
 *
 * Links efp_event posts to WooCommerce products/variations, renders ticket
 * purchase controls inside EventCard, and issues unique QR-ready tickets
 * in wp_efp_tickets upon order completion/processing.
 *
 * @package EventFlowPro\Modules\Ticketing
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Ticketing;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Schema;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TicketsModule extends AbstractModule {

	public function get_id(): string {
		return 'tickets_wc';
	}

	public function get_name(): string {
		return __( 'Event Tickets (WooCommerce)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Venta de entradas integrada con WooCommerce, stock y variaciones.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ticketing';
	}

	public function boot(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_metabox' ) );
		add_action( 'efp_eventcard_block_tickets_rsvp', array( $this, 'render_ticket_box' ), 10, 2 );

		// Issue tickets automatically on WooCommerce paid order statuses.
		add_action( 'woocommerce_order_status_processing', array( $this, 'issue_tickets_for_order' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'issue_tickets_for_order' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_wc_tickets_box',
			__( 'EventFlow Pro — Tickets WooCommerce', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_wc_tickets_nonce', 'efp_wc_tickets_nonce_field' );
		$product_id = (int) get_post_meta( $post->ID, '_efp_wc_product_id', true );
		$products   = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
			)
		);
		?>
		<p>
			<label for="efp_wc_product_id"><strong><?php esc_html_e( 'Producto WooCommerce vinculado:', 'eventflow-pro' ); ?></strong></label>
			<select name="efp_wc_product_id" id="efp_wc_product_id" style="width:100%;margin-top:6px;">
				<option value="0"><?php esc_html_e( '— Ninguno —', 'eventflow-pro' ); ?></option>
				<?php foreach ( $products as $prod ) : ?>
					<option value="<?php echo esc_attr( (string) $prod->ID ); ?>" <?php selected( $product_id, $prod->ID ); ?>>
						<?php echo esc_html( $prod->post_title . ' (#' . $prod->ID . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Al completarse un pedido con este producto se generarán tickets únicos con código QR.', 'eventflow-pro' ); ?></p>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		if ( ! isset( $_POST['efp_wc_tickets_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_wc_tickets_nonce_field'] ) ), 'efp_wc_tickets_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$product_id = absint( $_POST['efp_wc_product_id'] ?? 0 );
		update_post_meta( $post_id, '_efp_wc_product_id', $product_id );
		if ( $product_id > 0 ) {
			update_post_meta( $product_id, '_efp_linked_event_id', $post_id );
		}
	}

	/**
	 * Render ticket purchase widget inside EventCard.
	 */
	public function render_ticket_box( array $event, string $lang ): void {
		$product_id = (int) get_post_meta( (int) $event['id'], '_efp_wc_product_id', true );
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$in_stock = $product->is_in_stock();
		$stock    = $product->get_stock_quantity();
		?>
		<div class="efp-card-block efp-tickets-box">
			<h4>&#127903; <?php echo esc_html( Translator::t( 'buy_tickets', 'Comprar entradas', $lang ) ); ?></h4>
			<div class="efp-ticket-summary">
				<div class="efp-ticket-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
				<?php if ( null !== $stock ) : ?>
					<span class="efp-stock-pill">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: Remaining ticket stock. */
								__( '%d disponibles', 'eventflow-pro' ),
								(int) $stock
							)
						);
						?>
					</span>
				<?php endif; ?>
			</div>

			<?php if ( $in_stock ) : ?>
				<?php if ( $product->is_type( 'variable' ) ) : ?>
					<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="efp-btn efp-btn-primary">
						<?php esc_html_e( 'Seleccionar tipo de entrada', 'eventflow-pro' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( $product->add_to_cart_url() ); ?>" class="efp-btn efp-btn-primary">
						<?php echo esc_html( Translator::t( 'buy_tickets', 'Comprar entradas', $lang ) ); ?>
					</a>
				<?php endif; ?>
			<?php else : ?>
				<span class="efp-pill-badge efp-pill-status-cancelled">
					<?php echo esc_html( Translator::t( 'sold_out', 'Agotado', $lang ) ); ?>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Issue unique tickets in wp_efp_tickets for every event product in an order.
	 */
	public function issue_tickets_for_order( int $order_id ): void {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( $order->get_meta( '_efp_tickets_issued' ) ) {
			return;
		}

		global $wpdb;
		$table = Schema::table( 'tickets' );

		$attendee_name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$attendee_email = $order->get_billing_email();
		$currency       = $order->get_currency();
		$user_id        = (int) $order->get_user_id();
		$issued_any     = false;

		foreach ( $order->get_items() as $item_id => $item ) {
			$product_id   = (int) $item->get_product_id();
			$variation_id = (int) $item->get_variation_id();
			$event_id     = (int) get_post_meta( $product_id, '_efp_linked_event_id', true );

			if ( $event_id <= 0 ) {
				continue;
			}

			$qty   = max( 1, (int) $item->get_quantity() );
			$price = $qty > 0 ? (float) $item->get_total() / $qty : 0.0;

			for ( $i = 0; $i < $qty; $i++ ) {
				$ticket_code = 'EFP-' . strtoupper( wp_generate_password( 8, false, false ) );
				$qr_token    = hash( 'sha256', $ticket_code . '|' . $order_id . '|' . wp_generate_password( 16, true, true ) );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$inserted = $wpdb->insert(
					$table,
					array(
						'event_id'       => $event_id,
						'repeat_interval'=> 0,
						'order_id'       => $order_id,
						'order_item_id'  => (int) $item_id,
						'product_id'     => $product_id,
						'variation_id'   => $variation_id,
						'user_id'        => $user_id,
						'ticket_code'    => $ticket_code,
						'qr_token'       => $qr_token,
						'attendee_name'  => $attendee_name,
						'attendee_email' => $attendee_email,
						'price'          => $price,
						'currency'       => $currency,
						'status'         => 'active',
						'checkin_status' => 'pending',
					),
					array( '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s' )
				);

				if ( $inserted ) {
					$ticket_id  = (int) $wpdb->insert_id;
					$issued_any = true;

					do_action(
						'efp_ticket_created',
						$ticket_id,
						array(
							'id'             => $ticket_id,
							'event_id'       => $event_id,
							'ticket_code'    => $ticket_code,
							'qr_token'       => $qr_token,
							'attendee_name'  => $attendee_name,
							'attendee_email' => $attendee_email,
							'price'          => $price,
							'currency'       => $currency,
						)
					);
				}
			}
		}

		if ( $issued_any ) {
			$order->update_meta_data( '_efp_tickets_issued', '1' );
			$order->save();
		}
	}
}
