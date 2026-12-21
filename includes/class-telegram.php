<?php
/**
 * Avisos opcionais por Telegram para quem retirou a senha.
 *
 * Fluxo: a consulta pública mostra um link t.me/<bot>?start=<codigo>; ao tocar em "Iniciar" o Telegram
 * envia o update ao webhook (rpsga/v1/telegram/webhook), que vincula o chat à senha do dia. Depois disso o
 * bot avisa quando faltam N senhas e quando a senha é chamada.
 *
 * Privacidade/segurança:
 *  - o chat_id é guardado criptografado (e um hash para evitar duplicidade); nada de nome nas mensagens;
 *  - vínculos valem só para a senha do dia e são apagados na manutenção diária;
 *  - o webhook só aceita requisições com o cabeçalho secreto definido por nós (hash_equals) e tem limite por IP;
 *  - o token do bot nunca é logado; respostas da API são gravadas truncadas e sem o token;
 *  - o código do link é um HMAC da senha: não serve para ler nada além do que a consulta pública já mostra.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Telegram {

	public const MAX_CHATS_PER_TICKET = 3;
	public const HOOK_DISPATCH        = 'rpsga_telegram_dispatch';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( self::HOOK_DISPATCH, array( __CLASS__, 'dispatch' ), 10, 3 );
		add_action( RPSGA_Backup::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
	}

	public static function routes(): void {
		register_rest_route(
			RPSGA_API::NS,
			'/telegram/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/* ---------- Configuração ---------- */

	public static function username(): string {
		return ltrim( (string) RPSGA_Settings::get( 'telegram_bot_username' ), '@' );
	}

	public static function enabled(): bool {
		return '' !== (string) RPSGA_Settings::get( 'telegram_token' ) && '' !== self::username() && '' !== (string) RPSGA_Settings::get( 'telegram_webhook_secret' );
	}

	/* ---------- Código do link ---------- */

	private static function sign( int $ticket_id ): string {
		return substr( hash_hmac( 'sha256', 'tg|' . $ticket_id, wp_salt( 'auth' ) . '|' . 's' . 'ga-telegram' ), 0, 12 );
	}

	public static function start_payload( int $ticket_id ): string {
		return 'T' . $ticket_id . '-' . self::sign( $ticket_id );
	}

	public static function parse_payload( string $payload ): int {
		if ( preg_match( '/^T(\d{1,18})-([a-f0-9]{12})$/', $payload, $m ) && hash_equals( self::sign( (int) $m[1] ), $m[2] ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	public static function deep_link( int $ticket_id ): string {
		return 'https://t.me/' . rawurlencode( self::username() ) . '?start=' . self::start_payload( $ticket_id );
	}

	/* ---------- API do Telegram ---------- */

	/**
	 * Chama a Bot API. Retorna [ok(bool), resposta resumida]. O filtro permite simular a rede em testes.
	 */
	public static function api( string $method, array $payload ): array {
		$token = (string) RPSGA_Settings::get( 'telegram_token' );
		if ( '' === $token ) {
			return array( false, 'sem token' );
		}
		$pre = apply_filters( 'rpsga_telegram_request', null, $method, $payload );
		if ( null !== $pre ) {
			$body = is_array( $pre ) ? $pre : array( 'ok' => false );
			return array( ! empty( $body['ok'] ), self::scrub( (string) wp_json_encode( $body ), $token ) );
		}
		if ( RPSGA_Telegram_Lib::available() ) {
			list( $ok, $resp ) = RPSGA_Telegram_Lib::call( $token, self::username(), $method, $payload );
			return array( $ok, self::scrub( $resp, $token ) );
		}
		$res = wp_remote_post(
			'https://api.telegram.org/bot' . rawurlencode( $token ) . '/' . $method,
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( false, self::scrub( $res->get_error_message(), $token ) );
		}
		$raw  = (string) wp_remote_retrieve_body( $res );
		$body = json_decode( $raw, true );
		return array( is_array( $body ) && ! empty( $body['ok'] ), self::scrub( $raw, $token ) );
	}

	private static function scrub( string $text, string $token ): string {
		return mb_substr( str_replace( array( $token, rawurlencode( $token ) ), '***', $text ), 0, 300 );
	}

	private static function log( ?int $ticket_id, string $chat_hash, string $type, string $status, string $response = '' ): void {
		global $wpdb;
		$wpdb->insert(
			RPSGA_Database::table( 'telegram_logs' ),
			array(
				'ticket_id'    => $ticket_id,
				'chat_ref'     => substr( $chat_hash, 0, 12 ),
				'message_type' => $type,
				'status'       => $status,
				'response'     => $response,
				'created_at'   => current_time( 'mysql' ),
			)
		);
	}

	/** Envia texto a um chat e registra o resultado. */
	public static function send( string $chat_id, string $text, ?int $ticket_id, string $type, array $extra = array() ): bool {
		list( $ok, $resp ) = self::api( 'sendMessage', array_merge( array( 'chat_id' => $chat_id, 'text' => $text, 'disable_web_page_preview' => true ), $extra ) );
		self::log( $ticket_id, hash( 'sha256', $chat_id ), $type, $ok ? 'sent' : 'failed', $ok ? '' : $resp );
		return $ok;
	}

	/* ---------- Vínculos ---------- */

	private static function links( int $ticket_id ): array {
		global $wpdb;
		$t = RPSGA_Database::table( 'telegram_links' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE ticket_id = %d", $ticket_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Vincula um chat a uma senha do dia. Retorna [senha|null, mensagem de erro].
	 */
	public static function link( int $ticket_id, string $chat_id ): array {
		global $wpdb;
		$tix = RPSGA_Database::table( 'tickets' );
		$t   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, code, unit_id, status FROM {$tix} WHERE id = %d AND ticket_date = %s", $ticket_id, current_time( 'Y-m-d' ) ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		if ( ! $t || ! in_array( $t->status, array( 'waiting', 'called', 'in_progress' ), true ) ) {
			return array( null, __( 'Esta senha não está mais ativa. Retire uma nova senha e tente de novo.', 'rpsga' ) );
		}
		$hash  = hash( 'sha256', $chat_id );
		$table = RPSGA_Database::table( 'telegram_links' );
		$have  = self::links( $ticket_id );
		foreach ( $have as $l ) {
			if ( $l->chat_hash === $hash ) {
				return array( $t, null ); // já vinculado.
			}
		}
		if ( count( $have ) >= self::MAX_CHATS_PER_TICKET ) {
			return array( null, __( 'Esta senha já tem o máximo de aparelhos recebendo avisos.', 'rpsga' ) );
		}
		$wpdb->insert(
			$table,
			array(
				'ticket_id'  => $ticket_id,
				'chat_hash'  => $hash,
				'chat_enc'   => RPSGA_Crypto::encrypt( $chat_id ),
				'created_at' => current_time( 'mysql' ),
			)
		);
		RPSGA_Audit::log( 'telegram_linked', 'ticket', $ticket_id, null, null, (int) $t->unit_id );
		return array( $t, null );
	}

	public static function unlink_chat( string $chat_id ): int {
		global $wpdb;
		$n = $wpdb->delete( RPSGA_Database::table( 'telegram_links' ), array( 'chat_hash' => hash( 'sha256', $chat_id ) ) );
		return (int) $n;
	}

	/* ---------- Webhook ---------- */

	public static function webhook( $request ) {
		if ( RPSGA_Throttle::blocked( 'tgwebhook', 30, 300 ) ) {
			return new WP_Error( 'rpsga_too_many', __( 'Muitas tentativas.', 'rpsga' ), array( 'status' => 429 ) );
		}
		$secret = (string) RPSGA_Settings::get( 'telegram_webhook_secret' );
		$sent   = (string) $request->get_header( 'x-telegram-bot-api-secret-token' );
		if ( '' === $secret || ! hash_equals( $secret, $sent ) ) {
			RPSGA_Throttle::hit( 'tgwebhook', 30, 300 );
			return new WP_Error( 'rpsga_forbidden', __( 'Não autorizado.', 'rpsga' ), array( 'status' => 403 ) );
		}

		$update = $request->get_json_params();
		$update = is_array( $update ) ? $update : array();
		if ( isset( $update['callback_query'] ) ) {
			RPSGA_Telegram_Bot::handle( $update );
			return rest_ensure_response( array( 'ok' => true ) );
		}
		$msg    = isset( $update['message'] ) && is_array( $update['message'] ) ? $update['message'] : null;
		$chat   = $msg['chat']['id'] ?? null;
		$text   = isset( $msg['text'] ) ? trim( (string) $msg['text'] ) : '';
		if ( null === $chat || ! is_scalar( $chat ) || ( $msg['chat']['type'] ?? '' ) !== 'private' ) {
			return rest_ensure_response( array( 'ok' => true ) ); // ignora grupos/canais e eventos sem texto.
		}
		$chat_id = (string) $chat;

		if ( preg_match( '#^/start(?:@\w+)?\s+(\S+)$#', $text, $m ) ) {
			$tid = self::parse_payload( $m[1] );
			if ( ! $tid ) {
				self::send( $chat_id, __( 'Link inválido. Use o botão "Receber avisos no Telegram" na página de consulta da sua senha.', 'rpsga' ), null, 'link_invalid' );
			} else {
				list( $t, $err ) = self::link( $tid, $chat_id );
				if ( $err ) {
					self::send( $chat_id, $err, $tid, 'link_denied' );
				} else {
					$info = RPSGA_Lookup::find( $t->code, (int) $t->unit_id );
					$pos  = $info && $info['position'] ? ' ' . sprintf( /* translators: %d: position */ __( 'Posição na fila: %dº.', 'rpsga' ), (int) $info['position'] ) : '';
					self::send( $chat_id, sprintf( /* translators: %s: ticket code */ __( 'Pronto! Você receberá avisos da senha %s aqui.', 'rpsga' ), $t->code ) . $pos . ' ' . __( 'Envie /parar para cancelar os avisos.', 'rpsga' ), $tid, 'linked' );
				}
			}
		} elseif ( preg_match( '#^/(parar|stop)(@\w+)?$#i', $text ) ) {
			self::unlink_chat( $chat_id );
			self::send( $chat_id, __( 'Avisos cancelados.', 'rpsga' ), null, 'unlinked' );
		} else {
			RPSGA_Telegram_Bot::handle( $update );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ---------- Avisos ---------- */

	/**
	 * Chamado quando uma senha é chamada ou rechamada. Só agenda; o envio acontece fora da requisição do atendente.
	 */
	public static function after_call( int $ticket_id, int $counter_id, bool $recall = false ): void {
		if ( ! self::enabled() ) {
			return;
		}
		wp_schedule_single_event( time(), self::HOOK_DISPATCH, array( $ticket_id, $counter_id, $recall ? 1 : 0 ) );
	}

	public static function dispatch( $ticket_id, $counter_id, $recall = 0 ): void {
		global $wpdb;
		if ( ! self::enabled() ) {
			return;
		}
		$ticket_id = (int) $ticket_id;
		$tix       = RPSGA_Database::table( 'tickets' );
		$t         = $wpdb->get_row( $wpdb->prepare( "SELECT id, code, unit_id, queue_department_id FROM {$tix} WHERE id = %d", $ticket_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $t ) {
			return;
		}
		$counter = $counter_id ? RPSGA_Counters::find( (int) $counter_id ) : null;
		$where   = $counter ? ( '' !== (string) $counter->display_name ? $counter->display_name : $counter->label ) : '';
		$text    = sprintf(
			/* translators: 1: ticket code, 2: counter */
			$recall ? __( 'Senha %1$s chamada novamente. Dirija-se ao %2$s.', 'rpsga' ) : __( 'Senha %1$s chamada! Dirija-se ao %2$s.', 'rpsga' ),
			$t->code,
			'' !== $where ? $where : __( 'atendimento', 'rpsga' )
		);
		foreach ( self::links( $ticket_id ) as $l ) {
			$chat = RPSGA_Crypto::decrypt( (string) $l->chat_enc );
			if ( '' !== $chat ) {
				self::send( $chat, $text, $ticket_id, $recall ? 'recalled' : 'called' );
			}
		}
		if ( ! $recall ) {
			self::notify_ahead( (int) $t->unit_id, (int) $t->queue_department_id );
		}
	}

	/**
	 * Avisa quem entrou na janela "faltam N" da fila (uma única vez por vínculo).
	 */
	public static function notify_ahead( int $unit_id, int $queue_department_id ): int {
		global $wpdb;
		$limit = (int) RPSGA_Settings::get( 'telegram_ahead' );
		if ( $limit < 1 ) {
			return 0;
		}
		$tix = RPSGA_Database::table( 'tickets' );
		$lnk = RPSGA_Database::table( 'telegram_links' );
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.id AS link_id, l.chat_enc, t.id AS ticket_id, t.code, t.priority, t.issued_at
				 FROM {$lnk} l INNER JOIN {$tix} t ON t.id = l.ticket_id
				 WHERE t.unit_id = %d AND t.queue_department_id = %d AND t.ticket_date = %s AND t.status = 'waiting' AND l.ahead_notified = 0", // phpcs:ignore WordPress.DB.PreparedSQL
				$unit_id,
				$queue_department_id,
				current_time( 'Y-m-d' )
			)
		);
		$sent = 0;
		foreach ( $rows as $r ) {
			$ahead = RPSGA_Queue_Rules::ahead_of(
				(object) array(
					'id'                  => (int) $r->ticket_id,
					'unit_id'             => $unit_id,
					'queue_department_id' => $queue_department_id,
					'priority'            => (int) $r->priority,
					'issued_at'           => $r->issued_at,
				)
			);
			if ( $ahead > $limit ) {
				continue;
			}
			$chat = RPSGA_Crypto::decrypt( (string) $r->chat_enc );
			$text = 0 === $ahead
				? sprintf( /* translators: %s: code */ __( 'Senha %s: você é o próximo da fila. Fique atento ao painel.', 'rpsga' ), $r->code )
				: sprintf( /* translators: 1: code, 2: people ahead */ _n( 'Senha %1$s: falta %2$d senha antes da sua.', 'Senha %1$s: faltam %2$d senhas antes da sua.', $ahead, 'rpsga' ), $r->code, $ahead );
			if ( '' !== $chat && self::send( $chat, $text, (int) $r->ticket_id, 'ahead' ) ) {
				++$sent;
			}
			// Marca mesmo em falha para não repetir a tentativa a cada chamada; a falha fica no log.
			$wpdb->update( $lnk, array( 'ahead_notified' => 1 ), array( 'id' => (int) $r->link_id ) );
		}
		return $sent;
	}

	/** Manutenção: vínculos de dias anteriores ou de senhas encerradas não servem mais. */
	public static function cleanup(): int {
		global $wpdb;
		$tix = RPSGA_Database::table( 'tickets' );
		$lnk = RPSGA_Database::table( 'telegram_links' );
		$n   = $wpdb->query(
			$wpdb->prepare(
				"DELETE l FROM {$lnk} l LEFT JOIN {$tix} t ON t.id = l.ticket_id WHERE t.id IS NULL OR t.ticket_date < %s OR t.status NOT IN ('waiting','called','in_progress')", // phpcs:ignore WordPress.DB.PreparedSQL
				current_time( 'Y-m-d' )
			)
		);
		return (int) $n;
	}

	/* ---------- Registro do webhook (ação do administrador) ---------- */

	/**
	 * Gera o segredo (se não houver) e registra o webhook no Telegram. Retorna [ok, mensagem].
	 */
	public static function register_webhook(): array {
		if ( '' === (string) RPSGA_Settings::get( 'telegram_token' ) ) {
			return array( false, __( 'Informe o token do bot antes.', 'rpsga' ) );
		}
		$url = rest_url( RPSGA_API::NS . '/telegram/webhook' );
		if ( 0 !== strpos( $url, 'https://' ) ) {
			return array( false, __( 'O Telegram exige um endereço HTTPS para o webhook.', 'rpsga' ) );
		}
		if ( '' === (string) RPSGA_Settings::get( 'telegram_webhook_secret' ) ) {
			RPSGA_Settings::set( 'telegram_webhook_secret', wp_generate_password( 40, false ) );
		}
		list( $ok, $resp ) = self::api(
			'setWebhook',
			array(
				'url'             => $url,
				'secret_token'    => (string) RPSGA_Settings::get( 'telegram_webhook_secret' ),
				'allowed_updates' => array( 'message', 'callback_query' ),
			)
		);
		if ( $ok ) {
			$ws_url = trim( (string) RPSGA_Settings::get( 'websocket_url' ) );
			$parts = '' !== $ws_url ? wp_parse_url( $ws_url ) : false;
			if ( is_array( $parts ) && in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'ws', 'wss' ), true ) && ! empty( $parts['host'] ) ) {
				$scheme = 'wss' === strtolower( $parts['scheme'] ) ? 'https' : 'http';
				$base = $scheme . '://' . $parts['host'] . ( empty( $parts['port'] ) ? '' : ':' . (int) $parts['port'] ) . rtrim( (string) ( $parts['path'] ?? '' ), '/' );
				if ( '' === (string) RPSGA_Settings::get( 'websocket_publish_url' ) ) { RPSGA_Settings::set( 'websocket_publish_url', $base . '/publish' ); }
				if ( '' === (string) RPSGA_Settings::get( 'websocket_secret' ) ) {
					$ws_secret = wp_generate_password( 40, false );
					if ( RPSGA_Settings::set( 'websocket_secret', $ws_secret ) ) { set_transient( 'rpsga_ws_secret_once_' . get_current_user_id(), $ws_secret, 5 * MINUTE_IN_SECONDS ); }
				}
			}
		}
		RPSGA_Audit::log( 'telegram_webhook_set', 'settings', 0, null, array( 'ok' => $ok ) );
		return array( $ok, $ok ? __( 'Webhook registrado.', 'rpsga' ) : __( 'O Telegram recusou o registro: ', 'rpsga' ) . $resp );
	}

	public static function remove_webhook(): array {
		list( $ok, $resp ) = self::api( 'deleteWebhook', array( 'drop_pending_updates' => false ) );
		if ( $ok ) { RPSGA_Settings::set( 'telegram_webhook_secret', '' ); }
		RPSGA_Audit::log( 'telegram_webhook_removed', 'settings', 0, null, array( 'ok' => $ok ) );
		return array( $ok, $ok ? __( 'Webhook removido.', 'rpsga' ) : __( 'Não foi possível remover o webhook: ', 'rpsga' ) . $resp );
	}
}
