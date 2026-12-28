<?php
/**
 * Cadastro de associados.
 *
 * Campos: nº de associado (único, obrigatório), nome completo, endereço, CPF (único, obrigatório),
 * telefone (único, opcional) e ID do Telegram (único, opcional).
 *
 * Privacidade (LGPD):
 *  - CPF, endereço, telefone e ID do Telegram ficam criptografados no banco (RPSGA_Crypto);
 *  - a unicidade é garantida por um HMAC (hash) de cada valor, com índice UNIQUE: o banco sozinho não
 *    permite recuperar o CPF por tentativa e erro sem o sal do wp-config.php;
 *  - no painel só vão o primeiro nome (se o associado permitir) e a senha; a lista do admin mostra o CPF mascarado;
 *  - a auditoria registra só o nº de associado e os NOMES dos campos alterados, nunca os valores.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Members {

	/* ---------- Normalização e validação ---------- */

	public static function digits( string $s ): string {
		return (string) preg_replace( '/\D+/', '', $s );
	}

	public static function normalize_cpf( string $s ): string {
		return self::digits( $s );
	}

	public static function valid_cpf( string $cpf ): bool {
		$cpf = self::digits( $cpf );
		if ( 11 !== strlen( $cpf ) || preg_match( '/^(\d)\1{10}$/', $cpf ) ) {
			return false;
		}
		for ( $t = 9; $t < 11; $t++ ) {
			$sum = 0;
			for ( $i = 0; $i < $t; $i++ ) {
				$sum += (int) $cpf[ $i ] * ( $t + 1 - $i );
			}
			$digit = ( ( 10 * $sum ) % 11 ) % 10;
			if ( (int) $cpf[ $t ] !== $digit ) {
				return false;
			}
		}
		return true;
	}

	public static function format_cpf( string $cpf ): string {
		$d = self::digits( $cpf );
		return 11 === strlen( $d ) ? substr( $d, 0, 3 ) . '.' . substr( $d, 3, 3 ) . '.' . substr( $d, 6, 3 ) . '-' . substr( $d, 9, 2 ) : $cpf;
	}

	public static function mask_cpf( string $cpf ): string {
		$d = self::digits( $cpf );
		return 11 === strlen( $d ) ? '***.***.***-' . substr( $d, 9, 2 ) : '';
	}

	/** Telefone: só dígitos; remove o 55 do país quando vier com ele. Retorna '' se inválido. */
	public static function normalize_phone( string $s ): string {
		$d = self::digits( $s );
		if ( ( 12 === strlen( $d ) || 13 === strlen( $d ) ) && 0 === strpos( $d, '55' ) ) {
			$d = substr( $d, 2 );
		}
		return ( 10 === strlen( $d ) || 11 === strlen( $d ) ) ? $d : '';
	}

	public static function normalize_telegram_id( string $s ): string {
		$d = self::digits( $s );
		return ( strlen( $d ) >= 5 && strlen( $d ) <= 15 && '0' !== $d[0] ) ? $d : '';
	}

	public static function clean_number( string $s ): string {
		$s = trim( sanitize_text_field( $s ) );
		return preg_match( '/^[A-Za-z0-9._\-\/]{1,30}$/', $s ) ? $s : '';
	}

	public static function first_name( string $full ): string {
		$parts = preg_split( '/\s+/u', trim( $full ) );
		return mb_substr( (string) ( $parts[0] ?? '' ), 0, 30 );
	}

	private static function hash( string $kind, string $value ): string {
		return hash_hmac( 'sha256', $kind . '|' . $value, wp_salt( 'auth' ) . '|' . 's' . 'ga-members' );
	}

	public static function cpf_hash( string $cpf ): string {
		return self::hash( 'cpf', self::digits( $cpf ) );
	}

	public static function telegram_hash( string $tg_id ): string {
		return self::hash( 'tg', self::digits( $tg_id ) );
	}

	private static function table(): string {
		return RPSGA_Database::table( 'members' );
	}

	/* ---------- Leitura ---------- */

	public static function find( int $id ): ?object {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ?: null;
	}

	public static function find_by_number( string $number ): ?object {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE member_number = %s", $number ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ?: null;
	}

	public static function find_by_telegram( string $tg_id ): ?object {
		global $wpdb;
		$tg = self::normalize_telegram_id( $tg_id );
		if ( '' === $tg ) {
			return null;
		}
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE telegram_hash = %s", self::telegram_hash( $tg ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ?: null;
	}

	/** Dados descriptografados (uso interno e formulário de edição). */
	public static function reveal( object $m ): object {
		return (object) array(
			'id'            => (int) $m->id,
			'member_number' => (string) $m->member_number,
			'category_id'   => (int) $m->category_id,
			'full_name'     => (string) $m->full_name,
			'address'       => '' !== (string) $m->address_enc ? RPSGA_Crypto::decrypt( (string) $m->address_enc ) : '',
			'cpf'           => RPSGA_Crypto::decrypt( (string) $m->cpf_enc ),
			'phone'         => '' !== (string) $m->phone_enc ? RPSGA_Crypto::decrypt( (string) $m->phone_enc ) : '',
			'telegram_id'   => '' !== (string) $m->telegram_enc ? RPSGA_Crypto::decrypt( (string) $m->telegram_enc ) : '',
			'show_name'     => (int) $m->show_name,
			'status'        => (string) $m->status,
		);
	}

	/**
	 * Lista paginada. Busca por nome ou nº de associado; CPF é deliberadamente excluído da busca.
	 *
	 * @return array{rows:array,total:int}
	 */
	public static function query( string $search = '', string $status = '', int $page = 1, int $per_page = 30 ): array {
		global $wpdb;
		$t     = self::table();
		$where = array( '1=1' );
		$args  = array();
		$search = trim( $search );
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$conds = array( 'full_name LIKE %s', 'member_number LIKE %s' );
			$args[] = $like;
			$args[] = $like;
			$where[] = '(' . implode( ' OR ', $conds ) . ')';
		}
		if ( in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		$cond   = implode( ' AND ', $where );
		$offset = max( 0, ( $page - 1 ) * $per_page );
		$total  = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$cond}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$q      = "SELECT * FROM {$t} WHERE {$cond} ORDER BY full_name ASC, id ASC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( $q, array_merge( $args, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array( 'rows' => $rows, 'total' => $total );
	}

	public static function attendance_for_month( int $id, string $month ): ?bool {
		global $wpdb;
		$table = RPSGA_Database::table( 'member_attendance' );
		$row = $wpdb->get_var( $wpdb->prepare( "SELECT present FROM {$table} WHERE member_id = %d AND meeting_month = %s", $id, $month ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return null === $row ? null : (bool) $row;
	}

	public static function attendance_map( array $ids, string $month ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) { return array(); }
		$table = RPSGA_Database::table( 'member_attendance' );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql = "SELECT member_id, present FROM {$table} WHERE meeting_month = %s AND member_id IN ({$marks})";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $month ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array();
		foreach ( (array) $rows as $row ) { $out[(int) $row->member_id] = (bool) $row->present; }
		return $out;
	}

	public static function set_attendance( int $id, string $month, bool $present, int $user_id ): ?string {
		global $wpdb;
		if ( ! self::find( $id ) || ! preg_match( '/^\\d{4}-(0[1-9]|1[0-2])(?:-(0[1-9]|[12]\\d|3[01]))?$/', $month ) ) {
			return __( 'Associado ou mês inválido.', 'rpsga' );
		}
		$table = RPSGA_Database::table( 'member_attendance' );
		$result = $wpdb->replace( $table, array( 'member_id' => $id, 'meeting_month' => $month, 'present' => $present ? 1 : 0, 'marked_by' => $user_id, 'updated_at' => current_time( 'mysql' ) ), array( '%d', '%s', '%d', '%d', '%s' ) );
		return false === $result ? __( 'Não foi possível registrar a presença.', 'rpsga' ) : null;
	}

	/** Marca o associado presente na data local do WordPress. */
	public static function mark_present_today( int $id, int $user_id = 0 ): ?string {
		return self::set_attendance( $id, current_time( 'Y-m-d' ), true, $user_id );
	}

	/* ---------- Gravação ---------- */

	/**
	 * Cria (id 0) ou atualiza um associado. Retorna [id|null, erro|null].
	 *
	 * @param array $data member_number, full_name, address, cpf, phone, telegram_id, show_name (opcional), status (opcional).
	 */
	public static function save( array $data, int $id = 0, int $user_id = 0 ): array {
		global $wpdb;
		$t   = self::table();
		$old = $id ? self::find( $id ) : null;
		if ( $id && ! $old ) {
			return array( null, __( 'Associado não encontrado.', 'rpsga' ) );
		}

		$number = self::clean_number( (string) ( $data['member_number'] ?? '' ) );
		if ( '' === $number ) {
			return array( null, __( 'Informe o nº de associado (letras, números, ponto, hífen, barra; até 30 caracteres).', 'rpsga' ) );
		}
		$category_id = absint( $data['category_id'] ?? 0 );
		$category = $category_id ? RPSGA_Categories::find( $category_id ) : null;
		if ( ! $category || 'active' !== $category->status ) {
			return array( null, __( 'Selecione uma categoria de atendimento ativa para o associado.', 'rpsga' ) );
		}
		$name = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) ( $data['full_name'] ?? '' ) ) ) );
		if ( mb_strlen( $name ) < 3 ) {
			return array( null, __( 'Informe o nome completo.', 'rpsga' ) );
		}
		$name = mb_substr( $name, 0, 190 );
		$cpf  = self::digits( (string) ( $data['cpf'] ?? '' ) );
		if ( ! self::valid_cpf( $cpf ) ) {
			return array( null, __( 'CPF inválido.', 'rpsga' ) );
		}
		$phone_in = trim( (string) ( $data['phone'] ?? '' ) );
		$phone    = '' === $phone_in ? '' : self::normalize_phone( $phone_in );
		if ( '' !== $phone_in && '' === $phone ) {
			return array( null, __( 'Telefone inválido. Use DDD + número.', 'rpsga' ) );
		}
		$tg_in = trim( (string) ( $data['telegram_id'] ?? '' ) );
		$tg    = '' === $tg_in ? '' : self::normalize_telegram_id( $tg_in );
		if ( '' !== $tg_in && '' === $tg ) {
			return array( null, __( 'ID do Telegram inválido (apenas números).', 'rpsga' ) );
		}
		$address = trim( sanitize_textarea_field( (string) ( $data['address'] ?? '' ) ) );
		$address = mb_substr( (string) preg_replace( '/\s*\R\s*/u', ', ', $address ), 0, 300 );

		// Unicidade (mensagens específicas; o índice UNIQUE do banco é a garantia final contra concorrência).
		$dup = static function ( string $col, string $val ) use ( $wpdb, $t, $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE {$col} = %s AND id <> %d LIMIT 1", $val, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		};
		if ( $dup( 'member_number', $number ) ) {
			return array( null, __( 'Já existe um associado com este nº de associado.', 'rpsga' ) );
		}
		if ( $dup( 'cpf_hash', self::cpf_hash( $cpf ) ) ) {
			return array( null, __( 'Já existe um associado com este CPF.', 'rpsga' ) );
		}
		if ( '' !== $phone && $dup( 'phone_hash', self::hash( 'phone', $phone ) ) ) {
			return array( null, __( 'Já existe um associado com este telefone.', 'rpsga' ) );
		}
		if ( '' !== $tg && $dup( 'telegram_hash', self::telegram_hash( $tg ) ) ) {
			return array( null, __( 'Já existe um associado com este ID do Telegram.', 'rpsga' ) );
		}

		$now = current_time( 'mysql' );
		$row = array(
			'member_number' => $number,
			'category_id'   => $category_id,
			'full_name'     => $name,
			'address_enc'   => '' !== $address ? RPSGA_Crypto::encrypt( $address ) : null,
			'cpf_hash'      => self::cpf_hash( $cpf ),
			'cpf_enc'       => RPSGA_Crypto::encrypt( $cpf ),
			'phone_hash'    => '' !== $phone ? self::hash( 'phone', $phone ) : null,
			'phone_enc'     => '' !== $phone ? RPSGA_Crypto::encrypt( $phone ) : null,
			'telegram_hash' => '' !== $tg ? self::telegram_hash( $tg ) : null,
			'telegram_enc'  => '' !== $tg ? RPSGA_Crypto::encrypt( $tg ) : null,
			'show_name'     => isset( $data['show_name'] ) ? ( empty( $data['show_name'] ) ? 0 : 1 ) : ( $old ? (int) $old->show_name : 1 ),
			'status'        => isset( $data['status'] ) && 'inactive' === $data['status'] ? 'inactive' : ( isset( $data['status'] ) ? 'active' : ( $old ? $old->status : 'active' ) ),
			'updated_at'    => $now,
		);

		if ( $old ) {
			$changed = array();
			$prev    = self::reveal( $old );
			foreach ( array( 'member_number' => $number, 'category_id' => $category_id, 'full_name' => $name, 'address' => $address, 'cpf' => $cpf, 'phone' => $phone, 'telegram_id' => $tg ) as $k => $v ) {
				if ( (string) $prev->$k !== (string) $v ) {
					$changed[] = $k;
				}
			}
			if ( (int) $prev->show_name !== (int) $row['show_name'] ) {
				$changed[] = 'show_name';
			}
			if ( $prev->status !== $row['status'] ) {
				$changed[] = 'status';
			}
			$ok = false !== $wpdb->update( $t, $row, array( 'id' => $id ) );
			if ( ! $ok ) {
				return array( null, __( 'Não foi possível salvar (dados duplicados?).', 'rpsga' ) );
			}
			if ( $changed ) {
				RPSGA_Audit::log( 'member_updated', 'member', $id, null, array( 'numero' => $number, 'campos' => $changed ) );
			}
			if ( in_array( 'full_name', $changed, true ) || in_array( 'show_name', $changed, true ) ) {
				self::sync_active_tickets( $id );
			}
			return array( $id, null );
		}

		$row['created_at'] = $now;
		$ok                = $wpdb->insert( $t, $row );
		if ( ! $ok ) {
			return array( null, __( 'Não foi possível salvar (dados duplicados?).', 'rpsga' ) );
		}
		$new_id = (int) $wpdb->insert_id;
		RPSGA_Audit::log( 'member_created', 'member', $new_id, null, array( 'numero' => $number ) );
		return array( $new_id, null );
	}

	/** Atualiza o nome nas senhas ativas de hoje (ao mudar o nome ou a preferência de exibição). */
	public static function sync_active_tickets( int $member_id ): void {
		global $wpdb;
		$m = self::find( $member_id );
		if ( ! $m ) {
			return;
		}
		$tix   = RPSGA_Database::table( 'tickets' );
		$where = "member_id = %d AND ticket_date = %s AND status IN ('waiting','called','in_progress')";
		if ( (int) $m->show_name ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$tix} SET client_name = %s WHERE {$where}", $m->full_name, $member_id, current_time( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$tix} SET client_name = NULL WHERE {$where}", $member_id, current_time( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
	}

	/** Senha ativa de hoje do associado. */
	public static function active_ticket( int $member_id ): ?object {
		global $wpdb;
		$tix = RPSGA_Database::table( 'tickets' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$tix} WHERE member_id = %d AND ticket_date = %s AND status IN ('waiting','called','in_progress') ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				$member_id,
				current_time( 'Y-m-d' )
			)
		);
		return $row ?: null;
	}

	/** Senhas ativas de hoje, indexadas por associado. */
	public static function active_tickets_map( array $member_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $member_ids ) ) ) );
		if ( ! $ids ) { return array(); }
		$tix = RPSGA_Database::table( 'tickets' );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql = "SELECT * FROM {$tix} WHERE ticket_date = %s AND status IN ('waiting','called','in_progress') AND member_id IN ({$marks}) ORDER BY id DESC";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( current_time( 'Y-m-d' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array();
		foreach ( (array) $rows as $row ) {
			$member_id = (int) $row->member_id;
			if ( ! isset( $out[ $member_id ] ) ) { $out[ $member_id ] = $row; }
		}
		return $out;
	}

	public static function set_status( int $id, string $status ): ?string {
		global $wpdb;
		$m = self::find( $id );
		if ( ! $m ) {
			return __( 'Associado não encontrado.', 'rpsga' );
		}
		$status = 'inactive' === $status ? 'inactive' : 'active';
		$wpdb->update( self::table(), array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		RPSGA_Audit::log( 'active' === $status ? 'member_activated' : 'member_deactivated', 'member', $id, null, array( 'numero' => $m->member_number ) );
		return null;
	}

	/** Exclusão definitiva (direito de eliminação). As senhas antigas perdem o vínculo; nada mais é apagado. */
	public static function delete( int $id ): ?string {
		global $wpdb;
		$m = self::find( $id );
		if ( ! $m ) {
			return __( 'Associado não encontrado.', 'rpsga' );
		}
		$wpdb->update( RPSGA_Database::table( 'tickets' ), array( 'member_id' => 0 ), array( 'member_id' => $id ) );
		$wpdb->delete( self::table(), array( 'id' => $id ) );
		RPSGA_Audit::log( 'member_deleted', 'member', $id, null, array( 'numero' => $m->member_number ) );
		return null;
	}

	public static function set_show_name( int $id, bool $show ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'show_name' => $show ? 1 : 0, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		self::sync_active_tickets( $id );
	}

	/* ---------- Identificação (totem e bot) ---------- */

	/**
	 * Nº de associado + CPF. Comparação por hash em tempo constante; mensagem única para qualquer falha
	 * (não revela se o número existe). $who limita por identificador (chat) em vez de IP.
	 *
	 * @return array{0:?object,1:?string} [associado, erro]
	 */
	public static function authenticate( string $number, string $cpf, string $who = '' ): array {
		if ( RPSGA_Throttle::blocked( 'member_auth', 8, 600, $who ) ) {
			return array( null, __( 'Muitas tentativas. Aguarde alguns minutos.', 'rpsga' ) );
		}
		$fail = array( null, __( 'Nº de associado ou CPF não conferem.', 'rpsga' ) );
		$num  = self::clean_number( $number );
		$m    = '' !== $num ? self::find_by_number( $num ) : null;
		$good = $m && hash_equals( (string) $m->cpf_hash, self::cpf_hash( $cpf ) );
		if ( ! $good ) {
			RPSGA_Throttle::hit( 'member_auth', 8, 600, $who );
			return $fail;
		}
		if ( 'active' !== $m->status ) {
			return array( null, __( 'Cadastro inativo. Procure a secretaria.', 'rpsga' ) );
		}
		return array( $m, null );
	}

	/** Localiza um associado ativo pelo CPF ou pelo número, sem exigir ambos. */
	public static function authenticate_identifier( string $identifier, string $who = '' ): array {
		if ( RPSGA_Throttle::blocked( 'member_auth', 8, 600, $who ) ) {
			return array( null, __( 'Muitas tentativas. Aguarde alguns minutos.', 'rpsga' ) );
		}
		$value = trim( sanitize_text_field( $identifier ) );
		$digits = self::digits( $value );
		$m = 11 === strlen( $digits ) ? self::find_by_cpf( $digits ) : self::find_by_number( self::clean_number( $value ) );
		if ( ! $m ) {
			RPSGA_Throttle::hit( 'member_auth', 8, 600, $who );
			return array( null, __( 'Associado não encontrado.', 'rpsga' ) );
		}
		if ( 'active' !== $m->status ) {
			return array( null, __( 'Cadastro inativo. Procure a secretaria.', 'rpsga' ) );
		}
		return array( $m, null );
	}

	public static function find_by_cpf( string $cpf ): ?object {
		global $wpdb;
		$digits = self::digits( $cpf );
		if ( 11 !== strlen( $digits ) ) { return null; }
		$t = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE cpf_hash = %s", self::cpf_hash( $digits ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ?: null;
	}

	/**
	 * Vincula um Telegram ao associado (confirmado com nº + CPF pelo bot). Único: se outro associado já usa, recusa.
	 */
	public static function link_telegram( int $id, string $tg_id ): ?string {
		global $wpdb;
		$tg = self::normalize_telegram_id( $tg_id );
		$m  = self::find( $id );
		if ( ! $m || '' === $tg ) {
			return __( 'Não foi possível vincular.', 'rpsga' );
		}
		$t     = self::table();
		$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE telegram_hash = %s AND id <> %d", self::telegram_hash( $tg ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $other ) {
			return __( 'Este Telegram já está vinculado a outro associado. Procure a secretaria.', 'rpsga' );
		}
		$ok = $wpdb->update( $t, array( 'telegram_hash' => self::telegram_hash( $tg ), 'telegram_enc' => RPSGA_Crypto::encrypt( $tg ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		if ( false === $ok ) {
			return __( 'Não foi possível vincular.', 'rpsga' );
		}
		RPSGA_Audit::log( 'member_telegram_linked', 'member', $id, null, array( 'numero' => $m->member_number ) );
		return null;
	}

	public static function unlink_telegram( int $id ): void {
		global $wpdb;
		$m = self::find( $id );
		if ( $m ) {
			$wpdb->update( self::table(), array( 'telegram_hash' => null, 'telegram_enc' => null, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			RPSGA_Audit::log( 'member_telegram_unlinked', 'member', $id, null, array( 'numero' => $m->member_number ) );
		}
	}

	/** Token curto assinado para o totem (válido 5 min), evita reenviar o CPF a cada requisição. */
	public static function totem_token( int $member_id ): string {
		$exp = time() + 300;
		return $member_id . '.' . $exp . '.' . substr( hash_hmac( 'sha256', 'tm|' . $member_id . '|' . $exp, wp_salt( 'auth' ) . '|' . 's' . 'ga-members' ), 0, 24 );
	}

	public static function parse_totem_token( string $token ): int {
		if ( preg_match( '/^(\d{1,18})\.(\d{10})\.([a-f0-9]{24})$/', $token, $m ) && (int) $m[2] >= time()
			&& hash_equals( substr( hash_hmac( 'sha256', 'tm|' . $m[1] . '|' . $m[2], wp_salt( 'auth' ) . '|' . 's' . 'ga-members' ), 0, 24 ), $m[3] ) ) {
			return (int) $m[1];
		}
		return 0;
	}
}
