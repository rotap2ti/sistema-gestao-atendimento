<?php
/**
 * Atendentes (guichê) pelo Telegram.
 *
 * Vínculo: o atendente, logado no WordPress, gera um código de uso único (10 min) em "Meu Telegram" e envia
 * `/atendente CODIGO` ao bot. O chat_id fica no usermeta (criptografado + hash). Depois, os comandos agem
 * COMO esse usuário: as mesmas permissões e escopo de unidade/guichê do painel web (RPSGA_Auth, RPSGA_Attendance).
 * Perdeu a permissão `rpsga_attend` ou o guichê? Os comandos deixam de funcionar. O Telegram só recebe o código
 * da senha (nunca nome de cliente).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Telegram_Staff {

	public const META_HASH    = 'rpsga_tg_hash';
	public const META_ENC     = 'rpsga_tg_enc';
	public const META_COUNTER = 'rpsga_tg_counter';
	private const TTL         = 600;

	/* ---------- Vínculo ---------- */

	private static function code_key( string $code ): string {
		return 'rpsga_tgc_' . hash( 'sha256', strtoupper( $code ) . '|' . wp_salt( 'auth' ) );
	}

	/** Gera o código de uso único para o usuário atual. */
	public static function make_code( int $user_id ): string {
		$alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		$code     = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
		}
		set_transient( self::code_key( $code ), $user_id, self::TTL );
		return $code;
	}

	/** Consome o código e vincula o chat. Retorna [user_id|0, erro|null]. */
	public static function consume( string $code, string $chat_id ): array {
		$who = hash( 'sha256', $chat_id );
		if ( RPSGA_Throttle::blocked( 'tgstaff', 5, 600, $who ) ) {
			return array( 0, __( 'Muitas tentativas. Aguarde alguns minutos.', 'rpsga' ) );
		}
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $code ) );
		$uid  = 8 === strlen( $code ) ? (int) get_transient( self::code_key( $code ) ) : 0;
		if ( ! $uid || ! user_can( $uid, 'rpsga_attend' ) ) {
			RPSGA_Throttle::hit( 'tgstaff', 5, 600, $who );
			return array( 0, __( 'Código inválido ou expirado. Gere outro em "Meu Telegram" no WordPress.', 'rpsga' ) );
		}
		delete_transient( self::code_key( $code ) );
		$other = self::user_for_chat( $chat_id );
		if ( $other && $other !== $uid ) {
			return array( 0, __( 'Este Telegram já está vinculado a outro atendente.', 'rpsga' ) );
		}
		update_user_meta( $uid, self::META_HASH, $who );
		update_user_meta( $uid, self::META_ENC, RPSGA_Crypto::encrypt( $chat_id ) );
		RPSGA_Audit::log( 'staff_telegram_linked', 'user', $uid, null, null );
		return array( $uid, null );
	}

	public static function unlink( int $user_id ): void {
		delete_user_meta( $user_id, self::META_HASH );
		delete_user_meta( $user_id, self::META_ENC );
		delete_user_meta( $user_id, self::META_COUNTER );
		RPSGA_Audit::log( 'staff_telegram_unlinked', 'user', $user_id, null, null );
	}

	/** Define um chat ID manualmente, mantendo o mesmo armazenamento protegido do vínculo pelo bot. */
	public static function set_chat_id( int $user_id, string $chat_id ): ?string {
		$chat_id = trim( $chat_id );
		if ( '' === $chat_id ) { self::unlink( $user_id ); return null; }
		if ( ! preg_match( '/^-?[0-9]{1,20}$/', $chat_id ) ) { return __( 'Informe um chat_id numérico válido.', 'rpsga' ); }
		$other = self::user_for_chat( $chat_id );
		if ( $other && $other !== $user_id ) { return __( 'Este chat_id já está vinculado a outro atendente.', 'rpsga' ); }
		update_user_meta( $user_id, self::META_HASH, hash( 'sha256', $chat_id ) );
		update_user_meta( $user_id, self::META_ENC, RPSGA_Crypto::encrypt( $chat_id ) );
		return null;
	}

	public static function chat_id( int $user_id ): string {
		return RPSGA_Crypto::decrypt( (string) get_user_meta( $user_id, self::META_ENC, true ) );
	}

	public static function is_linked( int $user_id ): bool {
		return '' !== (string) get_user_meta( $user_id, self::META_HASH, true );
	}

	/** Usuário WordPress vinculado a este chat (0 se nenhum). */
	public static function user_for_chat( string $chat_id ): int {
		$ids = get_users(
			array(
				'meta_key'   => self::META_HASH, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => hash( 'sha256', $chat_id ), // phpcs:ignore WordPress.DB.SlowDBQuery
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/* ---------- Comandos ---------- */

	public static function help(): string {
		return implode(
			"\n",
			array(
				__( 'Comandos do atendente:', 'rpsga' ),
				'/guiche — ' . __( 'escolher o guichê', 'rpsga' ),
				'/chamar — ' . __( 'chamar a próxima senha', 'rpsga' ),
				'/rechamar — ' . __( 'repetir a chamada', 'rpsga' ),
				'/iniciar — ' . __( 'iniciar o atendimento', 'rpsga' ),
				'/finalizar — ' . __( 'finalizar o atendimento', 'rpsga' ),
				'/ausente — ' . __( 'cliente não compareceu', 'rpsga' ),
				'/atual — ' . __( 'senha em atendimento', 'rpsga' ),
				'/fila — ' . __( 'senhas aguardando', 'rpsga' ),
				'/sair — ' . __( 'desvincular este Telegram', 'rpsga' ),
			)
		);
	}

	/** Guichês que o usuário pode operar. @return array<int,string> */
	public static function counters_for( int $user_id ): array {
		$out = array();
		foreach ( RPSGA_Counters::all( array( 'status' => 'active' ), 'unit_id ASC, id ASC' ) as $c ) {
			if ( RPSGA_Auth::can_counter( $user_id, (int) $c->id ) ) {
				$out[ (int) $c->id ] = '' !== (string) $c->display_name ? (string) $c->display_name : (string) $c->label;
			}
		}
		return $out;
	}

	public static function chosen_counter( int $user_id ): int {
		$id = (int) get_user_meta( $user_id, self::META_COUNTER, true );
		return $id && RPSGA_Auth::can_counter( $user_id, $id ) ? $id : 0;
	}

	public static function choose_counter( int $user_id, int $counter_id ): ?string {
		if ( ! RPSGA_Auth::can_counter( $user_id, $counter_id ) ) {
			return __( 'Você não tem permissão para usar este guichê.', 'rpsga' );
		}
		update_user_meta( $user_id, self::META_COUNTER, $counter_id );
		return null;
	}

	/**
	 * Executa um comando de atendimento COMO o usuário vinculado. Retorna a resposta (texto) ou null se o comando não é daqui.
	 */
	public static function run( int $user_id, string $cmd, array &$keyboard ): ?string {
		$known = array( 'guiche', 'chamar', 'rechamar', 'iniciar', 'finalizar', 'ausente', 'atual', 'fila' );
		if ( ! in_array( $cmd, $known, true ) ) {
			return null;
		}
		if ( ! user_can( $user_id, 'rpsga_attend' ) ) {
			return __( 'Seu usuário não tem mais permissão de atendimento.', 'rpsga' );
		}
		wp_set_current_user( $user_id ); // auditoria e verificações de escopo valem para este usuário.

		if ( 'guiche' === $cmd ) {
			$list = self::counters_for( $user_id );
			if ( ! $list ) {
				return __( 'Nenhum guichê disponível para o seu usuário.', 'rpsga' );
			}
			$rows = array();
			foreach ( $list as $id => $label ) {
				$rows[] = array( array( 'text' => $label, 'callback_data' => 'gc:' . $id ) );
			}
			$keyboard = array( 'inline_keyboard' => $rows );
			return __( 'Escolha o guichê em que você está:', 'rpsga' );
		}

		if ( 'atual' === $cmd ) {
			$cur = RPSGA_Attendance::current( $user_id );
			return $cur
				? sprintf( /* translators: 1: code, 2: status */ __( 'Senha %1$s — %2$s.', 'rpsga' ), $cur->code, 'in_progress' === $cur->attendance_status ? __( 'em atendimento', 'rpsga' ) : __( 'chamada, aguardando o cliente', 'rpsga' ) )
				: __( 'Você não tem senha em atendimento.', 'rpsga' );
		}

		if ( 'fila' === $cmd ) {
			$counter = self::chosen_counter( $user_id );
			$c       = $counter ? RPSGA_Counters::find( $counter ) : null;
			if ( ! $c ) {
				return __( 'Escolha o guichê primeiro com /guiche.', 'rpsga' );
			}
			$n = 0;
			foreach ( RPSGA_Attendance::eligible_departments( $user_id, $c ) as $dep ) {
				$n += count( RPSGA_Queues::waiting( (int) $c->unit_id, (int) $dep, 1000 ) );
			}
			return sprintf( /* translators: %d: number of waiting tickets */ _n( '%d senha aguardando.', '%d senhas aguardando.', $n, 'rpsga' ), $n );
		}

		if ( 'chamar' === $cmd ) {
			$counter = self::chosen_counter( $user_id );
			if ( ! $counter ) {
				return __( 'Escolha o guichê primeiro com /guiche.', 'rpsga' );
			}
			if ( RPSGA_Throttle::blocked( 'tgcall', 40, 60, 'u' . $user_id ) ) {
				return __( 'Muitos comandos seguidos. Aguarde um instante.', 'rpsga' );
			}
			RPSGA_Throttle::hit( 'tgcall', 40, 60, 'u' . $user_id );
			list( $t, $err ) = RPSGA_Attendance::call_next( $user_id, $counter );
			return $err ? $err : sprintf( /* translators: %s: ticket code */ __( 'Chamada: senha %s. Use /iniciar quando o cliente chegar.', 'rpsga' ), $t->code );
		}

		if ( 'rechamar' === $cmd ) {
			list( $t, $err ) = RPSGA_Attendance::recall( $user_id );
			return $err ? $err : sprintf( /* translators: %s: ticket code */ __( 'Senha %s chamada novamente.', 'rpsga' ), $t->code );
		}
		if ( 'iniciar' === $cmd ) {
			list( $t, $err ) = RPSGA_Attendance::start( $user_id );
			return $err ? $err : sprintf( /* translators: %s: ticket code */ __( 'Atendimento da senha %s iniciado.', 'rpsga' ), $t->code );
		}
		if ( 'finalizar' === $cmd ) {
			list( $t, $err ) = RPSGA_Attendance::finish( $user_id );
			return $err ? $err : sprintf( /* translators: %s: ticket code */ __( 'Atendimento da senha %s finalizado. /chamar para a próxima.', 'rpsga' ), $t->code );
		}
		// ausente.
		list( $t, $err ) = RPSGA_Attendance::no_show( $user_id );
		return $err ? $err : sprintf( /* translators: %s: ticket code */ __( 'Senha %s marcada como não compareceu.', 'rpsga' ), $t->code );
	}
}
