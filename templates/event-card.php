<?php
/**
 * Default overrideable Event Card template.
 *
 * Theme authors can override this file by copying it to:
 * your-theme/eventflow-pro/event-card.php
 *
 * Available variables:
 * @var array<string, mixed> $event
 * @var array<string, mixed> $designer
 * @var string               $interaction
 * @var string               $lang
 *
 * @package EventFlowPro
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo \EventFlowPro\Frontend\CardRenderer::render_default_markup( $event, $designer, $interaction, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
