<?php
/**
 * Log técnico via error_log do PHP (respeita a opção log_enabled).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Logger {

	public static function error( string $message, array $context = array() ): void {
		self::write( 'ERROR', $message, $context );
	}

	public static function info( string $message, array $context = array() ): void {
		self::write( 'INFO', $message, $context );
	}

	private static function write( string $level, string $message, array $context ): void {
		if ( '1' !== (string) RPSGA_Settings::get( 'log_enabled', '1' ) ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( '[RPSGA][%s] %s %s', $level, $message, $context ? wp_json_encode( $context ) : '' ) );
	}
}
