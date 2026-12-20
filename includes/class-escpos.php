<?php
/**
 * Codificador ESC/POS para impressoras térmicas (sem dependências).
 *
 * Gera: inicialização, página de código (CP860/CP858) ou ASCII transliterado, texto centralizado com quebra
 * de linha, senha em corpo grande, QR Code opcional (GS ( k), avanço de papel e corte parcial.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Escpos {

	private const ESC = "\x1b";
	private const GS  = "\x1d";

	private const ASCII_MAP = array(
		'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
		'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
		'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
		'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
		'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
		'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N',
		'º' => 'o', 'ª' => 'a', '–' => '-', '—' => '-', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '…' => '...',
	);

	/** Número da tabela de caracteres (ESC t n) por página de código. */
	private const CODEPAGE_N = array( 'cp860' => 3, 'cp858' => 19 );

	/**
	 * Converte UTF-8 para os bytes da impressora. Sem suporte à página pedida, cai em ASCII.
	 */
	public static function text( string $s, string $charset ): string {
		$s = preg_replace( '/[\x00-\x08\x0b-\x1f\x7f]/u', ' ', $s ) ?? '';
		if ( isset( self::CODEPAGE_N[ $charset ] ) && function_exists( 'iconv' ) ) {
			$out = @iconv( 'UTF-8', strtoupper( $charset ) . '//IGNORE', $s ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false !== $out ) {
				return $out;
			}
		}
		$s = strtr( $s, self::ASCII_MAP );
		return (string) preg_replace( '/[^\x20-\x7e\n]/u', '?', $s );
	}

	private static function wrap( string $s, int $width ): array {
		$s = trim( preg_replace( '/\s+/u', ' ', $s ) ?? '' );
		if ( '' === $s ) {
			return array();
		}
		$lines = explode( "\n", wordwrap( $s, max( 8, $width ), "\n", true ) );
		return array_map( 'trim', $lines );
	}

	/**
	 * @param array $r    Dados de RPSGA_Receipt::build().
	 * @param array $opts chars (colunas), charset (ascii|cp860|cp858), cut (bool), qr (bool).
	 */
	public static function encode( array $r, array $opts = array() ): string {
		$chars   = (int) ( $opts['chars'] ?? 42 );
		$chars   = in_array( $chars, array( 32, 42, 48 ), true ) ? $chars : 42;
		$charset = isset( self::CODEPAGE_N[ $opts['charset'] ?? '' ] ) && function_exists( 'iconv' ) ? $opts['charset'] : 'ascii';
		$cut     = ! empty( $opts['cut'] );

		$b  = self::ESC . '@';                                  // inicializa
		$b .= self::ESC . 't' . chr( 'ascii' === $charset ? 0 : self::CODEPAGE_N[ $charset ] );
		$b .= self::ESC . 'a' . "\x01";                         // centralizado

		$line = static function ( string $t ) use ( &$b, $chars, $charset ): void {
			foreach ( self::wrap( $t, $chars ) as $l ) {
				$b .= self::text( $l, $charset ) . "\n";
			}
		};
		$bold = static function ( bool $on ) use ( &$b ): void {
			$b .= self::ESC . 'E' . ( $on ? "\x01" : "\x00" );
		};

		$inst = '' !== (string) $r['institution'] ? (string) $r['institution'] : (string) $r['unit'];
		$bold( true );
		$line( $inst );
		$bold( false );
		if ( '' !== (string) $r['institution'] && '' !== (string) $r['unit'] ) {
			$line( (string) $r['unit'] );
		}
		$b .= "\n";
		$line( 'SENHA' );
		$b .= self::GS . '!' . "\x33";                          // 4x largura e altura
		$bold( true );
		$b .= self::text( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $r['code'] ) ?? '', 'ascii' ) . "\n";
		$bold( false );
		$b .= self::GS . '!' . "\x00";
		$b .= "\n";
		$line( (string) $r['department'] );
		$line( (string) $r['category'] );
		$b .= "\n";
		$line( (string) $r['issued_at'] );
		if ( (int) $r['waiting'] > 0 ) {
			$line( sprintf( /* translators: %d: people waiting */ _n( '%d pessoa na fila', '%d pessoas na fila', (int) $r['waiting'], 'rpsga' ), (int) $r['waiting'] ) );
		}
		if ( '' !== (string) $r['footer'] ) {
			$b .= "\n";
			$line( (string) $r['footer'] );
		}
		if ( ! empty( $opts['qr'] ) && '' !== (string) $r['lookup_url'] ) {
			$b .= "\n" . self::qr( (string) $r['lookup_url'] );
			$line( 'Acompanhe sua senha' );
		}
		$b .= "\n\n\n";
		if ( $cut ) {
			$b .= self::GS . 'V' . "\x42" . "\x03";             // corte parcial com avanço
		}
		return $b;
	}

	/** QR Code modelo 2 (GS ( k). Limita a 200 bytes para caber em qualquer modelo. */
	public static function qr( string $data ): string {
		$data = substr( $data, 0, 200 );
		$len  = strlen( $data ) + 3;
		$out  = self::GS . "(k\x04\x00\x31\x41\x32\x00";                                   // modelo 2
		$out .= self::GS . "(k\x03\x00\x31\x43\x06";                                       // módulo 6
		$out .= self::GS . "(k\x03\x00\x31\x45\x31";                                       // correção M
		$out .= self::GS . '(k' . chr( $len & 0xff ) . chr( $len >> 8 ) . "\x31\x50\x30" . $data; // armazena
		$out .= self::GS . "(k\x03\x00\x31\x51\x30";                                       // imprime
		return $out;
	}
}
