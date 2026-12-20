<?php
/**
 * Mensagens institucionais da faixa rolante do rodapé do painel.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Messages extends RPSGA_Crud {

	public const TABLE       = 'messages';
	public const ENTITY      = 'message';
	public const SCOPE = 'panel';
	public const HAS_UPDATED = false;
	public const HAS_SLUG    = false;

	public static function title(): string {
		return __( 'Mensagens institucionais', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Mensagem', 'rpsga' );
	}

	public static function fields(): array {
		return array(
			'panel_id'    => array( 'label' => __( 'Painel', 'rpsga' ), 'type' => 'select', 'options' => array( 'RPSGA_Panels', 'map' ), 'list' => true, 'help' => __( 'Vazio = aparece em todos os painéis.', 'rpsga' ) ),
			'content'     => array( 'label' => __( 'Mensagem', 'rpsga' ), 'type' => 'html', 'required' => true ),
			'sort_order'  => array( 'label' => __( 'Ordem', 'rpsga' ), 'type' => 'int', 'required' => true, 'list' => true ),
			'is_priority' => array( 'label' => __( 'Prioridade', 'rpsga' ), 'type' => 'select', 'required' => true, 'options' => array( '0' => __( 'Normal', 'rpsga' ), '1' => __( 'Prioritária (destacada e repetida entre as demais)', 'rpsga' ) ), 'list' => true ),
		);
	}

	public static function all( array $where = array(), string $order = 'id ASC' ): array {
		return parent::all( $where, 'sort_order ASC, id ASC' );
	}

	public static function extra_columns(): array {
		return array( 'preview' => __( 'Texto', 'rpsga' ) );
	}

	public static function extra_cell( string $key, object $row ): string {
		$text = trim( wp_strip_all_tags( (string) $row->content ) );
		return mb_strlen( $text ) > 90 ? mb_substr( $text, 0, 90 ) . '…' : $text;
	}

	public static function validate( array $data, int $id ): array {
		$errors = parent::validate( $data, $id );
		if ( ! $errors && '' === trim( wp_strip_all_tags( (string) $data['content'] ) ) ) {
			$errors[] = __( 'A mensagem não pode ficar vazia.', 'rpsga' );
		}
		return $errors;
	}
}
