<?php
/**
 * Plugin Name:       Sistema de Gestão de Atendimento
 * Author:            Rota Paralela
 * Author URI:        https://rotaparalela.com.br
 * Plugin URI:        https://github.com/rotap2ti/sistema-gestao-atendimento
 * Description:       Gestão de atendimento, emissão de senhas, filas, guichês, totens e painéis eletrônicos de chamadas.
 * Version:           0.16.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rpsga
 * Domain Path:       /languages
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

define( 'RPSGA_VERSION', '0.17.0' );
define( 'RPSGA_DB_VERSION', '1.10.0' );
define( 'RPSGA_MIN_PHP', '8.2' );
define( 'RPSGA_MIN_WP', '6.0' );
define( 'RPSGA_FILE', __FILE__ );
define( 'RPSGA_PATH', plugin_dir_path( __FILE__ ) );
define( 'RPSGA_URL', plugin_dir_url( __FILE__ ) );
define( 'RPSGA_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Autoload: RPSGA_Foo_Bar => includes/class-foo-bar.php
 */
spl_autoload_register(
	static function ( string $class ): void {
		if ( 0 !== strpos( $class, 'RPSGA_' ) ) {
			return;
		}
		$slug = strtolower( str_replace( '_', '-', substr( $class, 6 ) ) );
		$file = RPSGA_PATH . 'includes/class-' . $slug . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'RPSGA_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RPSGA_Deactivator', 'deactivate' ) );

/**
 * Inicialização dos módulos.
 */
function rpsga_init(): void {
	load_plugin_textdomain( 'rpsga', false, dirname( RPSGA_BASENAME ) . '/languages' );

	RPSGA_Database::maybe_upgrade();
	RPSGA_Permissions::init();
	RPSGA_API::init();
	RPSGA_Shortcodes::init();
	RPSGA_Panels::init();
	RPSGA_Dashboard::init();
	RPSGA_Lookup::init();
	RPSGA_Backup::init();
	RPSGA_Telegram::init();
	RPSGA_Appointments::init();

	if ( is_admin() ) {
		RPSGA_Admin::init();
	}
}
add_action( 'plugins_loaded', 'rpsga_init' );
