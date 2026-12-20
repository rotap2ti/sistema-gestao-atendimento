<?php
/**
 * Regras avançadas de fila, por departamento (tabela rpsga_queues).
 *
 * Regras:
 *  - mode `priority_first` (padrão): maior prioridade primeiro; empate pela chegada.
 *  - mode `fifo`: ordem de chegada, ignorando prioridade.
 *  - mode `ratio`: a cada N senhas prioritárias seguidas chama 1 comum (se houver); sem comuns, segue a prioridade.
 *  - `aging_minutes`: quem espera há esse tempo (ou mais) passa à frente de todos, do mais antigo ao mais novo.
 *
 * O estado do modo `ratio` (sequência de prioritárias chamadas hoje) fica na própria linha da fila e é alterado
 * sob bloqueio de linha, na mesma transação que marca a senha como chamada. Sem regra ativa/diferente do padrão, o
 * caminho original de chamada (uma única consulta) é mantido.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Queue_Rules {

	public const MODES    = array( 'priority_first', 'fifo', 'ratio' );
	public const DEFAULTS = array( 'mode' => 'priority_first', 'ratio' => 3, 'aging_minutes' => 0 );

	/** @var array<int,object|null> */
	private static array $rows = array();

	public static function reset_cache(): void {
		self::$rows = array();
	}

	public static function sanitize( $rules ): array {
		$rules = is_array( $rules ) ? $rules : array();
		$mode  = isset( $rules['mode'] ) && in_array( $rules['mode'], self::MODES, true ) ? $rules['mode'] : self::DEFAULTS['mode'];
		return array(
			'mode'          => $mode,
			'ratio'         => max( 1, min( 10, (int) ( $rules['ratio'] ?? self::DEFAULTS['ratio'] ) ) ),
			'aging_minutes' => max( 0, min( 480, (int) ( $rules['aging_minutes'] ?? 0 ) ) ),
		);
	}

	public static function is_default( array $r ): bool {
		return 'priority_first' === $r['mode'] && 0 === (int) $r['aging_minutes'];
	}

	private static function row( int $department_id ): ?object {
		global $wpdb;
		if ( ! array_key_exists( $department_id, self::$rows ) ) {
			$t                           = RPSGA_Database::table( 'queues' );
			self::$rows[ $department_id ] = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE department_id = %d", $department_id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return self::$rows[ $department_id ];
	}

	/** Regras do departamento (inativas ou inexistentes = padrão). */
	public static function rules( int $department_id ): array {
		$row = self::row( $department_id );
		if ( ! $row || 'active' !== $row->status ) {
			return self::DEFAULTS;
		}
		return self::sanitize( json_decode( (string) $row->rules, true ) );
	}

	/** Algum dos departamentos tem regra ativa diferente do padrão? */
	public static function any_custom( array $department_ids ): bool {
		foreach ( $department_ids as $d ) {
			if ( self::custom( (int) $d ) ) {
				return true;
			}
		}
		return false;
	}

	/** Há regra ativa diferente do padrão? */
	public static function custom( int $department_id ): bool {
		return ! self::is_default( self::rules( $department_id ) );
	}

	public static function config( int $department_id ): array {
		$row = self::row( $department_id );
		return array(
			'active' => $row && 'active' === $row->status,
			'rules'  => $row ? self::sanitize( json_decode( (string) $row->rules, true ) ) : self::DEFAULTS,
		);
	}

	public static function save( int $unit_id, int $department_id, array $rules, bool $active, int $user_id = 0 ): ?string {
		global $wpdb;
		$dept = RPSGA_Departments::find( $department_id );
		if ( ! $dept || (int) $dept->unit_id !== $unit_id ) {
			return __( 'Departamento inválido para esta unidade.', 'rpsga' );
		}
		$before = self::config( $department_id );
		$clean  = self::sanitize( $rules );
		$t      = RPSGA_Database::table( 'queues' );
		$now    = current_time( 'mysql' );
		$status = $active ? 'active' : 'inactive';
		$ok     = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$t} (unit_id, department_id, name, rules, status, created_at) VALUES (%d, %d, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE rules = VALUES(rules), status = VALUES(status), streak = 0, streak_date = NULL", // phpcs:ignore WordPress.DB.PreparedSQL
				$unit_id,
				$department_id,
				mb_substr( (string) $dept->name, 0, 120 ),
				wp_json_encode( $clean ),
				$status,
				$now
			)
		);
		if ( false === $ok ) {
			return __( 'Não foi possível salvar as regras.', 'rpsga' );
		}
		self::reset_cache();
		RPSGA_Audit::log( 'queue_rules_updated', 'queue', $department_id, $before, array( 'active' => $active, 'rules' => $clean ), $unit_id );
		return null;
	}

	/* ---------- Estado da sequência (modo ratio) ---------- */

	/** Sequência atual de prioritárias chamadas hoje. $lock=true trava a linha (dentro de transação). */
	public static function streak( int $department_id, bool $lock = false ): int {
		global $wpdb;
		$t   = RPSGA_Database::table( 'queues' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT streak, streak_date FROM {$t} WHERE department_id = %d" . ( $lock ? ' FOR UPDATE' : '' ), $department_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row || $row->streak_date !== current_time( 'Y-m-d' ) ) {
			return 0;
		}
		return (int) $row->streak;
	}

	public static function record_call( int $department_id, int $priority ): void {
		global $wpdb;
		$t     = RPSGA_Database::table( 'queues' );
		$today = current_time( 'Y-m-d' );
		if ( $priority > 0 ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET streak = IF(streak_date = %s, streak + 1, 1), streak_date = %s WHERE department_id = %d", $today, $today, $department_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET streak = 0, streak_date = %s WHERE department_id = %d", $today, $department_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
	}

	/* ---------- Escolha da próxima senha ---------- */

	/**
	 * Primeira senha do departamento segundo as regras. Retorna [linha|null, aged(bool), forced(bool)].
	 */
	public static function head( int $unit_id, int $department_id, ?array $rules = null, ?int $streak = null ): array {
		global $wpdb;
		$rules = $rules ?? self::rules( $department_id );
		$t     = RPSGA_Database::table( 'tickets' );
		$today = current_time( 'Y-m-d' );
		$base  = "SELECT id, code, priority, issued_at, queue_department_id FROM {$t} WHERE unit_id = %d AND queue_department_id = %d AND ticket_date = %s AND status = 'waiting'";
		$args  = array( $unit_id, $department_id, $today );

		if ( $rules['aging_minutes'] > 0 ) {
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $rules['aging_minutes'] * 60 );
			$row    = $wpdb->get_row( $wpdb->prepare( $base . ' AND issued_at <= %s ORDER BY issued_at ASC, id ASC LIMIT 1', array_merge( $args, array( $cutoff ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( $row ) {
				return array( $row, true, false );
			}
		}
		if ( 'fifo' === $rules['mode'] ) {
			return array( $wpdb->get_row( $wpdb->prepare( $base . ' ORDER BY issued_at ASC, id ASC LIMIT 1', $args ) ), false, false ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( 'ratio' === $rules['mode'] ) {
			$streak = $streak ?? self::streak( $department_id );
			if ( $streak >= $rules['ratio'] ) {
				$row = $wpdb->get_row( $wpdb->prepare( $base . ' AND priority = 0 ORDER BY issued_at ASC, id ASC LIMIT 1', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( $row ) {
					return array( $row, false, true );
				}
			}
		}
		return array( $wpdb->get_row( $wpdb->prepare( $base . ' ORDER BY ' . RPSGA_Queues::ORDER . ' LIMIT 1', $args ) ), false, false ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Escolhe e trava a próxima senha entre os departamentos elegíveis. Deve rodar dentro de transação.
	 * Atualiza a sequência (ratio) do departamento escolhido. Retorna a linha ou null.
	 */
	public static function pick( int $unit_id, array $eligible ): ?object {
		global $wpdb;
		$tix = RPSGA_Database::table( 'tickets' );
		sort( $eligible );

		for ( $attempt = 0; $attempt < 6; $attempt++ ) {
			self::reset_cache();
			$best     = null;
			$best_key = null;
			$streaks  = array();
			foreach ( $eligible as $dept ) {
				$rules = self::rules( (int) $dept );
				// Trava a linha da fila (ordem crescente de departamento) para decidir o ratio sem corrida.
				$streaks[ $dept ] = self::row( (int) $dept ) ? self::streak( (int) $dept, true ) : 0;
				list( $row, $aged, $forced ) = self::head( $unit_id, (int) $dept, $rules, $streaks[ $dept ] );
				if ( ! $row ) {
					continue;
				}
				$key = array( $aged ? 1 : 0, $forced ? 1 : 0, (int) $row->priority, -strtotime( $row->issued_at ), -(int) $row->id );
				if ( null === $best_key || $key > $best_key ) {
					$best     = $row;
					$best_key = $key;
				}
			}
			if ( ! $best ) {
				return null;
			}
			$locked = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$tix} WHERE id = %d AND status = 'waiting' FOR UPDATE SKIP LOCKED", (int) $best->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( null === $locked && '' !== (string) $wpdb->last_error ) {
				$locked = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$tix} WHERE id = %d AND status = 'waiting' FOR UPDATE", (int) $best->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			}
			if ( $locked ) {
				if ( self::row( (int) $best->queue_department_id ) ) {
					self::record_call( (int) $best->queue_department_id, (int) $best->priority );
				}
				return $best;
			}
			// Outra chamada levou esta senha: reavalia.
		}
		return null;
	}

	/* ---------- Ordem exibida (posição na fila) ---------- */

	/**
	 * Senhas aguardando de um departamento na ordem real de chamada, simulando as regras.
	 */
	public static function ordered( int $unit_id, int $department_id, int $limit = 100 ): array {
		global $wpdb;
		$rules = self::rules( $department_id );
		$t     = RPSGA_Database::table( 'tickets' );
		$pool  = (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE unit_id = %d AND queue_department_id = %d AND ticket_date = %s AND status = 'waiting' ORDER BY issued_at ASC, id ASC LIMIT 2000", $unit_id, $department_id, current_time( 'Y-m-d' ) ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		$streak = self::streak( $department_id );
		$cutoff = $rules['aging_minutes'] > 0 ? gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $rules['aging_minutes'] * 60 ) : null;
		$out    = array();
		$limit  = max( 1, min( 2000, $limit ) );

		while ( $pool && count( $out ) < $limit ) {
			$idx = null;
			if ( null !== $cutoff ) { // pool está em ordem de chegada: o primeiro envelhecido é o mais antigo.
				foreach ( $pool as $i => $r ) {
					if ( $r->issued_at <= $cutoff ) {
						$idx = $i;
					}
					break;
				}
			}
			if ( null === $idx && 'fifo' === $rules['mode'] ) {
				$idx = array_key_first( $pool );
			}
			if ( null === $idx && 'ratio' === $rules['mode'] && $streak >= $rules['ratio'] ) {
				foreach ( $pool as $i => $r ) {
					if ( 0 === (int) $r->priority ) {
						$idx = $i;
						break;
					}
				}
			}
			if ( null === $idx ) {
				$best = null;
				foreach ( $pool as $i => $r ) {
					if ( null === $best || (int) $r->priority > (int) $pool[ $best ]->priority ) {
						$best = $i; // empate: mantém o mais antigo (pool já ordenado por chegada).
					}
				}
				$idx = $best;
			}
			$pick = $pool[ $idx ];
			unset( $pool[ $idx ] );
			$streak = (int) $pick->priority > 0 ? $streak + 1 : 0;
			$out[]  = $pick;
		}
		return $out;
	}

	/** Quantas senhas estão à frente desta (apenas aguardando). */
	public static function ahead_of( object $ticket ): int {
		global $wpdb;
		$dept = (int) $ticket->queue_department_id;
		$t    = RPSGA_Database::table( 'tickets' );
		if ( self::custom( $dept ) ) {
			foreach ( self::ordered( (int) $ticket->unit_id, $dept, 2000 ) as $i => $r ) {
				if ( (int) $r->id === (int) $ticket->id ) {
					return $i;
				}
			}
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t} WHERE unit_id = %d AND queue_department_id = %d AND ticket_date = %s AND status = 'waiting'
				AND ( priority > %d OR ( priority = %d AND ( issued_at < %s OR ( issued_at = %s AND id < %d ) ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL
				(int) $ticket->unit_id,
				$dept,
				current_time( 'Y-m-d' ),
				(int) $ticket->priority,
				(int) $ticket->priority,
				$ticket->issued_at,
				$ticket->issued_at,
				(int) $ticket->id
			)
		);
	}
}
