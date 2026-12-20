<?php
/**
 * Notificação em tempo real (opcional) para um servidor WebSocket externo.
 *
 * O WordPress não mantém conexões WebSocket. Se "URL de publicação" estiver
 * configurada, cada chamada dispara um POST não bloqueante com um aviso mínimo
 * (sem dados pessoais); o servidor (veja docs/ws-server.js) o repassa aos
 * painéis conectados, que então consultam o feed. Sem servidor, os painéis
 * continuam funcionando por polling.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Realtime {

	public static function notify( int $unit_id, int $department_id ): void {
		$url = (string) RPSGA_Settings::get( 'websocket_publish_url' );
		if ( '' === $url ) {
			return;
		}
		$secret = (string) RPSGA_Settings::get( 'websocket_secret' );

		wp_remote_post(
			$url,
			array(
				'blocking'  => false,
				'timeout'   => 1,
				'sslverify' => true,
				'headers'   => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $secret,
				),
				'body'      => wp_json_encode( array( 'type' => 'call', 'unit_id' => $unit_id, 'department_id' => $department_id ) ),
			)
		);
	}
}
