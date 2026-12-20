<?php
/**
 * Desativação do plugin. Preserva todos os dados e configurações.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Deactivator {

	public static function deactivate(): void {
		// Interrompe rotinas agendadas do plugin (nenhuma é mantida hoje; reservado para etapas futuras).
		wp_clear_scheduled_hook( 'rpsga_daily_maintenance' );

		RPSGA_Audit::log( 'plugin_deactivated', 'plugin', 0 );
		// Nenhum dado, tabela, role ou configuração é removido aqui.
	}
}
