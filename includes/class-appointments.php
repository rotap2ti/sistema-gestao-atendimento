<?php
/**
 * Senhas agendadas (agendamentos).
 *
 * A equipe agenda um horário para uma unidade/departamento/categoria e entrega à pessoa um código de
 * agendamento. No dia, a pessoa se identifica (totem ou balcão) dentro da janela de chegada e recebe a senha
 * real, que entra na fila normalmente (com prioridade opcional configurável). Agendamentos não confirmados
 * viram "não compareceu" na manutenção diária.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Appointments {

	public const STATUSES = array( 'scheduled', 'checked_in', 'cancelled', 'no_show' );
	private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	public static function init(): void {
		add_action( RPSGA_Backup::CRON_HOOK, array( __CLASS__, 'mark_missed' ) );
	}

	/* ---------- Configurações ---------- */

	public static function slot_minutes(): int {
		return max( 5, min( 120, (int) RPSGA_Settings::get( 'appointment_slot_minutes' ) ) );
	}

	public static function per_slot(): int {
		return max( 1, min( 100, (int) RPSGA_Settings::get( 'appointment_per_slot' ) ) );
	}

	public static function early_minutes(): int {
		return max( 0, min( 240, (int) RPSGA_Settings::get( 'appointment_early_min' ) ) );
	}

	public static function late_minutes(): int {
		return max( 0, min( 480, (int) RPSGA_Settings::get( 'appointment_late_min' ) ) );
	}

	/* ---------- Consultas ---------- */

	public static function find( int $id ): ?object {
		global $wpdb;
		$t = RPSGA_Database::table( 'appointments' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function find_by_code( string $code ): ?object {
		global $wpdb;
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $code ) ?? '' );
		if ( 8 !== strlen( $code ) ) {
			return null;
		}
		$t = RPSGA_Database::table( 'appointments' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE booking_code = %s", $code ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Lista filtrada. Filtros: date, unit_ids (array|null = sem restrição), department_ids, status, q (código).
	 */
	public static function query( array $f = array(), int $limit = 200 ): array {
		global $wpdb;
		$t     = RPSGA_Database::table( 'appointments' );
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f['date'] ) ) {
			$where[] = 'scheduled_date = %s';
			$args[]  = $f['date'];
		}
		if ( isset( $f['unit_ids'] ) && is_array( $f['unit_ids'] ) ) {
			if ( ! $f['unit_ids'] ) {
				return array();
			}
			$where[] = 'unit_id IN (' . implode( ',', array_map( 'absint', $f['unit_ids'] ) ) . ')';
		}
		if ( ! empty( $f['department_ids'] ) && is_array( $f['department_ids'] ) ) {
			$where[] = 'department_id IN (' . implode( ',', array_map( 'absint', $f['department_ids'] ) ) . ')';
		}
		if ( ! empty( $f['unit_id'] ) ) {
			$where[] = 'unit_id = %d';
			$args[]  = (int) $f['unit_id'];
		}
		if ( ! empty( $f['status'] ) && in_array( $f['status'], self::STATUSES, true ) ) {
			$where[] = 'status = %s';
			$args[]  = $f['status'];
		}
		$sql    = "SELECT * FROM {$t} WHERE " . implode( ' AND ', $where ) . ' ORDER BY scheduled_date ASC, scheduled_time ASC, id ASC LIMIT ' . max( 1, min( 1000, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$result = $args ? $wpdb->prepare( $sql, $args ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQL
		return (array) $wpdb->get_results( $result ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* ---------- Criação ---------- */

	private static function new_code(): string {
		$c = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$c .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
		}
		return $c;
	}

	/**
	 * Agenda um atendimento. Retorna [linha|null, erro|null].
	 */
	public static function create( int $unit_id, int $department_id, int $category_id, string $date, string $time, ?string $client_name = null, ?string $notes = null, int $user_id = 0 ): array {
		global $wpdb;

		$unit = RPSGA_Units::find( $unit_id );
		$dept = RPSGA_Departments::find( $department_id );
		$cat  = RPSGA_Categories::find( $category_id );
		if ( ! $unit || 'active' !== $unit->status ) {
			return array( null, __( 'Unidade indisponível.', 'rpsga' ) );
		}
		if ( ! $dept || 'active' !== $dept->status || (int) $dept->unit_id !== $unit_id ) {
			return array( null, __( 'Departamento indisponível para esta unidade.', 'rpsga' ) );
		}
		if ( ! $cat || 'active' !== $cat->status ) {
			return array( null, __( 'Categoria indisponível.', 'rpsga' ) );
		}
		$dt = DateTime::createFromFormat( '!Y-m-d H:i', $date . ' ' . substr( $time, 0, 5 ) );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date || ! preg_match( '/^\d{2}:\d{2}/', $time ) ) {
			return array( null, __( 'Data ou horário inválido.', 'rpsga' ) );
		}
		$slot = self::slot_minutes();
		if ( ( (int) $dt->format( 'i' ) + 60 * (int) $dt->format( 'G' ) ) % $slot !== 0 ) {
			return array( null, sprintf( /* translators: %d: minutes */ __( 'Os horários são de %d em %d minutos.', 'rpsga' ), $slot, $slot ) );
		}
		$now = new DateTime( current_time( 'Y-m-d H:i:s' ) );
		if ( $dt < $now ) {
			return array( null, __( 'Escolha uma data e horário futuros.', 'rpsga' ) );
		}
		if ( $dt > ( clone $now )->modify( '+1 year' ) ) {
			return array( null, __( 'O agendamento pode ser feito com até 1 ano de antecedência.', 'rpsga' ) );
		}

		$t    = RPSGA_Database::table( 'appointments' );
		$time = $dt->format( 'H:i:s' );
		$wpdb->query( 'START TRANSACTION' );
		try {
			// Serializa por departamento para que o limite por horário valha sob concorrência.
			$wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . RPSGA_Database::table( 'departments' ) . ' WHERE id = %d FOR UPDATE', $department_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			$used = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$t} WHERE department_id = %d AND scheduled_date = %s AND scheduled_time = %s AND status IN ('scheduled','checked_in')", // phpcs:ignore WordPress.DB.PreparedSQL
					$department_id,
					$date,
					$time
				)
			);
			if ( $used >= self::per_slot() ) {
				$wpdb->query( 'ROLLBACK' );
				return array( null, __( 'Este horário já está lotado. Escolha outro.', 'rpsga' ) );
			}
			$code = '';
			for ( $i = 0; $i < 5; $i++ ) {
				$code = self::new_code();
				if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE booking_code = %s", $code ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
					break;
				}
				$code = '';
			}
			if ( '' === $code ) {
				throw new RuntimeException( 'booking code collision' );
			}
			$stamp = current_time( 'mysql' );
			$ok    = $wpdb->insert(
				$t,
				array(
					'unit_id'        => $unit_id,
					'department_id'  => $department_id,
					'category_id'    => $category_id,
					'scheduled_date' => $date,
					'scheduled_time' => $time,
					'booking_code'   => $code,
					'client_name'    => $client_name ? mb_substr( sanitize_text_field( $client_name ), 0, 190 ) : null,
					'notes'          => $notes ? sanitize_textarea_field( $notes ) : null,
					'status'         => 'scheduled',
					'created_by'     => $user_id,
					'created_at'     => $stamp,
					'updated_at'     => $stamp,
				)
			);
			if ( ! $ok ) {
				throw new RuntimeException( 'insert failed: ' . $wpdb->last_error );
			}
			$id = (int) $wpdb->insert_id;
			$wpdb->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			RPSGA_Logger::error( 'Falha ao agendar', array( 'erro' => $e->getMessage() ) );
			return array( null, __( 'Não foi possível agendar. Tente novamente.', 'rpsga' ) );
		}

		RPSGA_Audit::log( 'appointment_created', 'appointment', $id, null, array( 'code' => $code, 'date' => $date, 'time' => $time, 'department' => $department_id ), $unit_id );
		return array( self::find( $id ), null );
	}

	/* ---------- Mudança de estado ---------- */

	public static function cancel( int $id ): ?string {
		global $wpdb;
		$a = self::find( $id );
		if ( ! $a ) {
			return __( 'Agendamento não encontrado.', 'rpsga' );
		}
		$n = $wpdb->query(
			$wpdb->prepare( 'UPDATE ' . RPSGA_Database::table( 'appointments' ) . " SET status = 'cancelled', updated_at = %s WHERE id = %d AND status = 'scheduled'", current_time( 'mysql' ), $id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( 1 !== (int) $n ) {
			return __( 'Só é possível cancelar agendamentos ainda não atendidos.', 'rpsga' );
		}
		RPSGA_Audit::log( 'appointment_cancelled', 'appointment', $id, array( 'status' => 'scheduled' ), array( 'status' => 'cancelled' ), (int) $a->unit_id );
		return null;
	}

	public static function mark_no_show( int $id ): ?string {
		global $wpdb;
		$a = self::find( $id );
		if ( ! $a ) {
			return __( 'Agendamento não encontrado.', 'rpsga' );
		}
		$n = $wpdb->query(
			$wpdb->prepare( 'UPDATE ' . RPSGA_Database::table( 'appointments' ) . " SET status = 'no_show', updated_at = %s WHERE id = %d AND status = 'scheduled'", current_time( 'mysql' ), $id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( 1 !== (int) $n ) {
			return __( 'Só é possível marcar como não compareceu um agendamento pendente.', 'rpsga' );
		}
		RPSGA_Audit::log( 'appointment_no_show', 'appointment', $id, array( 'status' => 'scheduled' ), array( 'status' => 'no_show' ), (int) $a->unit_id );
		return null;
	}

	/** Pendentes de dias anteriores viram "não compareceu". Retorna quantos. */
	public static function mark_missed(): int {
		global $wpdb;
		$n = (int) $wpdb->query(
			$wpdb->prepare( 'UPDATE ' . RPSGA_Database::table( 'appointments' ) . " SET status = 'no_show', updated_at = %s WHERE status = 'scheduled' AND scheduled_date < %s", current_time( 'mysql' ), current_time( 'Y-m-d' ) ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( $n > 0 ) {
			RPSGA_Audit::log( 'appointments_missed', 'appointment', 0, null, array( 'count' => $n ) );
		}
		return $n;
	}

	/**
	 * Confirma a chegada e emite a senha. $force ignora a janela de horário (balcão, com permissão).
	 * Retorna [ticket|null, erro|null, agendamento|null].
	 */
	public static function check_in( object $a, bool $force = false ): array {
		global $wpdb;
		$t = RPSGA_Database::table( 'appointments' );

		if ( 'scheduled' !== $a->status ) {
			$msg = 'checked_in' === $a->status ? __( 'Este agendamento já foi confirmado.', 'rpsga' ) : __( 'Este agendamento não está mais ativo.', 'rpsga' );
			return array( null, $msg, $a );
		}
		if ( current_time( 'Y-m-d' ) !== $a->scheduled_date ) {
			return array( null, __( 'Este agendamento não é para hoje.', 'rpsga' ), $a );
		}
		if ( ! $force ) {
			$sched = strtotime( $a->scheduled_date . ' ' . $a->scheduled_time );
			$now   = strtotime( current_time( 'Y-m-d H:i:s' ) );
			if ( $now < $sched - self::early_minutes() * 60 ) {
				return array( null, sprintf( /* translators: %s: time */ __( 'Chegada antecipada. Volte a partir das %s.', 'rpsga' ), gmdate( 'H:i', $sched - self::early_minutes() * 60 ) ), $a );
			}
			if ( $now > $sched + self::late_minutes() * 60 ) {
				return array( null, __( 'O prazo de chegada deste agendamento passou. Procure o balcão de atendimento.', 'rpsga' ), $a );
			}
		}

		// Reserva a confirmação de forma atômica: só uma requisição vence uma corrida.
		$claimed = (int) $wpdb->query(
			$wpdb->prepare( "UPDATE {$t} SET status = 'checked_in', checked_in_at = %s, updated_at = %s WHERE id = %d AND status = 'scheduled'", current_time( 'mysql' ), current_time( 'mysql' ), (int) $a->id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( 1 !== $claimed ) {
			return array( null, __( 'Este agendamento já foi confirmado.', 'rpsga' ), self::find( (int) $a->id ) );
		}

		list( $ticket, $error ) = RPSGA_Tickets::issue( (int) $a->unit_id, (int) $a->department_id, (int) $a->category_id, $a->client_name, $a->notes, (int) RPSGA_Settings::get( 'appointment_priority' ) );
		if ( $error || ! $ticket ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'scheduled', checked_in_at = NULL WHERE id = %d", (int) $a->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			return array( null, $error ?: __( 'Não foi possível emitir a senha.', 'rpsga' ), $a );
		}
		$wpdb->update( $t, array( 'ticket_id' => (int) $ticket->id ), array( 'id' => (int) $a->id ) );
		RPSGA_Audit::log( 'appointment_checked_in', 'appointment', (int) $a->id, null, array( 'ticket' => (int) $ticket->id, 'forced' => $force ), (int) $a->unit_id );
		return array( $ticket, null, self::find( (int) $a->id ) );
	}

	/* ---------- Indicadores do dia ---------- */

	public static function stats( string $date, ?array $unit_ids = null ): array {
		$out = array( 'scheduled' => 0, 'checked_in' => 0, 'cancelled' => 0, 'no_show' => 0, 'avg_delta_min' => null );
		$sum = 0;
		$n   = 0;
		foreach ( self::query( array( 'date' => $date, 'unit_ids' => $unit_ids ), 1000 ) as $a ) {
			++$out[ $a->status ];
			if ( 'checked_in' === $a->status && $a->checked_in_at ) {
				$sum += ( strtotime( $a->checked_in_at ) - strtotime( $a->scheduled_date . ' ' . $a->scheduled_time ) ) / 60;
				++$n;
			}
		}
		if ( $n ) {
			$out['avg_delta_min'] = (int) round( $sum / $n );
		}
		return $out;
	}
}
