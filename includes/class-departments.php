<?php
/**
 * Departamentos / setores.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Departments extends RPSGA_Crud {

	public const TABLE  = 'departments';
	public const ENTITY = 'department';
	public const SCOPE = 'column';

	public static function title(): string {
		return __( 'Departamentos', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Departamento', 'rpsga' );
	}

	public static function fields(): array {
		return array(
			'unit_id'             => array( 'label' => __( 'Unidade', 'rpsga' ), 'type' => 'select', 'required' => true, 'options' => array( 'RPSGA_Units', 'map' ), 'list' => true ),
			'name'                => array( 'label' => __( 'Nome', 'rpsga' ), 'type' => 'text', 'required' => true, 'list' => true ),
			'prefix'              => array( 'label' => __( 'Prefixo da senha', 'rpsga' ), 'type' => 'prefix', 'required' => true, 'list' => true, 'help' => __( 'Até 5 letras/números. Ex.: A, F, RH.', 'rpsga' ) ),
			'description'         => array( 'label' => __( 'Descrição', 'rpsga' ), 'type' => 'textarea' ),
			'max_tickets_per_day' => array( 'label' => __( 'Máximo de senhas por dia', 'rpsga' ), 'type' => 'int', 'help' => __( 'Vazio ou 0 = sem limite.', 'rpsga' ) ),
		);
	}

	protected static function slug_scope( array $data ): array {
		return array( 'unit_id' => (int) ( $data['unit_id'] ?? 0 ) );
	}

	public static function validate( array $data, int $id ): array {
		$errors = parent::validate( $data, $id );
		if ( ! $errors && ! RPSGA_Units::find( (int) $data['unit_id'] ) ) {
			$errors[] = __( 'Unidade inexistente.', 'rpsga' );
		}
		return $errors;
	}

	public static function delete_blocker( int $id ): ?string {
		if ( static::count_refs( 'tickets', 'department_id', $id ) || static::count_refs( 'tickets', 'queue_department_id', $id ) ) {
			return __( 'O departamento possui senhas emitidas. Bloqueie-o em vez de excluir.', 'rpsga' );
		}
		if ( static::count_refs( 'counters', 'department_id', $id ) ) {
			return __( 'Há guichês vinculados a este departamento.', 'rpsga' );
		}
		return null;
	}
}
