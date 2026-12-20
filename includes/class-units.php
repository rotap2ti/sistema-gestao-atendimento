<?php
/**
 * Unidades de atendimento.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Units extends RPSGA_Crud {

	public const TABLE  = 'units';
	public const ENTITY = 'unit';
	public const SCOPE = 'self';

	public static function title(): string {
		return __( 'Unidades', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Unidade', 'rpsga' );
	}

	public static function fields(): array {
		return array(
			'name'          => array( 'label' => __( 'Nome', 'rpsga' ), 'type' => 'text', 'required' => true, 'list' => true ),
			'logo_id'       => array( 'label' => __( 'Logotipo', 'rpsga' ), 'type' => 'media' ),
			'address'       => array( 'label' => __( 'Endereço', 'rpsga' ), 'type' => 'textarea' ),
			'opening_hours' => array( 'label' => __( 'Horário de funcionamento', 'rpsga' ), 'type' => 'textarea', 'help' => __( 'Informativo. Texto livre.', 'rpsga' ) ),
		);
	}

	public static function delete_blocker( int $id ): ?string {
		if ( static::count_refs( 'departments', 'unit_id', $id ) || static::count_refs( 'counters', 'unit_id', $id ) ) {
			return __( 'A unidade possui departamentos ou guichês. Bloqueie-a em vez de excluir.', 'rpsga' );
		}
		if ( static::count_refs( 'tickets', 'unit_id', $id ) ) {
			return __( 'A unidade possui senhas emitidas. Bloqueie-a em vez de excluir.', 'rpsga' );
		}
		return null;
	}

	protected static function unit_of( array $data ): ?int {
		return isset( $data['id'] ) ? (int) $data['id'] : null;
	}
}
