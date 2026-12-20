<?php
/**
 * Trilha de auditoria (somente inserção; leitura restrita por capability).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Audit {

	public static function log( string $action, string $object_type, int $object_id = 0, $before = null, $after = null, ?int $unit_id = null ): void {
		global $wpdb;

		$table = RPSGA_Database::table( 'audit' );
		// Durante a ativação a tabela pode ainda não existir em cenários de falha.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			return;
		}

		$wpdb->insert(
			$table,
			array(
				'user_id'      => get_current_user_id(),
				'unit_id'      => $unit_id,
				'action'       => sanitize_key( $action ),
				'object_type'  => sanitize_key( $object_type ),
				'object_id'    => $object_id,
				'before_state' => null === $before ? null : wp_json_encode( self::redact( $before ) ),
				'after_state'  => null === $after ? null : wp_json_encode( self::redact( $after ) ),
				'ip_address'   => self::ip(),
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Evita gravar segredos (ex.: token do Telegram) na trilha.
	 */
	private static function redact( $data ) {
		if ( is_array( $data ) ) {
			foreach ( array( 'telegram_token', 'websocket_secret', 'password', 'panel_key', 'public_token' ) as $secret ) {
				if ( ! empty( $data[ $secret ] ) ) {
					$data[ $secret ] = '***';
				}
			}
		}
		return $data;
	}

	private static function ip(): ?string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}

	/**
	 * Condições de filtro + escopo. Quem não é administrador geral só enxerga eventos das suas
	 * unidades (eventos globais, sem unidade, ficam restritos ao administrador geral).
	 *
	 * @return array{0:string,1:array}
	 */
	private static function conditions( array $f ): array {
		$where = array( '1=1' );
		$args  = array();

		$visible = RPSGA_Auth::visible_unit_ids();
		if ( null !== $visible ) {
			if ( ! $visible ) {
				return array( '1=0', array() );
			}
			$where[] = 'unit_id IN (' . implode( ',', array_fill( 0, count( $visible ), '%d' ) ) . ')';
			$args    = array_merge( $args, $visible );
		}
		if ( ! empty( $f['unit_id'] ) ) {
			$where[] = 'unit_id = %d';
			$args[]  = (int) $f['unit_id'];
		}
		if ( ! empty( $f['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $f['user_id'];
		}
		if ( ! empty( $f['action'] ) ) {
			$where[] = 'action = %s';
			$args[]  = sanitize_key( (string) $f['action'] );
		}
		if ( ! empty( $f['object_type'] ) ) {
			$where[] = 'object_type = %s';
			$args[]  = sanitize_key( (string) $f['object_type'] );
		}
		foreach ( array( 'from' => '>= %s', 'to' => '<= %s' ) as $key => $op ) {
			if ( ! empty( $f[ $key ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $f[ $key ] ) ) {
				$where[] = 'created_at ' . $op;
				$args[]  = $f[ $key ] . ( 'from' === $key ? ' 00:00:00' : ' 23:59:59' );
			}
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * Consulta paginada (mais recentes primeiro). Somente leitura.
	 *
	 * @param array $filters unit_id, user_id, action, object_type, from (Y-m-d), to (Y-m-d).
	 * @return array{0:array,1:int}
	 */
	public static function query( int $page = 1, int $per_page = 30, array $filters = array() ): array {
		global $wpdb;
		$table  = RPSGA_Database::table( 'audit' );
		$offset = max( 0, ( $page - 1 ) * $per_page );
		list( $cond, $args ) = self::conditions( $filters );

		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$cond} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		$total = (int) ( $args
			? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$cond}", $args ) ) // phpcs:ignore WordPress.DB.PreparedSQL
			: $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$cond}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		return array( $rows, $total );
	}

	/**
	 * Valores distintos de uma coluna (para os selects de filtro), dentro do escopo.
	 *
	 * @param string $column action|object_type|user_id
	 */
	public static function distinct( string $column ): array {
		global $wpdb;
		if ( ! in_array( $column, array( 'action', 'object_type', 'user_id' ), true ) ) {
			return array();
		}
		$table = RPSGA_Database::table( 'audit' );
		list( $cond, $args ) = self::conditions( array() );
		$sql = "SELECT DISTINCT {$column} FROM {$table} WHERE {$cond} ORDER BY {$column} LIMIT 500";
		$res = $args ? $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_values( array_filter( (array) $res, static fn( $v ) => '' !== (string) $v && '0' !== (string) $v ) );
	}
}
