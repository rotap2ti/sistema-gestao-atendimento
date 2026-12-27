<?php
/**
 * Roteador de comandos do bot (associados e atendentes).
 *
 * Associado (identificado pelo ID do Telegram cadastrado/vinculado): /vincular, /checkin, /nome, /minhasenha.
 * Ele só faz check-in, escolhe se o primeiro nome aparece no painel e recebe a senha e os avisos.
 * Atendente (vinculado por código): ver RPSGA_Telegram_Staff.
 *
 * Segurança: só conversas privadas; limite de mensagens por chat; /vincular exige nº + CPF (limite de tentativas
 * por chat) e apaga a mensagem com o CPF; callbacks são validados por regex e pelo vínculo; nunca se envia dado
 * pessoal além do primeiro nome do próprio associado.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Telegram_Bot {

	public static function handle( array $update ): bool {
		if ( isset( $update['callback_query'] ) && is_array( $update['callback_query'] ) ) {
			return self::callback( $update['callback_query'] );
		}
		$msg  = isset( $update['message'] ) && is_array( $update['message'] ) ? $update['message'] : null;
		$chat = $msg['chat']['id'] ?? null;
		if ( ! $msg || null === $chat || ! is_scalar( $chat ) || ( $msg['chat']['type'] ?? '' ) !== 'private' ) {
			return false;
		}
		$chat_id = (string) $chat;
		$who     = hash( 'sha256', $chat_id );
		if ( RPSGA_Throttle::blocked( 'tgbot', 40, 60, $who ) ) {
			return true;
		}
		RPSGA_Throttle::hit( 'tgbot', 40, 60, $who );

		$text = isset( $msg['text'] ) ? trim( (string) $msg['text'] ) : '';
		$mid  = isset( $msg['message_id'] ) ? (int) $msg['message_id'] : 0;
		if ( ! preg_match( '#^/([a-z_]{1,32})(?:@\w+)?(?:\s+(.*))?$#isu', $text, $m ) ) {
			self::reply( $chat_id, self::help( $chat_id ) );
			return true;
		}
		$cmd = strtolower( $m[1] );
		$arg = isset( $m[2] ) ? trim( $m[2] ) : '';
		$kb  = array();

		switch ( $cmd ) {
			case 'start':
			case 'ajuda':
			case 'help':
			case 'menu':
				self::reply( $chat_id, self::help( $chat_id ) );
				return true;
			case 'vincular':
				self::cmd_link( $chat_id, $arg, $mid );
				return true;
			case 'desvincular':
				$mem = RPSGA_Members::find_by_telegram( $chat_id );
				if ( $mem ) {
					RPSGA_Members::unlink_telegram( (int) $mem->id );
					self::reply( $chat_id, __( 'Telegram desvinculado do seu cadastro.', 'rpsga' ) );
				} else {
					self::reply( $chat_id, __( 'Este Telegram não está vinculado a um cadastro.', 'rpsga' ) );
				}
				return true;
			case 'checkin':
				self::cmd_checkin( $chat_id );
				return true;
			case 'nome':
				self::cmd_name( $chat_id, $arg );
				return true;
			case 'minhasenha':
				self::cmd_mine( $chat_id );
				return true;
			case 'atendente':
				list( $uid, $err ) = RPSGA_Telegram_Staff::consume( $arg, $chat_id );
				if ( $mid ) {
					RPSGA_Telegram::api( 'deleteMessage', array( 'chat_id' => $chat_id, 'message_id' => $mid ) );
				}
				self::reply( $chat_id, $err ? $err : __( 'Telegram vinculado ao seu usuário de atendimento. Use /guiche para começar.', 'rpsga' ) );
				return true;
			case 'sair':
				$uid = RPSGA_Telegram_Staff::user_for_chat( $chat_id );
				if ( $uid ) {
					RPSGA_Telegram_Staff::unlink( $uid );
					self::reply( $chat_id, __( 'Telegram desvinculado do seu usuário de atendimento.', 'rpsga' ) );
				} else {
					self::reply( $chat_id, __( 'Este Telegram não está vinculado a um atendente.', 'rpsga' ) );
				}
				return true;
		}

		// Comandos de guichê: só para chat vinculado a um atendente.
		$uid = RPSGA_Telegram_Staff::user_for_chat( $chat_id );
		if ( $uid ) {
			$out = RPSGA_Telegram_Staff::run( $uid, $cmd, $kb );
			if ( null !== $out ) {
				self::reply( $chat_id, $out, $kb ? array( 'reply_markup' => $kb ) : array() );
				return true;
			}
		} elseif ( in_array( $cmd, array( 'guiche', 'chamar', 'rechamar', 'iniciar', 'finalizar', 'ausente', 'atual', 'fila' ), true ) ) {
			self::reply( $chat_id, __( 'Este Telegram não está vinculado a um atendente. Gere um código em "Meu Telegram" no WordPress e envie /atendente CODIGO.', 'rpsga' ) );
			return true;
		}
		self::reply( $chat_id, self::help( $chat_id ) );
		return true;
	}

	private static function reply( string $chat_id, string $text, array $extra = array() ): void {
		RPSGA_Telegram::send( $chat_id, $text, null, 'bot', $extra );
	}

	private static function help( string $chat_id ): string {
		$lines = array( __( 'Olá! Comandos disponíveis:', 'rpsga' ) );
		$mem   = RPSGA_Members::find_by_telegram( $chat_id );
		if ( $mem ) {
			$lines[] = sprintf( /* translators: %s: first name */ __( 'Associado: %s', 'rpsga' ), RPSGA_Members::first_name( (string) $mem->full_name ) );
			$lines[] = '/checkin — ' . __( 'avisar que você chegou e retirar a senha', 'rpsga' );
			$lines[] = '/minhasenha — ' . __( 'ver sua senha e posição', 'rpsga' );
			$lines[] = '/nome — ' . __( 'mostrar ou ocultar seu primeiro nome no painel', 'rpsga' );
			$lines[] = '/desvincular — ' . __( 'remover este Telegram do cadastro', 'rpsga' );
		} else {
			$lines[] = '/vincular NUMERO CPF — ' . __( 'vincular este Telegram ao seu cadastro de associado', 'rpsga' );
		}
		if ( RPSGA_Telegram_Staff::user_for_chat( $chat_id ) ) {
			$lines[] = '';
			$lines[] = RPSGA_Telegram_Staff::help();
		} else {
			$lines[] = '/atendente CODIGO — ' . __( 'vincular como atendente (código de "Meu Telegram")', 'rpsga' );
		}
		return implode( "\n", $lines );
	}

	/* ---------- Associado ---------- */

	private static function cmd_link( string $chat_id, string $arg, int $mid ): void {
		// A mensagem contém o CPF: apaga assim que possível (melhor esforço).
		if ( $mid ) {
			RPSGA_Telegram::api( 'deleteMessage', array( 'chat_id' => $chat_id, 'message_id' => $mid ) );
		}
		$parts = preg_split( '/\s+/', $arg );
		if ( count( $parts ) < 2 || '' === $parts[0] ) {
			self::reply( $chat_id, __( 'Use: /vincular NUMERO_DE_ASSOCIADO CPF', 'rpsga' ) );
			return;
		}
		list( $mem, $err ) = RPSGA_Members::authenticate( $parts[0], $parts[1], hash( 'sha256', $chat_id ) );
		if ( ! $mem ) {
			self::reply( $chat_id, (string) $err );
			return;
		}
		$prev = '' !== (string) $mem->telegram_enc ? RPSGA_Crypto::decrypt( (string) $mem->telegram_enc ) : '';
		$err  = RPSGA_Members::link_telegram( (int) $mem->id, $chat_id );
		if ( ! $err && '' !== $prev && $prev !== $chat_id ) {
			// Troca de aparelho: o Telegram antigo é avisado (se alguém usou nº + CPF de outra pessoa, ela fica sabendo).
			self::reply( $prev, __( 'Seu cadastro foi vinculado a outro Telegram e este deixou de receber avisos. Se não foi você, procure a secretaria.', 'rpsga' ) );
		}
		self::reply(
			$chat_id,
			$err ? $err : sprintf( /* translators: %s: first name */ __( 'Pronto, %s! Seu Telegram foi vinculado. Use /checkin ao chegar.', 'rpsga' ), RPSGA_Members::first_name( (string) $mem->full_name ) )
		);
	}

	private static function member( string $chat_id ): ?object {
		$mem = RPSGA_Members::find_by_telegram( $chat_id );
		if ( ! $mem ) {
			self::reply( $chat_id, __( 'Primeiro vincule seu cadastro: /vincular NUMERO_DE_ASSOCIADO CPF', 'rpsga' ) );
			return null;
		}
		if ( 'active' !== $mem->status ) {
			self::reply( $chat_id, __( 'Cadastro inativo. Procure a secretaria.', 'rpsga' ) );
			return null;
		}
		return $mem;
	}

	private static function cmd_checkin( string $chat_id ): void {
		if ( '1' !== (string) RPSGA_Settings::get( 'telegram_member_checkin' ) ) {
			self::reply( $chat_id, __( 'O check-in pelo Telegram está desativado. Use o totem de atendimento.', 'rpsga' ) );
			return;
		}
		$mem = self::member( $chat_id );
		if ( ! $mem ) {
			return;
		}
		$active = RPSGA_Members::active_ticket( (int) $mem->id );
		if ( $active ) {
			RPSGA_Members::mark_present_today( (int) $mem->id );
			self::reply( $chat_id, sprintf( /* translators: %s: ticket code */ __( 'Você já tem a senha %s ativa. Use /minhasenha para ver a posição.', 'rpsga' ), $active->code ) );
			return;
		}
		$rows = array();
		foreach ( RPSGA_Units::all( array( 'status' => 'active' ), 'id ASC' ) as $u ) {
			foreach ( RPSGA_Departments::all( array( 'status' => 'active', 'unit_id' => (int) $u->id ), 'id ASC' ) as $d ) {
				$rows[] = array( array( 'text' => $u->name . ' — ' . $d->name, 'callback_data' => 'ci:d:' . (int) $d->id ) );
			}
		}
		if ( ! $rows ) {
			self::reply( $chat_id, __( 'Nenhum atendimento disponível no momento.', 'rpsga' ) );
			return;
		}
		if ( 1 === count( $rows ) ) {
			self::choose_category( $chat_id, (int) substr( $rows[0][0]['callback_data'], 5 ) );
			return;
		}
		self::reply( $chat_id, __( 'Escolha o atendimento:', 'rpsga' ), array( 'reply_markup' => array( 'inline_keyboard' => array_slice( $rows, 0, 30 ) ) ) );
	}

	private static function choose_category( string $chat_id, int $dept_id ): void {
		$cats = RPSGA_Categories::all( array( 'status' => 'active' ), 'priority ASC, id ASC' );
		if ( ! $cats ) {
			self::reply( $chat_id, __( 'Nenhuma categoria disponível.', 'rpsga' ) );
			return;
		}
		if ( 1 === count( $cats ) ) {
			self::issue( $chat_id, $dept_id, (int) $cats[0]->id );
			return;
		}
		$rows = array();
		foreach ( $cats as $c ) {
			$rows[] = array( array( 'text' => (string) $c->name, 'callback_data' => 'ci:c:' . $dept_id . ':' . (int) $c->id ) );
		}
		self::reply( $chat_id, __( 'Qual é o tipo de atendimento?', 'rpsga' ), array( 'reply_markup' => array( 'inline_keyboard' => array_slice( $rows, 0, 30 ) ) ) );
	}

	private static function issue( string $chat_id, int $dept_id, int $cat_id ): void {
		$mem = self::member( $chat_id );
		if ( ! $mem ) {
			return;
		}
		$who = hash( 'sha256', $chat_id );
		if ( RPSGA_Throttle::blocked( 'tgcheckin', 6, 600, $who ) ) {
			self::reply( $chat_id, __( 'Muitas tentativas de check-in. Aguarde alguns minutos.', 'rpsga' ) );
			return;
		}
		RPSGA_Throttle::hit( 'tgcheckin', 6, 600, $who );
		if ( RPSGA_Members::active_ticket( (int) $mem->id ) ) {
			self::reply( $chat_id, __( 'Você já tem uma senha ativa. Use /minhasenha.', 'rpsga' ) );
			return;
		}
		$dept = RPSGA_Departments::find( $dept_id );
		if ( ! $dept ) {
			self::reply( $chat_id, __( 'Atendimento indisponível.', 'rpsga' ) );
			return;
		}
		$name = (int) $mem->show_name ? (string) $mem->full_name : null;
		list( $t, $err ) = RPSGA_Tickets::issue( (int) $dept->unit_id, $dept_id, $cat_id, $name, null, 0, (int) $mem->id );
		if ( ! $t ) {
			self::reply( $chat_id, (string) $err );
			return;
		}
		RPSGA_Members::mark_present_today( (int) $mem->id );
		RPSGA_Telegram::link( (int) $t->id, $chat_id ); // avisos de "faltam N" e de chamada pelo fluxo existente.
		RPSGA_Audit::log( 'member_checkin', 'ticket', (int) $t->id, null, array( 'canal' => 'telegram', 'numero' => $mem->member_number ), (int) $t->unit_id );
		RPSGA_Realtime::notify( (int) $t->unit_id, (int) $t->queue_department_id );
		self::reply( $chat_id, sprintf( /* translators: 1: first name, 2: ticket code */ __( 'Check-in feito, %1$s! Sua senha é %2$s.', 'rpsga' ), RPSGA_Members::first_name( (string) $mem->full_name ), $t->code ) . self::position_text( $t ) . "\n" . __( 'Você será avisado aqui quando for chamado. Fique atento ao painel e ao alerta sonoro.', 'rpsga' ) );
	}

	private static function position_text( object $t ): string {
		$info = RPSGA_Lookup::find( (string) $t->code, (int) $t->unit_id );
		return $info && ! empty( $info['position'] ) ? ' ' . sprintf( /* translators: %d: position */ __( 'Posição na fila: %dº.', 'rpsga' ), (int) $info['position'] ) : '';
	}

	private static function cmd_mine( string $chat_id ): void {
		$mem = self::member( $chat_id );
		if ( ! $mem ) {
			return;
		}
		$t = RPSGA_Members::active_ticket( (int) $mem->id );
		if ( ! $t ) {
			self::reply( $chat_id, __( 'Você não tem senha ativa hoje. Use /checkin ao chegar.', 'rpsga' ) );
			return;
		}
		$status = array( 'waiting' => __( 'aguardando', 'rpsga' ), 'called' => __( 'chamada! Dirija-se ao guichê', 'rpsga' ), 'in_progress' => __( 'em atendimento', 'rpsga' ) );
		self::reply( $chat_id, sprintf( /* translators: 1: code, 2: status */ __( 'Senha %1$s: %2$s.', 'rpsga' ), $t->code, $status[ $t->status ] ?? $t->status ) . ( 'waiting' === $t->status ? self::position_text( $t ) : '' ) );
	}

	private static function cmd_name( string $chat_id, string $arg ): void {
		$mem = self::member( $chat_id );
		if ( ! $mem ) {
			return;
		}
		$arg = strtolower( $arg );
		if ( in_array( $arg, array( 'on', 'sim', 'ligar' ), true ) || in_array( $arg, array( 'off', 'nao', 'não', 'desligar' ), true ) ) {
			$on = in_array( $arg, array( 'on', 'sim', 'ligar' ), true );
			RPSGA_Members::set_show_name( (int) $mem->id, $on );
			self::reply( $chat_id, $on ? __( 'Pronto: seu primeiro nome poderá aparecer no painel junto com a senha.', 'rpsga' ) : __( 'Pronto: só a senha aparecerá no painel.', 'rpsga' ) );
			return;
		}
		$cur = (int) $mem->show_name;
		self::reply(
			$chat_id,
			sprintf( /* translators: %s: current setting */ __( 'No painel aparece: %s. Como prefere?', 'rpsga' ), $cur ? __( 'seu primeiro nome e a senha', 'rpsga' ) : __( 'somente a senha', 'rpsga' ) ),
			array(
				'reply_markup' => array(
					'inline_keyboard' => array(
						array( array( 'text' => __( 'Mostrar meu primeiro nome', 'rpsga' ), 'callback_data' => 'nm:1' ) ),
						array( array( 'text' => __( 'Mostrar só a senha', 'rpsga' ), 'callback_data' => 'nm:0' ) ),
					),
				),
			)
		);
	}

	/* ---------- Botões ---------- */

	private static function callback( array $cb ): bool {
		$chat = $cb['message']['chat']['id'] ?? null;
		$data = isset( $cb['data'] ) ? (string) $cb['data'] : '';
		if ( null === $chat || ! is_scalar( $chat ) || ( $cb['message']['chat']['type'] ?? '' ) !== 'private' || ! preg_match( '/^[a-z]{2}(:\d{1,9}){1,2}$|^ci:[dc](:\d{1,9}){1,2}$/', $data ) ) {
			return false;
		}
		$chat_id = (string) $chat;
		$who     = hash( 'sha256', $chat_id );
		if ( RPSGA_Throttle::blocked( 'tgbot', 40, 60, $who ) ) {
			return true;
		}
		RPSGA_Throttle::hit( 'tgbot', 40, 60, $who );
		if ( ! empty( $cb['id'] ) ) {
			RPSGA_Telegram::api( 'answerCallbackQuery', array( 'callback_query_id' => (string) $cb['id'] ) );
		}
		$p = explode( ':', $data );

		if ( 'ci' === $p[0] && 'd' === ( $p[1] ?? '' ) && isset( $p[2] ) ) {
			if ( self::member( $chat_id ) ) {
				self::choose_category( $chat_id, (int) $p[2] );
			}
		} elseif ( 'ci' === $p[0] && 'c' === ( $p[1] ?? '' ) && isset( $p[2], $p[3] ) ) {
			self::issue( $chat_id, (int) $p[2], (int) $p[3] );
		} elseif ( 'nm' === $p[0] && isset( $p[1] ) ) {
			self::cmd_name( $chat_id, '1' === $p[1] ? 'on' : 'off' );
		} elseif ( 'gc' === $p[0] && isset( $p[1] ) ) {
			$uid = RPSGA_Telegram_Staff::user_for_chat( $chat_id );
			if ( ! $uid || ! user_can( $uid, 'rpsga_attend' ) ) {
				self::reply( $chat_id, __( 'Este Telegram não está vinculado a um atendente.', 'rpsga' ) );
			} else {
				wp_set_current_user( $uid );
				$err = RPSGA_Telegram_Staff::choose_counter( $uid, (int) $p[1] );
				self::reply( $chat_id, $err ? $err : __( 'Guichê selecionado. Use /chamar para a próxima senha.', 'rpsga' ) );
			}
		}
		return true;
	}
}
