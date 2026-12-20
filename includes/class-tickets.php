<?php
/**
 * Emissão e consulta de senhas.
 *
 * A numeração é atômica: a linha de rpsga_sequences é bloqueada com
 * SELECT ... FOR UPDATE dentro de uma transação InnoDB e a senha é inserida
 * na mesma transação. A UNIQUE KEY de rpsga_tickets é uma segunda barreira.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Tickets {

	public const STATUSES = array( 'waiting', 'called', 'in_progress', 'finished', 'cancelled', 'no_show' );

	/** Data fixa usada como chave da sequência quando a numeração não reinicia diariamente. */
	private const CONTINUOUS_DATE = '2000-01-01';

	public static function status_labels(): array {
		return array(
			'waiting'     => __( 'Aguardando', 'rpsga' ),
			'called'      => __( 'Chamada', 'rpsga' ),
			'in_progress' => __( 'Em atendimento', 'rpsga' ),
			'finished'    => __( 'Concluída', 'rpsga' ),
			'cancelled'   => __( 'Cancelada', 'rpsga' ),
			'no_show'     => __( 'Ausente', 'rpsga' ),
		);
	}

	/**
	 * Emite uma senha.
	 *
	 * @return array{0:?object,1:?string} [senha, mensagem de erro]
	 */
	/**
	 * Normaliza um nome digitado pelo cliente: só letras, espaço, apóstrofo, hífen e ponto;
	 * até 60 caracteres; se vier todo em maiúsculas ou minúsculas, vira "Nome Próprio".
	 */
	public static function clean_name( string $name ): string {
		$name = sanitize_text_field( $name );
		$name = (string) preg_replace( "/[^\p{L}\p{M}\s'\-\.]/u", '', $name );
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		$name = mb_substr( $name, 0, 60 );
		if ( '' !== $name && ( mb_strtolower( $name ) === $name || mb_strtoupper( $name ) === $name ) ) {
			$name = mb_convert_case( $name, MB_CASE_TITLE );
		}
		return $name;
	}

	public static function issue( int $unit_id, int $department_id, int $category_id, ?string $client_name = null, ?string $notes = null, int $priority_floor = 0, int $member_id = 0 ): array {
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

		$use_cat_prefix = (int) $cat->priority > 0 && '' !== (string) $cat->prefix;
		$prefix         = $use_cat_prefix ? (string) $cat->prefix : (string) $dept->prefix;
		// Prefixo da categoria => numeração compartilhada por unidade (department_id = 0) para não repetir códigos.
		$seq_dept = $use_cat_prefix ? 0 : $department_id;
		$today    = current_time( 'Y-m-d' );
		$seq_date = '1' === (string) RPSGA_Settings::get( 'daily_reset', '1' ) ? $today : self::CONTINUOUS_DATE;

		$seq   = RPSGA_Database::table( 'sequences' );
		$tix   = RPSGA_Database::table( 'tickets' );
		$limit = (int) $dept->max_tickets_per_day;

		// A linha da sequência é criada fora da transação (autocommit): assim, duas
		// emissões simultâneas no primeiro uso do dia não disputam locks de inserção
		// (INSERT IGNORE seguido de FOR UPDATE em transações concorrentes causa deadlock).
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$seq} (unit_id, department_id, category_id, seq_date, last_number) VALUES (%d, %d, %d, %s, 0)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$unit_id,
				$seq_dept,
				$category_id,
				$seq_date
			)
		);

		$wpdb->query( 'START TRANSACTION' );

		try {
			// Com limite diário, serializa por departamento (ordem fixa de locks: departamento, depois sequência)
			// para que o limite valha mesmo entre categorias com sequências diferentes.
			if ( $limit > 0 ) {
				$dept_table = RPSGA_Database::table( 'departments' );
				$wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$dept_table} WHERE id = %d FOR UPDATE", $department_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, last_number FROM {$seq} WHERE unit_id = %d AND department_id = %d AND category_id = %d AND seq_date = %s FOR UPDATE", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$unit_id,
					$seq_dept,
					$category_id,
					$seq_date
				)
			);
			if ( ! $row ) {
				throw new RuntimeException( 'sequence row missing: ' . $wpdb->last_error );
			}

			if ( $limit > 0 ) {
				$issued_today = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT COUNT(*) FROM {$tix} WHERE department_id = %d AND ticket_date = %s", $department_id, $today ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( $issued_today >= $limit ) {
					$wpdb->query( 'ROLLBACK' );
					return array( null, __( 'O limite diário de senhas deste departamento foi atingido.', 'rpsga' ) );
				}
			}

			$number = (int) $row->last_number + 1;
			if ( false === $wpdb->update( $seq, array( 'last_number' => $number ), array( 'id' => (int) $row->id ), array( '%d' ), array( '%d' ) ) ) {
				throw new RuntimeException( 'sequence update failed: ' . $wpdb->last_error );
			}

			$now  = current_time( 'mysql' );
			$code = $prefix . str_pad( (string) $number, 3, '0', STR_PAD_LEFT );

			$inserted = $wpdb->insert(
				$tix,
				array(
					'unit_id'       => $unit_id,
					'department_id' => $department_id,
					'queue_department_id' => $department_id,
					'category_id'   => $category_id,
					'ticket_date'   => $today,
					'number'        => $number,
					'code'          => $code,
					'priority'      => max( (int) $cat->priority, $priority_floor ),
					'status'        => 'waiting',
					'client_name'   => $client_name ? mb_substr( sanitize_text_field( $client_name ), 0, 190 ) : null,
					'member_id'     => max( 0, $member_id ),
					'notes'         => $notes ? sanitize_textarea_field( $notes ) : null,
					'public_token'  => wp_generate_password( 32, false ),
					'issued_at'     => $now,
					'updated_at'    => $now,
				)
			);
			if ( ! $inserted ) {
				throw new RuntimeException( 'ticket insert failed: ' . $wpdb->last_error );
			}

			$ticket_id = (int) $wpdb->insert_id;
			$wpdb->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			RPSGA_Logger::error( 'Falha na emissão de senha', array( 'erro' => $e->getMessage() ) );
			return array( null, __( 'Não foi possível emitir a senha. Tente novamente.', 'rpsga' ) );
		}

		RPSGA_Audit::log( 'ticket_issued', 'ticket', $ticket_id, null, array( 'code' => $code, 'category' => (int) $category_id ), $unit_id );

		return array( self::find( $ticket_id ), null );
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$t   = RPSGA_Database::table( 'tickets' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * Listagem paginada com filtros. $filters: unit_id, department_id, category_id, status, date,
	 * e as restrições de escopo unit_ids (array: só estas unidades; vazio = nenhuma) e
	 * department_ids (array: só estas filas; vazio/ausente = todas).
	 *
	 * @return array{0:array,1:int}
	 */
	public static function search( array $filters, int $page = 1, int $per_page = 30 ): array {
		global $wpdb;
		$t     = RPSGA_Database::table( 'tickets' );
		$where = array( '1=1' );
		$args  = array();

		$columns = array( 'unit_id' => 'unit_id', 'department_id' => 'queue_department_id', 'category_id' => 'category_id' );
		foreach ( $columns as $key => $col ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$where[] = "{$col} = %d";
				$args[]  = (int) $filters[ $key ];
			}
		}
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ) {
			$where[] = 'status = %s';
			$args[]  = $filters['status'];
		}
		if ( ! empty( $filters['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date'] ) ) {
			$where[] = 'ticket_date = %s';
			$args[]  = $filters['date'];
		}

		if ( array_key_exists( 'unit_ids', $filters ) && null !== $filters['unit_ids'] ) {
			$unit_ids = array_values( array_filter( array_map( 'intval', (array) $filters['unit_ids'] ) ) );
			if ( ! $unit_ids ) {
				return array( array(), 0 );
			}
			$where[] = 'unit_id IN (' . implode( ',', array_fill( 0, count( $unit_ids ), '%d' ) ) . ')';
			$args    = array_merge( $args, $unit_ids );
		}
		if ( ! empty( $filters['department_ids'] ) ) {
			$dept_ids = array_values( array_filter( array_map( 'intval', (array) $filters['department_ids'] ) ) );
			if ( $dept_ids ) {
				$where[] = 'queue_department_id IN (' . implode( ',', array_fill( 0, count( $dept_ids ), '%d' ) ) . ')';
				$args    = array_merge( $args, $dept_ids );
			}
		}

		$cond   = implode( ' AND ', $where );
		$offset = max( 0, ( $page - 1 ) * $per_page );

		$total = (int) ( $args
			? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$cond}", $args ) ) // phpcs:ignore WordPress.DB.PreparedSQL
			: $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE {$cond} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL
		);

		return array( $rows, $total );
	}

	/**
	 * Cancela uma senha que ainda não foi finalizada.
	 */
	public static function cancel( int $id ): ?string {
		global $wpdb;
		$t      = RPSGA_Database::table( 'tickets' );
		$ticket = self::find( $id );
		if ( ! $ticket ) {
			return __( 'Senha não encontrada.', 'rpsga' );
		}
		// UPDATE condicional evita cancelar uma senha que outro operador acabou de chamar/finalizar.
		$affected = $wpdb->query(
			$wpdb->prepare( "UPDATE {$t} SET status = 'cancelled', updated_at = %s WHERE id = %d AND status = 'waiting'", current_time( 'mysql' ), $id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( 1 !== (int) $affected ) {
			return __( 'Só é possível cancelar senhas que estão aguardando.', 'rpsga' );
		}
		RPSGA_Audit::log( 'ticket_cancelled', 'ticket', $id, array( 'status' => $ticket->status ), array( 'status' => 'cancelled' ), (int) $ticket->unit_id );
		return null;
	}

	/** Reativa uma senha não concluída e a coloca no fim da fila. */
	public static function readd( int $id ): ?string {
		global $wpdb;
		$ticket = self::find( $id );
		if ( ! $ticket || in_array( $ticket->status, array( 'waiting', 'finished' ), true ) ) {
			return __( 'Só é possível readicionar senhas canceladas, chamadas ou ausentes.', 'rpsga' );
		}
		$table = RPSGA_Database::table( 'tickets' );
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'waiting', updated_at = %s WHERE id = %d AND status = %s", current_time( 'mysql' ), $id, $ticket->status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $changed ) {
			return __( 'A senha mudou de situação. Atualize a página e tente novamente.', 'rpsga' );
		}
		RPSGA_Audit::log( 'ticket_readded', 'ticket', $id, array( 'status' => $ticket->status ), array( 'status' => 'waiting' ), (int) $ticket->unit_id );
		return null;
	}
}
