<?php
/**
 * Speakers & Schedule Module for EventFlow Pro.
 *
 * Manages event speakers (clickable biographies) and structured time-slot
 * schedules rendered inside EventCard.
 *
 * @package EventFlowPro\Modules\Content
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Content;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SpeakersScheduleModule extends AbstractModule {

	public function get_id(): string {
		return 'speakers_schedule';
	}

	public function get_name(): string {
		return __( 'Speakers & Schedule', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Perfiles de ponentes con biografías clicables y agenda por horarios.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'content';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'save_post_' . PostTypes::CPT, array( $this, 'save_metabox' ) );
		add_action( 'efp_eventcard_block_speakers_schedule', array( $this, 'render_block' ), 10, 2 );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_speakers_schedule_box',
			__( 'EventFlow Pro — Ponentes y Agenda (Speakers & Schedule)', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'normal',
			'default'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'efp_speakers_nonce', 'efp_speakers_nonce_field' );
		$speakers = (string) get_post_meta( $post->ID, '_efp_speakers_raw', true );
		$schedule = (string) get_post_meta( $post->ID, '_efp_schedule_raw', true );
		?>
		<div class="efp-field-grid">
			<div class="efp-field">
				<label for="efp_speakers_raw"><?php esc_html_e( 'Ponentes (uno por línea: Nombre | Cargo | URL Foto | Biografía)', 'eventflow-pro' ); ?></label>
				<textarea id="efp_speakers_raw" name="efp_speakers_raw" rows="5" placeholder="Dra. Ana Pérez | Directora IA | https://... | Especialista en sistemas distribuidos."><?php echo esc_textarea( $speakers ); ?></textarea>
			</div>
			<div class="efp-field">
				<label for="efp_schedule_raw"><?php esc_html_e( 'Agenda (uno por línea: Hora | Sesión | Ponente)', 'eventflow-pro' ); ?></label>
				<textarea id="efp_schedule_raw" name="efp_schedule_raw" rows="5" placeholder="09:00 - 10:00 | Keynote de apertura | Dra. Ana Pérez"><?php echo esc_textarea( $schedule ); ?></textarea>
			</div>
		</div>
		<?php
	}

	public function save_metabox( int $post_id ): void {
		if ( ! isset( $_POST['efp_speakers_nonce_field'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['efp_speakers_nonce_field'] ) ), 'efp_speakers_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$speakers_raw = sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_speakers_raw'] ?? '' ) ) );
		$schedule_raw = sanitize_textarea_field( wp_unslash( (string) ( $_POST['efp_schedule_raw'] ?? '' ) ) );

		update_post_meta( $post_id, '_efp_speakers_raw', $speakers_raw );
		update_post_meta( $post_id, '_efp_schedule_raw', $schedule_raw );
	}

	/**
	 * Parse structured speakers list for frontend & REST API.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_speakers( int $event_id ): array {
		$raw   = trim( (string) get_post_meta( $event_id, '_efp_speakers_raw', true ) );
		$items = array();
		if ( '' === $raw ) {
			return $items;
		}

		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) ?: array() as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( empty( $parts[0] ) ) {
				continue;
			}
			$items[] = array(
				'name'  => $parts[0],
				'role'  => $parts[1] ?? '',
				'photo' => $parts[2] ?? '',
				'bio'   => $parts[3] ?? '',
			);
		}

		return $items;
	}

	/**
	 * Parse structured schedule list for frontend & REST API.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_schedule( int $event_id ): array {
		$raw   = trim( (string) get_post_meta( $event_id, '_efp_schedule_raw', true ) );
		$items = array();
		if ( '' === $raw ) {
			return $items;
		}

		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) ?: array() as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( empty( $parts[0] ) ) {
				continue;
			}
			$items[] = array(
				'time'    => $parts[0],
				'session' => $parts[1] ?? '',
				'speaker' => $parts[2] ?? '',
			);
		}

		return $items;
	}

	public function render_block( array $event, string $lang ): void {
		$event_id = (int) $event['id'];
		$speakers = self::get_speakers( $event_id );
		$schedule = self::get_schedule( $event_id );

		if ( empty( $speakers ) && empty( $schedule ) ) {
			return;
		}
		?>
		<div class="efp-card-block efp-speakers-schedule">
			<h4>&#127908; <?php echo esc_html( Translator::t( 'speakers_heading', 'Ponentes y Agenda', $lang ) ); ?></h4>

			<?php if ( ! empty( $speakers ) ) : ?>
				<div class="efp-speakers-grid">
					<?php foreach ( $speakers as $sp ) : ?>
						<details class="efp-speaker-card">
							<summary>
								<?php if ( '' !== $sp['photo'] ) : ?>
									<img src="<?php echo esc_url( $sp['photo'] ); ?>" alt="<?php echo esc_attr( $sp['name'] ); ?>" class="efp-speaker-avatar" loading="lazy" />
								<?php endif; ?>
								<div>
									<strong><?php echo esc_html( $sp['name'] ); ?></strong>
									<?php if ( '' !== $sp['role'] ) : ?>
										<small><?php echo esc_html( $sp['role'] ); ?></small>
									<?php endif; ?>
								</div>
							</summary>
							<?php if ( '' !== $sp['bio'] ) : ?>
								<p class="efp-speaker-bio"><?php echo esc_html( $sp['bio'] ); ?></p>
							<?php endif; ?>
						</details>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $schedule ) ) : ?>
				<ul class="efp-schedule-list">
					<?php foreach ( $schedule as $slot ) : ?>
						<li>
							<span class="efp-schedule-time"><?php echo esc_html( $slot['time'] ); ?></span>
							<div>
								<strong><?php echo esc_html( $slot['session'] ); ?></strong>
								<?php if ( '' !== $slot['speaker'] ) : ?>
									<small> &middot; <?php echo esc_html( $slot['speaker'] ); ?></small>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}
}
