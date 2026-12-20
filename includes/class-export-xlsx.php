<?php
/**
 * Gerador de planilha .xlsx (Office Open XML) com ZipArchive, sem bibliotecas externas.
 * Uma aba por tabela; texto sempre como texto (inlineStr), então nada vira fórmula;
 * inteiros viram células numéricas. Cada aba é escrita em arquivo temporário, em fluxo,
 * para não manter listagens grandes na memória.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Export_Xlsx {

	private static function col( int $i ): string {
		$s = '';
		for ( ++$i; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
		}
		return $s;
	}

	private static function esc( string $s ): string {
		$s = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s ) ?? '';
		return htmlspecialchars( $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	private static function sheet_name( string $name, array $used ): string {
		$name = trim( preg_replace( '/[\[\]\:\*\?\/\\\\]/', ' ', $name ) ?? '' );
		$name = mb_substr( '' === $name ? 'Planilha' : $name, 0, 31 );
		$base = $name;
		for ( $i = 2; in_array( mb_strtolower( $name ), $used, true ); $i++ ) {
			$name = mb_substr( $base, 0, 28 ) . ' ' . $i;
		}
		return $name;
	}

	private static function cell( int $c, int $r, $v, int $style = 0 ): string {
		$ref = self::col( $c ) . $r;
		$s   = $style ? ' s="' . $style . '"' : '';
		if ( is_int( $v ) || is_float( $v ) ) {
			return '<c r="' . $ref . '"' . $s . '><v>' . $v . '</v></c>';
		}
		$v = (string) $v;
		if ( '' === $v ) {
			return '';
		}
		return '<c r="' . $ref . '"' . $s . ' t="inlineStr"><is><t xml:space="preserve">' . self::esc( $v ) . '</t></is></c>';
	}

	/**
	 * @param array[] $tables Tabelas de RPSGA_Export::tables().
	 */
	public static function write( array $tables, string $path ): ?string {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return __( 'Não foi possível criar o arquivo Excel.', 'rpsga' );
		}

		$tmp   = array();
		$names = array();
		$sheets_xml = '';
		$rels_xml   = '';
		$ct_sheets  = '';

		foreach ( $tables as $i => $table ) {
			$n      = $i + 1;
			$name   = self::sheet_name( $table['name'], $names );
			$names[] = mb_strtolower( $name );

			$file = tempnam( sys_get_temp_dir(), 'rpsgax' );
			$tmp[] = $file;
			$h    = fopen( $file, 'wb' );
			$cols = count( $table['headers'] );

			// Largura das colunas: cabeçalho e as primeiras linhas.
			$widths = array_map( static fn( $t ) => mb_strlen( (string) $t ) + 2, $table['headers'] );
			$body   = tempnam( sys_get_temp_dir(), 'rpsgab' );
			$tmp[]  = $body;
			$bh     = fopen( $body, 'wb' );

			$r = 1;
			fwrite( $bh, '<row r="1">' );
			foreach ( $table['headers'] as $c => $label ) {
				fwrite( $bh, self::cell( $c, 1, (string) $label, 1 ) );
			}
			fwrite( $bh, '</row>' );

			foreach ( $table['rows'] as $row ) {
				++$r;
				fwrite( $bh, '<row r="' . $r . '">' );
				foreach ( array_values( $row ) as $c => $v ) {
					fwrite( $bh, self::cell( $c, $r, $v ) );
					if ( $r <= 300 ) {
						$widths[ $c ] = max( $widths[ $c ] ?? 8, min( 60, mb_strlen( (string) $v ) + 2 ) );
					}
				}
				fwrite( $bh, '</row>' );
			}
			fclose( $bh );

			$colsxml = '<cols>';
			for ( $c = 0; $c < $cols; $c++ ) {
				$colsxml .= '<col min="' . ( $c + 1 ) . '" max="' . ( $c + 1 ) . '" width="' . min( 60, max( 8, $widths[ $c ] ?? 10 ) ) . '" customWidth="1"/>';
			}
			$colsxml .= '</cols>';

			fwrite( $h, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" );
			fwrite( $h, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' );
			fwrite( $h, '<dimension ref="A1:' . self::col( max( 0, $cols - 1 ) ) . max( 1, $r ) . '"/>' );
			fwrite( $h, '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' );
			fwrite( $h, '<sheetFormatPr defaultRowHeight="15"/>' . $colsxml . '<sheetData>' );
			$bh = fopen( $body, 'rb' );
			stream_copy_to_stream( $bh, $h );
			fclose( $bh );
			fwrite( $h, '</sheetData>' );
			if ( $r > 1 && ! empty( $table['filter'] ) ) {
				fwrite( $h, '<autoFilter ref="A1:' . self::col( max( 0, $cols - 1 ) ) . $r . '"/>' );
			}
			fwrite( $h, '</worksheet>' );
			fclose( $h );

			$zip->addFile( $file, 'xl/worksheets/sheet' . $n . '.xml' );
			$sheets_xml .= '<sheet name="' . self::esc( $name ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			$rels_xml   .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
			$ct_sheets  .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		}

		$count = count( $tables );
		$rels_xml .= '<Relationship Id="rId' . ( $count + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

		$head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$zip->addFromString( '[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct_sheets . '</Types>' );
		$zip->addFromString( '_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets_xml . '</sheets></workbook>' );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels_xml . '</Relationships>' );
		$zip->addFromString( 'xl/styles.xml', $head . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE7EAEE"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>' );

		$ok = $zip->close();
		foreach ( $tmp as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		return $ok ? null : __( 'Falha ao finalizar o arquivo Excel.', 'rpsga' );
	}
}
