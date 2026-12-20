<?php
/**
 * Escopo de acesso por usuário (unidades, departamentos, guichês).
 *
 * A autenticação é a nativa do WordPress; aqui só se restringe o que cada
 * usuário do RPSGA pode operar. Administradores gerais (rpsga_manage_all) veem tudo.
 * Para os demais: vazio em "unidades" = nenhuma unidade; vazio em "departamentos"
 * ou "guichês" = todos os das unidades permitidas.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Auth {

	public const META_UNITS       = 'rpsga_units';
	public const META_DEPARTMENTS = 'rpsga_departments';
	public const META_COUNTERS    = 'rpsga_counters';

	private static function ids( int $user_id, string $meta ): array {
		$raw = get_user_meta( $user_id, $meta, true );
		return is_array( $raw ) ? array_values( array_unique( array_map( 'intval', $raw ) ) ) : array();
	}

	public static function is_global( int $user_id ): bool {
		return RPSGA_Permissions::can( 'rpsga_manage_all', $user_id );
	}

	public static function scope( int $user_id ): array {
		return array(
			'units'       => self::ids( $user_id, self::META_UNITS ),
			'departments' => self::ids( $user_id, self::META_DEPARTMENTS ),
			'counters'    => self::ids( $user_id, self::META_COUNTERS ),
		);
	}

	public static function save_scope( int $user_id, array $units, array $departments, array $counters ): void {
		$before = self::scope( $user_id );
		$after  = array(
			'units'       => array_values( array_unique( array_map( 'absint', $units ) ) ),
			'departments' => array_values( array_unique( array_map( 'absint', $departments ) ) ),
			'counters'    => array_values( array_unique( array_map( 'absint', $counters ) ) ),
		);
		update_user_meta( $user_id, self::META_UNITS, $after['units'] );
		update_user_meta( $user_id, self::META_DEPARTMENTS, $after['departments'] );
		update_user_meta( $user_id, self::META_COUNTERS, $after['counters'] );
		RPSGA_Audit::log( 'user_scope_updated', 'user', $user_id, $before, $after );
	}

	public static function can_unit( int $user_id, int $unit_id ): bool {
		if ( self::is_global( $user_id ) ) {
			return true;
		}
		return in_array( $unit_id, self::ids( $user_id, self::META_UNITS ), true );
	}

	public static function can_department( int $user_id, int $department_id ): bool {
		$dept = RPSGA_Departments::find( $department_id );
		if ( ! $dept || ! self::can_unit( $user_id, (int) $dept->unit_id ) ) {
			return false;
		}
		if ( self::is_global( $user_id ) ) {
			return true;
		}
		$allowed = self::ids( $user_id, self::META_DEPARTMENTS );
		return ! $allowed || in_array( $department_id, $allowed, true );
	}

	/**
	 * Departamentos ativos que o usuário pode atender na unidade.
	 *
	 * @return object[]
	 */
	public static function departments_for( int $user_id, int $unit_id ): array {
		if ( ! self::can_unit( $user_id, $unit_id ) ) {
			return array();
		}
		$out = array();
		foreach ( RPSGA_Departments::all( array( 'unit_id' => $unit_id, 'status' => 'active' ), 'name ASC' ) as $dept ) {
			if ( self::can_department( $user_id, (int) $dept->id ) ) {
				$out[] = $dept;
			}
		}
		return $out;
	}

	public static function can_counter( int $user_id, int $counter_id ): bool {
		$counter = RPSGA_Counters::find( $counter_id );
		if ( ! $counter || ! self::can_unit( $user_id, (int) $counter->unit_id ) ) {
			return false;
		}
		if ( self::is_global( $user_id ) ) {
			return true;
		}
		$allowed = self::ids( $user_id, self::META_COUNTERS );
		if ( $allowed && ! in_array( $counter_id, $allowed, true ) ) {
			return false;
		}
		return empty( $counter->department_id ) || self::can_department( $user_id, (int) $counter->department_id );
	}

	/**
	 * Guichês ativos que o usuário pode usar na unidade.
	 *
	 * @return object[]
	 */
	public static function counters_for( int $user_id, int $unit_id ): array {
		$out = array();
		foreach ( RPSGA_Counters::all( array( 'unit_id' => $unit_id, 'status' => 'active' ), 'id ASC' ) as $counter ) {
			if ( self::can_counter( $user_id, (int) $counter->id ) ) {
				$out[] = $counter;
			}
		}
		return $out;
	}

	/**
	 * Unidades ativas que o usuário pode operar.
	 *
	 * @return array<int,string> id => nome
	 */
	public static function units_for( int $user_id ): array {
		$out = array();
		foreach ( RPSGA_Units::all( array( 'status' => 'active' ), 'name ASC' ) as $unit ) {
			if ( self::can_unit( $user_id, (int) $unit->id ) ) {
				$out[ (int) $unit->id ] = $unit->name;
			}
		}
		return $out;
	}

	/**
	 * Unidades (IDs, qualquer situação) que o usuário pode consultar em listagens e relatórios.
	 * Retorna null para administradores gerais (sem restrição) e array (possivelmente vazio) para os demais.
	 *
	 * @return int[]|null
	 */
	public static function visible_unit_ids( ?int $user_id = null ): ?array {
		$user_id = $user_id ?? get_current_user_id();
		if ( self::is_global( $user_id ) ) {
			return null;
		}
		return self::ids( $user_id, self::META_UNITS );
	}

	/**
	 * Departamentos (IDs) aos quais o usuário está restrito. Vazio = todos os das unidades permitidas
	 * (sempre vazio para administradores gerais).
	 *
	 * @return int[]
	 */
	public static function restricted_department_ids( ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();
		if ( self::is_global( $user_id ) ) {
			return array();
		}
		return self::ids( $user_id, self::META_DEPARTMENTS );
	}

	/**
	 * Interseção entre a unidade pedida (0 = qualquer) e as unidades visíveis ao usuário.
	 * Retorna null se não há restrição nenhuma; array vazio se o usuário não pode ver nada
	 * (inclusive quando pede uma unidade que não lhe pertence).
	 *
	 * @return int[]|null
	 */
	public static function effective_unit_ids( int $requested_unit_id = 0, ?int $user_id = null ): ?array {
		$visible = self::visible_unit_ids( $user_id );
		if ( null === $visible ) {
			return $requested_unit_id ? array( $requested_unit_id ) : null;
		}
		if ( $requested_unit_id ) {
			return in_array( $requested_unit_id, $visible, true ) ? array( $requested_unit_id ) : array();
		}
		return $visible;
	}
}
