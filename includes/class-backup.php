<?php
/**
 * Backup e restauração dos dados do plugin.
 *
 * Formato: NDJSON (uma linha JSON por registro), armazenado em ZIP com compressão 9.
 *   linha 1  : cabeçalho (versões, prefixo, data)
 *   linhas   : {"t":"tabela","r":{...}}  e  {"t":"@usermeta","r":{...}}
 *   última   : rodapé com contagem por tabela e SHA-256 de todo o conteúdo anterior
 *
 * Regras:
 *  - Segredos (token do Telegram, segredo do WebSocket) NÃO entram no arquivo; ao restaurar, os segredos atuais são mantidos.
 *  - A auditoria entra no arquivo (evidência), mas NUNCA é sobrescrita na restauração (tabela somente inserção).
 *  - A restauração exige o mesmo schema (RPSGA_DB_VERSION), valida o arquivo inteiro antes de tocar no banco,
 *    cria um backup de segurança e roda em transação: se algo falhar, nada muda.
 *  - Os arquivos ficam em uma pasta protegida, com nome aleatório; só são entregues por rotina autenticada.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Backup {

	public const FORMAT        = 1;
	public const CONFIRM_TEXT  = 'RESTAURAR';
	public const CRON_HOOK     = 'rpsga_daily_maintenance';
	private const CHUNK        = 1000;
	private const FILE_PATTERN = '/^rpsga-backup-\d{8}-\d{6}-[a-f0-9]{12}(-auto|-pre)?\.(?:zip|jsonl(?:\.gz)?)$/';

	/** Tabelas gravadas na restauração (a auditoria fica de fora de propósito). */
	private static function restorable(): array {
		return array_values( array_diff( RPSGA_Database::table_names(), array( 'audit' ) ) );
	}

	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/* ---------- Pasta ---------- */

	public static function dir(): string {
		$up   = wp_upload_dir();
		$base = rtrim( (string) ( $up['basedir'] ?? sys_get_temp_dir() ), '/\\' ) . '/rpsga-backups';
		return (string) apply_filters( 'rpsga_backup_dir', $base );
	}

	private static function ensure_dir(): bool {
		$dir = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'web.config' => '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
		);
		foreach ( $guards as $name => $content ) {
			if ( ! is_file( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		return is_writable( $dir );
	}

	/**
	 * Lista os backups existentes (mais recentes primeiro).
	 */
	public static function files(): array {
		$out = array();
		foreach ( (array) glob( self::dir() . '/rpsga-backup-*' ) as $path ) {
			$name = basename( $path );
			if ( preg_match( self::FILE_PATTERN, $name ) ) {
				$out[] = array(
					'name' => $name,
					'size' => (int) filesize( $path ),
					'time' => (int) filemtime( $path ),
					'kind' => false !== strpos( $name, '-auto.' ) ? 'auto' : ( false !== strpos( $name, '-pre.' ) ? 'pre' : 'manual' ),
				);
			}
		}
		usort( $out, static fn( $a, $b ) => $b['time'] <=> $a['time'] ?: strcmp( $b['name'], $a['name'] ) );
		return $out;
	}

	/**
	 * Caminho de um backup pelo nome, somente se o nome é válido e o arquivo existe na pasta.
	 */
	public static function path_for( string $name ): ?string {
		if ( ! preg_match( self::FILE_PATTERN, $name ) ) {
			return null;
		}
		$path = self::dir() . '/' . $name;
		return is_file( $path ) ? $path : null;
	}

	/* ---------- Criação ---------- */

	private static function secret_keys(): array {
		$keys = array();
		foreach ( RPSGA_Settings::definitions() as $key => $def ) {
			if ( 'secret' === $def[1] ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	private static function primary_key( string $table ): ?string {
		global $wpdb;
		$pk = array();
		foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM {$table}" ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL
			if ( 'PRI' === $c->Key ) {
				$pk[] = $c->Field;
			}
		}
		return 1 === count( $pk ) ? $pk[0] : null;
	}

	private static function columns( string $table ): array {
		global $wpdb;
		$cols = array();
		foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM {$table}" ) as $c ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$cols[] = $c->Field;
		}
		return $cols;
	}

	/**
	 * Cria um backup. Retorna [nome do arquivo|null, erro|null, contagens].
	 *
	 * @param string $kind manual|auto|pre
	 */
	public static function create( string $kind = 'manual' ): array {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		if ( ! self::ensure_dir() ) {
			return array( null, __( 'Não foi possível gravar na pasta de backups.', 'rpsga' ), array() );
		}

		if ( ! class_exists( 'ZipArchive' ) ) {
			return array( null, __( 'A extensão ZIP do PHP é necessária para criar backups.', 'rpsga' ), array() );
		}
		$suffix = 'manual' === $kind ? '' : ( 'auto' === $kind ? '-auto' : '-pre' );
		$name   = 'rpsga-backup-' . gmdate( 'Ymd-His' ) . '-' . substr( bin2hex( random_bytes( 8 ) ), 0, 12 ) . $suffix . '.zip';
		$path   = self::dir() . '/' . $name;
		$tmp    = $path . '.part';
		$data   = $path . '.jsonl.part';

		$fh = fopen( $data, 'wb' );
		if ( ! $fh ) {
			return array( null, __( 'Não foi possível criar o arquivo de backup.', 'rpsga' ), array() );
		}
		$write = static function ( string $line ) use ( $fh ) {
			return fwrite( $fh, $line ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		$hash  = hash_init( 'sha256' );
		$emit  = static function ( array $row ) use ( $write, $hash ) {
			$line = wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n";
			hash_update( $hash, $line );
			return false !== $write( $line );
		};

		$counts  = array();
		$secrets = self::secret_keys();
		$ok      = $emit(
			array(
				'_rpsga_backup'    => self::FORMAT,
				'plugin_version' => RPSGA_VERSION,
				'db_version'     => RPSGA_DB_VERSION,
				'prefix'         => $wpdb->prefix,
				'created_at'     => gmdate( 'c' ),
				'site'           => home_url(),
				'kind'           => $kind,
			)
		);

		foreach ( RPSGA_Database::table_names() as $short ) {
			$table = RPSGA_Database::table( $short );
			$pk    = self::primary_key( $table );
			$last  = null;
			$off   = 0;
			$n     = 0;
			while ( $ok ) {
				if ( null !== $pk ) {
					$where = null === $last ? '' : $wpdb->prepare( "WHERE `{$pk}` > %s", $last ); // phpcs:ignore WordPress.DB.PreparedSQL
					$sql   = "SELECT * FROM {$table} {$where} ORDER BY `{$pk}` ASC LIMIT " . self::CHUNK; // phpcs:ignore WordPress.DB.PreparedSQL
				} else {
					$sql = "SELECT * FROM {$table} LIMIT " . self::CHUNK . ' OFFSET ' . (int) $off; // phpcs:ignore WordPress.DB.PreparedSQL
				}
				$rows = (array) $wpdb->get_results( $sql, 'ARRAY_A' ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( ! $rows ) {
					break;
				}
				foreach ( $rows as $r ) {
					if ( 'settings' === $short && isset( $r['setting_key'] ) && in_array( $r['setting_key'], $secrets, true ) ) {
						$r['setting_value'] = '';
					}
					$ok = $emit( array( 't' => $short, 'r' => $r ) ) && $ok;
					++$n;
				}
				$last = null !== $pk ? $rows[ count( $rows ) - 1 ][ $pk ] : null;
				$off += self::CHUNK;
				if ( count( $rows ) < self::CHUNK ) {
					break;
				}
			}
			$counts[ $short ] = $n;
		}

		$n = 0;
		foreach ( self::scope_meta_rows() as $row ) {
			$ok = $emit( array( 't' => '@usermeta', 'r' => $row ) ) && $ok;
			++$n;
		}
		$counts['@usermeta'] = $n;

		$footer = wp_json_encode( array( '_end' => true, 'counts' => $counts, 'sha256' => hash_final( $hash ) ) ) . "\n";
		$ok     = false !== $write( $footer ) && $ok;
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$zip = new ZipArchive();
		$zip_ok = false;
		if ( $ok && true === $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			$entry = preg_replace( '/\.zip$/', '.jsonl', $name );
			$zip_ok = $zip->addFile( $data, $entry ) && $zip->setCompressionName( $entry, ZipArchive::CM_DEFLATE, 9 );
			$zip_ok = $zip->close() && $zip_ok;
		}
		if ( ! $zip_ok || ! rename( $tmp, $path ) ) {
			@unlink( $tmp ); // phpcs:ignore
			@unlink( $data ); // phpcs:ignore
			return array( null, __( 'Falha ao gravar o backup (disco cheio ou sem permissão).', 'rpsga' ), $counts );
		}
		@unlink( $data ); // phpcs:ignore
		@chmod( $path, 0640 ); // phpcs:ignore

		RPSGA_Audit::log( 'backup_created', 'backup', 0, null, array( 'file' => $name, 'kind' => $kind, 'rows' => array_sum( $counts ) ) );
		return array( $name, null, $counts );
	}

	private static function meta_keys(): array {
		return array( 'rpsga_units', 'rpsga_departments', 'rpsga_counters' );
	}

	private static function scope_meta_rows(): array {
		global $wpdb;
		$keys = self::meta_keys();
		$in   = "'" . implode( "','", array_map( 'esc_sql', $keys ) ) . "'";
		$rows = (array) $wpdb->get_results( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ({$in}) ORDER BY user_id, meta_key", 'ARRAY_A' ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $rows;
	}

	/* ---------- Leitura/validação ---------- */

	private static function open( string $path ) {
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return null;
		}
		$magic = fread( $fh, 2 );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( "\x1f\x8b" === $magic ) {
			return function_exists( 'gzopen' ) ? gzopen( $path, 'rb' ) : null;
		}
		if ( "PK" === $magic ) {
			if ( ! class_exists( 'ZipArchive' ) ) { return null; }
			$zip = new ZipArchive();
			if ( true !== $zip->open( $path ) || 1 !== $zip->numFiles ) { return null; }
			$stream = $zip->getStream( $zip->getNameIndex( 0 ) );
			$tmp_stream = tmpfile();
			if ( ! $stream || ! $tmp_stream || false === stream_copy_to_stream( $stream, $tmp_stream ) ) {
				if ( $stream ) { fclose( $stream ); }
				if ( $tmp_stream ) { fclose( $tmp_stream ); }
				$zip->close();
				return null;
			}
			fclose( $stream );
			$zip->close();
			rewind( $tmp_stream );
			return $tmp_stream;
		}
		return fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	private static function close( $fh ): void {
		// gzclose e fclose aceitam ambos os tipos de recurso em PHP 8.
		@fclose( $fh ); // phpcs:ignore
	}

	/**
	 * Lê o arquivo linha a linha. Chama $cb( array $row ) para cada linha JSON; interrompe se retornar string (erro).
	 */
	private static function each_line( string $path, callable $cb ): ?string {
		$fh = self::open( $path );
		if ( ! $fh ) {
			return __( 'Não foi possível abrir o arquivo (ou o servidor não tem suporte a gzip).', 'rpsga' );
		}
		$err = null;
		$no  = 0;
		while ( false !== ( $line = fgets( $fh ) ) ) {
			++$no;
			if ( '' === trim( $line ) ) {
				continue;
			}
			$row = json_decode( $line, true );
			if ( ! is_array( $row ) ) {
				$err = sprintf( /* translators: %d: line */ __( 'Arquivo corrompido (linha %d inválida).', 'rpsga' ), $no );
				break;
			}
			$res = $cb( $row, $line );
			if ( is_string( $res ) ) {
				$err = $res;
				break;
			}
		}
		self::close( $fh );
		return $err;
	}

	/**
	 * Valida o arquivo inteiro sem tocar no banco. Retorna [cabeçalho|null, erro|null, contagens].
	 */
	public static function validate( string $path ): array {
		$header = null;
		$footer = null;
		$hash   = hash_init( 'sha256' );
		$counts = array();
		$known  = array_merge( RPSGA_Database::table_names(), array( '@usermeta' ) );
		$cols   = array();

		$err = self::each_line(
			$path,
			function ( array $row, string $line ) use ( &$header, &$footer, $hash, &$counts, $known, &$cols ) {
				if ( null !== $footer ) {
					return __( 'Há conteúdo depois do rodapé do backup.', 'rpsga' );
				}
				if ( null === $header ) {
					if ( ! isset( $row['_rpsga_backup'] ) ) {
						return __( 'Este arquivo não é um backup do RPSGA.', 'rpsga' );
					}
					$header = $row;
					hash_update( $hash, $line );
					return null;
				}
				if ( ! empty( $row['_end'] ) ) {
					$footer = $row;
					return null;
				}
				hash_update( $hash, $line );
				$t = (string) ( $row['t'] ?? '' );
				if ( ! in_array( $t, $known, true ) || ! isset( $row['r'] ) || ! is_array( $row['r'] ) ) {
					return sprintf( /* translators: %s: table */ __( 'Registro de tabela desconhecida: %s', 'rpsga' ), $t );
				}
				if ( '@usermeta' !== $t ) {
					if ( ! isset( $cols[ $t ] ) ) {
						$cols[ $t ] = self::columns( RPSGA_Database::table( $t ) );
					}
					$extra = array_diff( array_keys( $row['r'] ), $cols[ $t ] );
					if ( $extra ) {
						return sprintf( /* translators: 1: table, 2: columns */ __( 'Colunas inexistentes em %1$s: %2$s (backup de outra versão?).', 'rpsga' ), $t, implode( ', ', $extra ) );
					}
				}
				$counts[ $t ] = ( $counts[ $t ] ?? 0 ) + 1;
				return null;
			}
		);
		if ( $err ) {
			return array( null, $err, array() );
		}
		if ( null === $header || null === $footer ) {
			return array( null, __( 'Backup incompleto (sem cabeçalho ou rodapé).', 'rpsga' ), array() );
		}
		if ( (int) $header['_rpsga_backup'] !== self::FORMAT ) {
			return array( null, __( 'Formato de backup não suportado.', 'rpsga' ), array() );
		}
		if ( (string) ( $header['db_version'] ?? '' ) !== RPSGA_DB_VERSION ) {
			return array(
				null,
				sprintf( /* translators: 1: backup schema, 2: current schema */ __( 'O backup é do schema %1$s e este site está no %2$s. Restaure com a mesma versão do plugin.', 'rpsga' ), (string) ( $header['db_version'] ?? '?' ), RPSGA_DB_VERSION ),
				array(),
			);
		}
		if ( (string) ( $header['prefix'] ?? '' ) === '' ) {
			return array( null, __( 'Cabeçalho do backup sem prefixo de tabelas.', 'rpsga' ), array() );
		}
		if ( ! hash_equals( (string) ( $footer['sha256'] ?? '' ), hash_final( $hash ) ) ) {
			return array( null, __( 'Verificação de integridade falhou (arquivo alterado ou truncado).', 'rpsga' ), array() );
		}
		foreach ( (array) ( $footer['counts'] ?? array() ) as $t => $n ) {
			if ( (int) $n !== (int) ( $counts[ $t ] ?? 0 ) ) {
				return array( null, sprintf( /* translators: %s: table */ __( 'Contagem de registros diverge em %s.', 'rpsga' ), $t ), array() );
			}
		}
		return array( $header, null, $counts );
	}

	/* ---------- Restauração ---------- */

	private static function sql_value( $v ): string {
		if ( null === $v ) {
			return 'NULL';
		}
		if ( is_bool( $v ) ) {
			return $v ? '1' : '0';
		}
		if ( is_array( $v ) ) {
			$v = wp_json_encode( $v );
		}
		return "'" . esc_sql( (string) $v ) . "'";
	}

	/**
	 * Restaura um backup. Retorna [contagens|null, erro|null].
	 */
	public static function restore( string $path ): array {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}

		list( $header, $err, $counts ) = self::validate( $path );
		if ( $err ) {
			RPSGA_Audit::log( 'backup_restore_rejected', 'backup', 0, null, array( 'reason' => $err ) );
			return array( null, $err );
		}

		list( $safety, $serr ) = self::create( 'pre' );
		if ( ! $safety ) {
			return array( null, __( 'Não foi possível criar o backup de segurança antes de restaurar; nada foi alterado.', 'rpsga' ) . ' ' . (string) $serr );
		}

		// Segredos atuais: o backup não os contém e eles não podem ser perdidos.
		$settings = RPSGA_Database::table( 'settings' );
		// Também mantém a opção destrutiva "remover dados ao desinstalar": um backup nunca a liga.
		$secrets = array_merge( self::secret_keys(), array( 'remove_data_on_uninstall' ) );
		$kept    = array();
		if ( $secrets ) {
			$in   = "'" . implode( "','", array_map( 'esc_sql', $secrets ) ) . "'";
			$kept = (array) $wpdb->get_results( "SELECT * FROM {$settings} WHERE setting_key IN ({$in})", 'ARRAY_A' ); // phpcs:ignore WordPress.DB.PreparedSQL
		}

		$wpdb->query( 'START TRANSACTION' );
		$fail = null;
		foreach ( self::restorable() as $short ) {
			if ( false === $wpdb->query( 'DELETE FROM ' . RPSGA_Database::table( $short ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
				$fail = $wpdb->last_error ?: 'DELETE ' . $short;
				break;
			}
		}

		$batch    = array();
		$usermeta = array();
		$flush    = function ( string $short ) use ( &$batch, &$fail, $wpdb ) {
			if ( ! $batch || $fail ) {
				$batch = array();
				return;
			}
			$table = RPSGA_Database::table( $short );
			$cols  = array_keys( $batch[0] );
			$vals  = array();
			foreach ( $batch as $r ) {
				$one = array();
				foreach ( $cols as $c ) {
					$one[] = self::sql_value( $r[ $c ] ?? null );
				}
				$vals[] = '(' . implode( ',', $one ) . ')';
			}
			$sql = "INSERT INTO {$table} (`" . implode( '`,`', $cols ) . '`) VALUES ' . implode( ',', $vals ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
				$fail = $wpdb->last_error ?: 'INSERT ' . $short;
			}
			$batch = array();
		};

		if ( ! $fail ) {
			$cur  = '';
			$sig  = '';
			$err2 = self::each_line(
				$path,
				function ( array $row ) use ( &$batch, &$cur, &$sig, $flush, &$usermeta, &$fail ) {
					if ( isset( $row['_rpsga_backup'] ) || ! empty( $row['_end'] ) ) {
						return null;
					}
					$t = (string) $row['t'];
					if ( '@usermeta' === $t ) {
						$usermeta[] = $row['r'];
						return null;
					}
					if ( 'audit' === $t ) {
						return null; // nunca sobrescreve a trilha de auditoria.
					}
					$s = implode( ',', array_keys( $row['r'] ) );
					if ( $t !== $cur || $s !== $sig || count( $batch ) >= 200 ) {
						if ( '' !== $cur ) {
							$flush( $cur );
						}
						$cur = $t;
						$sig = $s;
					}
					$batch[] = $row['r'];
					return $fail ? (string) $fail : null;
				}
			);
			if ( '' !== $cur ) {
				$flush( $cur );
			}
			$fail = $fail ?: $err2;
		}

		if ( ! $fail && $kept ) {
			foreach ( $kept as $k ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$settings} WHERE setting_key = %s AND scope = %s AND scope_id = %d", $k['setting_key'], $k['scope'], $k['scope_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
				$cols = array_keys( $k );
				$vals = array_map( array( __CLASS__, 'sql_value' ), array_values( $k ) );
				if ( false === $wpdb->query( "INSERT INTO {$settings} (`" . implode( '`,`', $cols ) . '`) VALUES (' . implode( ',', $vals ) . ')' ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
					$fail = $wpdb->last_error ?: 'segredos';
					break;
				}
			}
		}

		if ( $fail ) {
			$wpdb->query( 'ROLLBACK' );
			RPSGA_Audit::log( 'backup_restore_failed', 'backup', 0, null, array( 'error' => mb_substr( (string) $fail, 0, 200 ) ) );
			return array( null, __( 'A restauração falhou e foi desfeita; os dados atuais foram mantidos.', 'rpsga' ) . ' (' . mb_substr( (string) $fail, 0, 200 ) . ')' );
		}
		$wpdb->query( 'COMMIT' );

		// Escopos de usuários (somente usuários que existem neste site).
		$by_user = array();
		foreach ( $usermeta as $m ) {
			$by_user[ (int) $m['user_id'] ][ (string) $m['meta_key'] ] = maybe_unserialize( $m['meta_value'] );
		}
		$users_restored = 0;
		foreach ( $by_user as $uid => $metas ) {
			if ( ! get_userdata( $uid ) ) {
				continue;
			}
			foreach ( self::meta_keys() as $key ) {
				if ( array_key_exists( $key, $metas ) && is_array( $metas[ $key ] ) ) {
					update_user_meta( $uid, $key, array_values( array_map( 'absint', $metas[ $key ] ) ) );
				}
			}
			++$users_restored;
		}

		RPSGA_Audit::log( 'backup_restored', 'backup', 0, null, array( 'rows' => array_sum( $counts ), 'safety_backup' => $safety, 'users_scope' => $users_restored ) );
		return array( $counts + array( '@users_restored' => $users_restored, '@safety' => $safety ), null );
	}

	/* ---------- Manutenção ---------- */

	public static function delete( string $name ): bool {
		$path = self::path_for( $name );
		if ( ! $path || ! unlink( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
		RPSGA_Audit::log( 'backup_deleted', 'backup', 0, array( 'file' => $name ), null );
		return true;
	}

	/** Mantém os N backups automáticos mais recentes. */
	public static function prune( int $keep ): int {
		$removed = 0;
		$auto    = array_values( array_filter( self::files(), static fn( $f ) => 'auto' === $f['kind'] ) );
		foreach ( array_slice( $auto, max( 1, $keep ) ) as $f ) {
			if ( @unlink( self::dir() . '/' . $f['name'] ) ) { // phpcs:ignore
				++$removed;
			}
		}
		return $removed;
	}

	/** Backups de segurança (pré-restauração) mais antigos que 30 dias são removidos. */
	public static function prune_safety(): void {
		foreach ( self::files() as $f ) {
			if ( 'pre' === $f['kind'] && $f['time'] < time() - 30 * DAY_IN_SECONDS ) {
				@unlink( self::dir() . '/' . $f['name'] ); // phpcs:ignore
			}
		}
	}

	public static function cron(): void {
		if ( '1' === (string) RPSGA_Settings::get( 'backup_auto' ) ) {
			list( $name, $err ) = self::create( 'auto' );
			if ( $name ) {
				self::prune( max( 1, min( 60, (int) RPSGA_Settings::get( 'backup_keep' ) ) ) );
			} elseif ( $err ) {
				RPSGA_Audit::log( 'backup_auto_failed', 'backup', 0, null, array( 'error' => $err ) );
			}
		}
		self::prune_safety();
	}
}
