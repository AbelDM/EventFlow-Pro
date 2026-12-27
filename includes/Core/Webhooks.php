<?php
/**
 * Webhooks Dispatcher & Delivery Log for EventFlow Pro (EventON 5.1+ parity).
 *
 * Fires signed JSON webhooks on event creation/update, RSVP confirmation,
 * ticket issuance, and QR check-in completion.
 *
 * @package EventFlowPro\Core
 */

declare(strict_types=1);

namespace EventFlowPro\Core;

use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Webhooks {

	public const LOG_OPTION = 'efp_webhooks_log';

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register lifecycle hooks that trigger outbound webhooks.
	 */
	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_event_status_transition' ), 20, 3 );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'on_event_updated' ), 30, 3 );
		add_action( 'efp_rsvp_confirmed', array( $this, 'on_rsvp_confirmed' ), 20, 4 );
		add_action( 'efp_ticket_created', array( $this, 'on_ticket_created' ), 20, 2 );
		add_action( 'efp_checkin_completed', array( $this, 'on_checkin_completed' ), 20, 4 );
	}

	public function on_event_status_transition( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( PostTypes::CPT !== $post->post_type || 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}

		$this->dispatch(
			'event_published',
			array(
				'event_id'   => $post->ID,
				'title'      => $post->post_title,
				'permalink'  => get_permalink( $post->ID ),
				'start'      => (string) get_post_meta( $post->ID, '_efp_start_datetime', true ),
				'end'        => (string) get_post_meta( $post->ID, '_efp_end_datetime', true ),
				'status'     => (string) get_post_meta( $post->ID, '_efp_event_status', true ) ?: 'scheduled',
			)
		);
	}

	public function on_event_updated( int $post_id, \WP_Post $post, bool $update ): void {
		if ( ! $update || 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		$this->dispatch(
			'event_updated',
			array(
				'event_id'  => $post_id,
				'title'     => $post->post_title,
				'permalink' => get_permalink( $post_id ),
				'start'     => (string) get_post_meta( $post_id, '_efp_start_datetime', true ),
				'end'       => (string) get_post_meta( $post_id, '_efp_end_datetime', true ),
				'status'    => (string) get_post_meta( $post_id, '_efp_event_status', true ) ?: 'scheduled',
			)
		);
	}

	public function on_rsvp_confirmed( int $event_id, int $user_id, string $email, string $code ): void {
		$this->dispatch(
			'rsvp_confirmed',
			array(
				'event_id'  => $event_id,
				'user_id'   => $user_id,
				'email'     => $email,
				'rsvp_code' => $code,
			)
		);
	}

	public function on_ticket_created( int $ticket_id, array $ticket ): void {
		$this->dispatch( 'ticket_created', $ticket );
	}

	public function on_checkin_completed( int $event_id, int $user_id, string $email, string $source ): void {
		$this->dispatch(
			'checkin_completed',
			array(
				'event_id' => $event_id,
				'user_id'  => $user_id,
				'email'    => $email,
				'source'   => $source,
			)
		);
	}

	/**
	 * Dispatch a non-blocking JSON webhook payload if enabled for the given trigger.
	 *
	 * @param string               $trigger Event trigger name.
	 * @param array<string, mixed> $payload Payload data.
	 */
	public function dispatch( string $trigger, array $payload ): void {
		$settings = $this->plugin->options()->all();
		if ( empty( $settings['webhooks_enabled'] ) ) {
			return;
		}

		$raw_urls = trim( (string) ( $settings['webhook_urls'] ?? '' ) );
		if ( '' === $raw_urls ) {
			return;
		}

		$allowed = is_array( $settings['webhook_triggers'] ?? null )
			? $settings['webhook_triggers']
			: array( 'event_published', 'event_updated', 'rsvp_confirmed', 'ticket_created', 'checkin_completed' );

		if ( ! in_array( $trigger, $allowed, true ) ) {
			return;
		}

		$urls = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw_urls ) ?: array() ) );
		if ( empty( $urls ) ) {
			return;
		}

		$body = (string) wp_json_encode(
			array(
				'event'     => $trigger,
				'site_url'  => home_url( '/' ),
				'timestamp' => gmdate( DATE_ATOM ),
				'data'      => $payload,
			)
		);

		$secret  = (string) ( $settings['webhook_secret'] ?? '' );
		$headers = array(
			'Content-Type'      => 'application/json; charset=utf-8',
			'X-EFP-Webhook'     => $trigger,
			'User-Agent'        => 'EventFlow-Pro/' . EFP_VERSION,
		);
		if ( '' !== $secret ) {
			$headers['X-EFP-Signature'] = hash_hmac( 'sha256', $body, $secret );
		}

		foreach ( $urls as $url ) {
			if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
				continue;
			}

			$res    = wp_remote_post(
				$url,
				array(
					'timeout'  => 5,
					'blocking' => false,
					'headers'  => $headers,
					'body'     => $body,
				)
			);
			$status = is_wp_error( $res ) ? 'error: ' . $res->get_error_message() : 'queued';
			$this->append_log( $trigger, $url, $status );
		}
	}

	/**
	 * Append a concise delivery record (keeps latest 30 entries).
	 */
	private function append_log( string $trigger, string $url, string $status ): void {
		$log = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift(
			$log,
			array(
				'time'    => current_time( 'mysql' ),
				'trigger' => $trigger,
				'url'     => $url,
				'status'  => $status,
			)
		);

		update_option( self::LOG_OPTION, array_slice( $log, 0, 30 ), false );
	}
}
