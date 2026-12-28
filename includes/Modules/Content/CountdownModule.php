<?php
/**
 * Event Countdown Module — Real-Time Live Countdown Timer.
 *
 * Renders automatically inside EventCard for upcoming events and exposes
 * [eventflow_countdown id="123"].
 *
 * @package EventFlowPro\Modules\Content
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Content;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CountdownModule extends AbstractModule {

	public function get_id(): string {
		return 'countdown';
	}

	public function get_name(): string {
		return __( 'Event Countdown', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Temporizador en cuenta regresiva en tiempo real.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'content';
	}

	public function boot(): void {
		add_action( 'efp_eventtop_actions', array( $this, 'render_in_list' ), 8, 2 );
		add_action( 'efp_eventcard_block_tickets_rsvp', array( $this, 'render_in_card' ), 5, 2 );
		add_shortcode( 'eventflow_countdown', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Render compact live countdown directly inside the event list item when enabled.
	 */
	public function render_in_list( array $event, string $lang ): void {
		if ( empty( $event['countdown_enabled'] ) || ! empty( $event['is_finished'] ) ) {
			return;
		}
		$start_ts = (int) ( $event['instance']['start_ts'] ?? 0 );
		if ( $start_ts <= time() ) {
			return;
		}
		echo self::render_timer_markup( $start_ts, $lang, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function render_in_card( array $event, string $lang ): void {
		if ( empty( $event['countdown_enabled'] ) || ! empty( $event['is_finished'] ) ) {
			return;
		}
		$start_ts = (int) ( $event['instance']['start_ts'] ?? 0 );
		if ( $start_ts <= time() ) {
			return;
		}
		echo self::render_timer_markup( $start_ts, $lang, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function render_shortcode( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'lang' => 'L1',
			),
			is_array( $atts ) ? $atts : array(),
			'eventflow_countdown'
		);

		$event_id = absint( $atts['id'] );
		$start_ts = (int) get_post_meta( $event_id, '_efp_start_ts', true );
		if ( $start_ts <= time() ) {
			return '';
		}

		wp_enqueue_style( 'efp-frontend' );
		wp_enqueue_script( 'efp-frontend' );

		return self::render_timer_markup( $start_ts, sanitize_text_field( (string) $atts['lang'] ), false );
	}

	public static function render_timer_markup( int $target_ts, string $lang, bool $compact = false ): string {
		$cls = $compact ? 'efp-countdown-bar efp-countdown-top' : 'efp-countdown-bar';
		ob_start();
		?>
		<div class="<?php echo esc_attr( $cls ); ?>" data-efp-countdown="<?php echo esc_attr( (string) $target_ts ); ?>">
			<span class="efp-countdown-label">&#9203; <?php echo esc_html( Translator::t( 'countdown_starts_in', 'Comienza en', $lang ) ); ?></span>
			<div class="efp-countdown-units">
				<span><strong data-unit="d">00</strong><small>d</small></span>
				<span><strong data-unit="h">00</strong><small>h</small></span>
				<span><strong data-unit="m">00</strong><small>m</small></span>
				<span><strong data-unit="s">00</strong><small>s</small></span>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
