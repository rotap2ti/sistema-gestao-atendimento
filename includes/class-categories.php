<?php
/**
 * Categorias de atendimento (normal, preferencial, etc.).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Categories extends RPSGA_Crud {

	public const TABLE       = 'categories';
	public const ENTITY      = 'category';
	public const SCOPE = 'none';
	public const HAS_UPDATED = false;

	public static function title(): string {
		return __( 'Categorias de atendimento', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Categoria', 'rpsga' );
	}

	public static function fields(): array {
		return array(
			'name'     => array( 'label' => __( 'Nome', 'rpsga' ), 'type' => 'text', 'required' => true, 'list' => true ),
			'prefix'   => array( 'label' => __( 'Prefixo próprio', 'rpsga' ), 'type' => 'prefix', 'list' => true, 'help' => __( 'Usado no código da senha apenas quando a prioridade é maior que 0. Senhas com prefixo da categoria têm numeração única por unidade, compartilhada entre departamentos.', 'rpsga' ) ),
			'priority' => array( 'label' => __( 'Prioridade', 'rpsga' ), 'type' => 'int', 'required' => true, 'list' => true, 'help' => __( 'Maior valor é chamado primeiro. 0 = normal.', 'rpsga' ) ),
		);
	}

	public static function delete_blocker( int $id ): ?string {
		if ( static::count_refs( 'tickets', 'category_id', $id ) ) {
			return __( 'A categoria possui senhas emitidas. Bloqueie-a em vez de excluir.', 'rpsga' );
		}
		return null;
	}
}
