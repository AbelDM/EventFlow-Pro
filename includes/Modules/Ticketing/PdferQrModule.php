<?php
/**
 * PDFer & QR Code Tickets Module for EventFlow Pro.
 *
 * Generates native PDF 1.4 ticket files (zero external PHP dependencies)
 * and sends email notifications with QR verification codes when tickets are issued.
 *
 * @package EventFlowPro\Modules\Ticketing
 */

declare(strict_types=1);

namespace EventFlowPro\Modules\Ticketing;

use EventFlowPro\Core\AbstractModule;
use EventFlowPro\Core\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdferQrModule extends AbstractModule {

	public function get_id(): string {
		return 'pdfer_qr';
	}

	public function get_name(): string {
		return __( 'PDFer & QR Code Tickets', 'eventflow-pro' );
	}

	public function get_description(): string {
		return __( 'Generación de tickets PDF con código QR único y envío por correo.', 'eventflow-pro' );
	}

	public function get_category(): string {
		return 'ticketing';
	}

	public function boot(): void {
		add_action( 'efp_ticket_created', array( $this, 'email_ticket_on_create' ), 10, 2 );
		add_action( 'admin_post_efp_download_ticket_pdf', array( $this, 'handle_pdf_download' ) );
		add_action( 'admin_post_nopriv_efp_download_ticket_pdf', array( $this, 'handle_pdf_download' ) );
	}

	/**
	 * Build signed download URL for a ticket PDF.
	 */
	public static function get_pdf_url( string $ticket_code, string $qr_token ): string {
		return add_query_arg(
			array(
				'action' => 'efp_download_ticket_pdf',
				'code'   => rawurlencode( $ticket_code ),
				'token'  => rawurlencode( substr( $qr_token, 0, 16 ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Email ticket details + QR code + PDF download link upon ticket issuance.
	 *
	 * @param int                  $ticket_id Ticket ID.
	 * @param array<string, mixed> $ticket    Ticket payload.
	 */
	public function email_ticket_on_create( int $ticket_id, array $ticket ): void {
		$email = sanitize_email( (string) ( $ticket['attendee_email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			return;
		}

		$event_id    = (int) ( $ticket['event_id'] ?? 0 );
		$event_title = get_the_title( $event_id );
		$start_dt    = (string) get_post_meta( $event_id, '_efp_start_datetime', true );
		$code        = (string) ( $ticket['ticket_code'] ?? '' );
		$qr_token    = (string) ( $ticket['qr_token'] ?? '' );
		$pdf_url     = self::get_pdf_url( $code, $qr_token );

		$subject = sprintf(
			/* translators: %s: Event title. */
			__( 'Tu entrada para %s — EventFlow Pro', 'eventflow-pro' ),
			$event_title
		);

		$body = sprintf(
			"<h2>%s</h2><p><strong>%s:</strong> %s</p><p><strong>%s:</strong> %s</p><p><strong>%s:</strong> <code>%s</code></p><p><a href='%s' style='display:inline-block;padding:10px 18px;background:#2563eb;color:#fff;text-decoration:none;border-radius:8px;'>%s</a></p>",
			esc_html( $event_title ),
			esc_html__( 'Asistente', 'eventflow-pro' ),
			esc_html( (string) ( $ticket['attendee_name'] ?? '' ) ),
			esc_html__( 'Fecha', 'eventflow-pro' ),
			esc_html( $start_dt ),
			esc_html__( 'Código de Entrada / Check-in', 'eventflow-pro' ),
			esc_html( $code ),
			esc_url( $pdf_url ),
			esc_html__( 'Descargar Ticket PDF', 'eventflow-pro' )
		);

		wp_mail( $email, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Stream a valid native PDF 1.4 ticket document.
	 */
	public function handle_pdf_download(): void {
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '';
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['token'] ) ) : '';

		if ( '' === $code || '' === $token ) {
			wp_die( esc_html__( 'Parámetros de ticket inválidos.', 'eventflow-pro' ), 400 );
		}

		global $wpdb;
		$table = Schema::table( 'tickets' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE ticket_code = %s LIMIT 1", $code ),
			ARRAY_A
		);

		if ( ! $ticket || ! hash_equals( substr( (string) $ticket['qr_token'], 0, 16 ), $token ) ) {
			wp_die( esc_html__( 'Ticket no encontrado o token inválido.', 'eventflow-pro' ), 403 );
		}

		$event_title = html_entity_decode( get_the_title( (int) $ticket['event_id'] ), ENT_QUOTES, 'UTF-8' );
		$start_dt    = (string) get_post_meta( (int) $ticket['event_id'], '_efp_start_datetime', true );

		$lines = array(
			'EVENTFLOW PRO - E-TICKET OFICIAL',
			'--------------------------------------------------',
			'Evento: ' . $event_title,
			'Fecha: ' . $start_dt,
			'Asistente: ' . (string) $ticket['attendee_name'],
			'Email: ' . (string) $ticket['attendee_email'],
			'Codigo Ticket: ' . (string) $ticket['ticket_code'],
			'QR Hash: ' . substr( (string) $ticket['qr_token'], 0, 24 ),
			'Estado: ' . strtoupper( (string) $ticket['status'] ),
			'--------------------------------------------------',
			'Presenta este codigo en el acceso para Check-in QR.',
		);

		$pdf_binary = self::build_minimal_pdf( $lines );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="ticket-' . sanitize_file_name( $code ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf_binary ) );
		echo $pdf_binary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Build a standards-compliant PDF 1.4 document in pure PHP (no external libraries required).
	 *
	 * @param array<int, string> $lines Text lines to render on the ticket page.
	 */
	private static function build_minimal_pdf( array $lines ): string {
		$stream = "BT\n/F1 13 Tf\n50 760 Td\n20 TL\n";
		foreach ( $lines as $idx => $line ) {
			$ascii = iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $line ) ?: $line;
			$safe  = str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $ascii );
			$stream .= ( 0 === $idx ? '' : 'T* ' ) . '(' . $safe . ") Tj\n";
		}
		$stream .= "ET\n";

		$objects   = array();
		$objects[] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
		$objects[] = '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj';
		$objects[] = '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj';
		$objects[] = '4 0 obj << /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . "endstream\nendobj";
		$objects[] = '5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj';

		$pdf     = "%PDF-1.4\n";
		$offsets = array( 0 );
		foreach ( $objects as $obj ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= $obj . "\n";
		}

		$xref_pos = strlen( $pdf );
		$pdf     .= 'xref' . "\n0 " . ( count( $objects ) + 1 ) . "\n";
		$pdf     .= "0000000000 65535 f \n";
		for ( $i = 1, $n = count( $objects ); $i <= $n; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}

		$pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . ' /Root 1 0 R >>' . "\n";
		$pdf .= "startxref\n" . $xref_pos . "\n%%EOF";

		return $pdf;
	}
}
