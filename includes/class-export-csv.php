<?php
/**
 * Gerador de CSV: UTF-8 com BOM, separador ";" (padrão do Excel em pt-BR) e quebra CRLF.
 * Células de texto que começam com = + - @ ou tabulação/CR recebem um apóstrofo à frente
 * para que planilhas não as interpretem como fórmula (CSV injection).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Export_Csv {

	public static function safe_cell( $value ): string {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}
		$text = (string) $value;
		if ( '' !== $text && in_array( $text[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $text;
		}
		return $text;
	}

	/**
	 * @param array $table Tabela de RPSGA_Export::tables().
	 */
	public static function write( array $table, string $path, ?int &$count = null ): ?string {
		$h = fopen( $path, 'wb' );
		if ( ! $h ) {
			return __( 'Não foi possível criar o arquivo temporário.', 'rpsga' );
		}
		fwrite( $h, "\xEF\xBB\xBF" );
		fputcsv( $h, array_map( array( __CLASS__, 'safe_cell' ), $table['headers'] ), ';', '"', '', "\r\n" );
		$n = 0;
		foreach ( $table['rows'] as $row ) {
			fputcsv( $h, array_map( array( __CLASS__, 'safe_cell' ), $row ), ';', '"', '', "\r\n" );
			++$n;
		}
		fclose( $h );
		$count = $n;
		return null;
	}
}
