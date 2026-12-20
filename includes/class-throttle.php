<?php
/**
 * Limite de tentativas por IP em janela fixa (transients).
 *
 * Usa REMOTE_ADDR: cabeçalhos como X-Forwarded-For podem ser forjados por quem faz a
 * requisição. Atrás de proxy reverso, configure o servidor para repassar o IP real em
 * REMOTE_ADDR (ex.: mod_remoteip / real_ip_header).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Throttle {

	/**
	 * $who: identificador alternativo ao IP (ex.: hash do chat do Telegram, já que o IP é sempre o do Telegram).
	 */
	private static function key( string $bucket, string $who = '' ): string {
		$ip = '' !== $who ? $who : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown' );
		return 'rpsga_th_' . md5( $bucket . '|' . $ip );
	}

	/**
	 * Conta uma tentativa. Retorna 0 se liberada ou os segundos até a janela reabrir.
	 */
	public static function hit( string $bucket, int $max, int $window, string $who = '' ): int {
		$key = self::key( $bucket, $who );
		$now = time();
		$rec = get_transient( $key );
		if ( ! is_array( $rec ) || ( $now - (int) $rec['start'] ) >= $window ) {
			$rec = array( 'start' => $now, 'count' => 0 );
		}
		++$rec['count'];
		$left = max( 1, $window - ( $now - (int) $rec['start'] ) );
		set_transient( $key, $rec, $left );
		return $rec['count'] > $max ? $left : 0;
	}

	/**
	 * Já estourou o limite? (não conta tentativa)
	 */
	public static function blocked( string $bucket, int $max, int $window, string $who = '' ): int {
		$rec = get_transient( self::key( $bucket, $who ) );
		if ( ! is_array( $rec ) ) {
			return 0;
		}
		$left = $window - ( time() - (int) $rec['start'] );
		return ( $left > 0 && (int) $rec['count'] > $max ) ? $left : 0;
	}
}
