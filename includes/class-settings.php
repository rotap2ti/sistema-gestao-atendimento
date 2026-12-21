<?php
/**
 * Configurações persistidas na tabela rpsga_settings.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Settings {

	/**
	 * Definição das configurações: chave => [padrão, tipo, grupo].
	 * Tipos: text, html, int, bool, color, url, select:<a|b|c>.
	 */
	public static function definitions(): array {
		return array(
			// Institucional.
			'institution_name'      => array( '', 'text', 'institutional' ),
			'system_name'           => array( 'Gestão de Atendimento', 'text', 'institutional' ),
			'logo_id'               => array( 0, 'int', 'institutional' ),
			'favicon_id'            => array( 0, 'int', 'institutional' ),
			'color_primary'         => array( '#0d6efd', 'color', 'institutional' ),
			'color_secondary'       => array( '#6c757d', 'color', 'institutional' ),
			'font_family'           => array( 'system-ui, sans-serif', 'text', 'institutional' ),

			// Atendimento.
			'daily_reset'           => array( 1, 'bool', 'service' ),
			'call_display_seconds'  => array( 25, 'int', 'service' ),
			'max_wait_minutes'      => array( 0, 'int', 'service' ),
			'totem_welcome_html'    => array( '', 'html', 'service' ),
			'totem_return_seconds'  => array( 8, 'int', 'service' ),
			'totem_print'           => array( 1, 'bool', 'service' ),
			'totem_ask_name'        => array( 1, 'bool', 'service' ),
			'ticket_paper_mm'       => array( 80, 'int', 'service' ),
			'ticket_footer'         => array( '', 'text', 'service' ),
			'ticket_print_mode'     => array( 'browser', 'select', 'service', array( 'browser' => 'Janela de impressão do navegador', 'escpos' => 'ESC/POS direto (USB ou serial; Chrome/Edge em HTTPS)' ) ),
			'ticket_chars'          => array( 42, 'select', 'service', array( '32' => '58 mm (32 colunas)', '42' => '80 mm (42 colunas)', '48' => '80 mm, fonte pequena (48 colunas)' ) ),
			'ticket_charset'        => array( 'ascii', 'select', 'service', array( 'ascii' => 'ASCII (sem acentos; funciona em qualquer impressora)', 'cp860' => 'CP860 (português)', 'cp858' => 'CP858 (Europa ocidental com €)' ) ),
			'appointment_slot_minutes' => array( 15, 'select', 'service', array( '5' => '5 min', '10' => '10 min', '15' => '15 min', '20' => '20 min', '30' => '30 min', '60' => '60 min' ) ),
			'appointment_per_slot'  => array( 2, 'int', 'service' ),
			'appointment_early_min' => array( 30, 'int', 'service' ),
			'appointment_late_min'  => array( 30, 'int', 'service' ),
			'appointment_priority'  => array( 0, 'int', 'service' ),
			'appointment_totem'     => array( 1, 'bool', 'service' ),
			'appointment_slot_minutes' => array( 15, 'select', 'service', array( '5' => '5 min', '10' => '10 min', '15' => '15 min', '20' => '20 min', '30' => '30 min', '60' => '60 min' ) ),
			'appointment_per_slot'  => array( 2, 'int', 'service' ),
			'appointment_early_min' => array( 30, 'int', 'service' ),
			'appointment_late_min'  => array( 30, 'int', 'service' ),
			'appointment_priority'  => array( 0, 'int', 'service' ),
			'appointment_totem'     => array( 1, 'bool', 'service' ),
			'ticket_cut'            => array( 1, 'bool', 'service' ),
			'ticket_lookup_url'     => array( '', 'url', 'service' ),
			'ticket_serial_baud'    => array( 9600, 'select', 'service', array( '9600' => '9600', '19200' => '19200', '38400' => '38400', '57600' => '57600', '115200' => '115200' ) ),

			// Painel.
			'panel_header_html'     => array( '', 'html', 'panel' ),
			'panel_no_video_html'   => array( '', 'html', 'panel' ),
			'panel_history_size'    => array( 5, 'int', 'panel' ),
			'panel_video_enabled'   => array( 1, 'bool', 'panel' ),
			'panel_video_resume_s'  => array( 25, 'int', 'panel' ),
			'panel_show_name'       => array( 0, 'bool', 'panel' ),
			'panel_ticker_speed'    => array( 60, 'int', 'panel' ),
			'panel_ticker_font_px'  => array( 32, 'int', 'panel' ),
			'panel_ticker_gap_px'   => array( 160, 'int', 'panel' ),
			'panel_ticker_color'    => array( '#ffffff', 'color', 'panel' ),
			'panel_ticker_bg'       => array( '#0b3d91', 'color', 'panel' ),
			'panel_color_bg'        => array( '#0b1f3a', 'color', 'panel' ),
			'panel_color_accent'    => array( '#ffc107', 'color', 'panel' ),
			'panel_header_bg'       => array( '#102a4c', 'color', 'panel' ),
			'panel_header_color'    => array( '#ffffff', 'color', 'panel' ),
			'panel_clock_color'     => array( '#ffffff', 'color', 'panel' ),
			'panel_date_color'      => array( '#dbeafe', 'color', 'panel' ),
			'panel_frame_bg'        => array( '#132c4b', 'color', 'panel' ),
			'panel_frame_radius'    => array( 0, 'int', 'panel' ),
			'panel_frame_gap'       => array( 0, 'int', 'panel' ),
			'panel_video_volume'    => array( 50, 'int', 'panel' ),
			'panel_media_seconds'   => array( 10, 'int', 'panel' ),

			// Áudio.
			'voice_enabled'         => array( 1, 'bool', 'audio' ),
			'voice_lang'            => array( 'pt-BR', 'text', 'audio' ),
			'voice_rate'            => array( 1, 'float', 'audio' ),
			'voice_volume'          => array( 100, 'int', 'audio' ),
			'voice_repeat'          => array( 1, 'int', 'audio' ),
			'voice_name'            => array( '', 'text', 'audio' ),
			'totem_members'         => array( 1, 'bool', 'service' ),
			'telegram_member_checkin' => array( 1, 'bool', 'service' ),
			'voice_say_name'        => array( 1, 'bool', 'audio' ),
			'voice_template_named'  => array( 'Atenção! {nome}, senha {senha}. Dirija-se ao {guiche}.', 'text', 'audio' ),
			'voice_gender'          => array( 'female', 'select', 'audio', array( 'female' => 'Feminina (padrão; prefere a voz do Google)', 'any' => 'Qualquer voz do idioma' ) ),
			'alert_sound'           => array( 1, 'bool', 'audio' ),
			'alert_style'           => array( 'chime', 'select', 'audio', array( 'chime' => 'Campainha "ding-dong" (padrão)', 'triple' => 'Três toques', 'siren' => 'Sirene curta', 'beep' => 'Bipe duplo simples' ) ),
			'alert_volume'          => array( 85, 'int', 'audio' ),
			'alert_repeat'          => array( 2, 'int', 'audio' ),
			'alert_flash'           => array( 1, 'bool', 'audio' ),
			'voice_template'        => array( 'Atenção! Senha {senha}. Dirija-se ao {guiche}.', 'text', 'audio' ),

			// Técnicas.
			'poll_interval_ms'      => array( 2000, 'int', 'technical' ),
			'dashboard_refresh_s'   => array( 2, 'int', 'technical' ),
			'websocket_url'         => array( '', 'url', 'technical' ),
			'websocket_publish_url' => array( '', 'url', 'technical' ),
			'websocket_secret'      => array( '', 'secret', 'technical' ),
			'telegram_token'        => array( '', 'secret', 'technical' ),
			'telegram_bot_username' => array( '', 'text', 'technical' ),
			'telegram_ahead'        => array( 3, 'int', 'technical' ),
			'telegram_webhook_secret' => array( '', 'secret', 'internal' ),
			'log_enabled'           => array( 1, 'bool', 'technical' ),
			'backup_auto'           => array( 0, 'bool', 'technical' ),
			'backup_keep'           => array( 7, 'int', 'technical' ),
			'remove_data_on_uninstall' => array( 0, 'bool', 'technical' ),
		);
	}

	public static function install_defaults(): void {
		global $wpdb;
		$table = RPSGA_Database::table( 'settings' );

		foreach ( self::definitions() as $key => $def ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$table} WHERE scope='global' AND scope_id=0 AND setting_key=%s", $key ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( ! $exists ) {
				self::set( $key, $def[0] );
			}
		}
	}

	public static function get( string $key, $default = null ) {
		global $wpdb;
		$defs  = self::definitions();
		$table = RPSGA_Database::table( 'settings' );

		$raw = $wpdb->get_var(
			$wpdb->prepare( "SELECT setting_value FROM {$table} WHERE scope='global' AND scope_id=0 AND setting_key=%s", $key ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( null === $raw ) {
			return $default ?? ( $defs[ $key ][0] ?? null );
		}
		if ( isset( $defs[ $key ] ) && 'secret' === $defs[ $key ][1] ) {
			return RPSGA_Crypto::decrypt( (string) $raw );
		}
		return $raw;
	}

	public static function is_secret( string $key ): bool {
		$defs = self::definitions();
		return isset( $defs[ $key ] ) && 'secret' === $defs[ $key ][1];
	}

	/**
	 * Criptografa segredos que ainda estejam em texto puro (migração 1.3.1).
	 */
	public static function encrypt_legacy_secrets(): void {
		global $wpdb;
		if ( ! RPSGA_Crypto::available() ) {
			return;
		}
		$table = RPSGA_Database::table( 'settings' );
		foreach ( self::definitions() as $key => $def ) {
			if ( 'secret' !== $def[1] ) {
				continue;
			}
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT setting_value FROM {$table} WHERE scope='global' AND scope_id=0 AND setting_key=%s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( null !== $raw && '' !== $raw && ! RPSGA_Crypto::is_encrypted( (string) $raw ) ) {
				self::set( $key, (string) $raw );
			}
		}
	}

	public static function set( string $key, $value ): bool {
		global $wpdb;
		$table = RPSGA_Database::table( 'settings' );

		if ( self::is_secret( $key ) && '' !== (string) $value && ! RPSGA_Crypto::is_encrypted( (string) $value ) ) {
			try {
				$value = RPSGA_Crypto::encrypt( (string) $value );
			} catch ( RuntimeException $e ) {
				RPSGA_Logger::error( 'Segredo não gravado: PHP sem criptografia', array( 'chave' => $key ) );
				return false; // nunca grava segredo em texto puro.
			}
		}

		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (scope, scope_id, setting_key, setting_value, updated_at)
				VALUES ('global', 0, %s, %s, %s)
				ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$key,
				(string) $value,
				current_time( 'mysql' )
			)
		);
		return false !== $result;
	}

	/**
	 * Sanitiza conforme o tipo declarado.
	 */
	public static function sanitize( string $key, $value ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $key ] ) ) {
			return null;
		}
		if ( 'telegram_bot_username' === $key ) {
			return substr( preg_replace( '/[^A-Za-z0-9_]/', '', ltrim( trim( (string) $value ), '@' ) ), 0, 32 );
		}
		switch ( $defs[ $key ][1] ) {
			case 'int':
				return (string) absint( $value );
			case 'float':
				return (string) max( 0.5, min( 2.0, round( (float) str_replace( ',', '.', (string) $value ), 2 ) ) );
			case 'bool':
				return empty( $value ) ? '0' : '1';
			case 'color':
				return sanitize_hex_color( (string) $value ) ?: (string) $defs[ $key ][0];
			case 'url':
				if ( 'websocket_url' === $key ) {
					$protocols = function_exists( 'wp_allowed_protocols' ) ? wp_allowed_protocols() : array( 'http', 'https' );
					$protocols = array_merge( $protocols, array( 'ws', 'wss' ) );
					return esc_url_raw( (string) $value, $protocols );
				}
				return esc_url_raw( (string) $value );
			case 'html':
				return wp_kses_post( (string) $value );
			case 'select':
				$allowed = array_map( 'strval', array_keys( (array) ( $defs[ $key ][3] ?? array() ) ) );
				return in_array( (string) $value, $allowed, true ) ? (string) $value : (string) $defs[ $key ][0];
			case 'secret':
				return substr( trim( sanitize_text_field( (string) $value ) ), 0, 255 );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Salva um grupo de configurações a partir de $_POST já validado por nonce/capability.
	 */
	public const CONFIRM_REMOVE = 'REMOVER';

	public static function save_group( string $group, array $input ): array {
		$before  = array();
		$after   = array();
		foreach ( self::definitions() as $key => $def ) {
			if ( $def[2] !== $group ) {
				continue;
			}
			$secret = 'secret' === $def[1];
			if ( $secret && ! empty( $input[ 'clear_' . $key ] ) ) {
				// Remoção explícita do segredo.
				$before[ $key ] = '' !== (string) self::get( $key ) ? '***' : '';
				self::set( $key, '' );
				$after[ $key ] = '';
				continue;
			}
			$value = $def[1] === 'bool' ? ( $input[ $key ] ?? 0 ) : ( $input[ $key ] ?? null );
			if ( 'remove_data_on_uninstall' === $key && ! empty( $value ) ) {
				// Opção destrutiva: só é ligada com confirmação digitada; sem ela, o valor atual é mantido.
				$typed = isset( $input['remove_data_confirm'] ) ? trim( (string) wp_unslash( $input['remove_data_confirm'] ) ) : '';
				if ( self::CONFIRM_REMOVE !== $typed ) {
					continue;
				}
			}
			if ( null === $value || ( $secret && '' === trim( (string) $value ) ) ) {
				continue; // campo de segredo em branco = manter o atual.
			}
			$clean = self::sanitize( $key, wp_unslash( $value ) );
			if ( null === $clean ) {
				continue;
			}
			$before[ $key ] = $secret ? ( '' !== (string) self::get( $key ) ? '***' : '' ) : self::get( $key );
			if ( ! self::set( $key, $clean ) ) {
				continue;
			}
			$after[ $key ] = $secret ? '***' : $clean;
		}
		return array( $before, $after );
	}
}
