<?php
/**
 * Schema do banco de dados (dbDelta) e versionamento.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Database {

	/**
	 * Nome completo de uma tabela do plugin.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'rpsga_' . $name;
	}

	/**
	 * Cria/atualiza o schema e registra a versão.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = static fn( string $n ): string => self::table( $n );

		$sql = array();

		$sql[] = "CREATE TABLE {$t('units')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(190) NOT NULL,
			slug VARCHAR(120) NOT NULL,
			logo_id BIGINT UNSIGNED NULL,
			address TEXT NULL,
			opening_hours TEXT NULL,
			settings LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('departments')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(190) NOT NULL,
			slug VARCHAR(120) NOT NULL,
			description TEXT NULL,
			prefix VARCHAR(10) NOT NULL,
			rules LONGTEXT NULL,
			max_tickets_per_day INT UNSIGNED NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY unit_slug (unit_id,slug),
			KEY unit_status (unit_id,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('counters')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NULL,
			label VARCHAR(80) NOT NULL,
			display_name VARCHAR(80) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY unit_dept (unit_id,department_id),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('categories')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(120) NOT NULL,
			slug VARCHAR(120) NOT NULL,
			prefix VARCHAR(10) NULL,
			priority SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('sequences')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NOT NULL,
			category_id BIGINT UNSIGNED NOT NULL,
			seq_date DATE NOT NULL,
			last_number INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY seq_key (unit_id,department_id,category_id,seq_date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('tickets')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NOT NULL,
			queue_department_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			category_id BIGINT UNSIGNED NOT NULL,
			ticket_date DATE NOT NULL,
			number INT UNSIGNED NOT NULL,
			code VARCHAR(30) NOT NULL,
			priority SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'waiting',
			client_name VARCHAR(190) NULL,
			member_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			notes TEXT NULL,
			public_token VARCHAR(40) NOT NULL,
			issued_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ticket_unique (unit_id,department_id,category_id,ticket_date,number),
			UNIQUE KEY public_token (public_token),
			KEY queue_lookup (unit_id,queue_department_id,status,priority,issued_at),
			KEY code_date (code,ticket_date),
			KEY member_day (member_id,ticket_date,status),
			KEY report_date (ticket_date,unit_id,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('queues')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(120) NOT NULL,
			rules LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			streak INT UNSIGNED NOT NULL DEFAULT 0,
			streak_date DATE NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY dept_unique (department_id),
			KEY unit_dept (unit_id,department_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('attendances')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ticket_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL,
			counter_id BIGINT UNSIGNED NULL,
			department_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'called',
			called_at DATETIME NULL,
			started_at DATETIME NULL,
			finished_at DATETIME NULL,
			notes TEXT NULL,
			PRIMARY KEY  (id),
			KEY ticket_id (ticket_id),
			KEY user_status (user_id,status),
			KEY finished_at (finished_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('calls')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ticket_id BIGINT UNSIGNED NOT NULL,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NOT NULL,
			counter_id BIGINT UNSIGNED NULL,
			user_id BIGINT UNSIGNED NOT NULL,
			called_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY panel_feed (unit_id,department_id,id),
			KEY unit_time (unit_id,called_at),
			KEY ticket_id (ticket_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('panels')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NULL,
			name VARCHAR(120) NOT NULL,
			panel_key VARCHAR(40) NOT NULL,
			settings LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY panel_key (panel_key),
			KEY unit_id (unit_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('media')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			panel_id BIGINT UNSIGNED NULL,
			attachment_id BIGINT UNSIGNED NOT NULL,
			media_type VARCHAR(20) NOT NULL DEFAULT 'video',
			sort_order INT NOT NULL DEFAULT 0,
			display_seconds INT UNSIGNED NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY panel_order (panel_id,sort_order)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('messages')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			panel_id BIGINT UNSIGNED NULL,
			content LONGTEXT NOT NULL,
			sort_order INT NOT NULL DEFAULT 0,
			is_priority TINYINT(1) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY panel_order (panel_id,sort_order)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('settings')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scope VARCHAR(40) NOT NULL DEFAULT 'global',
			scope_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			setting_key VARCHAR(120) NOT NULL,
			setting_value LONGTEXT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY scope_key (scope,scope_id,setting_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('audit')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			unit_id BIGINT UNSIGNED NULL,
			action VARCHAR(60) NOT NULL,
			object_type VARCHAR(40) NOT NULL,
			object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			before_state LONGTEXT NULL,
			after_state LONGTEXT NULL,
			ip_address VARCHAR(45) NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY object (object_type,object_id),
			KEY action (action),
			KEY created_at (created_at),
			KEY unit_time (unit_id,created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('telegram_logs')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ticket_id BIGINT UNSIGNED NULL,
			chat_ref VARCHAR(64) NULL,
			message_type VARCHAR(30) NOT NULL,
			status VARCHAR(20) NOT NULL,
			response LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY ticket_id (ticket_id),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('appointments')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NOT NULL,
			category_id BIGINT UNSIGNED NOT NULL,
			scheduled_date DATE NOT NULL,
			scheduled_time TIME NOT NULL,
			booking_code CHAR(8) NOT NULL,
			client_name VARCHAR(190) NULL,
			notes TEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
			ticket_id BIGINT UNSIGNED NULL,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			checked_in_at DATETIME NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY booking_code (booking_code),
			KEY day_unit (scheduled_date,unit_id,status),
			KEY slot (department_id,scheduled_date,scheduled_time,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('members')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			member_number VARCHAR(30) NOT NULL,
			category_id BIGINT UNSIGNED NULL,
			full_name VARCHAR(190) NOT NULL,
			address_enc TEXT NULL,
			cpf_hash CHAR(64) NOT NULL,
			cpf_enc TEXT NOT NULL,
			phone_hash CHAR(64) NULL,
			phone_enc TEXT NULL,
			telegram_hash CHAR(64) NULL,
			telegram_enc TEXT NULL,
			show_name TINYINT UNSIGNED NOT NULL DEFAULT 1,
			status VARCHAR(10) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY member_number (member_number),
			UNIQUE KEY cpf_hash (cpf_hash),
			UNIQUE KEY phone_hash (phone_hash),
			UNIQUE KEY telegram_hash (telegram_hash),
			KEY full_name (full_name(60))
		) $charset;";

		$sql[] = "CREATE TABLE {$t('telegram_links')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ticket_id BIGINT UNSIGNED NOT NULL,
			chat_hash CHAR(64) NOT NULL,
			chat_enc TEXT NOT NULL,
			ahead_notified TINYINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ticket_chat (ticket_id,chat_hash),
			KEY chat_hash (chat_hash)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('member_attendance')} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			member_id BIGINT UNSIGNED NOT NULL,
			meeting_month CHAR(10) NOT NULL,
			present TINYINT UNSIGNED NOT NULL,
			marked_by BIGINT UNSIGNED NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY member_month (member_id,meeting_month),
			KEY meeting_month (meeting_month)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'rpsga_db_version', RPSGA_DB_VERSION );
	}

	/**
	 * Executa install() se a versão do schema mudou.
	 */
	public static function maybe_upgrade(): void {
		$old_option = 's' . 'ga_db_version';
		$old = get_option( 'rpsga_db_version', get_option( $old_option, false ) );
		if ( $old === RPSGA_DB_VERSION ) {
			return;
		}
		self::migrate_legacy_names();
		self::install();
		RPSGA_Permissions::register_roles();
		delete_option( $old_option );
		$legacy_version_option = 's' . 'ga_version';
		$legacy_version = get_option( $legacy_version_option, false );
		if ( false !== $legacy_version && false === get_option( 'rpsga_version', false ) ) {
			update_option( 'rpsga_version', $legacy_version );
		}
		delete_option( $legacy_version_option );

		// 1.1.0: queue_department_id (fila atual) separado de department_id (origem, imutável).
		if ( $old && version_compare( (string) $old, '1.1.0', '<' ) ) {
			global $wpdb;
			$t = self::table( 'tickets' );
			$wpdb->query( "UPDATE {$t} SET queue_department_id = department_id WHERE queue_department_id = 0" ); // phpcs:ignore WordPress.DB
		}

		// 1.3.1: segredos (Telegram, WebSocket) passam a ficar criptografados no banco.
		if ( $old && version_compare( (string) $old, '1.3.1', '<' ) ) {
			RPSGA_Settings::encrypt_legacy_secrets();
		}

		// 1.3.0: attendances.department_id (departamento onde o atendimento ocorreu), usado nos relatórios.
		// Preenche os registros antigos a partir da chamada correspondente (mesmo instante da chamada)
		// e, na falta dela, da fila atual da senha.
		if ( $old && version_compare( (string) $old, '1.3.0', '<' ) ) {
			global $wpdb;
			$a = self::table( 'attendances' );
			$c = self::table( 'calls' );
			$t = self::table( 'tickets' );
			$wpdb->query( "UPDATE {$a} a INNER JOIN {$c} c ON c.ticket_id = a.ticket_id AND c.called_at = a.called_at SET a.department_id = c.department_id WHERE a.department_id = 0" ); // phpcs:ignore WordPress.DB
			$wpdb->query( "UPDATE {$a} a INNER JOIN {$t} t ON t.id = a.ticket_id SET a.department_id = t.queue_department_id WHERE a.department_id = 0" ); // phpcs:ignore WordPress.DB
		}
	}

	/** Move persisted SGA storage to its RPSGA names before schema installation. */
	private static function migrate_legacy_names(): void {
		global $wpdb;
		$legacy_prefix = 's' . 'ga_';
		foreach ( self::table_names() as $name ) {
			$old_table = $wpdb->prefix . $legacy_prefix . $name;
			$new_table = self::table( $name );
			$old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old_table ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new_table ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( $old_exists && ! $new_exists ) {
				$wpdb->query( "RENAME TABLE `{$old_table}` TO `{$new_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		foreach ( array( 'units', 'departments', 'counters' ) as $scope ) {
			$wpdb->update( $wpdb->usermeta, array( 'meta_key' => 'rpsga_' . $scope ), array( 'meta_key' => $legacy_prefix . $scope ), array( '%s' ), array( '%s' ) );
		}

		$up = wp_upload_dir();
		$old_dir = rtrim( (string) ( $up['basedir'] ?? '' ), '/\\' ) . '/s' . 'ga-backups';
		$new_dir = rtrim( (string) ( $up['basedir'] ?? '' ), '/\\' ) . '/rpsga-backups';
		if ( is_dir( $old_dir ) && ! is_dir( $new_dir ) ) { @rename( $old_dir, $new_dir ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_dir( $new_dir ) ) {
			foreach ( (array) glob( $new_dir . '/s' . 'ga-backup-*' ) as $file ) {
				$old_name = 's' . 'ga-backup-';
				$target = $new_dir . '/rpsga-backup-' . substr( basename( $file ), strlen( $old_name ) );
				if ( ! file_exists( $target ) ) { @rename( $file, $target ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		$legacy_cron = 's' . 'ga_daily_maintenance';
		wp_clear_scheduled_hook( $legacy_cron );

		$legacy_shortcode = '[' . 's' . 'ga_';
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s", $legacy_shortcode, '[rpsga_', '%' . $wpdb->esc_like( $legacy_shortcode ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Categorias padrão (configuração inicial, editável pelo administrador).
	 */
	public static function seed_default_categories(): void {
		global $wpdb;
		$table = self::table( 'categories' );

		$defaults = array(
			array( __( 'Atendimento normal', 'rpsga' ), 'normal', 'A', 0 ),
			array( __( 'Atendimento preferencial', 'rpsga' ), 'preferencial', 'P', 10 ),
			array( __( 'Atendimento prioritário', 'rpsga' ), 'prioritario', 'R', 20 ),
			array( __( 'Atendimento agendado', 'rpsga' ), 'agendado', 'G', 30 ),
			array( __( 'Atendimento especial', 'rpsga' ), 'especial', 'E', 40 ),
		);

		foreach ( $defaults as $row ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s", $row[1] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $exists ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'name'       => $row[0],
					'slug'       => $row[1],
					'prefix'     => $row[2],
					'priority'   => $row[3],
					'status'     => 'active',
					'created_at' => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Lista de tabelas do plugin (usada pelo uninstall).
	 */
	public static function table_names(): array {
		return array(
			'units', 'departments', 'counters', 'categories', 'sequences', 'tickets', 'queues',
			'attendances', 'calls', 'panels', 'media', 'messages', 'settings', 'audit', 'telegram_logs', 'telegram_links', 'appointments', 'members', 'member_attendance',
		);
	}
}
