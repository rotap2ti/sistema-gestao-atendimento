<?php
/**
 * Consulta de filas (senhas aguardando).
 *
 * Ordem de atendimento: maior prioridade primeiro, depois a mais antiga.
 * A chamada transacional (FOR UPDATE SKIP LOCKED) entra na Etapa 4.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Queues {

	public const ORDER = 'priority DESC, issued_at ASC, id ASC';

	/**
	 * Senhas aguardando hoje, na ordem de chamada.
	 */
	public static function waiting( int $unit_id = 0, int $department_id = 0, int $limit = 100 ): array {
		global $wpdb;
		if ( $unit_id && $department_id && RPSGA_Queue_Rules::custom( $department_id ) ) {
			return RPSGA_Queue_Rules::ordered( $unit_id, $department_id, $limit );
		}
		$t     = RPSGA_Database::table( 'tickets' );
		$where = array( "status = 'waiting'", 'ticket_date = %s' );
		$args  = array( current_time( 'Y-m-d' ) );

		if ( $unit_id ) {
			$where[] = 'unit_id = %d';
			$args[]  = $unit_id;
		}
		if ( $department_id ) {
			$where[] = 'queue_department_id = %d';
			$args[]  = $department_id;
		}
		$args[] = max( 1, min( 500, $limit ) );

		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . $t . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . self::ORDER . ' LIMIT %d', $args ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
	}

	/**
	 * Quantidade aguardando por departamento (hoje).
	 *
	 * @return array<int,int> department_id => total
	 */
	public static function waiting_counts( int $unit_id = 0 ): array {
		global $wpdb;
		$t    = RPSGA_Database::table( 'tickets' );
		$sql  = "SELECT queue_department_id AS department_id, COUNT(*) AS total FROM {$t} WHERE status = 'waiting' AND ticket_date = %s";
		$args = array( current_time( 'Y-m-d' ) );
		if ( $unit_id ) {
			$sql   .= ' AND unit_id = %d';
			$args[] = $unit_id;
		}
		$sql .= ' GROUP BY queue_department_id';

		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$out[ (int) $row->department_id ] = (int) $row->total;
		}
		return $out;
	}
}
