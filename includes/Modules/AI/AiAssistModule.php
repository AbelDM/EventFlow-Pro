<?php
/**
 * AI Assist Module for EventFlow Pro.
 *
 * Optional AI copywriter integrated into the efp_event editor to generate
 * engaging titles, subtitles, full descriptions, and social media posts
 * using OpenAI or any OpenAI-compatible free/self-hosted API (Groq, OpenRouter, Ollama).
 *
 * @package EventFlowPro\Modules\AI
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\AI;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AiAssistModule extends AbstractModule {

	public function get_id(): string {
		return 'ai_assist';
	}

	public function get_name(): string {
		return __( 'AI Assist (Redacción IA)', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Genera títulos, descripciones y copy social con OpenAI o APIs compatibles gratuitas.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ai';
	}

	public function boot(): void {
		add_action( 'add_meta_boxes_' . PostTypes::CPT, array( $this, 'add_metabox' ) );
		add_action( 'wp_ajax_efp_ai_generate', array( $this, 'ajax_generate' ) );
	}

	public function add_metabox(): void {
		add_meta_box(
			'efp_ai_assist_box',
			__( 'EventFlow Pro — AI Assist (Redacción Inteligente)', 'eventflow-pro' ),
			array( $this, 'render_metabox' ),
			PostTypes::CPT,
			'side',
			'high'
		);
	}

	public function render_metabox( \WP_Post $post ): void {
		$endpoint = (string) get_option( 'efp_ai_endpoint', 'https://api.openai.com/v1/chat/completions' );
		$model    = (string) get_option( 'efp_ai_model', 'gpt-4o-mini' );
		?>
		<div id="efp-ai-assist-panel">
			<p>
				<label for="efp_ai_topic"><strong><?php esc_html_e( 'Tema o notas clave del evento:', 'eventflow-pro' ); ?></strong></label>
				<textarea id="efp_ai_topic" rows="3" style="width:100%;" placeholder="Ej. Taller práctico de WordPress y SEO para emprendedores en Lima..."></textarea>
			</p>
			<p>
				<label for="efp_ai_task"><?php esc_html_e( '¿Qué deseas generar?', 'eventflow-pro' ); ?></label>
				<select id="efp_ai_task" style="width:100%;">
					<option value="titles"><?php esc_html_e( '5 ideas de títulos y subtítulos', 'eventflow-pro' ); ?></option>
					<option value="description"><?php esc_html_e( 'Descripción profesional completa', 'eventflow-pro' ); ?></option>
					<option value="social"><?php esc_html_e( 'Copy para Instagram, LinkedIn y WhatsApp', 'eventflow-pro' ); ?></option>
				</select>
			</p>
			<details style="margin-bottom:10px;">
				<summary style="cursor:pointer;font-size:12px;"><?php esc_html_e( 'Configurar API (OpenAI / Groq / OpenRouter)', 'eventflow-pro' ); ?></summary>
				<p style="margin-top:8px;">
					<label style="font-size:11px;">Endpoint URL</label>
					<input type="url" id="efp_ai_endpoint" value="<?php echo esc_attr( $endpoint ); ?>" style="width:100%;" />
				</p>
				<p>
					<label style="font-size:11px;">Modelo</label>
					<input type="text" id="efp_ai_model" value="<?php echo esc_attr( $model ); ?>" style="width:100%;" />
				</p>
				<p>
					<label style="font-size:11px;">API Key (guardada en servidor)</label>
					<input type="password" id="efp_ai_key" placeholder="sk-... o gsk_..." style="width:100%;" autocomplete="new-password" />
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
					topic: document.getElementById('efp_ai_topic').value,
					task: document.getElementById('efp_ai_task').value,
					endpoint: document.getElementById('efp_ai_endpoint').value,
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

	public function ajax_generate(): void {
		check_ajax_referer( 'efp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'eventflow-pro' ) ), 403 );
		}

		$topic    = sanitize_textarea_field( wp_unslash( (string) ( $_POST['topic'] ?? '' ) ) );
		$task     = sanitize_key( wp_unslash( (string) ( $_POST['task'] ?? 'description' ) ) );
		$endpoint = esc_url_raw( wp_unslash( (string) ( $_POST['endpoint'] ?? '' ) ) );
		$model    = sanitize_text_field( wp_unslash( (string) ( $_POST['model'] ?? '' ) ) );
		$api_key  = sanitize_text_field( wp_unslash( (string) ( $_POST['api_key'] ?? '' ) ) );

		if ( '' !== $endpoint ) {
			update_option( 'efp_ai_endpoint', $endpoint, false );
		} else {
			$endpoint = (string) get_option( 'efp_ai_endpoint', 'https://api.openai.com/v1/chat/completions' );
		}

		if ( '' !== $model ) {
			update_option( 'efp_ai_model', $model, false );
		} else {
			$model = (string) get_option( 'efp_ai_model', 'gpt-4o-mini' );
		}

		if ( '' !== $api_key ) {
			update_option( 'efp_ai_api_key', $api_key, false );
		} else {
			$api_key = (string) get_option( 'efp_ai_api_key', '' );
		}

		if ( '' === $topic ) {
			wp_send_json_error( array( 'message' => __( 'Escribe el tema o notas del evento.', 'eventflow-pro' ) ), 400 );
		}

		if ( '' === $api_key ) {
			wp_send_json_error( array( 'message' => __( 'Configura una API Key de OpenAI, Groq u OpenRouter en el desplegable superior.', 'eventflow-pro' ) ), 400 );
		}

		$instruction = match ( $task ) {
			'titles' => 'Propón 5 títulos llamativos con subtítulo para este evento en español.',
			'social' => 'Redacta 3 publicaciones promocionales breves (Instagram, LinkedIn y WhatsApp) con llamado a la acción en español.',
			default  => 'Redacta una descripción profesional, clara y persuasiva para la página del evento en español.',
		};

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => wp_json_encode(
					array(
						'model'    => $model,
						'messages' => array(
							array( 'role' => 'system', 'content' => 'Eres un copywriter senior especializado en eventos.' ),
							array( 'role' => 'user', 'content' => $instruction . "\n\nContexto: " . $topic ),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 502 );
		}

		$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$content = (string) ( $body['choices'][0]['message']['content'] ?? '' );

		if ( '' === $content ) {
			wp_send_json_error( array( 'message' => __( 'La API no devolvió contenido. Verifica tu API Key y modelo.', 'eventflow-pro' ) ), 502 );
		}

		wp_send_json_success( array( 'text' => $content ) );
	}
}
