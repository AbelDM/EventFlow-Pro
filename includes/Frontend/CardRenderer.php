<?php
/**
 * EventTop & EventCard Renderer for EventFlow Pro.
 *
 * Dynamically renders EventTop and EventCard blocks following the order and
 * visibility configured in EventFlow Pro > Diseñador Card, with full theme
 * override support via templates/event-card.php.
 *
 * @package EventFlowPro\Frontend
 */

declare(strict_types=1);

namespace EventFlowPro\Frontend;

use EventFlowPro\Core\Options;
use EventFlowPro\Core\Translator;
use EventFlowPro\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CardRenderer {

	/**
	 * Render a full event item (EventTop + expandable EventCard).
	 *
	 * @param array<string, mixed> $event Hydrated event data from EventQuery::hydrate().
	 * @param array<string, mixed> $ctx   Calendar context (lang, interaction, etc.).
	 */
	public static function render_item( array $event, array $ctx = array() ): string {
		$plugin      = Plugin::instance();
		$lang        = (string) ( $ctx['lang'] ?? 'L1' );
		$global_int  = (string) $plugin->options()->get( 'default_interaction', 'accordion' );
		$interaction = 'default' !== (string) ( $event['interaction'] ?? 'default' )
			? (string) $event['interaction']
			: ( ! empty( $ctx['interaction'] ) ? (string) $ctx['interaction'] : $global_int );

		$designer = self::get_designer_layout();

		$template = $plugin->locate_template( 'event-card.php' );
		if ( '' !== $template ) {
			ob_start();
			include $template;
			return (string) ob_get_clean();
		}

		return self::render_default_markup( $event, $designer, $interaction, $lang );
	}

	/**
	 * Render only the EventCard body (used by Lightbox/Modal AJAX endpoint).
	 *
	 * @param array<string, mixed> $event Hydrated event array.
	 * @param string               $lang  Language slot.
	 */
	public static function render_card_body( array $event, string $lang = 'L1' ): string {
		$designer        = self::get_designer_layout();
		$reg_rendered    = false;
		$vendors_enabled = false;
		foreach ( $designer['eventcard'] as $b ) {
			if ( 'vendors' === (string) ( $b['id'] ?? '' ) && ! empty( $b['enabled'] ) ) {
				$vendors_enabled = true;
				break;
			}
		}
		$vendors_rendered = false;

		ob_start();
		foreach ( $designer['eventcard'] as $block ) {
			if ( empty( $block['enabled'] ) ) {
				continue;
			}
			$bid = (string) $block['id'];

			if ( 'vendors' === $bid && $vendors_rendered ) {
				continue;
			}

			if ( 'organizer' === $bid ) {
				$has_orgs    = ! empty( $event['organizers'] );
				$has_vendors = $vendors_enabled && ! empty( $event['vendors'] );
				if ( $has_orgs && $has_vendors ) {
					echo '<div class="efp-card-block efp-org-sponsors-grid">';
					self::render_card_block( 'organizer', $event, $lang );
					self::render_card_block( 'vendors', $event, $lang );
					echo '</div>';
					$vendors_rendered = true;
				} elseif ( $has_orgs ) {
					self::render_card_block( 'organizer', $event, $lang );
				} elseif ( $has_vendors ) {
					self::render_card_block( 'vendors', $event, $lang );
					$vendors_rendered = true;
				}
				continue;
			}

			self::render_card_block( $bid, $event, $lang );
			if ( 'datetime_tz' === $bid ) {
				self::render_registration_cta( $event, $lang );
				$reg_rendered = true;
			}
		}
		if ( ! $reg_rendered ) {
			self::render_registration_cta( $event, $lang );
		}
		return (string) ob_get_clean();
	}

	/**
	 * Render prominent Registration CTA button (Boletin WP / custom shortcode modal or external link).
	 */
	private static function render_registration_cta( array $event, string $lang ): void {
		if ( empty( $event['reg_enabled'] ) || ! empty( $event['is_finished'] ) ) {
			return;
		}
		$opts        = Plugin::instance()->options();
		$btn_text    = ! empty( $event['reg_btn_text'] )
			? (string) $event['reg_btn_text']
			: ( (string) $opts->get( 'default_reg_btn_text', 'REGISTRARSE AQUÍ' ) ?: 'REGISTRARSE AQUÍ' );
		$helper_text = trim( (string) $opts->get( 'default_reg_helper_text', 'Para participar en este evento es necesario que se registre con sus datos.' ) );
		$mode        = (string) ( $event['reg_mode'] ?? 'form_modal' );
		$ext_url     = (string) ( $event['reg_external_url'] ?? '' );

		echo '<div class="efp-card-block efp-card-reg-cta">';
		echo '<div class="efp-reg-cta-row">';
		if ( 'external_link' === $mode && '' !== $ext_url ) {
			printf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-primary efp-reg-cta-btn">%2$s %3$s</a>',
				esc_url( $ext_url ),
				self::svg_icon( 'check' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $btn_text )
			);
		} else {
			printf(
				'<button type="button" class="efp-btn efp-btn-primary efp-reg-cta-btn" data-efp-open-reg="%1$d" data-event-title="%2$s">%3$s %4$s</button>',
				(int) $event['id'],
				esc_attr( (string) $event['title'] ),
				self::svg_icon( 'check' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $btn_text )
			);
		}
		if ( '' !== $helper_text ) {
			echo '<p class="efp-reg-cta-note">' . esc_html( $helper_text ) . '</p>';
		}
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Retrieve saved EventTop/EventCard designer layout merged with any newly added default blocks.
	 * Ensures thumbnail is always before date_badge and organizer logos do not appear in list view.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function get_designer_layout(): array {
		$stored   = get_option( Options::DESIGNER_OPTION, array() );
		$defaults = Options::default_designer();

		$merge_zone = static function ( array $saved_blocks, array $default_blocks, bool $is_eventtop = false ): array {
			if ( empty( $saved_blocks ) ) {
				return $default_blocks;
			}
			$existing_ids = array();
			$filtered     = array();
			foreach ( $saved_blocks as $b ) {
				$id = (string) ( $b['id'] ?? '' );
				if ( '' === $id ) {
					continue;
				}
				// Never show organizer logos in the event list (EventTop).
				if ( $is_eventtop && 'organizer_meta' === $id ) {
					continue;
				}
				$existing_ids[ $id ] = true;
				$filtered[]          = $b;
			}
			foreach ( $default_blocks as $def ) {
				$id = (string) ( $def['id'] ?? '' );
				if ( '' !== $id && ! isset( $existing_ids[ $id ] ) ) {
					if ( 'event_thumb' === $id ) {
						array_unshift( $filtered, $def );
					} else {
						$filtered[] = $def;
					}
				}
			}

			// Always ensure event_thumb comes BEFORE date_badge in EventTop.
			if ( $is_eventtop ) {
				$thumb_idx = null;
				$date_idx  = null;
				foreach ( $filtered as $i => $b ) {
					if ( 'event_thumb' === ( $b['id'] ?? '' ) ) {
						$thumb_idx = $i;
					} elseif ( 'date_badge' === ( $b['id'] ?? '' ) ) {
						$date_idx = $i;
					}
				}
				if ( null !== $thumb_idx && null !== $date_idx && $thumb_idx > $date_idx ) {
					$thumb_block = $filtered[ $thumb_idx ];
					unset( $filtered[ $thumb_idx ] );
					$filtered = array_values( $filtered );
					array_splice( $filtered, $date_idx, 0, array( $thumb_block ) );
				}
			}

			return $filtered;
		};

		return array(
			'eventtop'  => $merge_zone( ! empty( $stored['eventtop'] ) && is_array( $stored['eventtop'] ) ? $stored['eventtop'] : array(), $defaults['eventtop'], true ),
			'eventcard' => $merge_zone( ! empty( $stored['eventcard'] ) && is_array( $stored['eventcard'] ) ? $stored['eventcard'] : array(), $defaults['eventcard'], false ),
		);
	}

	/**
	 * Determine if a hex color should use dark-mode (white text) automatically.
	 * Any chosen color (YIQ < 210) is treated as dark; white/near-white is light.
	 */
	public static function is_dark_color( string $hex ): bool {
		$hex = ltrim( trim( $hex ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return false;
		}
		$r   = hexdec( substr( $hex, 0, 2 ) );
		$g   = hexdec( substr( $hex, 2, 2 ) );
		$b   = hexdec( substr( $hex, 4, 2 ) );
		$yiq = ( ( $r * 299 ) + ( $g * 587 ) + ( $b * 114 ) ) / 1000;

		return $yiq < 210;
	}

	/**
	 * Resolve contrast mode automatically based on the background color.
	 */
	public static function resolve_is_dark( string $hex, string $scheme = 'auto' ): bool {
		unset( $scheme );
		return self::is_dark_color( $hex );
	}

	/**
	 * Default EventTop + EventCard markup.
	 */
	public static function render_default_markup( array $event, array $designer, string $interaction, string $lang ): string {
		$opts     = Plugin::instance()->options();
		$inst     = $event['instance'];
		$day_num  = gmdate( 'd', (int) $inst['start_ts'] );
		$mon_abbr = strtoupper( wp_date( 'M', (int) $inst['start_ts'] ) );
		$year_num = gmdate( 'Y', (int) $inst['start_ts'] );
		$color    = (string) $event['color'];

		$href = '';
		if ( 'single' === $interaction ) {
			$href = (string) $event['permalink'];
		} elseif ( 'external' === $interaction && ! empty( $event['external_url'] ) ) {
			$href = (string) $event['external_url'];
		}

		// Apply each event's distinctive color to its list card background by default.
		$use_ev_bg  = (bool) $opts->get( 'list_apply_event_color_bg', true );
		$card_bg    = $use_ev_bg ? $color : (string) $opts->get( 'list_card_bg_color', '#ffffff' );
		$is_dark_bg = self::resolve_is_dark( $card_bg );

		$style_vars = '--efp-event-color: ' . esc_attr( $color ) . '; --efp-list-card-bg: ' . esc_attr( $card_bg ) . ';';
		if ( ! empty( $event['eventtop_text_color'] ) ) {
			$style_vars .= ' --efp-eventtop-text: ' . esc_attr( (string) $event['eventtop_text_color'] ) . ';';
		} elseif ( $is_dark_bg ) {
			$style_vars .= ' --efp-eventtop-text: #ffffff;';
		} else {
			$style_vars .= ' --efp-eventtop-text: #0f172a;';
		}

		$item_classes = array(
			'efp-event-item',
			'efp-status-' . (string) $event['status'],
			$is_dark_bg ? 'is-dark-bg' : 'is-light-bg',
		);
		if ( ! empty( $event['featured'] ) ) {
			$item_classes[] = 'is-featured';
		}
		if ( ! empty( $event['is_finished'] ) ) {
			$item_classes[] = 'is-finished';
		}

		ob_start();
		?>
		<article class="<?php echo esc_attr( implode( ' ', $item_classes ) ); ?>"
			data-event-id="<?php echo esc_attr( (string) $event['id'] ); ?>"
			data-interaction="<?php echo esc_attr( $interaction ); ?>"
			data-lang="<?php echo esc_attr( $lang ); ?>"
			style="<?php echo esc_attr( $style_vars ); ?>">

			<?php if ( '' !== $href ) : ?>
				<a class="efp-eventtop" href="<?php echo esc_url( $href ); ?>" <?php echo 'external' === $interaction ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>>
			<?php else : ?>
				<div class="efp-eventtop" role="button" tabindex="0" aria-expanded="false">
			<?php endif; ?>

				<?php
				$left_ids   = array( 'event_thumb', 'date_badge' );
				$head_ids   = array( 'title' );
				$bottom_ids = array( 'status_pill', 'time_meta', 'location_meta', 'categories' );

				// 1. Left visual cluster: Featured Thumbnail first, then White/Black Date Badge.
				echo '<div class="efp-top-left">';
				foreach ( $designer['eventtop'] as $block ) {
					if ( empty( $block['enabled'] ) || ! in_array( (string) $block['id'], $left_ids, true ) ) {
						continue;
					}
					self::render_top_block( (string) $block['id'], $event, $day_num, $mon_abbr, $year_num, $lang );
				}
				echo '</div>';

				// 2. Main content column: Title + Description on top, Organizer + Mode + Status + Time + Location + Countdown below.
				echo '<div class="efp-top-main">';
				echo '<div class="efp-top-head">';
				foreach ( $designer['eventtop'] as $block ) {
					if ( empty( $block['enabled'] ) || ! in_array( (string) $block['id'], $head_ids, true ) ) {
						continue;
					}
					self::render_top_block( (string) $block['id'], $event, $day_num, $mon_abbr, $year_num, $lang );
				}
				echo '</div>';

				echo '<div class="efp-top-bottom">';
				self::render_top_organizer_line( $event );
				echo '<div class="efp-top-bottom-meta">';
				foreach ( $designer['eventtop'] as $block ) {
					if ( empty( $block['enabled'] ) || ! in_array( (string) $block['id'], $bottom_ids, true ) ) {
						continue;
					}
					self::render_top_block( (string) $block['id'], $event, $day_num, $mon_abbr, $year_num, $lang );
				}
				do_action( 'efp_eventtop_actions', $event, $lang );
				echo '</div>';
				echo '</div>';
				echo '</div>';
				?>

				<span class="efp-eventtop-chevron" aria-hidden="true">&#8250;</span>

			<?php echo '' !== $href ? '</a>' : '</div>'; ?>

			<?php if ( 'accordion' === $interaction ) : ?>
				<div class="efp-eventcard" hidden>
					<div class="efp-eventcard-inner">
						<?php echo self::render_card_body( $event, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
			<?php endif; ?>
		</article>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render plain-text "Evento organizado por: ..." line in the bottom row of EventTop.
	 */
	private static function render_top_organizer_line( array $event ): void {
		if ( empty( $event['organizers'] ) || ! is_array( $event['organizers'] ) ) {
			return;
		}
		$org_names = array();
		foreach ( $event['organizers'] as $org ) {
			$n = trim( (string) ( $org['name'] ?? '' ) );
			if ( '' !== $n ) {
				$org_names[] = $n;
			}
		}
		$org_names = array_values( array_unique( $org_names ) );
		if ( empty( $org_names ) ) {
			return;
		}
		echo '<p class="efp-top-org-text"><strong>' . esc_html__( 'Evento organizado por:', 'eventflow-pro' ) . '</strong> ' . esc_html( implode( ', ', $org_names ) ) . '</p>';
	}

	/**
	 * Render individual EventTop block.
	 */
	private static function render_top_block( string $block_id, array $event, string $day_num, string $mon_abbr, string $year_num, string $lang ): void {
		$inst    = $event['instance'];
		$options = Plugin::instance()->options();

		switch ( $block_id ) {
			case 'event_thumb':
				$show_feat = (bool) $options->get( 'list_show_featured_image', true );
				$thumb_url = ! empty( $event['custom_thumb'] )
					? (string) $event['custom_thumb']
					: ( $show_feat && ! empty( $event['thumbnail'] ) ? (string) $event['thumbnail'] : '' );
				if ( '' !== $thumb_url ) {
					printf(
						'<div class="efp-top-thumb"><img src="%1$s" alt="%2$s" loading="lazy" /></div>',
						esc_url( $thumb_url ),
						esc_attr( (string) $event['title'] )
					);
				}
				break;

			case 'date_badge':
				?>
				<div class="efp-date-badge">
					<span class="efp-date-day"><?php echo esc_html( $day_num ); ?></span>
					<span class="efp-date-mon"><?php echo esc_html( $mon_abbr ); ?></span>
					<span class="efp-date-year"><?php echo esc_html( $year_num ); ?></span>
				</div>
				<?php
				break;

			case 'title':
				$desc_line = ! empty( $event['subtitle'] )
					? (string) $event['subtitle']
					: ( ! empty( $event['excerpt'] ) ? (string) $event['excerpt'] : '' );
				?>
				<div class="efp-top-title-group">
					<h3 class="efp-event-title"><?php echo esc_html( (string) $event['title'] ); ?></h3>
					<?php if ( '' !== $desc_line ) : ?>
						<p class="efp-event-subtitle"><?php echo esc_html( $desc_line ); ?></p>
					<?php endif; ?>
				</div>
				<?php
				break;

			case 'status_pill':
				$mode       = (string) ( $event['attendance_mode'] ?? 'in_person' );
				$mode_label = match ( $mode ) {
					'online' => Translator::t( 'virtual_event', 'Evento Virtual', $lang ),
					'hybrid' => Translator::t( 'hybrid_event', 'Híbrido', $lang ),
					default  => __( 'Presencial', 'eventflow-pro' ),
				};
				echo '<div class="efp-top-pills">';
				echo '<span class="efp-pill-badge efp-pill-mode efp-pill-mode-' . esc_attr( $mode ) . '">' . esc_html( $mode_label ) . '</span>';
				if ( ! empty( $event['is_finished'] ) ) {
					echo '<span class="efp-pill-badge efp-pill-finished">' . esc_html( Translator::t( 'status_finished', 'FINALIZADO', $lang ) ) . '</span>';
				} elseif ( ! empty( $event['is_happening_now'] ) ) {
					echo '<span class="efp-pill-badge efp-pill-status-live_now">&#9679; ' . esc_html( Translator::t( 'happening_now', 'Sucediendo ahora', $lang ) ) . '</span>';
				}
				if ( ! empty( $event['featured'] ) ) {
					echo '<span class="efp-pill-badge efp-pill-featured">' . esc_html( Translator::t( 'featured', 'Destacado', $lang ) ) . '</span>';
				}
				if ( 'scheduled' !== $event['status'] && empty( $event['is_finished'] ) ) {
					echo '<span class="efp-pill-badge efp-pill-status-' . esc_attr( (string) $event['status'] ) . '">' . esc_html( Translator::t( 'status_' . $event['status'], ucfirst( (string) $event['status'] ), $lang ) ) . '</span>';
				}
				echo '</div>';
				break;

			case 'time_meta':
				$start_t   = (string) ( $inst['start_time_ampm'] ?? $inst['start_time'] );
				$end_t     = (string) ( $inst['end_time_ampm'] ?? $inst['end_time'] );
				$time_text = 'all_day' === $inst['duration_mode']
					? Translator::t( 'all_day', 'Todo el día', $lang )
					: $start_t . ' – ' . $end_t;
				$dur_html  = ( $options->get( 'show_event_duration', true ) && ! empty( $event['duration_human'] ) )
					? ' <span class="efp-duration-pill">' . esc_html( (string) $event['duration_human'] ) . '</span>'
					: '';
				echo '<div class="efp-top-meta efp-meta-time"><span>&#128339; ' . esc_html( $time_text ) . '</span>' . $dur_html . ' <small>(' . esc_html( (string) $inst['timezone'] ) . ')</small></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;

			case 'location_meta':
				if ( 'online' === $event['attendance_mode'] ) {
					echo '<div class="efp-top-meta efp-meta-location">&#127760; ' . esc_html( Translator::t( 'virtual_event', 'Evento Virtual', $lang ) ) . '</div>';
				} elseif ( ! empty( $event['location']['name'] ) ) {
					echo '<div class="efp-top-meta efp-meta-location">&#128205; ' . esc_html( (string) $event['location']['name'] ) . '</div>';
				}
				break;

			case 'categories':
				if ( ! empty( $event['categories'] ) ) {
					$show_icons = (bool) $options->get( 'show_category_icons', true );
					echo '<div class="efp-top-cats">';
					foreach ( $event['categories'] as $cat ) {
						$icon_html = ( $show_icons && ! empty( $cat['icon'] ) )
							? '<span class="dashicons ' . esc_attr( (string) $cat['icon'] ) . ' efp-cat-icon" aria-hidden="true"></span>'
							: '';
						printf(
							'<span class="efp-cat-tag" style="--efp-cat-color:%1$s;">%2$s%3$s</span>',
							esc_attr( (string) $cat['color'] ),
							$icon_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							esc_html( (string) $cat['name'] )
						);
					}
					echo '</div>';
				}
				break;

			case 'organizer_meta':
				// Organizer logos are intentionally hidden in the event list view and shown in EventCard/Popup.
				break;
		}
	}

	/**
	 * Render individual EventCard block.
	 */
	private static function render_card_block( string $block_id, array $event, string $lang ): void {
		$inst    = $event['instance'];
		$options = Plugin::instance()->options();

		switch ( $block_id ) {
			case 'featured_image':
				if ( ! empty( $event['thumbnail'] ) ) {
					$full_img = ! empty( $event['thumbnail_full'] ) ? (string) $event['thumbnail_full'] : (string) $event['thumbnail'];
					printf(
						'<div class="efp-card-media efp-card-media-zoomable" data-efp-zoom-img="%1$s" data-zoom-alt="%3$s" role="button" tabindex="0" title="%4$s">'
						. '<img src="%2$s" alt="%3$s" loading="lazy" />'
						. '<span class="efp-img-zoom-btn" aria-hidden="true">&#128269; %4$s</span>'
						. '</div>',
						esc_url( $full_img ),
						esc_url( (string) $event['thumbnail'] ),
						esc_attr( (string) $event['title'] ),
						esc_html__( 'Ampliar imagen', 'eventflow-pro' )
					);
				}
				break;

			case 'description':
				if ( ! empty( $event['content'] ) ) {
					echo '<div class="efp-card-block efp-card-desc">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'details' ) . ' ' . esc_html__( 'Detalle del evento', 'eventflow-pro' ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<div class="efp-card-desc-body">' . wp_kses_post( (string) $event['content'] ) . '</div>';
					echo '</div>';
				}
				break;

			case 'datetime_tz':
				$show_local = (bool) $options->get( 'show_local_timezone_btn', true );
				$auto_local = (bool) $options->get( 'auto_local_timezone', true );
				$range_str  = (string) ( $inst['formatted_range'] ?? \EventFlowPro\Core\Recurrence::format_event_range( $inst ) );
				?>
				<div class="efp-card-block efp-card-datetime">
					<h4 class="efp-card-heading"><?php echo self::svg_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Fecha y Hora', 'eventflow-pro' ); ?></h4>
					<div class="efp-datetime-row">
						<?php if ( ! empty( $event['is_finished'] ) ) : ?>
							<span class="efp-pill-badge efp-pill-finished" style="margin-right:6px;"><?php echo esc_html( Translator::t( 'status_finished', 'FINALIZADO', $lang ) ); ?></span>
						<?php endif; ?>
						<strong><?php echo esc_html( $range_str ); ?></strong>
						<span class="efp-tz-tag"><?php echo esc_html( (string) $inst['timezone'] ); ?></span>
						<?php if ( $options->get( 'show_event_duration', true ) && ! empty( $event['duration_human'] ) ) : ?>
							<span class="efp-duration-pill"><?php echo esc_html( (string) $event['duration_human'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $event['checkin_time'] ) ) : ?>
							<div class="efp-checkin-time-line">
								<strong><?php esc_html_e( 'Check-in / Puertas:', 'eventflow-pro' ); ?></strong>
								<?php echo esc_html( (string) $event['checkin_time'] ); ?>
							</div>
						<?php endif; ?>
					</div>
					<?php if ( $show_local ) : ?>
						<button type="button"
							class="efp-btn efp-btn-ghost efp-local-tz-btn"
							data-start-iso="<?php echo esc_attr( (string) $inst['start_iso'] ); ?>"
							data-end-iso="<?php echo esc_attr( (string) $inst['end_iso'] ); ?>"
							data-auto-local="<?php echo $auto_local ? '1' : '0'; ?>"
							data-label="<?php echo esc_attr( Translator::t( 'your_local_time', 'Tu hora local:', $lang ) ); ?>">
							<?php echo self::svg_icon( 'globe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( Translator::t( 'view_local_time', 'Ver en mi hora local', $lang ) ); ?>
						</button>
						<div class="efp-local-tz-output" hidden></div>
					<?php endif; ?>
				</div>
				<?php
				break;

			case 'virtual_access':
				if ( in_array( $event['attendance_mode'], array( 'online', 'hybrid' ), true ) && ! empty( $event['virtual_url'] ) ) {
					$can_view = self::can_view_virtual_access( $event );
					echo '<div class="efp-card-block efp-card-virtual">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'video' ) . ' ' . esc_html( 'hybrid' === $event['attendance_mode'] ? Translator::t( 'hybrid_event', 'Evento Híbrido', $lang ) : Translator::t( 'virtual_event', 'Evento Virtual', $lang ) ) . ' (' . esc_html( strtoupper( (string) $event['virtual_platform'] ) ) . ')</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					if ( $can_view ) {
						printf(
							'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-primary">%2$s</a>',
							esc_url( (string) $event['virtual_url'] ),
							esc_html( Translator::t( 'join_virtual', 'Unirse al evento virtual', $lang ) )
						);
						if ( ! empty( $event['virtual_passcode'] ) ) {
							echo ' <span class="efp-passcode">Passcode: <code>' . esc_html( (string) $event['virtual_passcode'] ) . '</code></span>';
						}
					} else {
						echo '<p class="efp-locked-msg">' . esc_html( Translator::t( 'virtual_locked', 'Regístrate o adquiere tu entrada para acceder al enlace virtual.', $lang ) ) . '</p>';
					}
					echo '</div>';
				}
				break;

			case 'location_map':
				if ( ! empty( $event['location'] ) ) {
					$loc      = $event['location'];
					$has_geo  = '' !== (string) $loc['lat'] && '' !== (string) $loc['lng'];
					$dest_q   = $has_geo
						? rawurlencode( (string) $loc['lat'] . ',' . (string) $loc['lng'] )
						: rawurlencode( trim( (string) $loc['name'] . ' ' . (string) $loc['address'] ) );
					$waze_url = $has_geo
						? 'https://waze.com/ul?ll=' . rawurlencode( (string) $loc['lat'] . ',' . (string) $loc['lng'] ) . '&navigate=yes'
						: 'https://waze.com/ul?q=' . $dest_q . '&navigate=yes';
					$osm_dir  = $has_geo
						? 'https://www.openstreetmap.org/directions?to=' . rawurlencode( (string) $loc['lat'] . ',' . (string) $loc['lng'] )
						: 'https://www.openstreetmap.org/search?query=' . $dest_q;

					echo '<div class="efp-card-block efp-card-location">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'pin' ) . ' ' . esc_html( Translator::t( 'location_heading', 'Ubicación', $lang ) ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<p class="efp-loc-summary"><strong>' . esc_html( (string) $loc['name'] ) . '</strong>';
					if ( ! empty( $loc['address'] ) ) {
						echo '<br>' . esc_html( (string) $loc['address'] );
					}
					if ( ! empty( $loc['phone'] ) ) {
						$tel = preg_replace( '/[^0-9+]/', '', (string) $loc['phone'] );
						echo '<br><a href="tel:' . esc_attr( (string) $tel ) . '" class="efp-phone-link">' . esc_html( (string) $loc['phone'] ) . '</a>';
					}
					echo '</p>';
					if ( $has_geo ) {
						printf(
							'<div class="efp-mini-map" data-lat="%1$s" data-lng="%2$s" data-title="%3$s"></div>',
							esc_attr( (string) $loc['lat'] ),
							esc_attr( (string) $loc['lng'] ),
							esc_attr( (string) $loc['name'] )
						);
					}
					echo '<div class="efp-map-actions">';
					if ( $has_geo ) {
						printf(
							'<button type="button" class="efp-btn efp-btn-ghost efp-btn-sm efp-expand-map-btn" data-efp-expand-map data-lat="%1$s" data-lng="%2$s" data-title="%3$s">%4$s</button>',
							esc_attr( (string) $loc['lat'] ),
							esc_attr( (string) $loc['lng'] ),
							esc_attr( (string) $loc['name'] ),
							esc_html__( 'Ampliar mapa', 'eventflow-pro' )
						);
					}
					if ( '' !== $dest_q ) {
						$gm_base = 'https://www.google.com/maps/dir/?api=1&destination=' . $dest_q;
						?>
						<details class="efp-directions-box">
							<summary class="efp-btn efp-btn-primary efp-btn-sm efp-directions-trigger">
								<?php echo self::svg_icon( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php esc_html_e( 'Obtener direcciones', 'eventflow-pro' ); ?>
							</summary>
							<div class="efp-directions-modes">
								<a href="<?php echo esc_url( $gm_base ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#129517; <?php esc_html_e( 'Mejor ruta', 'eventflow-pro' ); ?></a>
								<a href="<?php echo esc_url( $gm_base . '&travelmode=driving' ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#128663; <?php esc_html_e( 'En auto', 'eventflow-pro' ); ?></a>
								<a href="<?php echo esc_url( $gm_base . '&travelmode=transit' ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#128652; <?php esc_html_e( 'Transporte público', 'eventflow-pro' ); ?></a>
								<a href="<?php echo esc_url( $gm_base . '&travelmode=walking' ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#128694; <?php esc_html_e( 'Caminando', 'eventflow-pro' ); ?></a>
								<a href="<?php echo esc_url( $gm_base . '&travelmode=bicycling' ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#128690; <?php esc_html_e( 'En bicicleta', 'eventflow-pro' ); ?></a>
								<a href="<?php echo esc_url( $waze_url ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#128664; <?php esc_html_e( 'Abrir en Waze', 'eventflow-pro' ); ?></a>
								<a href="<?php echo esc_url( $osm_dir ); ?>" target="_blank" rel="noopener noreferrer" class="efp-dir-mode">&#127758; <?php esc_html_e( 'Ruta OpenStreetMap', 'eventflow-pro' ); ?></a>
							</div>
						</details>
						<?php
					}
					echo '</div>';
					echo '</div>';
				}
				break;

			case 'organizer':
				if ( ! empty( $event['organizers'] ) ) {
					echo '<div class="efp-card-block efp-card-organizers">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'users' ) . ' ' . esc_html( Translator::t( 'organizer_heading', 'Organizado por', $lang ) ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<div class="efp-logos-grid">';
					foreach ( $event['organizers'] as $org ) {
						$logo = (string) ( $org['avatar'] ?? '' );
						$name = (string) ( $org['name'] ?? '' );
						$url  = (string) ( $org['website'] ?? '' );
						$tag  = '' !== $url ? 'a' : 'div';
						$attr = '' !== $url ? ' href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"' : '';
						echo '<' . $tag . ' class="efp-logo-tile" title="' . esc_attr( $name ) . '"' . $attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						if ( '' !== $logo ) {
							echo '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '" class="efp-brand-logo-img" loading="lazy" />';
						} else {
							echo '<span class="efp-logo-fallback">' . esc_html( $name ) . '</span>';
						}
						echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					echo '</div></div>';
				}
				break;

			case 'vendors':
				if ( ! empty( $event['vendors'] ) ) {
					echo '<div class="efp-card-block efp-card-vendors">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'award' ) . ' ' . esc_html__( 'Auspiciadores / Sponsors', 'eventflow-pro' ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<div class="efp-logos-grid">';
					foreach ( $event['vendors'] as $vendor ) {
						$logo = (string) ( $vendor['logo'] ?? '' );
						$name = (string) ( $vendor['name'] ?? '' );
						$url  = (string) ( $vendor['website'] ?? '' );
						$tag  = '' !== $url ? 'a' : 'div';
						$attr = '' !== $url ? ' href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"' : '';
						echo '<' . $tag . ' class="efp-logo-tile" title="' . esc_attr( $name ) . '"' . $attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						if ( '' !== $logo ) {
							echo '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '" class="efp-brand-logo-img" loading="lazy" />';
						} else {
							echo '<span class="efp-logo-fallback">' . esc_html( $name ) . '</span>';
						}
						echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					echo '</div></div>';
				}
				break;

			case 'event_types':
				if ( ! empty( $event['categories'] ) ) {
					echo '<div class="efp-card-block efp-card-cats">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'tag' ) . ' ' . esc_html__( 'Categorías', 'eventflow-pro' ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<div class="efp-top-cats">';
					foreach ( $event['categories'] as $cat ) {
						printf(
							'<span class="efp-cat-tag" style="--efp-cat-color:%1$s;">%2$s</span>',
							esc_attr( (string) $cat['color'] ),
							esc_html( (string) $cat['name'] )
						);
					}
					echo '</div></div>';
				}
				break;

			case 'custom_meta':
				if ( ! empty( $event['custom_meta'] ) ) {
					$now   = time();
					$start = (int) $inst['start_ts'];
					$end   = (int) $inst['end_ts'];
					$items = array();

					foreach ( $event['custom_meta'] as $cm ) {
						$vis     = (string) ( $cm['visibility'] ?? 'always' );
						$visible = match ( $vis ) {
							'before_event' => $now < $start,
							'during_event' => $now >= $start && $now <= $end,
							'after_event'  => $now > $end,
							'logged_in'    => is_user_logged_in(),
							default        => true,
						};
						if ( $visible ) {
							$items[] = $cm;
						}
					}

					if ( ! empty( $items ) ) {
						echo '<div class="efp-card-block efp-card-custom-meta">';
						echo '<h4 class="efp-card-heading">' . self::svg_icon( 'info' ) . ' ' . esc_html__( 'Información adicional', 'eventflow-pro' ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						foreach ( $items as $cm ) {
							echo '<div class="efp-cm-row"><strong>' . esc_html( (string) $cm['label'] ) . ':</strong> ';
							if ( 'file' === $cm['type'] ) {
								echo '<a href="' . esc_url( (string) $cm['value'] ) . '" target="_blank" rel="noopener noreferrer" download class="efp-btn efp-btn-outline efp-btn-sm">' . esc_html__( 'Descargar archivo', 'eventflow-pro' ) . '</a>';
							} elseif ( 'link' === $cm['type'] ) {
								echo '<a href="' . esc_url( (string) $cm['value'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $cm['value'] ) . '</a>';
							} else {
								echo esc_html( (string) $cm['value'] );
							}
							echo '</div>';
						}
						echo '</div>';
					}
				}
				break;

			case 'highlights_health':
				if ( ! empty( $event['highlights'] ) || ! empty( $event['health_notes'] ) ) {
					$highlight_labels = array(
						'wheelchair'  => __( 'Acceso para silla de ruedas', 'eventflow-pro' ),
						'wifi'        => __( 'Wi-Fi gratuito', 'eventflow-pro' ),
						'parking'     => __( 'Estacionamiento disponible', 'eventflow-pro' ),
						'certificate' => __( 'Incluye certificado', 'eventflow-pro' ),
						'livestream'  => __( 'Transmisión en vivo', 'eventflow-pro' ),
						'family'      => __( 'Apto para familias', 'eventflow-pro' ),
						'mask_opt'    => __( 'Protocolo sanitario activo', 'eventflow-pro' ),
						'catering'    => __( 'Coffee break / Refrigerio', 'eventflow-pro' ),
					);
					echo '<div class="efp-card-block efp-card-highlights">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'check' ) . ' ' . esc_html__( 'Características y Protocolos', 'eventflow-pro' ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					if ( ! empty( $event['highlights'] ) ) {
						echo '<div class="efp-highlight-chips">';
						foreach ( $event['highlights'] as $h ) {
							$h_key = sanitize_key( (string) $h );
							$h_txt = $highlight_labels[ $h_key ] ?? ucfirst( str_replace( '_', ' ', (string) $h ) );
							echo '<span class="efp-highlight-chip">&#10003; ' . esc_html( $h_txt ) . '</span>';
						}
						echo '</div>';
					}
					if ( ! empty( $event['health_notes'] ) ) {
						echo '<p class="efp-health-note">' . esc_html( (string) $event['health_notes'] ) . '</p>';
					}
					echo '</div>';
				}
				break;

			case 'faqs':
				if ( ! empty( $event['faqs'] ) ) {
					echo '<div class="efp-card-block efp-card-faqs">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'help' ) . ' ' . esc_html( Translator::t( 'faqs_heading', 'Preguntas frecuentes', $lang ) ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					foreach ( $event['faqs'] as $faq ) {
						echo '<details class="efp-faq-item"><summary>' . esc_html( (string) $faq['q'] ) . '</summary><p>' . esc_html( (string) $faq['a'] ) . '</p></details>';
					}
					echo '</div>';
				}
				break;

			case 'calendar_export':
				echo '<div class="efp-card-block efp-card-exports">';
				echo '<h4 class="efp-card-heading">' . self::svg_icon( 'download' ) . ' ' . esc_html__( 'Guardar en tu calendario', 'eventflow-pro' ) . '</h4>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<div class="efp-export-buttons">';
				if ( ! empty( $event['gcal_url'] ) ) {
					printf(
						'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="efp-btn efp-btn-outline">%2$s</a>',
						esc_url( (string) $event['gcal_url'] ),
						esc_html( Translator::t( 'add_google_calendar', 'Añadir a Google Calendar', $lang ) )
					);
				}
				if ( ! empty( $event['ics_url'] ) ) {
					printf(
						'<a href="%1$s" class="efp-btn efp-btn-outline">%2$s</a>',
						esc_url( (string) $event['ics_url'] ),
						esc_html( Translator::t( 'download_ics', 'Descargar ICS', $lang ) )
					);
				}
				echo '</div></div>';
				break;

			case 'related_events':
				if ( ! empty( $event['related_ids'] ) ) {
					echo '<div class="efp-card-block efp-card-related">';
					echo '<h4 class="efp-card-heading">' . self::svg_icon( 'link' ) . ' ' . esc_html( Translator::t( 'related_heading', 'Eventos relacionados', $lang ) ) . '</h4><ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					foreach ( $event['related_ids'] as $rid ) {
						$rpost = get_post( (int) $rid );
						if ( $rpost && 'publish' === $rpost->post_status ) {
							echo '<li><a href="' . esc_url( (string) get_permalink( $rpost->ID ) ) . '">' . esc_html( get_the_title( $rpost->ID ) ) . '</a></li>';
						}
					}
					echo '</ul></div>';
				}
				break;

			default:
				/**
				 * Dynamic hook for modular EventCard blocks:
				 * - efp_eventcard_block_speakers_schedule
				 * - efp_eventcard_block_tickets_rsvp
				 * - efp_eventcard_block_gallery
				 */
				do_action( 'efp_eventcard_block_' . $block_id, $event, $lang );
				break;
		}
	}

	/**
	 * Return crisp inline SVG icon for EventCard & Popup section headings.
	 */
	private static function svg_icon( string $name ): string {
		$icons = array(
			'details'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
			'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
			'globe'    => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
			'video'    => '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>',
			'pin'      => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
			'users'    => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'award'    => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
			'tag'      => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
			'info'     => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
			'check'    => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
			'help'     => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
			'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
			'link'     => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
		);

		$path = $icons[ $name ] ?? $icons['info'];
		return '<span class="efp-sec-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg></span>';
	}

	/**
	 * Evaluate access control for virtual meeting links.
	 */
	private static function can_view_virtual_access( array $event ): bool {
		$policy = (string) ( $event['virtual_access'] ?? 'public' );
		if ( 'public' === $policy ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( 'registered' === $policy || current_user_can( 'edit_posts' ) ) {
			return true;
		}

		// ticket_or_rsvp: check custom tables for active ticket or confirmed RSVP.
		global $wpdb;
		$user_id  = get_current_user_id();
		$event_id = (int) $event['id'];
		$t_table  = \EventFlowPro\Core\Schema::table( 'tickets' );
		$r_table  = \EventFlowPro\Core\Schema::table( 'rsvps' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_ticket = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM `{$t_table}` WHERE event_id = %d AND user_id = %d AND status = 'active'", $event_id, $user_id )
		);
		if ( $has_ticket > 0 ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_rsvp = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM `{$r_table}` WHERE event_id = %d AND user_id = %d AND rsvp_status = 'yes'", $event_id, $user_id )
		);

		return $has_rsvp > 0;
	}
}
