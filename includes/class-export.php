<?php
/**
 * Exportação de relatórios (CSV, Excel, PDF).
 *
 * Os mesmos dados de RPSGA_Reports alimentam os três formatos. Não são exportados
 * nome do atendido, observações nem tokens: apenas dados operacionais da senha.
 * Os geradores não dependem de bibliotecas externas (ZipArchive/ZLIB do PHP).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

class RPSGA_Export {

	public const FORMATS         = array( 'csv', 'xlsx', 'pdf' );
	public const SECTIONS        = array( 'summary', 'attendants', 'departments', 'categories', 'counters', 'hours', 'days', 'detail' );
	public const DEFAULT_MAX_ROWS = 50000;
	public const PDF_DETAIL_ROWS  = 1500;

	public static function max_rows(): int {
		$v = function_exists( 'apply_filters' ) ? (int) apply_filters( 'rpsga_export_max_rows', self::DEFAULT_MAX_ROWS ) : self::DEFAULT_MAX_ROWS;
		return max( 100, $v );
	}

	public static function section_labels(): array {
		return array(
			'summary'     => __( 'Resumo', 'rpsga' ),
			'attendants'  => __( 'Atendentes', 'rpsga' ),
			'departments' => __( 'Departamentos', 'rpsga' ),
			'categories'  => __( 'Categorias', 'rpsga' ),
			'counters'    => __( 'Guichês', 'rpsga' ),
			'hours'       => __( 'Horários', 'rpsga' ),
			'days'        => __( 'Dias', 'rpsga' ),
			'detail'      => __( 'Detalhado', 'rpsga' ),
		);
	}

	/**
	 * Monta as tabelas de uma seção (ou de todas).
	 *
	 * @param string[] $sections Seções desejadas.
	 * @return array<int,array{name:string,headers:string[],rows:iterable,align:string[]}>
	 */
	public static function tables( array $f, array $sections, int $detail_limit = 0, bool $compact = false ): array {
		$fmt    = array( 'RPSGA_Reports', 'format_duration' );
		$labels = self::section_labels();
		$out    = array();

		foreach ( $sections as $section ) {
			switch ( $section ) {
				case 'summary':
					$s    = RPSGA_Reports::summary( $f );
					$rows = array();
					foreach ( RPSGA_Reports::describe_filters( $f ) as $line ) {
						$rows[] = array( __( 'Filtro', 'rpsga' ) . ': ' . $line[0], $line[1] );
					}
					$rows[] = array( __( 'Senhas emitidas', 'rpsga' ), $s['issued'] );
					$rows[] = array( __( 'Aguardando', 'rpsga' ), $s['waiting'] );
					$rows[] = array( __( 'Chamadas', 'rpsga' ), $s['called'] );
					$rows[] = array( __( 'Em atendimento', 'rpsga' ), $s['in_progress'] );
					$rows[] = array( __( 'Concluídas', 'rpsga' ), $s['finished'] );
					$rows[] = array( __( 'Canceladas', 'rpsga' ), $s['cancelled'] );
					$rows[] = array( __( 'Ausentes', 'rpsga' ), $s['no_show'] );
					$rows[] = array( __( 'Atendimentos realizados', 'rpsga' ), $s['attendances'] );
					$rows[] = array( __( 'Transferências', 'rpsga' ), $s['transferred'] );
					$rows[] = array( __( 'Espera média (até a 1ª chamada)', 'rpsga' ), $fmt( $s['avg_wait'] ) );
					$rows[] = array( __( 'Maior espera', 'rpsga' ), $fmt( $s['max_wait'] ) );
					$rows[] = array( __( 'Duração média do atendimento', 'rpsga' ), $fmt( $s['avg_service'] ) );
					$rows[] = array( __( 'Maior duração de atendimento', 'rpsga' ), $fmt( $s['max_service'] ) );
					$out[]  = array( 'name' => $labels['summary'], 'headers' => array( __( 'Indicador', 'rpsga' ), __( 'Valor', 'rpsga' ) ), 'rows' => $rows, 'align' => array( 'l', 'r' ) );
					break;

				case 'attendants':
					$rows = array();
					foreach ( RPSGA_Reports::by_attendant( $f ) as $r ) {
						$rows[] = array( $r['name'], $r['attendances'], $r['finished'], $r['no_show'], $r['cancelled'], $r['transferred'], $fmt( $r['avg_wait'] ), $fmt( $r['avg_service'] ), $fmt( $r['total_service'] ) );
					}
					$out[] = array(
						'name'    => $labels['attendants'],
						'headers' => array( __( 'Atendente', 'rpsga' ), __( 'Atendimentos', 'rpsga' ), __( 'Concluídos', 'rpsga' ), __( 'Ausentes', 'rpsga' ), __( 'Cancelados', 'rpsga' ), __( 'Transferidos', 'rpsga' ), __( 'Espera média', 'rpsga' ), __( 'Duração média', 'rpsga' ), __( 'Tempo total', 'rpsga' ) ),
						'rows'    => $rows,
						'align'   => array( 'l', 'r', 'r', 'r', 'r', 'r', 'r', 'r', 'r' ),
					);
					break;

				case 'departments':
					$rows = array();
					foreach ( RPSGA_Reports::by_department( $f ) as $r ) {
						$rows[] = array( $r['name'], $r['issued'], $r['attendances'], $r['finished'], $r['no_show'], $r['cancelled'], $r['transferred'], $fmt( $r['avg_wait'] ), $fmt( $r['avg_service'] ) );
					}
					$out[] = array(
						'name'    => $labels['departments'],
						'headers' => array( __( 'Departamento', 'rpsga' ), __( 'Emitidas (origem)', 'rpsga' ), __( 'Atendimentos', 'rpsga' ), __( 'Concluídos', 'rpsga' ), __( 'Ausentes', 'rpsga' ), __( 'Cancelados', 'rpsga' ), __( 'Transferidos', 'rpsga' ), __( 'Espera média', 'rpsga' ), __( 'Duração média', 'rpsga' ) ),
						'rows'    => $rows,
						'align'   => array( 'l', 'r', 'r', 'r', 'r', 'r', 'r', 'r', 'r' ),
					);
					break;

				case 'categories':
					$rows = array();
					foreach ( RPSGA_Reports::by_category( $f ) as $r ) {
						$rows[] = array( $r['name'], $r['issued'], $r['finished'], $r['waiting'], $r['no_show'], $r['cancelled'], $fmt( $r['avg_wait'] ), $fmt( $r['avg_service'] ) );
					}
					$out[] = array(
						'name'    => $labels['categories'],
						'headers' => array( __( 'Categoria', 'rpsga' ), __( 'Emitidas', 'rpsga' ), __( 'Concluídas', 'rpsga' ), __( 'Aguardando', 'rpsga' ), __( 'Ausentes', 'rpsga' ), __( 'Canceladas', 'rpsga' ), __( 'Espera média', 'rpsga' ), __( 'Duração média', 'rpsga' ) ),
						'rows'    => $rows,
						'align'   => array( 'l', 'r', 'r', 'r', 'r', 'r', 'r', 'r' ),
					);
					break;

				case 'counters':
					$rows = array();
					foreach ( RPSGA_Reports::by_counter( $f ) as $r ) {
						$rows[] = array( $r['name'], $r['attendances'], $r['finished'], $r['no_show'], $r['cancelled'], $fmt( $r['avg_service'] ), $fmt( $r['total_service'] ) );
					}
					$out[] = array(
						'name'    => $labels['counters'],
						'headers' => array( __( 'Guichê', 'rpsga' ), __( 'Atendimentos', 'rpsga' ), __( 'Concluídos', 'rpsga' ), __( 'Ausentes', 'rpsga' ), __( 'Cancelados', 'rpsga' ), __( 'Duração média', 'rpsga' ), __( 'Tempo total', 'rpsga' ) ),
						'rows'    => $rows,
						'align'   => array( 'l', 'r', 'r', 'r', 'r', 'r', 'r' ),
					);
					break;

				case 'hours':
					$rows = array();
					foreach ( RPSGA_Reports::by_hour( $f ) as $h => $n ) {
						$rows[] = array( sprintf( '%02d:00 – %02d:59', $h, $h ), $n );
					}
					$out[] = array( 'name' => $labels['hours'], 'headers' => array( __( 'Hora de emissão', 'rpsga' ), __( 'Senhas emitidas', 'rpsga' ) ), 'rows' => $rows, 'align' => array( 'l', 'r' ) );
					break;

				case 'days':
					$rows = array();
					foreach ( RPSGA_Reports::by_day( $f ) as $r ) {
						$rows[] = array( RPSGA_Reports::format_date( $r['date'] ), $r['issued'], $r['finished'] );
					}
					$out[] = array( 'name' => $labels['days'], 'headers' => array( __( 'Data', 'rpsga' ), __( 'Emitidas', 'rpsga' ), __( 'Concluídas', 'rpsga' ) ), 'rows' => $rows, 'align' => array( 'l', 'r', 'r' ) );
					break;

				case 'detail':
					$source  = $detail_limit > 0 ? self::limited( RPSGA_Reports::detail_iterator( $f ), $detail_limit ) : RPSGA_Reports::detail_iterator( $f );
					$headers = array( __( 'Senha', 'rpsga' ), __( 'Unidade', 'rpsga' ), __( 'Departamento (fila atual)', 'rpsga' ), __( 'Departamento de origem', 'rpsga' ), __( 'Categoria', 'rpsga' ), __( 'Situação', 'rpsga' ), __( 'Emitida em', 'rpsga' ), __( '1ª chamada', 'rpsga' ), __( 'Início', 'rpsga' ), __( 'Fim', 'rpsga' ), __( 'Espera', 'rpsga' ), __( 'Duração', 'rpsga' ), __( 'Atendente', 'rpsga' ), __( 'Guichê', 'rpsga' ) );
					$align   = array( 'l', 'l', 'l', 'l', 'l', 'l', 'l', 'l', 'l', 'l', 'r', 'r', 'l', 'l' );
					if ( $compact ) {
						// PDF: sem a coluna de origem e com datas curtas (dd/mm hh:mm), para caber legível na página.
						unset( $headers[3], $align[3] );
						$headers = array_values( $headers );
						$align   = array_values( $align );
					}
					$out[] = array(
						'name'    => $labels['detail'],
						'headers' => $headers,
						'rows'    => self::detail_rows( $source, $compact ),
						'align'   => $align,
						'filter'  => true,
					);
					break;
			}
		}
		return $out;
	}

	private static function limited( iterable $it, int $max ): Generator {
		$n = 0;
		foreach ( $it as $row ) {
			if ( $n++ >= $max ) {
				return;
			}
			yield $row;
		}
	}

	private static function detail_rows( iterable $it, bool $compact = false ): Generator {
		foreach ( $it as $r ) {
			$dt  = static fn( ?string $v ): string => $compact ? ( $v ? gmdate( 'd/m H:i', strtotime( $v . ' UTC' ) ) : '' ) : RPSGA_Reports::format_datetime( $v );
			$row = array(
				$r['code'],
				$r['unit'],
				$r['department'],
				$r['origin'],
				$r['category'],
				$r['status'],
				$dt( $r['issued_at'] ),
				$dt( $r['called_at'] ),
				$dt( $r['started_at'] ),
				$dt( $r['finished_at'] ),
				RPSGA_Reports::format_duration( $r['wait'] ),
				RPSGA_Reports::format_duration( $r['service'] ),
				$r['attendant'],
				$r['counter'],
			);
			if ( $compact ) {
				unset( $row[3] );
				$row = array_values( $row );
			}
			yield $row;
		}
	}

	/**
	 * Gera o arquivo no caminho informado. Retorna mensagem de erro ou null.
	 *
	 * @param string $section Seção (somente CSV: um arquivo por seção).
	 */
	public static function generate( string $format, array $f, string $section, string $path, ?int &$rows_out = null ): ?string {
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			return __( 'Formato inválido.', 'rpsga' );
		}

		$detail_total = RPSGA_Reports::detail_count( $f );
		$max          = self::max_rows();
		$meta         = array(
			'title'    => __( 'Relatório de atendimento', 'rpsga' ),
			'filters'  => RPSGA_Reports::describe_filters( $f ),
			'by'       => ( wp_get_current_user() )->display_name ?? '',
			'at'       => current_time( 'mysql' ),
			'site'     => function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : '',
		);

		if ( 'csv' === $format ) {
			if ( ! in_array( $section, self::SECTIONS, true ) ) {
				$section = 'detail';
			}
			if ( 'detail' === $section && $detail_total > $max ) {
				/* translators: 1: rows found, 2: row limit */
				return sprintf( __( 'O relatório tem %1$d senhas, acima do limite de %2$d por exportação. Reduza o período ou use mais filtros.', 'rpsga' ), $detail_total, $max );
			}
			$rows_out = 'detail' === $section ? $detail_total : 0;
			return RPSGA_Export_Csv::write( self::tables( $f, array( $section ) )[0], $path, $rows_out );
		}

		if ( 'xlsx' === $format ) {
			if ( ! class_exists( 'ZipArchive' ) ) {
				return __( 'A extensão ZIP do PHP não está disponível neste servidor; use CSV ou PDF.', 'rpsga' );
			}
			if ( $detail_total > $max ) {
				/* translators: 1: rows found, 2: row limit */
				return sprintf( __( 'O relatório tem %1$d senhas, acima do limite de %2$d por exportação. Reduza o período ou use mais filtros.', 'rpsga' ), $detail_total, $max );
			}
			$rows_out = $detail_total;
			return RPSGA_Export_Xlsx::write( self::tables( $f, self::SECTIONS ), $path );
		}

		// PDF: o detalhe é limitado e o documento informa quando foi cortado.
		$rows_out = min( $detail_total, self::PDF_DETAIL_ROWS );
		$tables   = self::tables( $f, array( 'summary', 'attendants', 'departments', 'categories', 'counters', 'hours' ) );
		if ( count( RPSGA_Reports::by_day( $f ) ) > 1 ) {
			$tables = array_merge( $tables, self::tables( $f, array( 'days' ) ) );
		}
		$tables = array_merge( $tables, self::tables( $f, array( 'detail' ), self::PDF_DETAIL_ROWS, true ) );
		$note   = $detail_total > self::PDF_DETAIL_ROWS
			/* translators: 1: rows shown, 2: total */
			? sprintf( __( 'Listagem detalhada limitada a %1$d de %2$d senhas. Use a exportação em Excel ou CSV para o conjunto completo.', 'rpsga' ), self::PDF_DETAIL_ROWS, $detail_total )
			: '';
		return RPSGA_Export_Pdf::write( $tables, $meta, $path, $note );
	}

	public static function filename( string $format ): string {
		return 'rpsga-relatorio-' . current_time( 'Ymd-His' ) . '.' . $format;
	}

	public static function mime( string $format ): string {
		return array(
			'csv'  => 'text/csv; charset=utf-8',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'pdf'  => 'application/pdf',
		)[ $format ] ?? 'application/octet-stream';
	}
}
