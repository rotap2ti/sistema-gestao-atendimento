<?php
/**
 * Vídeos e imagens exibidos na área de mídia do painel (Biblioteca de Mídia do WP).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Media extends RPSGA_Crud {

	public const TABLE       = 'media';
	public const ENTITY      = 'media';
	public const SCOPE = 'panel';
	public const HAS_UPDATED = false;
	public const HAS_SLUG    = false;

	public static function title(): string {
		return __( 'Vídeos e mídias', 'rpsga' );
	}

	public static function singular(): string {
		return __( 'Mídia', 'rpsga' );
	}

	public static function fields(): array {
		return array(
			'panel_id'        => array( 'label' => __( 'Painel', 'rpsga' ), 'type' => 'select', 'options' => array( 'RPSGA_Panels', 'map' ), 'list' => true, 'help' => __( 'Vazio = aparece em todos os painéis.', 'rpsga' ) ),
			'attachment_id'   => array( 'label' => __( 'Arquivo', 'rpsga' ), 'type' => 'media', 'required' => true, 'library' => 'video,image', 'list' => true ),
			'media_type'      => array( 'label' => __( 'Tipo', 'rpsga' ), 'type' => 'select', 'required' => true, 'options' => array( 'video' => __( 'Vídeo', 'rpsga' ), 'image' => __( 'Imagem', 'rpsga' ) ), 'list' => true ),
			'sort_order'      => array( 'label' => __( 'Ordem de reprodução', 'rpsga' ), 'type' => 'int', 'required' => true, 'list' => true ),
			'display_seconds' => array( 'label' => __( 'Tempo de exibição (s, só imagens)', 'rpsga' ), 'type' => 'int', 'help' => __( 'Vazio = padrão das Configurações. Vídeos tocam até o fim.', 'rpsga' ) ),
		);
	}

	public static function all( array $where = array(), string $order = 'id ASC' ): array {
		return parent::all( $where, 'sort_order ASC, id ASC' );
	}

	public static function validate( array $data, int $id ): array {
		$errors = parent::validate( $data, $id );
		if ( $errors ) {
			return $errors;
		}
		$mime = (string) get_post_mime_type( (int) $data['attachment_id'] );
		if ( 'video' === $data['media_type'] && 0 !== strpos( $mime, 'video/' ) ) {
			$errors[] = __( 'O arquivo escolhido não é um vídeo.', 'rpsga' );
		}
		if ( 'image' === $data['media_type'] && 0 !== strpos( $mime, 'image/' ) ) {
			$errors[] = __( 'O arquivo escolhido não é uma imagem.', 'rpsga' );
		}
		return $errors;
	}
}
