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
		$designer = self::get_designer_layout();
		ob_start();
		foreach ( $designer['eventcard'] as $block ) {
			if ( empty( $block['enabled'] ) ) {
				continue;
			}
			self::render_card_block( (string) $block['id'], $event, $lang );
		}
		return (string) ob_get_clean();
	}

	/**
	 * Retrieve saved EventTop/EventCard designer layout merged with defaults.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function get_designer_layout(): array {
		$stored   = get_option( Options::DESIGNER_OPTION, array() );
		$defaults = Options::default_designer();

		return array(
			'eventtop'  => ! empty( $stored['eventtop'] ) && is_array( $stored['eventtop'] ) ? $stored['eventtop'] : $defaults['eventtop'],
			'eventcard' => ! empty( $stored['eventcard'] ) && is_array( $stored['eventcard'] ) ? $stored['eventcard'] : $defaults['eventcard'],
		);
	}

	/**
	 * Determine if a hex color is dark using YIQ luminance to auto-switch text contrast.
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

		return $yiq < 145;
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

		$use_ev_bg  = (bool) $opts->get( 'list_bg_use_event_color', false );
		$card_bg    = $use_ev_bg ? $color : (string) $opts->get( 'list_card_bg_color', '#ffffff' );
		$is_dark_bg = self::is_dark_color( $card_bg );

		$style_vars = '--efp-event-color: ' . esc_attr( $color ) . '; --efp-list-card-bg: ' . esc_attr( $card_bg ) . ';';
		if ( ! empty( $event['eventtop_text_color'] ) ) {
			$style_vars .= ' --efp-eventtop-text: ' . esc_attr( (string) $event['eventtop_text_color'] ) . ';';
		} elseif ( $is_dark_bg ) {
			$style_vars .= ' --efp-eventtop-text: #ffffff;';
		}

		$item_classes = array(
			'efp-event-item',
			'efp-status-' . (string) $event['status'],
		);
		if ( ! empty( $event['featured'] ) ) {
			$item_classes[] = 'is-featured';
		}
		if ( ! empty( $event['is_finished'] ) ) {
			$item_classes[] = 'is-finished';
		}
		if ( $is_dark_bg ) {
			$item_classes[] = 'is-dark-bg';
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
				foreach ( $designer['eventtop'] as $block ) {
					if ( empty( $block['enabled'] ) ) {
						continue;
					}
					self::render_top_block( (string) $block['id'], $event, $day_num, $mon_abbr, $year_num, $lang );
				}
				do_action( 'efp_eventtop_actions', $event, $lang );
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
	 * Render individual EventTop block.
	 */
	private static function render_top_block( string $block_id, array $event, string $day_num, string $mon_abbr, string $year_num, string $lang ): void {
		$inst    = $event['instance'];
		$options = Plugin::instance()->options();

		switch ( $block_id ) {
			case 'date_badge':
				?>
				<div class="efp-date-badge">
					<span class="efp-date-day"><?php echo esc_html( $day_num ); ?></span>
					<span class="efp-date-mon"><?php echo esc_html( $mon_abbr ); ?></span>
					<span class="efp-date-year"><?php echo esc_html( $year_num ); ?></span>
				</div>
				<?php
				break;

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

			case 'title':
				?>
				<div class="efp-top-title-group">
					<h3 class="efp-event-title"><?php echo esc_html( (string) $event['title'] ); ?></h3>
					<?php if ( ! empty( $event['subtitle'] ) ) : ?>
						<p class="efp-event-subtitle"><?php echo esc_html( (string) $event['subtitle'] ); ?></p>
					<?php endif; ?>
				</div>
				<?php
				break;

			case 'status_pill':
				$has_pills = ! empty( $event['is_finished'] ) || ! empty( $event['is_happening_now'] ) || 'scheduled' !== $event['status'] || ! empty( $event['featured'] );
				if ( $has_pills ) {
					echo '<div class="efp-top-pills">';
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
				}
				break;

			case 'time_meta':
				$time_text = 'all_day' === $inst['duration_mode']
					? Translator::t( 'all_day', 'Todo el día', $lang )
					: $inst['start_time'] . ' – ' . $inst['end_time'];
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
				if ( ! empty( $event['organizers'] ) ) {
					echo '<div class="efp-top-meta efp-meta-org efp-top-logos">';
					foreach ( array_slice( $event['organizers'], 0, 3 ) as $org ) {
						if ( ! empty( $org['avatar'] ) ) {
							echo '<img src="' . esc_url( (string) $org['avatar'] ) . '" alt="' . esc_attr( (string) $org['name'] ) . '" title="' . esc_attr( (string) $org['name'] ) . '" class="efp-top-mini-logo" loading="lazy" />';
						}
					}
					echo '</div>';
				}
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
					printf(
						'<div class="efp-card-media"><img src="%1$s" alt="%2$s" loading="lazy" /></div>',
						esc_url( (string) $event['thumbnail'] ),
						esc_attr( (string) $event['title'] )
					);
				}
				break;

			case 'description':
				if ( ! empty( $event['content'] ) ) {
					echo '<div class="efp-card-block efp-card-desc">' . wp_kses_post( (string) $event['content'] ) . '</div>';
				}
				break;

			case 'datetime_tz':
				$show_local = (bool) $options->get( 'show_local_timezone_btn', true );
				$auto_local = (bool) $options->get( 'auto_local_timezone', true );
				$start_dmy  = (string) ( $inst['start_date_dmy'] ?? $inst['start_date'] );
				$end_dmy    = (string) ( $inst['end_date_dmy'] ?? $inst['end_date'] );
				?>
				<div class="efp-card-block efp-card-datetime">
					<div>
						<?php if ( ! empty( $event['is_finished'] ) ) : ?>
							<span class="efp-pill-badge efp-pill-finished" style="margin-right:6px;"><?php echo esc_html( Translator::t( 'status_finished', 'FINALIZADO', $lang ) ); ?></span>
						<?php endif; ?>
						<strong><?php echo esc_html( $start_dmy . ' ' . $inst['start_time'] ); ?></strong>
						&rarr;
						<strong><?php echo esc_html( $end_dmy . ' ' . $inst['end_time'] ); ?></strong>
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
							&#127757; <?php echo esc_html( Translator::t( 'view_local_time', 'Ver en mi hora local', $lang ) ); ?>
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
					echo '<h4>&#127909; ' . esc_html( 'hybrid' === $event['attendance_mode'] ? Translator::t( 'hybrid_event', 'Evento Híbrido', $lang ) : Translator::t( 'virtual_event', 'Evento Virtual', $lang ) ) . ' (' . esc_html( strtoupper( (string) $event['virtual_platform'] ) ) . ')</h4>';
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
					$loc = $event['location'];
					echo '<div class="efp-card-block efp-card-location">';
					echo '<h4>&#128205; ' . esc_html( Translator::t( 'location_heading', 'Ubicación', $lang ) ) . '</h4>';
					echo '<p><strong>' . esc_html( (string) $loc['name'] ) . '</strong>';
					if ( ! empty( $loc['address'] ) ) {
						echo '<br>' . esc_html( (string) $loc['address'] );
					}
					if ( ! empty( $loc['phone'] ) ) {
						$tel = preg_replace( '/[^0-9+]/', '', (string) $loc['phone'] );
						echo '<br>&#128222; <a href="tel:' . esc_attr( (string) $tel ) . '" class="efp-phone-link">' . esc_html( (string) $loc['phone'] ) . '</a>';
					}
					echo '</p>';
					if ( '' !== $loc['lat'] && '' !== $loc['lng'] ) {
						printf(
							'<div class="efp-mini-map" data-lat="%1$s" data-lng="%2$s" data-title="%3$s"></div>'
							. '<button type="button" class="efp-btn efp-btn-ghost efp-btn-sm efp-expand-map-btn" data-efp-expand-map data-lat="%1$s" data-lng="%2$s" data-title="%3$s" style="margin-top:8px;">&#9974; %4$s</button>',
							esc_attr( (string) $loc['lat'] ),
							esc_attr( (string) $loc['lng'] ),
							esc_attr( (string) $loc['name'] ),
							esc_html__( 'Ampliar mapa en pantalla completa', 'eventflow-pro' )
						);
					}
					echo '</div>';
				}
				break;

			case 'organizer':
				if ( ! empty( $event['organizers'] ) ) {
					echo '<div class="efp-card-block efp-card-organizers">';
					echo '<h4>' . esc_html( Translator::t( 'organizer_heading', 'Organizado por', $lang ) ) . '</h4>';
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
					echo '<h4>&#127978; ' . esc_html__( 'Sponsors / Auspiciadores', 'eventflow-pro' ) . '</h4>';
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
					echo '<div class="efp-card-block efp-card-cats"><div class="efp-top-cats">';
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
						foreach ( $items as $cm ) {
							echo '<div class="efp-cm-row"><strong>' . esc_html( (string) $cm['label'] ) . ':</strong> ';
							if ( 'file' === $cm['type'] ) {
								echo '<a href="' . esc_url( (string) $cm['value'] ) . '" target="_blank" rel="noopener noreferrer" download class="efp-btn efp-btn-outline efp-btn-sm">&#128206; ' . esc_html__( 'Descargar archivo', 'eventflow-pro' ) . '</a>';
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
					echo '<div class="efp-card-block efp-card-highlights">';
					if ( ! empty( $event['highlights'] ) ) {
						echo '<div class="efp-highlight-chips">';
						foreach ( $event['highlights'] as $h ) {
							echo '<span class="efp-highlight-chip">&#10003; ' . esc_html( ucfirst( str_replace( '_', ' ', (string) $h ) ) ) . '</span>';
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
					echo '<h4>' . esc_html( Translator::t( 'faqs_heading', 'Preguntas frecuentes', $lang ) ) . '</h4>';
					foreach ( $event['faqs'] as $faq ) {
						echo '<details class="efp-faq-item"><summary>' . esc_html( (string) $faq['q'] ) . '</summary><p>' . esc_html( (string) $faq['a'] ) . '</p></details>';
					}
					echo '</div>';
				}
				break;

			case 'calendar_export':
				echo '<div class="efp-card-block efp-card-exports">';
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
				echo '</div>';
				break;

			case 'related_events':
				if ( ! empty( $event['related_ids'] ) ) {
					echo '<div class="efp-card-block efp-card-related">';
					echo '<h4>' . esc_html( Translator::t( 'related_heading', 'Eventos relacionados', $lang ) ) . '</h4><ul>';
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
