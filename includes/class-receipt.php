<?php
/**
 * Dados do comprovante (ticket impresso). Fonte única para a janela de impressão, ESC/POS e reimpressão.
 *
 * Nunca inclui o nome do cliente nem o token público: o papel circula pelas mãos de terceiros.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Receipt {

	/**
	 * @param object $ticket Linha de rpsga_tickets (precisa de code, unit_id, department_id, category_id, queue_department_id, issued_at).
	 */
	public static function build( object $ticket, bool $with_waiting = true ): array {
		$unit = RPSGA_Units::find( (int) $ticket->unit_id );
		$dept = RPSGA_Departments::find( (int) ( $ticket->queue_department_id ?: $ticket->department_id ) );
		$cat  = RPSGA_Categories::find( (int) $ticket->category_id );
		$wait = 0;
		if ( $with_waiting ) {
			$wait = max( 0, count( RPSGA_Queues::waiting( (int) $ticket->unit_id, (int) ( $ticket->queue_department_id ?: $ticket->department_id ), 500 ) ) - 1 );
		}
		return array(
			'code'        => (string) $ticket->code,
			'issued_at'   => (string) $ticket->issued_at,
			'unit'        => $unit ? (string) $unit->name : '',
			'department'  => $dept ? (string) $dept->name : '',
			'category'    => $cat ? (string) $cat->name : '',
			'institution' => (string) RPSGA_Settings::get( 'institution_name' ),
			'footer'      => (string) RPSGA_Settings::get( 'ticket_footer' ),
			'paper_mm'    => max( 40, (int) RPSGA_Settings::get( 'ticket_paper_mm' ) ),
			'waiting'     => $wait,
			'lookup_url'  => (string) RPSGA_Settings::get( 'ticket_lookup_url' ),
		);
	}

	/** Bytes ESC/POS do comprovante, conforme as configurações. */
	public static function escpos( array $r ): string {
		return RPSGA_Escpos::encode(
			$r,
			array(
				'chars'   => (int) RPSGA_Settings::get( 'ticket_chars' ),
				'charset' => (string) RPSGA_Settings::get( 'ticket_charset' ),
				'cut'     => '1' === (string) RPSGA_Settings::get( 'ticket_cut' ),
				'qr'      => '' !== $r['lookup_url'],
			)
		);
	}
}
