<?php
/**
 * Relatórios e indicadores.
 *
 * Definições (valem para dashboard, relatórios e exportações):
 *  - Universo: senhas cuja data de emissão (ticket_date) está no período.
 *  - Espera: da emissão até a PRIMEIRA chamada da senha (uma senha transferida não
 *    reinicia a espera). Só entram senhas que chegaram a ser chamadas.
 *  - Duração do atendimento: início até o fim, só de atendimentos concluídos.
 *  - Departamento: nas métricas de senha, é a fila atual da senha; nas de atendimento,
 *    o departamento em que o atendimento ocorreu (attendances.department_id).
 *  - Atendente/guichê: restringem as senhas àquelas que tiveram atendimento deles.
 *
 * O escopo do usuário (unidades e, se restrito, departamentos) é aplicado SEMPRE
 * em normalize_filters(); as consultas só recebem filtros já normalizados.
 * Nenhum dado pessoal do atendido (nome, observações) é lido por este módulo.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Reports {

	public const MAX_DAYS = 366;

	/**
	 * Valida e completa os filtros, aplicando o escopo do usuário.
	 *
	 * Chaves de saída: from, to, unit_id, department_id, user_id, counter_id, category_id, status,
	 * unit_ids (null = sem restrição), department_ids (vazio = sem restrição de departamento).
	 */
	public static function normalize_filters( array $raw, ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();
		$today   = current_time( 'Y-m-d' );

		$date = static function ( $v, string $fallback ): string {
			$v = is_string( $v ) ? trim( $v ) : '';
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ) {
				$d = DateTime::createFromFormat( 'Y-m-d', $v );
				if ( $d && $d->format( 'Y-m-d' ) === $v ) {
					return $v;
				}
			}
			return $fallback;
		};

		$from = $date( $raw['from'] ?? '', $today );
		$to   = $date( $raw['to'] ?? '', $today );
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
		$limit_from = ( new DateTime( $to ) )->modify( '-' . ( self::MAX_DAYS - 1 ) . ' days' )->format( 'Y-m-d' );
		if ( $from < $limit_from ) {
			$from = $limit_from;
		}

		$status = isset( $raw['status'] ) ? sanitize_key( (string) $raw['status'] ) : '';
		if ( ! in_array( $status, RPSGA_Tickets::STATUSES, true ) ) {
			$status = '';
		}

		$unit_id = isset( $raw['unit_id'] ) ? absint( $raw['unit_id'] ) : 0;

		return array(
			'from'           => $from,
			'to'             => $to,
			'unit_id'        => $unit_id,
			'department_id'  => isset( $raw['department_id'] ) ? absint( $raw['department_id'] ) : 0,
			'user_id'        => isset( $raw['user_id'] ) ? absint( $raw['user_id'] ) : 0,
			'counter_id'     => isset( $raw['counter_id'] ) ? absint( $raw['counter_id'] ) : 0,
			'category_id'    => isset( $raw['category_id'] ) ? absint( $raw['category_id'] ) : 0,
			'status'         => $status,
			'unit_ids'       => RPSGA_Auth::effective_unit_ids( $unit_id, $user_id ),
			'department_ids' => RPSGA_Auth::restricted_department_ids( $user_id ),
		);
	}

	/* ---------- Construção do WHERE ---------- */

	/**
	 * Condições sobre a senha (alias t). $dept_col: coluna usada pelo filtro de departamento.
	 *
	 * @return array{0:string[],1:array}
	 */
	private static function ticket_conditions( array $f, string $dept_col ): array {
		global $wpdb;
		$att   = RPSGA_Database::table( 'attendances' );
		$where = array( 't.ticket_date BETWEEN %s AND %s' );
		$args  = array( $f['from'], $f['to'] );

		if ( null !== $f['unit_ids'] ) {
			if ( ! $f['unit_ids'] ) {
				$where[] = '1=0';
			} else {
				$where[] = 't.unit_id IN (' . implode( ',', array_fill( 0, count( $f['unit_ids'] ), '%d' ) ) . ')';
				$args    = array_merge( $args, $f['unit_ids'] );
			}
		}
		if ( ! empty( $f['department_ids'] ) ) {
			$where[] = $dept_col . ' IN (' . implode( ',', array_fill( 0, count( $f['department_ids'] ), '%d' ) ) . ')';
			$args    = array_merge( $args, $f['department_ids'] );
		}
		if ( $f['department_id'] ) {
			$where[] = $dept_col . ' = %d';
			$args[]  = $f['department_id'];
		}
		if ( $f['category_id'] ) {
			$where[] = 't.category_id = %d';
			$args[]  = $f['category_id'];
		}
		if ( '' !== $f['status'] ) {
			$where[] = 't.status = %s';
			$args[]  = $f['status'];
		}
		return array( $where, $args );
	}

	/**
	 * Filtros de nível senha: atendente e guichê viram EXISTS sobre os atendimentos.
	 */
	private static function ticket_where( array $f ): array {
		$att = RPSGA_Database::table( 'attendances' );
		list( $where, $args ) = self::ticket_conditions( $f, 't.queue_department_id' );
		if ( $f['user_id'] || $f['counter_id'] ) {
			$sub = "EXISTS (SELECT 1 FROM {$att} x WHERE x.ticket_id = t.id";
			if ( $f['user_id'] ) {
				$sub   .= ' AND x.user_id = %d';
				$args[] = $f['user_id'];
			}
			if ( $f['counter_id'] ) {
				$sub   .= ' AND x.counter_id = %d';
				$args[] = $f['counter_id'];
			}
			$where[] = $sub . ')';
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * Filtros de nível atendimento (alias a, junto com t).
	 */
	private static function attendance_where( array $f ): array {
		list( $where, $args ) = self::ticket_conditions( $f, 'a.department_id' );
		if ( $f['user_id'] ) {
			$where[] = 'a.user_id = %d';
			$args[]  = $f['user_id'];
		}
		if ( $f['counter_id'] ) {
			$where[] = 'a.counter_id = %d';
			$args[]  = $f['counter_id'];
		}
		return array( implode( ' AND ', $where ), $args );
	}

	private static function rows( string $sql, array $args ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Expressões agregadas de atendimento (precisam dos aliases t e a). */
	private static function att_aggregates(): string {
		$att = RPSGA_Database::table( 'attendances' );
		$first = "a.id = (SELECT MIN(f.id) FROM {$att} f WHERE f.ticket_id = a.ticket_id)";
		return "COUNT(*) AS attendances,
			SUM(a.status = 'finished') AS finished,
			SUM(a.status = 'no_show') AS no_show,
			SUM(a.status = 'cancelled') AS cancelled,
			SUM(a.status = 'transferred') AS transferred,
			AVG(CASE WHEN {$first} THEN TIMESTAMPDIFF(SECOND, t.issued_at, a.called_at) END) AS avg_wait,
			MAX(CASE WHEN {$first} THEN TIMESTAMPDIFF(SECOND, t.issued_at, a.called_at) END) AS max_wait,
			AVG(CASE WHEN a.status = 'finished' THEN TIMESTAMPDIFF(SECOND, a.started_at, a.finished_at) END) AS avg_service,
			MAX(CASE WHEN a.status = 'finished' THEN TIMESTAMPDIFF(SECOND, a.started_at, a.finished_at) END) AS max_service,
			SUM(CASE WHEN a.status = 'finished' THEN TIMESTAMPDIFF(SECOND, a.started_at, a.finished_at) ELSE 0 END) AS total_service";
	}

	private static function clean_agg( object $r ): array {
		$int = static fn( $v ): int => (int) $v;
		$sec = static fn( $v ): ?int => null === $v ? null : (int) round( (float) $v );
		return array(
			'attendances'   => $int( $r->attendances ?? 0 ),
			'finished'      => $int( $r->finished ?? 0 ),
			'no_show'       => $int( $r->no_show ?? 0 ),
			'cancelled'     => $int( $r->cancelled ?? 0 ),
			'transferred'   => $int( $r->transferred ?? 0 ),
			'avg_wait'      => $sec( $r->avg_wait ?? null ),
			'max_wait'      => $sec( $r->max_wait ?? null ),
			'avg_service'   => $sec( $r->avg_service ?? null ),
			'max_service'   => $sec( $r->max_service ?? null ),
			'total_service' => $int( $r->total_service ?? 0 ),
		);
	}

	/* ---------- Indicadores ---------- */

	/**
	 * Resumo geral: contagens por situação da senha + tempos.
	 */
	public static function summary( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );

		list( $tw, $targs ) = self::ticket_where( $f );
		$counts = array( 'issued' => 0, 'waiting' => 0, 'called' => 0, 'in_progress' => 0, 'finished' => 0, 'cancelled' => 0, 'no_show' => 0 );
		foreach ( self::rows( "SELECT t.status, COUNT(*) AS total FROM {$tix} t WHERE {$tw} GROUP BY t.status", $targs ) as $r ) {
			if ( isset( $counts[ $r->status ] ) ) {
				$counts[ $r->status ] = (int) $r->total;
			}
			$counts['issued'] += (int) $r->total;
		}

		list( $aw, $aargs ) = self::attendance_where( $f );
		$agg = self::rows( 'SELECT ' . self::att_aggregates() . " FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw}", $aargs );

		// finished/no_show/cancelled do resumo são da SENHA (situação atual); os do atendimento ficam só nas tabelas por atendente/departamento.
		$agg = self::clean_agg( $agg ? $agg[0] : (object) array() );
		unset( $agg['finished'], $agg['no_show'], $agg['cancelled'] );

		return array_merge( $counts, $agg );
	}

	/**
	 * Produtividade por atendente (atendimentos do período).
	 */
	public static function by_attendant( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );
		list( $aw, $aargs ) = self::attendance_where( $f );

		$out = array();
		foreach ( self::rows( 'SELECT a.user_id, ' . self::att_aggregates() . " FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw} GROUP BY a.user_id ORDER BY finished DESC, attendances DESC", $aargs ) as $r ) {
			$user  = get_userdata( (int) $r->user_id );
			$out[] = array_merge(
				array(
					'user_id' => (int) $r->user_id,
					'name'    => $user ? (string) $user->display_name : sprintf( /* translators: %d user id */ __( 'Usuário #%d', 'rpsga' ), (int) $r->user_id ),
				),
				self::clean_agg( $r )
			);
		}
		return $out;
	}

	/**
	 * Por departamento: emitidas (origem) e atendimentos (onde ocorreram).
	 */
	public static function by_department( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );

		$names = RPSGA_Departments::map();
		$rows  = array();

		// Emitidas por departamento de origem (respeita o escopo, mas o filtro de departamento é o do atendimento).
		$fi = $f;
		list( $where, $args ) = self::ticket_conditions( $fi, 't.department_id' );
		if ( $f['user_id'] || $f['counter_id'] ) {
			$sub = "EXISTS (SELECT 1 FROM {$att} x WHERE x.ticket_id = t.id";
			if ( $f['user_id'] ) {
				$sub   .= ' AND x.user_id = %d';
				$args[] = $f['user_id'];
			}
			if ( $f['counter_id'] ) {
				$sub   .= ' AND x.counter_id = %d';
				$args[] = $f['counter_id'];
			}
			$where[] = $sub . ')';
		}
		foreach ( self::rows( "SELECT t.department_id, COUNT(*) AS issued FROM {$tix} t WHERE " . implode( ' AND ', $where ) . ' GROUP BY t.department_id', $args ) as $r ) {
			$id          = (int) $r->department_id;
			$rows[ $id ] = array( 'department_id' => $id, 'name' => $names[ $id ] ?? '#' . $id, 'issued' => (int) $r->issued ) + self::clean_agg( (object) array() );
		}

		list( $aw, $aargs ) = self::attendance_where( $f );
		foreach ( self::rows( 'SELECT a.department_id, ' . self::att_aggregates() . " FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw} GROUP BY a.department_id", $aargs ) as $r ) {
			$id   = (int) $r->department_id;
			$base = $rows[ $id ] ?? array( 'department_id' => $id, 'name' => $names[ $id ] ?? '#' . $id, 'issued' => 0 );
			$rows[ $id ] = array_merge( $base, self::clean_agg( $r ) );
		}

		$rows = array_values( $rows );
		usort( $rows, static fn( $a, $b ) => strcasecmp( (string) $a['name'], (string) $b['name'] ) );
		return $rows;
	}

	/**
	 * Por categoria (nível senha) com tempos médios.
	 */
	public static function by_category( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );
		$names = RPSGA_Categories::map();

		list( $tw, $targs ) = self::ticket_where( $f );
		$rows = array();
		foreach ( self::rows( "SELECT t.category_id, COUNT(*) AS issued, SUM(t.status='finished') AS finished, SUM(t.status='cancelled') AS cancelled, SUM(t.status='no_show') AS no_show, SUM(t.status='waiting') AS waiting FROM {$tix} t WHERE {$tw} GROUP BY t.category_id", $targs ) as $r ) {
			$id          = (int) $r->category_id;
			$rows[ $id ] = array(
				'category_id' => $id,
				'name'        => $names[ $id ] ?? '#' . $id,
				'issued'      => (int) $r->issued,
				'finished'    => (int) $r->finished,
				'cancelled'   => (int) $r->cancelled,
				'no_show'     => (int) $r->no_show,
				'waiting'     => (int) $r->waiting,
				'avg_wait'    => null,
				'avg_service' => null,
			);
		}

		list( $aw, $aargs ) = self::attendance_where( $f );
		foreach ( self::rows( 'SELECT t.category_id, ' . self::att_aggregates() . " FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw} GROUP BY t.category_id", $aargs ) as $r ) {
			$id = (int) $r->category_id;
			if ( isset( $rows[ $id ] ) ) {
				$agg                      = self::clean_agg( $r );
				$rows[ $id ]['avg_wait']    = $agg['avg_wait'];
				$rows[ $id ]['avg_service'] = $agg['avg_service'];
			}
		}
		$rows = array_values( $rows );
		usort( $rows, static fn( $a, $b ) => $b['issued'] <=> $a['issued'] );
		return $rows;
	}

	/**
	 * Por guichê (atendimentos).
	 */
	public static function by_counter( array $f ): array {
		global $wpdb;
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );

		$names = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, label, display_name FROM ' . RPSGA_Database::table( 'counters' ) ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$names[ (int) $c->id ] = '' !== (string) $c->display_name ? $c->display_name : $c->label;
		}

		list( $aw, $aargs ) = self::attendance_where( $f );
		$out = array();
		foreach ( self::rows( 'SELECT a.counter_id, ' . self::att_aggregates() . " FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw} GROUP BY a.counter_id ORDER BY attendances DESC", $aargs ) as $r ) {
			$id    = (int) $r->counter_id;
			$out[] = array_merge( array( 'counter_id' => $id, 'name' => $names[ $id ] ?? ( $id ? '#' . $id : '—' ) ), self::clean_agg( $r ) );
		}
		return $out;
	}

	/**
	 * Senhas emitidas por hora do dia (horários de pico). Sempre 24 posições.
	 *
	 * @return int[] hora => total
	 */
	public static function by_hour( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		list( $tw, $targs ) = self::ticket_where( $f );
		$out = array_fill( 0, 24, 0 );
		foreach ( self::rows( "SELECT HOUR(t.issued_at) AS h, COUNT(*) AS total FROM {$tix} t WHERE {$tw} GROUP BY h", $targs ) as $r ) {
			$out[ (int) $r->h ] = (int) $r->total;
		}
		return $out;
	}

	/**
	 * Emitidas e concluídas por dia.
	 */
	public static function by_day( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		list( $tw, $targs ) = self::ticket_where( $f );
		$out = array();
		foreach ( self::rows( "SELECT t.ticket_date AS d, COUNT(*) AS issued, SUM(t.status='finished') AS finished FROM {$tix} t WHERE {$tw} GROUP BY t.ticket_date ORDER BY t.ticket_date", $targs ) as $r ) {
			$out[] = array( 'date' => $r->d, 'issued' => (int) $r->issued, 'finished' => (int) $r->finished );
		}
		return $out;
	}

	/* ---------- Tempo real (dashboard) ---------- */

	/**
	 * Há quantos segundos a senha mais antiga ainda aguardando foi emitida (null = fila vazia).
	 */
	public static function oldest_waiting( array $f ): ?int {
		$tix = RPSGA_Database::table( 'tickets' );
		list( $tw, $targs ) = self::ticket_where( $f );
		$r = self::rows( "SELECT MIN(t.issued_at) AS oldest FROM {$tix} t WHERE {$tw} AND t.status = 'waiting'", $targs );
		if ( ! $r || empty( $r[0]->oldest ) ) {
			return null;
		}
		return max( 0, strtotime( current_time( 'mysql' ) . ' UTC' ) - strtotime( $r[0]->oldest . ' UTC' ) );
	}

	/**
	 * Atendimentos em curso (chamada ou em andamento), um por atendente.
	 *
	 * @return array<int,array{code:string,status:string,since:string}> user_id => dados
	 */
	public static function active_attendances( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );
		list( $aw, $aargs ) = self::attendance_where( $f );
		$out = array();
		foreach ( self::rows( "SELECT a.user_id, a.status, a.called_at, a.started_at, t.code FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw} AND a.status IN ('called','in_progress') ORDER BY a.id", $aargs ) as $r ) {
			$out[ (int) $r->user_id ] = array(
				'code'   => $r->code,
				'status' => $r->status,
				'since'  => 'in_progress' === $r->status && $r->started_at ? $r->started_at : $r->called_at,
			);
		}
		return $out;
	}

	/**
	 * Situação das filas por departamento (fila atual da senha).
	 *
	 * @return array<int,array{waiting:int,active:int,finished:int,issued:int}>
	 */
	public static function queue_status_by_department( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		list( $tw, $targs ) = self::ticket_where( $f );
		$out = array();
		foreach ( self::rows( "SELECT t.queue_department_id AS d, SUM(t.status='waiting') AS w, SUM(t.status IN ('called','in_progress')) AS a, SUM(t.status='finished') AS f, COUNT(*) AS n FROM {$tix} t WHERE {$tw} GROUP BY t.queue_department_id", $targs ) as $r ) {
			$out[ (int) $r->d ] = array( 'waiting' => (int) $r->w, 'active' => (int) $r->a, 'finished' => (int) $r->f, 'issued' => (int) $r->n );
		}
		return $out;
	}

	/**
	 * Atendentes que têm atendimento no período/escopo (para o filtro de relatórios).
	 *
	 * @return array<int,string> user_id => nome
	 */
	public static function attendants_in_scope( array $f ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );
		$g   = $f;
		$g['user_id'] = 0;
		$g['counter_id'] = 0;
		list( $aw, $aargs ) = self::attendance_where( $g );
		$out = array();
		foreach ( self::rows( "SELECT DISTINCT a.user_id FROM {$tix} t INNER JOIN {$att} a ON a.ticket_id = t.id WHERE {$aw}", $aargs ) as $r ) {
			$u = get_userdata( (int) $r->user_id );
			$out[ (int) $r->user_id ] = $u ? (string) $u->display_name : '#' . (int) $r->user_id;
		}
		asort( $out );
		return $out;
	}

	/**
	 * Guichês das unidades visíveis ao usuário.
	 *
	 * @return array<int,string> id => nome
	 */
	public static function counters_in_scope( array $f ): array {
		$names = array();
		$all   = self::counter_names();
		global $wpdb;
		foreach ( (array) $wpdb->get_results( 'SELECT id, unit_id FROM ' . RPSGA_Database::table( 'counters' ) ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( null === $f['unit_ids'] || in_array( (int) $c->unit_id, $f['unit_ids'], true ) ) {
				$names[ (int) $c->id ] = $all[ (int) $c->id ] ?? '#' . (int) $c->id;
			}
		}
		return $names;
	}

	/* ---------- Listagem detalhada ---------- */

	public static function detail_count( array $f ): int {
		$tix = RPSGA_Database::table( 'tickets' );
		list( $tw, $targs ) = self::ticket_where( $f );
		$r = self::rows( "SELECT COUNT(*) AS total FROM {$tix} t WHERE {$tw}", $targs );
		return $r ? (int) $r[0]->total : 0;
	}

	/**
	 * Uma página de senhas (mais recentes primeiro). $before_id permite paginação por chave
	 * (usada nas exportações para não carregar tudo em memória).
	 */
	public static function detail( array $f, int $limit = 30, int $offset = 0, int $before_id = 0 ): array {
		$tix = RPSGA_Database::table( 'tickets' );
		$att = RPSGA_Database::table( 'attendances' );
		list( $tw, $targs ) = self::ticket_where( $f );
		if ( $before_id ) {
			$tw     .= ' AND t.id < %d';
			$targs[] = $before_id;
		}
		$targs[] = max( 1, $limit );
		$targs[] = max( 0, $offset );

		$rows = self::rows(
			"SELECT t.id, t.code, t.unit_id, t.department_id, t.queue_department_id, t.category_id, t.status, t.issued_at,
				fa.called_at AS first_called_at, la.started_at, la.finished_at, la.status AS att_status, la.user_id, la.counter_id
			FROM {$tix} t
			LEFT JOIN {$att} fa ON fa.id = (SELECT MIN(i.id) FROM {$att} i WHERE i.ticket_id = t.id)
			LEFT JOIN {$att} la ON la.id = (SELECT MAX(j.id) FROM {$att} j WHERE j.ticket_id = t.id)
			WHERE {$tw} ORDER BY t.id DESC LIMIT %d OFFSET %d",
			$targs
		);

		$units = RPSGA_Units::map();
		$depts = RPSGA_Departments::map();
		$cats  = RPSGA_Categories::map();
		$cnts  = self::counter_names();
		$stat  = RPSGA_Tickets::status_labels();

		$out = array();
		foreach ( $rows as $r ) {
			$wait    = $r->first_called_at ? max( 0, strtotime( $r->first_called_at ) - strtotime( $r->issued_at ) ) : null;
			$service = ( 'finished' === $r->att_status && $r->started_at && $r->finished_at ) ? max( 0, strtotime( $r->finished_at ) - strtotime( $r->started_at ) ) : null;
			$user    = $r->user_id ? get_userdata( (int) $r->user_id ) : false;
			$out[]   = array(
				'id'          => (int) $r->id,
				'code'        => $r->code,
				'unit'        => $units[ (int) $r->unit_id ] ?? '',
				'department'  => $depts[ (int) $r->queue_department_id ] ?? '',
				'origin'      => $depts[ (int) $r->department_id ] ?? '',
				'category'    => $cats[ (int) $r->category_id ] ?? '',
				'status'      => $stat[ $r->status ] ?? $r->status,
				'issued_at'   => $r->issued_at,
				'called_at'   => $r->first_called_at,
				'started_at'  => $r->started_at,
				'finished_at' => $r->finished_at,
				'wait'        => $wait,
				'service'     => $service,
				'attendant'   => $user ? (string) $user->display_name : '',
				'counter'     => $r->counter_id ? ( $cnts[ (int) $r->counter_id ] ?? '' ) : '',
			);
		}
		return $out;
	}

	private static function counter_names(): array {
		global $wpdb;
		static $cache = null;
		if ( null === $cache ) {
			$cache = array();
			foreach ( (array) $wpdb->get_results( 'SELECT id, label, display_name FROM ' . RPSGA_Database::table( 'counters' ) ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$cache[ (int) $c->id ] = '' !== (string) $c->display_name ? $c->display_name : $c->label;
			}
		}
		return $cache;
	}

	/**
	 * Percorre toda a listagem em blocos (para exportações).
	 *
	 * @return Generator<int,array>
	 */
	public static function detail_iterator( array $f, int $chunk = 1000 ): Generator {
		$before = 0;
		do {
			$rows = self::detail( $f, $chunk, 0, $before );
			foreach ( $rows as $row ) {
				yield $row;
			}
			$before = $rows ? (int) end( $rows )['id'] : 0;
		} while ( count( $rows ) === $chunk );
	}

	/* ---------- Utilitários ---------- */

	public static function format_duration( ?int $seconds ): string {
		if ( null === $seconds ) {
			return '';
		}
		$seconds = max( 0, $seconds );
		return sprintf( '%02d:%02d:%02d', intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 );
	}

	public static function format_datetime( ?string $mysql ): string {
		return $mysql ? gmdate( 'd/m/Y H:i:s', strtotime( $mysql . ' UTC' ) ) : '';
	}

	public static function format_date( string $ymd ): string {
		return gmdate( 'd/m/Y', strtotime( $ymd . ' UTC' ) );
	}

	/**
	 * Descrição legível dos filtros ativos (para cabeçalho de exportações).
	 */
	public static function describe_filters( array $f ): array {
		$out   = array();
		$out[] = array( __( 'Período', 'rpsga' ), self::format_date( $f['from'] ) . ' — ' . self::format_date( $f['to'] ) );
		$out[] = array( __( 'Unidade', 'rpsga' ), $f['unit_id'] ? ( RPSGA_Units::map()[ $f['unit_id'] ] ?? '#' . $f['unit_id'] ) : __( 'Todas as permitidas', 'rpsga' ) );
		$out[] = array( __( 'Departamento', 'rpsga' ), $f['department_id'] ? ( RPSGA_Departments::map()[ $f['department_id'] ] ?? '#' . $f['department_id'] ) : __( 'Todos', 'rpsga' ) );
		$user  = $f['user_id'] ? get_userdata( $f['user_id'] ) : false;
		$out[] = array( __( 'Atendente', 'rpsga' ), $f['user_id'] ? ( $user ? $user->display_name : '#' . $f['user_id'] ) : __( 'Todos', 'rpsga' ) );
		$out[] = array( __( 'Guichê', 'rpsga' ), $f['counter_id'] ? ( self::counter_names()[ $f['counter_id'] ] ?? '#' . $f['counter_id'] ) : __( 'Todos', 'rpsga' ) );
		$out[] = array( __( 'Categoria', 'rpsga' ), $f['category_id'] ? ( RPSGA_Categories::map()[ $f['category_id'] ] ?? '#' . $f['category_id'] ) : __( 'Todas', 'rpsga' ) );
		$out[] = array( __( 'Situação', 'rpsga' ), '' !== $f['status'] ? ( RPSGA_Tickets::status_labels()[ $f['status'] ] ?? $f['status'] ) : __( 'Todas', 'rpsga' ) );
		return $out;
	}
}
