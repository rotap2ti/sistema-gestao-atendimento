<?php
/**
 * Gerador de PDF mínimo (PDF 1.4, A4 paisagem), sem bibliotecas externas.
 *
 * Usa as fontes padrão Helvetica/Helvetica-Bold (não embutidas) com codificação WinAnsi,
 * que cobre os acentos do português. Tabelas quebram de página repetindo o cabeçalho;
 * textos longos são cortados com reticências conforme a largura real da coluna.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Export_Pdf {

	private const W = 841.89;
	private const H = 595.28;
	private const M = 36.0;

	/** Larguras (1/1000 em) da Helvetica para os caracteres ASCII 32..126. */
	private const WIDTHS = array(
		278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
		1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
		667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
		333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
		556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
	);

	private array $pages = array();
	private string $buf  = '';
	private float $y     = 0;
	private int $page_no = 0;
	private array $meta  = array();

	/* ---------- Texto ---------- */

	private static function fold( string $ch ): string {
		static $map = null;
		if ( null === $map ) {
			$map = array();
			$groups = array(
				'A' => 'ÀÁÂÃÄÅ', 'a' => 'àáâãäå', 'C' => 'Ç', 'c' => 'ç', 'E' => 'ÈÉÊË', 'e' => 'èéêë',
				'I' => 'ÌÍÎÏ', 'i' => 'ìíîï', 'N' => 'Ñ', 'n' => 'ñ', 'O' => 'ÒÓÔÕÖ', 'o' => 'òóôõö',
				'U' => 'ÙÚÛÜ', 'u' => 'ùúûü', 'Y' => 'Ý', 'y' => 'ýÿ',
			);
			foreach ( $groups as $base => $chars ) {
				foreach ( preg_split( '//u', $chars, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
					$map[ $c ] = $base;
				}
			}
		}
		return $map[ $ch ] ?? $ch;
	}

	/** Largura do texto em pontos. */
	private static function width( string $text, float $size, bool $bold ): float {
		$w = 0;
		foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $ch ) {
			$ch = self::fold( $ch );
			$o  = strlen( $ch ) === 1 ? ord( $ch ) : 0;
			$w += ( $o >= 32 && $o <= 126 ) ? self::WIDTHS[ $o - 32 ] : 556;
		}
		return $w / 1000 * $size * ( $bold ? 1.06 : 1.0 );
	}

	private static function fit( string $text, float $max, float $size, bool $bold ): string {
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) ?? '' );
		if ( self::width( $text, $size, $bold ) <= $max ) {
			return $text;
		}
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		while ( $chars && self::width( implode( '', $chars ) . '...', $size, $bold ) > $max ) {
			array_pop( $chars );
		}
		return implode( '', $chars ) . '...';
	}

	/** UTF-8 → WinAnsi (CP1252) com escape de parênteses e barra. */
	private static function enc( string $s ): string {
		$s = preg_replace( '/[\x00-\x1F\x7F]/u', ' ', $s ) ?? '';
		$s = mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		return strtr( $s, array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)' ) );
	}

	private function text( float $x, float $y, string $s, float $size = 9, bool $bold = false, array $rgb = array( 0, 0, 0 ) ): void {
		$this->buf .= sprintf( "BT %.3F %.3F %.3F rg /F%d %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $rgb[0], $rgb[1], $rgb[2], $bold ? 2 : 1, $size, $x, $y, self::enc( $s ) );
	}

	private function rect( float $x, float $y, float $w, float $h, array $rgb ): void {
		$this->buf .= sprintf( "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h );
	}

	/* ---------- Páginas ---------- */

	private function new_page(): void {
		if ( '' !== $this->buf ) {
			$this->pages[] = $this->buf;
		}
		$this->buf = '';
		++$this->page_no;
		$this->y = self::H - self::M;
		if ( 1 === $this->page_no ) {
			$this->text( self::M, $this->y - 14, $this->meta['title'], 16, true );
			$this->y -= 22;
			$line = sprintf(
				/* translators: 1: date/time, 2: user name */
				__( 'Gerado em %1$s por %2$s', 'rpsga' ),
				RPSGA_Reports::format_datetime( $this->meta['at'] ),
				$this->meta['by']
			);
			if ( ! empty( $this->meta['site'] ) ) {
				$line = $this->meta['site'] . ' — ' . $line;
			}
			$this->text( self::M, $this->y - 8, $line, 8.5, false, array( 0.35, 0.35, 0.35 ) );
			$this->y -= 16;
			$parts = array();
			foreach ( $this->meta['filters'] as $fl ) {
				$parts[] = $fl[0] . ': ' . $fl[1];
			}
			$this->text( self::M, $this->y - 8, self::fit( implode( '   |   ', $parts ), self::W - 2 * self::M, 8, false ), 8, false, array( 0.35, 0.35, 0.35 ) );
			$this->y -= 20;
		}
	}

	private function ensure( float $need ): bool {
		if ( $this->y - $need < self::M + 14 ) {
			$this->new_page();
			return true;
		}
		return false;
	}

	/**
	 * @param array $table Tabela de RPSGA_Export::tables().
	 */
	private function table( array $table, string $note = '' ): void {
		$cols   = count( $table['headers'] );
		$size   = $cols > 10 ? 7.5 : 8.0;
		$row_h  = 14.0;
		$usable = self::W - 2 * self::M;

		// Larguras proporcionais ao conteúdo (cabeçalho + amostra), com mínimo e normalização.
		$want = array();
		foreach ( $table['headers'] as $i => $hd ) {
			$want[ $i ] = self::width( (string) $hd, $size, true ) + 10;
		}
		$rows = array();
		$cap  = 400;
		foreach ( $table['rows'] as $row ) {
			$row = array_values( $row );
			if ( count( $rows ) < $cap ) {
				foreach ( $row as $i => $v ) {
					$want[ $i ] = max( $want[ $i ] ?? 0, min( 170, self::width( (string) $v, $size, false ) + 10 ) );
				}
			}
			$rows[] = $row;
			if ( count( $rows ) >= $cap && ! is_array( $table['rows'] ) ) {
				// Mantém em memória só o necessário: continua consumindo em blocos abaixo.
				break;
			}
		}
		$sum   = array_sum( $want ) ?: 1;
		if ( $sum <= $usable ) {
			// Tabelas estreitas (ex.: resumo) não são esticadas até a margem.
			$scale = min( 1.35, $usable / $sum );
			$wid   = array_map( static fn( $w ) => $w * $scale, $want );
		} else {
			// Não cabe: colunas curtas ficam inteiras e só as mais largas dividem o que sobra.
			$wid       = array();
			$open      = array_keys( $want );
			$remaining = $usable;
			do {
				$share   = $remaining / count( $open );
				$changed = false;
				foreach ( $open as $k => $i ) {
					if ( $want[ $i ] <= $share ) {
						$wid[ $i ]  = $want[ $i ];
						$remaining -= $want[ $i ];
						unset( $open[ $k ] );
						$changed = true;
					}
				}
			} while ( $changed && $open );
			foreach ( $open as $i ) {
				$wid[ $i ] = $remaining / count( $open );
			}
			ksort( $wid );
		}

		$this->ensure( 60 );
		$this->text( self::M, $this->y - 11, $table['name'], 11, true );
		$this->y -= 18;

		$header = function () use ( $table, $wid, $size, $row_h ): void {
			$this->rect( self::M, $this->y - $row_h, array_sum( $wid ), $row_h, array( 0.9, 0.92, 0.94 ) );
			$x = self::M;
			foreach ( $table['headers'] as $i => $hd ) {
				$label = self::fit( (string) $hd, $wid[ $i ] - 6, $size, true );
				$tx    = ( 'r' === ( $table['align'][ $i ] ?? 'l' ) ) ? $x + $wid[ $i ] - 3 - self::width( $label, $size, true ) : $x + 3;
				$this->text( $tx, $this->y - 10, $label, $size, true );
				$x += $wid[ $i ];
			}
			$this->y -= $row_h;
		};

		$this->ensure( $row_h * 3 );
		$header();

		$n = 0;
		$emit = function ( array $row ) use ( &$n, $table, $wid, $size, $row_h, $header ): void {
			if ( $this->ensure( $row_h ) ) {
				$header();
			}
			if ( 0 === $n % 2 ) {
				$this->rect( self::M, $this->y - $row_h, array_sum( $wid ), $row_h, array( 0.975, 0.978, 0.98 ) );
			}
			$x = self::M;
			foreach ( $wid as $i => $w ) {
				$label = self::fit( (string) ( $row[ $i ] ?? '' ), $w - 6, $size, false );
				$tx    = ( 'r' === ( $table['align'][ $i ] ?? 'l' ) ) ? $x + $w - 3 - self::width( $label, $size, false ) : $x + 3;
				$this->text( $tx, $this->y - 10, $label, $size );
				$x += $w;
			}
			$this->y -= $row_h;
			++$n;
		};

		foreach ( $rows as $row ) {
			$emit( $row );
		}
		// Linhas restantes (listas longas vindas de gerador): continua a iteração do mesmo gerador.
		if ( ! is_array( $table['rows'] ) && $table['rows'] instanceof Generator ) {
			$table['rows']->next();
			while ( $table['rows']->valid() ) {
				$emit( array_values( $table['rows']->current() ) );
				$table['rows']->next();
			}
		}

		if ( 0 === $n ) {
			$this->text( self::M + 3, $this->y - 10, __( 'Sem registros no período.', 'rpsga' ), $size, false, array( 0.4, 0.4, 0.4 ) );
			$this->y -= $row_h;
		}
		if ( '' !== $note ) {
			$this->ensure( 20 );
			$this->text( self::M, $this->y - 12, self::fit( $note, $usable, 8, false ), 8, true, array( 0.6, 0.2, 0.1 ) );
			$this->y -= 16;
		}
		$this->y -= 12;
	}

	/* ---------- Documento ---------- */

	/**
	 * @param array[] $tables Tabelas de RPSGA_Export::tables().
	 */
	public static function write( array $tables, array $meta, string $path, string $detail_note = '' ): ?string {
		$pdf        = new self();
		$pdf->meta  = $meta;
		$pdf->new_page();

		$last = count( $tables ) - 1;
		foreach ( $tables as $i => $table ) {
			// A listagem detalhada é a última e recebe o aviso de corte, se houver.
			$pdf->table( $table, $i === $last ? $detail_note : '' );
		}
		if ( '' !== $pdf->buf ) {
			$pdf->pages[] = $pdf->buf;
		}

		$total = count( $pdf->pages );
		$obj   = array();
		// 1 catálogo, 2 páginas, 3/4 fontes, 5 info; depois, por página: página + conteúdo.
		$kids = array();
		for ( $p = 0; $p < $total; $p++ ) {
			$kids[] = ( 6 + $p * 2 ) . ' 0 R';
		}
		$obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$obj[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $total . ' >>';
		$obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$obj[5] = '<< /Title (' . self::enc( $meta['title'] ) . ') /Producer (Sistema de Gestao de Atendimento) >>';

		foreach ( $pdf->pages as $p => $content ) {
			$footer = sprintf( "BT 0.4 0.4 0.4 rg /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", self::W - self::M - 70, 20, self::enc( sprintf( /* translators: 1: page, 2: total */ __( 'Página %1$d de %2$d', 'rpsga' ), $p + 1, $total ) ) );
			$footer .= sprintf( "BT 0.4 0.4 0.4 rg /F1 8 Tf %.2F %.2F Td (%s) Tj ET\n", self::M, 20, self::enc( __( 'Sistema de Gestão de Atendimento — dados operacionais, sem informações pessoais dos atendidos', 'rpsga' ) ) );
			$stream = gzcompress( $content . $footer, 6 );
			$pid    = 6 + $p * 2;
			$obj[ $pid ]     = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $pid + 1 );
			$obj[ $pid + 1 ] = '<< /Length ' . strlen( $stream ) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
		}

		$out     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		ksort( $obj );
		foreach ( $obj as $id => $body ) {
			$offsets[ $id ] = strlen( $out );
			$out           .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen( $out );
		$max  = max( array_keys( $obj ) );
		$out .= "xref\n0 " . ( $max + 1 ) . "\n0000000000 65535 f \n";
		for ( $i = 1; $i <= $max; $i++ ) {
			$out .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}
		$out .= "trailer\n<< /Size " . ( $max + 1 ) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

		return false === file_put_contents( $path, $out ) ? __( 'Não foi possível gravar o PDF.', 'rpsga' ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
