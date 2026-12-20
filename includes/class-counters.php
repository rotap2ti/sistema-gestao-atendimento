<?php
/**
 * Guichês.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Counters extends RPSGA_Crud {

	public const TABLE    = 'counters';
	public const ENTITY   = 'counter';
	public const SCOPE = 'column';
	public const HAS_SLUG = false;

	public static function title(): string {
		return __( 'Guichês', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Guichê', 'rpsga' );
	}

	public static function fields(): array {
		return array(
			'unit_id'       => array( 'label' => __( 'Unidade', 'rpsga' ), 'type' => 'select', 'required' => true, 'options' => array( 'RPSGA_Units', 'map' ), 'list' => true ),
			'department_id' => array( 'label' => __( 'Departamento', 'rpsga' ), 'type' => 'select', 'options' => array( 'RPSGA_Departments', 'map' ), 'list' => true, 'help' => __( 'Opcional. Vazio = atende qualquer departamento da unidade.', 'rpsga' ) ),
			'label'         => array( 'label' => __( 'Identificação interna', 'rpsga' ), 'type' => 'text', 'required' => true, 'list' => true ),
			'display_name'  => array( 'label' => __( 'Nome exibido no painel', 'rpsga' ), 'type' => 'text', 'required' => true, 'list' => true, 'help' => __( 'Ex.: Guichê 01', 'rpsga' ) ),
		);
	}

	public static function validate( array $data, int $id ): array {
		$errors = parent::validate( $data, $id );
		if ( $errors ) {
			return $errors;
		}
		if ( ! RPSGA_Units::find( (int) $data['unit_id'] ) ) {
			$errors[] = __( 'Unidade inexistente.', 'rpsga' );
		}
		if ( ! empty( $data['department_id'] ) ) {
			$dept = RPSGA_Departments::find( (int) $data['department_id'] );
			if ( ! $dept || (int) $dept->unit_id !== (int) $data['unit_id'] ) {
				$errors[] = __( 'O departamento não pertence à unidade escolhida.', 'rpsga' );
			}
		}
		return $errors;
	}

	public static function delete_blocker( int $id ): ?string {
		if ( static::count_refs( 'attendances', 'counter_id', $id ) || static::count_refs( 'calls', 'counter_id', $id ) ) {
			return __( 'O guichê possui atendimentos registrados. Bloqueie-o em vez de excluir.', 'rpsga' );
		}
		return null;
	}
}
