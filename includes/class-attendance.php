<?php
/**
 * Fluxo de atendimento: chamar, rechamar, iniciar, finalizar, transferir,
 * cancelar e registrar ausência.
 *
 * Concorrência: cada operação roda em transação. A chamada trava a linha do
 * guichê (serializa por guichê e impede dois atendimentos ativos) e escolhe a
 * senha com FOR UPDATE SKIP LOCKED, de modo que atendentes simultâneos nunca
 * recebem a mesma senha nem ficam esperando um pelo outro.
 *
 * Estados da senha: waiting -> called -> in_progress -> finished
 *                   called -> no_show | cancelled | (transferência volta a waiting)
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Attendance {

	private const MAX_ATTEMPTS = 4;
	private const RETRY        = '__retry__';

	private static function is_deadlock( Throwable $e ): bool {
		return false !== stripos( $e->getMessage(), 'deadlock' ) || false !== stripos( $e->getMessage(), 'lock wait timeout' );
	}

	/**
	 * Chama a próxima senha para o guichê.
	 *
	 * @return array{0:?object,1:?string} [senha, erro]
	 */
	public static function call_next( int $user_id, int $counter_id, int $department_id = 0 ): array {
		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			$result = self::call_next_once( $user_id, $counter_id, $department_id );
			if ( self::RETRY !== $result[1] ) {
				return $result;
			}
			usleep( random_int( 10000, 60000 ) );
		}
		return array( null, __( 'O sistema está ocupado. Tente novamente.', 'rpsga' ) );
	}

	private static function call_next_once( int $user_id, int $counter_id, int $department_id ): array {
		global $wpdb;

		$counter = RPSGA_Counters::find( $counter_id );
		if ( ! $counter || 'active' !== $counter->status ) {
			return array( null, __( 'Guichê indisponível.', 'rpsga' ) );
		}
		$unit = RPSGA_Units::find( (int) $counter->unit_id );
		if ( ! $unit || 'active' !== $unit->status ) {
			return array( null, __( 'Unidade indisponível.', 'rpsga' ) );
		}
		if ( ! RPSGA_Auth::can_counter( $user_id, $counter_id ) ) {
			return array( null, __( 'Você não tem permissão para usar este guichê.', 'rpsga' ) );
		}

		$eligible = self::eligible_departments( $user_id, $counter );
		if ( $department_id ) {
			if ( ! in_array( $department_id, $eligible, true ) ) {
				return array( null, __( 'Departamento não autorizado para este guichê.', 'rpsga' ) );
			}
			$eligible = array( $department_id );
		}
		if ( ! $eligible ) {
			return array( null, __( 'Nenhum departamento autorizado para este guichê.', 'rpsga' ) );
		}

		$tix   = RPSGA_Database::table( 'tickets' );
		$att   = RPSGA_Database::table( 'attendances' );
		$calls = RPSGA_Database::table( 'calls' );
		$ctr   = RPSGA_Database::table( 'counters' );
		$in    = implode( ',', array_map( 'intval', $eligible ) );
		$today = current_time( 'Y-m-d' );

		$wpdb->query( 'START TRANSACTION' );
		try {
			// Serializa por guichê e valida que não há atendimento ativo (do usuário ou do guichê).
			$wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ctr} WHERE id = %d FOR UPDATE", $counter_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$active = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$att} WHERE status IN ('called','in_progress') AND (user_id = %d OR counter_id = %d) LIMIT 1", $user_id, $counter_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( $active ) {
				$wpdb->query( 'ROLLBACK' );
				return array( null, __( 'Finalize o atendimento atual antes de chamar a próxima senha.', 'rpsga' ) );
			}

			if ( RPSGA_Queue_Rules::any_custom( $eligible ) ) {
				$row = RPSGA_Queue_Rules::pick( (int) $counter->unit_id, $eligible );
			} else {
				$base = "SELECT id FROM {$tix} WHERE unit_id = %d AND queue_department_id IN ({$in}) AND ticket_date = %s AND status = 'waiting' ORDER BY " . RPSGA_Queues::ORDER . ' LIMIT 1 FOR UPDATE'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$sql  = $wpdb->prepare( str_replace( 'FOR UPDATE', 'FOR UPDATE SKIP LOCKED', $base ), (int) $counter->unit_id, $today ); // phpcs:ignore WordPress.DB.PreparedSQL
				$row  = $wpdb->get_row( $sql );

				if ( ! $row && '' !== (string) $wpdb->last_error ) {
					// Servidor sem SKIP LOCKED (MySQL < 8 / MariaDB < 10.6): usa bloqueio simples.
					$row = $wpdb->get_row( $wpdb->prepare( $base, (int) $counter->unit_id, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				}
			}

			if ( ! $row ) {
				$wpdb->query( 'ROLLBACK' );
				return array( null, __( 'Não há senhas aguardando.', 'rpsga' ) );
			}

			$ticket_id = (int) $row->id;
			$now       = current_time( 'mysql' );

			$changed = $wpdb->query(
				$wpdb->prepare( "UPDATE {$tix} SET status = 'called', updated_at = %s WHERE id = %d AND status = 'waiting'", $now, $ticket_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( 1 !== (int) $changed ) {
				throw new RuntimeException( 'ticket update failed: ' . $wpdb->last_error );
			}

			$ticket = self::raw_ticket( $ticket_id );

			if ( ! $wpdb->insert(
				$att,
				array(
					'ticket_id'  => $ticket_id,
					'user_id'    => $user_id,
					'counter_id' => $counter_id,
					'department_id' => (int) $ticket->queue_department_id,
					'status'     => 'called',
					'called_at'  => $now,
				)
			) ) {
				throw new RuntimeException( 'attendance insert failed: ' . $wpdb->last_error );
			}

			if ( ! self::insert_call( $ticket, $counter_id, $user_id, $now ) ) {
				throw new RuntimeException( 'call insert failed: ' . $wpdb->last_error );
			}

			$wpdb->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			if ( self::is_deadlock( $e ) ) {
				return array( null, self::RETRY );
			}
			RPSGA_Logger::error( 'Falha ao chamar senha', array( 'erro' => $e->getMessage() ) );
			return array( null, __( 'Não foi possível chamar a senha. Tente novamente.', 'rpsga' ) );
		}

		RPSGA_Audit::log( 'ticket_called', 'ticket', $ticket_id, array( 'status' => 'waiting' ), array( 'status' => 'called', 'counter_id' => $counter_id ), (int) $ticket->unit_id );
		RPSGA_Realtime::notify( (int) $ticket->unit_id, (int) $ticket->queue_department_id );
		RPSGA_Telegram::after_call( (int) $ticket->id, $counter_id );
		return array( $ticket, null );
	}

	/**
	 * IDs dos departamentos que o guichê atende para o usuário.
	 *
	 * @return int[]
	 */
	public static function eligible_departments( int $user_id, object $counter ): array {
		$out = array();
		foreach ( RPSGA_Auth::departments_for( $user_id, (int) $counter->unit_id ) as $dept ) {
			if ( empty( $counter->department_id ) || (int) $counter->department_id === (int) $dept->id ) {
				$out[] = (int) $dept->id;
			}
		}
		return $out;
	}

	private static function insert_call( object $ticket, int $counter_id, int $user_id, string $now ): bool {
		global $wpdb;
		return (bool) $wpdb->insert(
			RPSGA_Database::table( 'calls' ),
			array(
				'ticket_id'     => (int) $ticket->id,
				'unit_id'       => (int) $ticket->unit_id,
				'department_id' => (int) $ticket->queue_department_id,
				'counter_id'    => $counter_id,
				'user_id'       => $user_id,
				'called_at'     => $now,
			)
		);
	}

	private static function raw_ticket( int $id ): ?object {
		return RPSGA_Tickets::find( $id );
	}

	/**
	 * Atendimento ativo (chamado ou em andamento) do usuário, com a senha.
	 */
	public static function current( int $user_id ): ?object {
		global $wpdb;
		$att = RPSGA_Database::table( 'attendances' );
		$tix = RPSGA_Database::table( 'tickets' );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.id AS attendance_id, a.status AS attendance_status, a.counter_id, a.called_at, a.started_at, a.notes AS attendance_notes, t.*
				FROM {$att} a INNER JOIN {$tix} t ON t.id = a.ticket_id
				WHERE a.user_id = %d AND a.status IN ('called','in_progress') ORDER BY a.id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);
		return $row ?: null;
	}

	/**
	 * Transição do atendimento ativo. $from: estados permitidos do atendimento.
	 *
	 * @param string[]    $from        Estados permitidos do atendimento.
	 * @param string      $att_status  Novo estado do atendimento.
	 * @param string      $tix_status  Novo estado da senha.
	 * @param array       $att_extra   Colunas adicionais do atendimento.
	 * @param array       $tix_extra   Colunas adicionais da senha.
	 */
	private static function transition( int $user_id, array $from, string $att_status, string $tix_status, array $att_extra = array(), array $tix_extra = array(), string $audit = '', ?string &$error = null ): ?object {
		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			$error  = null;
			$result = self::transition_once( $user_id, $from, $att_status, $tix_status, $att_extra, $tix_extra, $audit, $error );
			if ( self::RETRY !== $error ) {
				return $result;
			}
			usleep( random_int( 10000, 60000 ) );
		}
		$error = __( 'O sistema está ocupado. Tente novamente.', 'rpsga' );
		return null;
	}

	private static function transition_once( int $user_id, array $from, string $att_status, string $tix_status, array $att_extra, array $tix_extra, string $audit, ?string &$error ): ?object {
		global $wpdb;
		$att = RPSGA_Database::table( 'attendances' );
		$tix = RPSGA_Database::table( 'tickets' );

		$wpdb->query( 'START TRANSACTION' );
		try {
			$in = "'" . implode( "','", array_map( 'esc_sql', $from ) ) . "'";

			// 1) Localiza sem travar; 2) trava apenas a linha pela chave primária (sem gap locks,
			// que cruzavam com o INSERT de outras estações e geravam deadlock).
			$found = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$att} WHERE user_id = %d AND status IN ({$in}) ORDER BY id DESC LIMIT 1", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL
			);
			$row = $found
				? $wpdb->get_row( $wpdb->prepare( "SELECT id, ticket_id, status FROM {$att} WHERE id = %d AND status IN ({$in}) FOR UPDATE", (int) $found ) ) // phpcs:ignore WordPress.DB.PreparedSQL
				: null;
			if ( ! $row ) {
				$wpdb->query( 'ROLLBACK' );
				$error = __( 'Não há atendimento em um estado que permita esta ação.', 'rpsga' );
				return null;
			}

			$now    = current_time( 'mysql' );
			$before = RPSGA_Tickets::find( (int) $row->ticket_id );

			$a_cols = array_merge( array( 'status' => $att_status ), $att_extra );
			if ( false === $wpdb->update( $att, $a_cols, array( 'id' => (int) $row->id ) ) ) {
				throw new RuntimeException( 'attendance update failed: ' . $wpdb->last_error );
			}
			$t_cols = array_merge( array( 'status' => $tix_status, 'updated_at' => $now ), $tix_extra );
			if ( false === $wpdb->update( $tix, $t_cols, array( 'id' => (int) $row->ticket_id ) ) ) {
				throw new RuntimeException( 'ticket update failed: ' . $wpdb->last_error );
			}
			$wpdb->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			if ( self::is_deadlock( $e ) ) {
				$error = self::RETRY;
				return null;
			}
			RPSGA_Logger::error( 'Falha na transição de atendimento', array( 'erro' => $e->getMessage(), 'acao' => $audit ) );
			$error = __( 'Não foi possível concluir a operação. Tente novamente.', 'rpsga' );
			return null;
		}

		$after = RPSGA_Tickets::find( (int) $row->ticket_id );
		RPSGA_Audit::log( $audit, 'ticket', (int) $row->ticket_id, array( 'status' => $before->status, 'queue_department_id' => $before->queue_department_id ), array( 'status' => $after->status, 'queue_department_id' => $after->queue_department_id ), (int) $after->unit_id );
		return $after;
	}

	public static function start( int $user_id ): array {
		$err = null;
		$t   = self::transition( $user_id, array( 'called' ), 'in_progress', 'in_progress', array( 'started_at' => current_time( 'mysql' ) ), array(), 'attendance_started', $err );
		return array( $t, $err );
	}

	public static function finish( int $user_id, string $notes = '' ): array {
		$err = null;
		$t   = self::transition( $user_id, array( 'in_progress' ), 'finished', 'finished', array( 'finished_at' => current_time( 'mysql' ), 'notes' => self::clean_notes( $notes ) ), array(), 'attendance_finished', $err );
		return array( $t, $err );
	}

	public static function no_show( int $user_id ): array {
		$err = null;
		$t   = self::transition( $user_id, array( 'called' ), 'no_show', 'no_show', array( 'finished_at' => current_time( 'mysql' ) ), array(), 'attendance_no_show', $err );
		return array( $t, $err );
	}

	public static function cancel( int $user_id, string $notes = '' ): array {
		$err = null;
		$t   = self::transition( $user_id, array( 'called', 'in_progress' ), 'cancelled', 'cancelled', array( 'finished_at' => current_time( 'mysql' ), 'notes' => self::clean_notes( $notes ) ), array(), 'attendance_cancelled', $err );
		return array( $t, $err );
	}

	/**
	 * Transfere a senha ativa para a fila de outro departamento da mesma unidade.
	 * O departamento de origem (e o código) não mudam; só a fila atual.
	 */
	public static function transfer( int $user_id, int $to_department_id, string $notes = '' ): array {
		$current = self::current( $user_id );
		if ( ! $current ) {
			return array( null, __( 'Não há atendimento ativo.', 'rpsga' ) );
		}
		$dest = RPSGA_Departments::find( $to_department_id );
		if ( ! $dest || 'active' !== $dest->status || (int) $dest->unit_id !== (int) $current->unit_id ) {
			return array( null, __( 'Departamento de destino inválido.', 'rpsga' ) );
		}
		if ( (int) $dest->id === (int) $current->queue_department_id ) {
			return array( null, __( 'A senha já está na fila deste departamento.', 'rpsga' ) );
		}

		$err = null;
		$t   = self::transition(
			$user_id,
			array( 'called', 'in_progress' ),
			'transferred',
			'waiting',
			array( 'finished_at' => current_time( 'mysql' ), 'notes' => self::clean_notes( $notes ) ),
			array( 'queue_department_id' => $to_department_id ),
			'attendance_transferred',
			$err
		);
		return array( $t, $err );
	}

	/**
	 * Repete a chamada da senha ativa (aparece de novo no painel).
	 */
	public static function recall( int $user_id ): array {
		$current = self::current( $user_id );
		if ( ! $current ) {
			return array( null, __( 'Não há atendimento ativo.', 'rpsga' ) );
		}
		if ( ! self::insert_call( $current, (int) $current->counter_id, $user_id, current_time( 'mysql' ) ) ) {
			return array( null, __( 'Não foi possível repetir a chamada.', 'rpsga' ) );
		}
		RPSGA_Audit::log( 'ticket_recalled', 'ticket', (int) $current->id, null, null, (int) $current->unit_id );
		RPSGA_Realtime::notify( (int) $current->unit_id, (int) $current->queue_department_id );
		RPSGA_Telegram::after_call( (int) $current->id, (int) $current->counter_id, true );
		return array( $current, null );
	}

	public static function save_notes( int $user_id, string $notes ): ?string {
		global $wpdb;
		$current = self::current( $user_id );
		if ( ! $current ) {
			return __( 'Não há atendimento ativo.', 'rpsga' );
		}
		$wpdb->update( RPSGA_Database::table( 'attendances' ), array( 'notes' => self::clean_notes( $notes ) ), array( 'id' => (int) $current->attendance_id ) );
		return null;
	}

	/**
	 * Histórico de hoje do usuário.
	 */
	public static function history( int $user_id, int $limit = 20 ): array {
		global $wpdb;
		$att = RPSGA_Database::table( 'attendances' );
		$tix = RPSGA_Database::table( 'tickets' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.id, a.status, a.called_at, a.started_at, a.finished_at, t.code
				FROM {$att} a INNER JOIN {$tix} t ON t.id = a.ticket_id
				WHERE a.user_id = %d AND DATE(a.called_at) = %s ORDER BY a.id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				current_time( 'Y-m-d' ),
				max( 1, min( 100, $limit ) )
			)
		);
	}

	private static function clean_notes( string $notes ): ?string {
		$notes = trim( sanitize_textarea_field( $notes ) );
		return '' === $notes ? null : mb_substr( $notes, 0, 2000 );
	}
}
