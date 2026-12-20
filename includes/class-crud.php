<?php
/**
 * Base de cadastros (unidades, departamentos, guichês, categorias).
 *
 * Cada entidade define TABLE, ENTITY e fields(); a base cuida de
 * sanitização, validação, slug único, persistência e auditoria.
 *
 * Tipos de campo: text, textarea, int, prefix, select, media.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

abstract class RPSGA_Crud {

	public const TABLE       = '';
	public const ENTITY      = '';

	/**
	 * Como o registro se prende a uma unidade (para o escopo de quem não é administrador geral):
	 * self = o próprio registro é a unidade; column = coluna unit_id; panel = via panel_id (vazio = geral);
	 * none = cadastro geral (só administradores gerais alteram; todos podem consultar).
	 */
	public const SCOPE = 'none';
	public const HAS_UPDATED = true;
	public const HAS_SLUG    = true;

	/** @return array<string,array> chave => [label, type, required?, options?, list?, help?] */
	abstract public static function fields(): array;

	abstract public static function title(): string;

	abstract public static function singular(): string;

	public static function table(): string {
		return RPSGA_Database::table( static::TABLE );
	}

	public static function status_options(): array {
		return array(
			'active'  => __( 'Ativo', 'rpsga' ),
			'blocked' => __( 'Bloqueado', 'rpsga' ),
		);
	}

	/**
	 * Opções de um campo select (valor => rótulo).
	 */
	public static function options_for( string $key ): array {
		$field = static::fields()[ $key ] ?? array();
		if ( 'status' === $key ) {
			return static::status_options();
		}
		$opts = $field['options'] ?? array();
		$opts = is_callable( $opts ) ? (array) $opts() : (array) $opts;
		return static::scope_options( $key, $opts );
	}

	/* ---------- Escopo por unidade ---------- */

	/**
	 * Unidades que o usuário pode administrar; null = todas (administrador geral).
	 *
	 * @return int[]|null
	 */
	private static function managed_units( ?int $user_id = null ): ?array {
		return RPSGA_Auth::visible_unit_ids( $user_id );
	}

	/** Unidade do painel informado (null se não existe). */
	private static function panel_unit( int $panel_id ): ?int {
		$panel = $panel_id ? RPSGA_Panels::find( $panel_id ) : null;
		return $panel ? (int) $panel->unit_id : null;
	}

	/**
	 * Restringe as opções dos selects de unidade/departamento/painel ao escopo do usuário.
	 */
	protected static function scope_options( string $key, array $opts ): array {
		$visible = self::managed_units();
		if ( null === $visible ) {
			return $opts;
		}
		if ( 'unit_id' === $key ) {
			return array_intersect_key( $opts, array_flip( $visible ) );
		}
		if ( 'department_id' === $key ) {
			foreach ( array_keys( $opts ) as $id ) {
				$d = RPSGA_Departments::find( (int) $id );
				if ( ! $d || ! in_array( (int) $d->unit_id, $visible, true ) ) {
					unset( $opts[ $id ] );
				}
			}
			return $opts;
		}
		if ( 'panel_id' === $key ) {
			foreach ( array_keys( $opts ) as $id ) {
				if ( ! in_array( (int) self::panel_unit( (int) $id ), $visible, true ) ) {
					unset( $opts[ $id ] );
				}
			}
		}
		return $opts;
	}

	/**
	 * O usuário pode ver este registro numa listagem?
	 */
	public static function can_view( object $row, ?int $user_id = null ): bool {
		$visible = self::managed_units( $user_id );
		if ( null === $visible || 'none' === static::SCOPE ) {
			return true;
		}
		if ( 'panel' === static::SCOPE && empty( $row->panel_id ) ) {
			return true; // item geral: visível, mas só administrador geral altera.
		}
		return static::can_manage( $row, array(), $user_id );
	}

	/**
	 * O usuário pode criar/alterar/excluir? $row = registro atual (null ao criar);
	 * $data = valores que serão gravados (vazio em exclusão/bloqueio).
	 */
	public static function can_manage( ?object $row, array $data = array(), ?int $user_id = null ): bool {
		$visible = self::managed_units( $user_id );
		if ( null === $visible ) {
			return true;
		}
		$in = static fn( $unit ): bool => null !== $unit && in_array( (int) $unit, $visible, true );

		switch ( static::SCOPE ) {
			case 'self':
				return $row && $in( $row->id ); // não-administradores nunca criam unidades.
			case 'column':
				if ( ! $row && ! $data ) {
					return false;
				}
				return ( ! $row || $in( $row->unit_id ) ) && ( ! $data || $in( $data['unit_id'] ?? null ) );
			case 'panel':
				if ( ! $row && ! $data ) {
					return false;
				}
				$ok = true;
				if ( $row ) {
					$ok = ! empty( $row->panel_id ) && $in( self::panel_unit( (int) $row->panel_id ) );
				}
				if ( $ok && $data ) {
					$ok = ! empty( $data['panel_id'] ) && $in( self::panel_unit( (int) $data['panel_id'] ) );
				}
				return $ok;
			default:
				return false;
		}
	}

	/** Mostrar o botão "Adicionar"? */
	public static function can_add( ?int $user_id = null ): bool {
		$visible = self::managed_units( $user_id );
		if ( null === $visible ) {
			return true;
		}
		return in_array( static::SCOPE, array( 'column', 'panel' ), true ) && (bool) $visible;
	}

	public static function all( array $where = array(), string $order = 'id ASC' ): array {
		global $wpdb;
		$table = static::table();
		$sql   = "SELECT * FROM {$table}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$args  = array();
		$conds = array();
		foreach ( $where as $col => $val ) {
			$col = preg_replace( '/[^a-z_]/', '', (string) $col );
			if ( null === $val || '' === $val ) {
				continue;
			}
			$conds[] = "{$col} = %s";
			$args[]  = (string) $val;
		}
		if ( $conds ) {
			$sql .= ' WHERE ' . implode( ' AND ', $conds );
		}
		$order = in_array( $order, array( 'id ASC', 'id DESC', 'name ASC', 'sort_order ASC, id ASC' ), true ) ? $order : 'id ASC';
		$sql  .= " ORDER BY {$order}";
		return $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$table = static::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * Mapa id => nome (para selects).
	 */
	public static function map( array $where = array() ): array {
		$out = array();
		foreach ( static::all( $where, 'name ASC' ) as $row ) {
			$out[ (int) $row->id ] = $row->name;
		}
		return $out;
	}

	/**
	 * Sanitiza a entrada conforme o schema de fields().
	 */
	public static function sanitize( array $input ): array {
		$data = array();
		foreach ( static::fields() as $key => $f ) {
			$raw = isset( $input[ $key ] ) ? wp_unslash( $input[ $key ] ) : '';
			switch ( $f['type'] ) {
				case 'int':
				case 'media':
					$data[ $key ] = '' === $raw ? null : absint( $raw );
					if ( 'media' === $f['type'] && 0 === $data[ $key ] ) {
						$data[ $key ] = null;
					}
					break;
				case 'textarea':
					$data[ $key ] = sanitize_textarea_field( (string) $raw );
					break;
				case 'html':
					$data[ $key ] = wp_kses_post( (string) $raw );
					break;
				case 'prefix':
					$data[ $key ] = substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $raw ) ), 0, 5 );
					break;
				case 'select':
					$val  = is_array( $raw ) ? '' : (string) $raw;
					$opts = static::options_for( $key );
					$data[ $key ] = ( '' === $val && empty( $f['required'] ) ) ? null : ( array_key_exists( $val, $opts ) ? $val : '__invalid__' );
					break;
				default:
					$data[ $key ] = sanitize_text_field( (string) $raw );
			}
		}
		$status = isset( $input['status'] ) ? sanitize_key( wp_unslash( $input['status'] ) ) : 'active';
		$data['status'] = array_key_exists( $status, static::status_options() ) ? $status : 'active';
		return $data;
	}

	/**
	 * Validação; retorna lista de mensagens de erro (vazia = ok).
	 */
	public static function validate( array $data, int $id ): array {
		$errors = array();
		foreach ( static::fields() as $key => $f ) {
			if ( '__invalid__' === ( $data[ $key ] ?? null ) ) {
				/* translators: %s: field label */
				$errors[] = sprintf( __( 'Valor inválido em "%s".', 'rpsga' ), $f['label'] );
			} elseif ( ! empty( $f['required'] ) && ( null === ( $data[ $key ] ?? null ) || '' === $data[ $key ] ) ) {
				/* translators: %s: field label */
				$errors[] = sprintf( __( 'O campo "%s" é obrigatório.', 'rpsga' ), $f['label'] );
			}
		}
		return $errors;
	}

	/**
	 * Condições que delimitam a unicidade do slug (ex.: unit_id).
	 */
	protected static function slug_scope( array $data ): array {
		return array();
	}

	protected static function unique_slug( string $name, int $id, array $data ): string {
		global $wpdb;
		$table = static::table();
		$base  = sanitize_title( $name ) ?: 'item';
		$slug  = $base;
		$n     = 2;
		$scope = static::slug_scope( $data );

		while ( true ) {
			$sql  = "SELECT id FROM {$table} WHERE slug = %s AND id <> %d";
			$args = array( $slug, $id );
			foreach ( $scope as $col => $val ) {
				$sql   .= ' AND ' . preg_replace( '/[^a-z_]/', '', $col ) . ' = %d';
				$args[] = (int) $val;
			}
			if ( ! $wpdb->get_var( $wpdb->prepare( $sql, $args ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
				return $slug;
			}
			$slug = $base . '-' . $n++;
		}
	}

	/**
	 * Cria ou atualiza. Retorna [id, erros].
	 */
	public static function save( array $input, int $id = 0 ): array {
		global $wpdb;

		$data   = static::sanitize( $input );
		$errors = static::validate( $data, $id );
		if ( $errors ) {
			return array( $id, $errors );
		}

		$before = $id ? static::find( $id ) : null;
		if ( $id && ! $before ) {
			return array( $id, array( __( 'Registro não encontrado.', 'rpsga' ) ) );
		}

		if ( static::HAS_SLUG && isset( $data['name'] ) ) {
			$data['slug'] = static::unique_slug( (string) $data['name'], $id, $data );
		}

		$now = current_time( 'mysql' );
		if ( static::HAS_UPDATED ) {
			$data['updated_at'] = $now;
		}

		$data = static::before_write( $data, $id );

		if ( $id ) {
			$ok = $wpdb->update( static::table(), $data, array( 'id' => $id ) );
		} else {
			$data['created_at'] = $now;
			$ok                 = $wpdb->insert( static::table(), $data );
			$id                 = (int) $wpdb->insert_id;
		}

		if ( false === $ok ) {
			RPSGA_Logger::error( 'Falha ao salvar ' . static::ENTITY, array( 'erro' => $wpdb->last_error ) );
			return array( $id, array( __( 'Erro ao gravar no banco de dados.', 'rpsga' ) ) );
		}

		RPSGA_Audit::log(
			static::ENTITY . ( $before ? '_updated' : '_created' ),
			static::ENTITY,
			$id,
			$before ? (array) $before : null,
			$data,
			static::unit_of( $data )
		);

		return array( $id, array() );
	}

	/**
	 * Gancho para ajustar as colunas antes de gravar (ex.: gerar chave, agrupar JSON).
	 */
	protected static function before_write( array $data, int $id ): array {
		return $data;
	}

	protected static function unit_of( array $data ): ?int {
		return isset( $data['unit_id'] ) ? (int) $data['unit_id'] : null;
	}

	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		$row = static::find( $id );
		if ( ! $row || ! array_key_exists( $status, static::status_options() ) ) {
			return false;
		}
		$cols = array( 'status' => $status );
		if ( static::HAS_UPDATED ) {
			$cols['updated_at'] = current_time( 'mysql' );
		}
		$ok = false !== $wpdb->update( static::table(), $cols, array( 'id' => $id ) );
		if ( $ok ) {
			RPSGA_Audit::log( static::ENTITY . '_status', static::ENTITY, $id, array( 'status' => $row->status ), array( 'status' => $status ), static::unit_of( (array) $row ) );
		}
		return $ok;
	}

	/**
	 * Mensagem de impedimento para exclusão, ou null se permitido.
	 */
	public static function delete_blocker( int $id ): ?string {
		return null;
	}

	/**
	 * Retorna null em caso de sucesso ou a mensagem de erro.
	 */
	public static function delete( int $id ): ?string {
		global $wpdb;
		$row = static::find( $id );
		if ( ! $row ) {
			return __( 'Registro não encontrado.', 'rpsga' );
		}
		$blocker = static::delete_blocker( $id );
		if ( $blocker ) {
			return $blocker;
		}
		if ( false === $wpdb->delete( static::table(), array( 'id' => $id ), array( '%d' ) ) ) {
			return __( 'Erro ao excluir.', 'rpsga' );
		}
		RPSGA_Audit::log( static::ENTITY . '_deleted', static::ENTITY, $id, (array) $row, null, static::unit_of( (array) $row ) );
		return null;
	}

	/**
	 * Quantidade de linhas em $table_const com $column = $id.
	 */
	protected static function count_refs( string $table, string $column, int $id ): int {
		global $wpdb;
		$t   = RPSGA_Database::table( $table );
		$col = preg_replace( '/[^a-z_]/', '', $column );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$col} = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}
