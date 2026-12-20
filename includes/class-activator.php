<?php
/**
 * Ativação do plugin.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Activator {

	/**
	 * Verifica requisitos, cria tabelas, roles e configurações iniciais.
	 */
	public static function activate(): void {
		global $wp_version;

		if ( version_compare( PHP_VERSION, RPSGA_MIN_PHP, '<' ) ) {
			deactivate_plugins( RPSGA_BASENAME );
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: required PHP, 2: current PHP */
						__( 'O Sistema de Gestão de Atendimento requer PHP %1$s ou superior. Versão atual: %2$s.', 'rpsga' ),
						RPSGA_MIN_PHP,
						PHP_VERSION
					)
				),
				'',
				array( 'back_link' => true )
			);
		}

		if ( version_compare( $wp_version, RPSGA_MIN_WP, '<' ) ) {
			deactivate_plugins( RPSGA_BASENAME );
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: required WP, 2: current WP */
						__( 'O Sistema de Gestão de Atendimento requer WordPress %1$s ou superior. Versão atual: %2$s.', 'rpsga' ),
						RPSGA_MIN_WP,
						$wp_version
					)
				),
				'',
				array( 'back_link' => true )
			);
		}

		RPSGA_Database::maybe_upgrade();
		RPSGA_Permissions::register_roles();
		RPSGA_Settings::install_defaults();
		RPSGA_Database::seed_default_categories();

		update_option( 'rpsga_version', RPSGA_VERSION );
		RPSGA_Audit::log( 'plugin_activated', 'plugin', 0, null, array( 'version' => RPSGA_VERSION ) );
	}
}
