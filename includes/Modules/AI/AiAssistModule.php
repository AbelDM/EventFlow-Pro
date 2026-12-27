<?php
/**
 * Multi-Provider AI Assist, AI Translator & Usage Log Module (EventON 5.1.3 parity).
 *
 * Supports multiple AI providers (OpenAI, Google Gemini, Anthropic Claude,
 * Groq, OpenRouter, Custom/Ollama), keeps API keys hidden from HTML output,
 * logs AI usage for admin inspection, and powers 1-click AI translation in
 * EventFlow Pro > Traductor.
 *
 * @package EventFlowPro\Modules\AI
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\AI;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;
use EventFlowPro\Core\Translator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AiAssistModule extends AbstractModule {

	public const USAGE_LOG_OPTION = 'efp_ai_usage_log';
	public const PROVIDERS_OPTION = 'efp_ai_providers';

	public function get_id(): string {
		return 'ai_assist';
	}

	public function get_name(): string {
		return __( 'AI Assist Multi-API & Traductor IA', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Soporte Multi-AI (OpenAI, Gemini, Claude, Groq, OpenRouter), traductor IA y registro de uso.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ai';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'wp_ajax_efp_ai_generate', array( $this, 'ajax_generate' ) );
		add_action( 'wp_ajax_efp_ai_translate_slot', array( $this, 'ajax_translate_slot' ) );
	}

	/**
	 * Supported AI provider presets.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_provider_catalog(): array {
		return array(
			'openai'     => array(
				'label'    => 'OpenAI',
				'endpoint' => 'https://api.openai.com/v1/chat/completions',
				'model'    => 'gpt-4o-mini',
				'protocol' => 'openai',
			),
			'gemini'     => array(
				'label'    => 'Google Gemini',
				'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
				'model'    => 'gemini-2.5-flash',
				'protocol' => 'openai',
			),
			'anthropic'  => array(
				'label'    => 'Anthropic Claude',
				'endpoint' => 'https://api.anthropic.com/v1/messages',
				'model'    => 'claude-3-5-haiku-latest',
				'protocol' => 'anthropic',
			),
			'groq'       => array(
				'label'    => 'Groq (Capa Gratuita)',
				'endpoint' => 'https://api.groq.com/openai/v1/chat/completions',
				'model'    => 'llama-3.3-70b-versatile',
				'protocol' => 'openai',
			),
			'openrouter' => array(
				'label'    => 'OpenRouter',
				'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
				'model'    => 'meta-llama/llama-3.3-70b-instruct:free',
				'protocol' => 'openai',
			),
			'custom'     => array(
				'label'    => 'Custom / Ollama (OpenAI-compatible)',
				'endpoint' => 'http://localhost:11434/v1/chat/completions',
				'model'    => 'llama3.2',
				'protocol' => 'openai',
			),
		);
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_ai_assist_box',
			__( 'EventFlow Pro — AI Assist Multi-API', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'high'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		$catalog  = self::get_provider_catalog();
		$active   = (string) get_option( 'efp_ai_active_provider', 'openai' );
		$stored   = get_option( self::PROVIDERS_OPTION, array() );
		$has_key  = is_array( $stored ) && ! empty( $stored[ $active ]['api_key'] );
		$model    = is_array( $stored ) && ! empty( $stored[ $active ]['model'] )
			? (string) $stored[ $active ]['model']
			: ( $catalog[ $active ]['model'] ?? 'gpt-4o-mini' );
		?>
		<div id="efp-ai-assist-panel">
			<p>
				<label for="efp_ai_provider"><strong><?php esc_html_e( 'Proveedor IA:', 'eventflow-pro' ); ?></strong></label>
				<select id="efp_ai_provider" style="width:100%;">
					<?php foreach ( $catalog as $slug => $cfg ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $active, $slug ); ?>><?php echo esc_html( $cfg['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="efp_ai_topic"><strong><?php esc_html_e( 'Tema o notas clave del evento:', 'eventflow-pro' ); ?></strong></label>
				<textarea id="efp_ai_topic" rows="3" style="width:100%;" placeholder="Ej. Taller práctico de WordPress y SEO en Lima..."></textarea>
			</p>
			<p>
				<label for="efp_ai_task"><?php esc_html_e( '¿Qué deseas generar?', 'eventflow-pro' ); ?></label>
				<select id="efp_ai_task" style="width:100%;">
					<option value="titles"><?php esc_html_e( '5 ideas de títulos y subtítulos', 'eventflow-pro' ); ?></option>
					<option value="description"><?php esc_html_e( 'Descripción profesional completa', 'eventflow-pro' ); ?></option>
					<option value="social"><?php esc_html_e( 'Copy para Instagram, LinkedIn y WhatsApp', 'eventflow-pro' ); ?></option>
					<option value="faqs"><?php esc_html_e( '5 Preguntas Frecuentes (FAQs) sugeridas', 'eventflow-pro' ); ?></option>
				</select>
			</p>
			<details style="margin-bottom:10px;">
				<summary style="cursor:pointer;font-size:12px;"><?php esc_html_e( 'Credenciales del proveedor (ocultas en HTML)', 'eventflow-pro' ); ?></summary>
				<p style="margin-top:8px;">
					<label style="font-size:11px;"><?php esc_html_e( 'Modelo', 'eventflow-pro' ); ?></label>
					<input type="text" id="efp_ai_model" value="<?php echo esc_attr( $model ); ?>" style="width:100%;" />
				</p>
				<p>
					<label style="font-size:11px;"><?php esc_html_e( 'API Key (dejar vacío para mantener clave guardada)', 'eventflow-pro' ); ?></label>
					<input type="password" id="efp_ai_key" value="" placeholder="<?php echo $has_key ? '•••••••• (guardada en servidor)' : 'sk-... / AIza... / gsk_...'; ?>" style="width:100%;" autocomplete="new-password" />
				</p>
			</details>
			<button type="button" class="button button-primary" id="efp-ai-run" style="width:100%;"><?php esc_html_e( 'Generar con IA', 'eventflow-pro' ); ?></button>
			<textarea id="efp-ai-output" rows="6" style="width:100%;margin-top:10px;display:none;" readonly></textarea>
		</div>
		<script>
		(function(){
			const btn = document.getElementById('efp-ai-run');
			const out = document.getElementById('efp-ai-output');
			if(!btn || !out) return;
			btn.addEventListener('click', async () => {
				btn.disabled = true;
				out.style.display = 'block';
				out.value = 'Generando contenido con IA...';
				const body = new URLSearchParams({
					action: 'efp_ai_generate',
					nonce: window.efpAdmin.nonce,
					provider: document.getElementById('efp_ai_provider').value,
					topic: document.getElementById('efp_ai_topic').value,
					task: document.getElementById('efp_ai_task').value,
					model: document.getElementById('efp_ai_model').value,
					api_key: document.getElementById('efp_ai_key').value
				});
				try {
					const res = await fetch(window.efpAdmin.ajaxUrl, { method: 'POST', body });
					const json = await res.json();
					out.value = (json.data && (json.data.text || json.data.message)) || 'Error';
				} catch(e) {
					out.value = 'Error al conectar con la API.';
				} finally {
					btn.disabled = false;
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Execute an AI completion against any configured provider and log usage.
	 *
	 * @return array{ok: bool, text?: string, error?: string, provider: string, model: string}
	 */
	public static function call_provider( string $provider, string $system_prompt, string $user_prompt, string $task = 'generate', string $override_model = '', string $override_key = '' ): array {
		$catalog = self::get_provider_catalog();
		if ( ! isset( $catalog[ $provider ] ) ) {
			$provider = 'openai';
		}

		$stored = get_option( self::PROVIDERS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$p_cfg    = is_array( $stored[ $provider ] ?? null ) ? $stored[ $provider ] : array();
		$endpoint = ! empty( $p_cfg['endpoint'] ) ? (string) $p_cfg['endpoint'] : $catalog[ $provider ]['endpoint'];
		$model    = '' !== $override_model ? $override_model : ( ! empty( $p_cfg['model'] ) ? (string) $p_cfg['model'] : $catalog[ $provider ]['model'] );
		$api_key  = '' !== $override_key ? $override_key : (string) ( $p_cfg['api_key'] ?? get_option( 'efp_ai_api_key', '' ) );

		// Persist updated provider credentials securely when supplied.
		if ( '' !== $override_key || '' !== $override_model ) {
			$stored[ $provider ] = array(
				'endpoint' => $endpoint,
				'model'    => $model,
				'api_key'  => $api_key,
			);
			update_option( self::PROVIDERS_OPTION, $stored, false );
			update_option( 'efp_ai_active_provider', $provider, false );
		}

		if ( '' === $api_key && 'custom' !== $provider ) {
			return array(
				'ok'       => false,
				'error'    => __( 'Configura una API Key válida para este proveedor de IA.', 'eventflow-pro' ),
				'provider' => $provider,
				'model'    => $model,
			);
		}

		$protocol = $catalog[ $provider ]['protocol'];

		if ( 'anthropic' === $protocol ) {
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 35,
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $api_key,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $model,
							'max_tokens' => 1024,
							'system'     => $system_prompt,
							'messages'   => array(
								array( 'role' => 'user', 'content' => $user_prompt ),
							),
						)
					),
				)
			);
		} else {
			$headers = array( 'Content-Type' => 'application/json' );
			if ( '' !== $api_key ) {
				$headers['Authorization'] = 'Bearer ' . $api_key;
			}
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 35,
					'headers' => $headers,
					'body'    => wp_json_encode(
						array(
							'model'    => $model,
							'messages' => array(
								array( 'role' => 'system', 'content' => $system_prompt ),
								array( 'role' => 'user', 'content' => $user_prompt ),
							),
						)
					),
				)
			);
		}

		if ( is_wp_error( $response ) ) {
			self::log_usage( $provider, $model, $task, strlen( $user_prompt ), 0, 'error: ' . $response->get_error_message() );
			return array( 'ok' => false, 'error' => $response->get_error_message(), 'provider' => $provider, 'model' => $model );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$text = 'anthropic' === $protocol
			? (string) ( $body['content'][0]['text'] ?? '' )
			: (string) ( $body['choices'][0]['message']['content'] ?? '' );

		if ( '' === $text ) {
			$err_msg = (string) ( $body['error']['message'] ?? __( 'La API no devolvió contenido. Verifica tu API Key y modelo.', 'eventflow-pro' ) );
			self::log_usage( $provider, $model, $task, strlen( $user_prompt ), 0, 'error' );
			return array( 'ok' => false, 'error' => $err_msg, 'provider' => $provider, 'model' => $model );
		}

		self::log_usage( $provider, $model, $task, strlen( $user_prompt ), strlen( $text ), 'ok' );

		return array(
			'ok'       => true,
			'text'     => $text,
			'provider' => $provider,
			'model'    => $model,
		);
	}

	/**
	 * Record AI usage metrics for admin transparency (EventON 5.1.3).
	 */
	public static function log_usage( string $provider, string $model, string $task, int $in_chars, int $out_chars, string $status ): void {
		$log = get_option( self::USAGE_LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift(
			$log,
			array(
				'time'      => current_time( 'mysql' ),
				'user_id'   => get_current_user_id(),
				'provider'  => sanitize_key( $provider ),
				'model'     => sanitize_text_field( $model ),
				'task'      => sanitize_key( $task ),
				'in_chars'  => $in_chars,
				'out_chars' => $out_chars,
				'status'    => sanitize_text_field( $status ),
			)
		);

		update_option( self::USAGE_LOG_OPTION, array_slice( $log, 0, 50 ), false );
	}

	public function ajax_generate(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'eventflow-pro' ) ), 403 );
		}

		$provider = sanitize_key( wp_unslash( (string) ( $_POST['provider'] ?? 'openai' ) ) );
		$topic    = sanitize_textarea_field( wp_unslash( (string) ( $_POST['topic'] ?? '' ) ) );
		$task     = sanitize_key( wp_unslash( (string) ( $_POST['task'] ?? 'description' ) ) );
		$model    = sanitize_text_field( wp_unslash( (string) ( $_POST['model'] ?? '' ) ) );
		$api_key  = sanitize_text_field( wp_unslash( (string) ( $_POST['api_key'] ?? '' ) ) );

		if ( '' === $topic ) {
			wp_send_json_error( array( 'message' => __( 'Escribe el tema o notas del evento.', 'eventflow-pro' ) ), 400 );
		}

		$instruction = match ( $task ) {
			'titles' => 'Propón 5 títulos llamativos con subtítulo para este evento en español.',
			'social' => 'Redacta 3 publicaciones promocionales breves (Instagram, LinkedIn y WhatsApp) con llamado a la acción en español.',
			'faqs'   => 'Redacta 5 preguntas frecuentes (FAQs) con respuestas claras para asistentes de este evento en español.',
			default  => 'Redacta una descripción profesional, clara y persuasiva para la página del evento en español.',
		};

		$res = self::call_provider(
			$provider,
			'Eres un copywriter senior especializado en eventos.',
			$instruction . "\n\nContexto: " . $topic,
			$task,
			$model,
			$api_key
		);

		if ( ! $res['ok'] ) {
			wp_send_json_error( array( 'message' => $res['error'] ?? __( 'Error de IA.', 'eventflow-pro' ) ), 502 );
		}

		wp_send_json_success( array( 'text' => $res['text'] ) );
	}

	/**
	 * 1-Click AI Translation for EventFlow Pro Translator slots (EventON 5.1).
	 */
	public function ajax_translate_slot(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'eventflow-pro' ) ), 403 );
		}

		$slot        = sanitize_text_field( wp_unslash( (string) ( $_POST['slot'] ?? 'L2' ) ) );
		$target_lang = sanitize_text_field( wp_unslash( (string) ( $_POST['target_lang'] ?? 'English' ) ) );
		$provider    = (string) get_option( 'efp_ai_active_provider', 'openai' );
		$defaults    = Translator::default_strings();

		$prompt = sprintf(
			"Translate the values of this JSON object into %s. Return ONLY valid JSON with the exact same keys and no markdown fences:\n%s",
			$target_lang,
			wp_json_encode( $defaults, JSON_UNESCAPED_UNICODE )
		);

		$res = self::call_provider( $provider, 'You are a precise UI localization translator.', $prompt, 'translate_' . $slot );
		if ( ! $res['ok'] ) {
			wp_send_json_error( array( 'message' => $res['error'] ?? __( 'No se pudo traducir con IA.', 'eventflow-pro' ) ), 502 );
		}

		$raw     = trim( preg_replace( '/^```json|```$/m', '', (string) $res['text'] ) ?: '' );
		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'La IA no devolvió un JSON válido. Intenta nuevamente.', 'eventflow-pro' ) ), 502 );
		}

		Translator::save_slot( $slot, $decoded );

		wp_send_json_success(
			array(
				'strings' => Translator::get_slot( $slot ),
				'message' => sprintf(
					/* translators: 1: Language slot, 2: Target language name. */
					__( 'Traducciones de %1$s generadas con IA al idioma %2$s.', 'eventflow-pro' ),
					$slot,
					$target_lang
				),
			)
		);
	}
}
