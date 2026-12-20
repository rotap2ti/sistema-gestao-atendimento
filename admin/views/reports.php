<?php
/**
 * View: Relatórios (filtros, indicadores, tabelas, listagem detalhada e exportações).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$today = current_time( 'Y-m-d' );
$raw   = array(
	'from'          => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : $today,
	'to'            => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : $today,
	'unit_id'       => isset( $_GET['unit_id'] ) ? absint( $_GET['unit_id'] ) : 0,
	'department_id' => isset( $_GET['department_id'] ) ? absint( $_GET['department_id'] ) : 0,
	'user_id'       => isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0,
	'counter_id'    => isset( $_GET['counter_id'] ) ? absint( $_GET['counter_id'] ) : 0,
	'category_id'   => isset( $_GET['category_id'] ) ? absint( $_GET['category_id'] ) : 0,
	'status'        => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
);
$page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$error = RPSGA_Admin::consume_error();
// phpcs:enable

$f       = RPSGA_Reports::normalize_filters( $raw );
$summary = RPSGA_Reports::summary( $f );
$by_att  = RPSGA_Reports::by_attendant( $f );
$by_dep  = RPSGA_Reports::by_department( $f );
$by_cat  = RPSGA_Reports::by_category( $f );
$by_cnt  = RPSGA_Reports::by_counter( $f );
$by_hour = RPSGA_Reports::by_hour( $f );
$by_day  = RPSGA_Reports::by_day( $f );
$total   = RPSGA_Reports::detail_count( $f );
$per     = 30;
$pages   = (int) ceil( $total / $per );
$detail  = RPSGA_Reports::detail( $f, $per, ( $page - 1 ) * $per );

// Opções dos filtros, já dentro do escopo do usuário.
$visible   = RPSGA_Auth::visible_unit_ids();
$all_units = RPSGA_Units::map();
$units     = null === $visible ? $all_units : array_intersect_key( $all_units, array_flip( $visible ) );
$restricted = RPSGA_Auth::restricted_department_ids();
$depts     = array();
foreach ( RPSGA_Departments::all( array(), 'name ASC' ) as $d ) {
	if ( null !== $visible && ! in_array( (int) $d->unit_id, $visible, true ) ) {
		continue;
	}
	if ( $restricted && ! in_array( (int) $d->id, $restricted, true ) ) {
		continue;
	}
	$depts[ (int) $d->id ] = ( count( $units ) > 1 ? ( $all_units[ (int) $d->unit_id ] ?? '?' ) . ' — ' : '' ) . $d->name;
}
$attendants = RPSGA_Reports::attendants_in_scope( $f );
$counters   = RPSGA_Reports::counters_in_scope( $f );
$cats       = RPSGA_Categories::map();
$statuses   = RPSGA_Tickets::status_labels();

$dur = static fn( ?int $s ): string => null === $s ? '—' : RPSGA_Reports::format_duration( $s );

$export_args = array_filter(
	array(
		'from'          => $f['from'],
		'to'            => $f['to'],
		'unit_id'       => $f['unit_id'],
		'department_id' => $f['department_id'],
		'user_id'       => $f['user_id'],
		'counter_id'    => $f['counter_id'],
		'category_id'   => $f['category_id'],
		'status'        => $f['status'],
	)
);
$export_url = static function ( string $format, string $section = 'detail' ) use ( $export_args ): string {
	return wp_nonce_url(
		add_query_arg( array_merge( $export_args, array( 'action' => 'rpsga_report_export', 'format' => $format, 'section' => $section ) ), admin_url( 'admin-post.php' ) ),
		'rpsga_report_export'
	);
};
$range_url = static function ( int $days ) use ( $today ): string {
	return add_query_arg( array( 'page' => 'rpsga-reports', 'from' => gmdate( 'Y-m-d', strtotime( $today . ' UTC -' . ( $days - 1 ) . ' days' ) ), 'to' => $today ), admin_url( 'admin.php' ) );
};
$max_hour = max( 1, max( $by_hour ) );
?>
<div class="wrap rpsga-wrap rpsga-reports">
	<h1><?php esc_html_e( 'Relatórios', 'rpsga' ); ?></h1>

	<?php if ( $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<form method="get" class="rpsga-inline-form rpsga-report-filters">
		<input type="hidden" name="page" value="rpsga-reports">
		<label><?php esc_html_e( 'De', 'rpsga' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
		<label><?php esc_html_e( 'Até', 'rpsga' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
		<select name="unit_id" aria-label="<?php esc_attr_e( 'Unidade', 'rpsga' ); ?>">
			<option value="0"><?php esc_html_e( 'Todas as unidades', 'rpsga' ); ?></option>
			<?php foreach ( $units as $id => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $f['unit_id'], $id ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="department_id" aria-label="<?php esc_attr_e( 'Departamento', 'rpsga' ); ?>">
			<option value="0"><?php esc_html_e( 'Todos os departamentos', 'rpsga' ); ?></option>
			<?php foreach ( $depts as $id => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $f['department_id'], $id ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="user_id" aria-label="<?php esc_attr_e( 'Atendente', 'rpsga' ); ?>">
			<option value="0"><?php esc_html_e( 'Todos os atendentes', 'rpsga' ); ?></option>
			<?php foreach ( $attendants as $id => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $f['user_id'], $id ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="counter_id" aria-label="<?php esc_attr_e( 'Guichê', 'rpsga' ); ?>">
			<option value="0"><?php esc_html_e( 'Todos os guichês', 'rpsga' ); ?></option>
			<?php foreach ( $counters as $id => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $f['counter_id'], $id ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="category_id" aria-label="<?php esc_attr_e( 'Categoria', 'rpsga' ); ?>">
			<option value="0"><?php esc_html_e( 'Todas as categorias', 'rpsga' ); ?></option>
			<?php foreach ( $cats as $id => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $f['category_id'], $id ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="status" aria-label="<?php esc_attr_e( 'Situação', 'rpsga' ); ?>">
			<option value=""><?php esc_html_e( 'Todas as situações', 'rpsga' ); ?></option>
			<?php foreach ( $statuses as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filtrar', 'rpsga' ), 'primary', '', false ); ?>
		<span class="rpsga-report-ranges">
			<a href="<?php echo esc_url( $range_url( 1 ) ); ?>"><?php esc_html_e( 'Hoje', 'rpsga' ); ?></a> ·
			<a href="<?php echo esc_url( $range_url( 7 ) ); ?>"><?php esc_html_e( '7 dias', 'rpsga' ); ?></a> ·
			<a href="<?php echo esc_url( $range_url( 30 ) ); ?>"><?php esc_html_e( '30 dias', 'rpsga' ); ?></a>
		</span>
	</form>

	<p class="rpsga-report-export">
		<strong><?php esc_html_e( 'Exportar (com os filtros acima):', 'rpsga' ); ?></strong>
		<a class="button" href="<?php echo esc_url( $export_url( 'xlsx' ) ); ?>"><?php esc_html_e( 'Excel (.xlsx)', 'rpsga' ); ?></a>
		<a class="button" href="<?php echo esc_url( $export_url( 'pdf' ) ); ?>"><?php esc_html_e( 'PDF', 'rpsga' ); ?></a>
		<a class="button" href="<?php echo esc_url( $export_url( 'csv', 'detail' ) ); ?>"><?php esc_html_e( 'CSV — detalhado', 'rpsga' ); ?></a>
		<a class="button" href="<?php echo esc_url( $export_url( 'csv', 'summary' ) ); ?>"><?php esc_html_e( 'CSV — resumo', 'rpsga' ); ?></a>
	</p>

	<details class="rpsga-report-help">
		<summary><?php esc_html_e( 'Como os números são calculados', 'rpsga' ); ?></summary>
		<ul>
			<li><?php esc_html_e( 'O período considera a data de emissão da senha.', 'rpsga' ); ?></li>
			<li><?php esc_html_e( 'Espera: da emissão até a primeira chamada (senhas transferidas não reiniciam a espera). Só entram senhas que foram chamadas.', 'rpsga' ); ?></li>
			<li><?php esc_html_e( 'Duração: do início ao fim do atendimento, somente atendimentos concluídos.', 'rpsga' ); ?></li>
			<li><?php esc_html_e( 'Departamento: nas contagens de senhas vale a fila atual; nos atendimentos, o departamento onde o atendimento ocorreu. Em "Departamentos", "Emitidas" usa o departamento de origem.', 'rpsga' ); ?></li>
			<li><?php esc_html_e( 'Atendente e guichê restringem o relatório às senhas que passaram por eles.', 'rpsga' ); ?></li>
			<li><?php esc_html_e( 'As exportações não incluem nome do atendido nem observações.', 'rpsga' ); ?></li>
		</ul>
	</details>

	<div class="rpsga-dash">
		<div class="rpsga-dash-cards">
			<?php
			$cards = array(
				array( 'issued', __( 'Senhas emitidas', 'rpsga' ), $summary['issued'] ),
				array( 'waiting', __( 'Aguardando', 'rpsga' ), $summary['waiting'] ),
				array( 'in_progress', __( 'Em atendimento', 'rpsga' ), $summary['in_progress'] + $summary['called'] ),
				array( 'finished', __( 'Concluídas', 'rpsga' ), $summary['finished'] ),
				array( 'cancelled', __( 'Canceladas', 'rpsga' ), $summary['cancelled'] ),
				array( 'no_show', __( 'Ausentes', 'rpsga' ), $summary['no_show'] ),
				array( 'avg_wait', __( 'Espera média', 'rpsga' ), $dur( $summary['avg_wait'] ) ),
				array( 'max_wait', __( 'Maior espera', 'rpsga' ), $dur( $summary['max_wait'] ) ),
				array( 'avg_service', __( 'Duração média', 'rpsga' ), $dur( $summary['avg_service'] ) ),
				array( 'max_service', __( 'Maior duração', 'rpsga' ), $dur( $summary['max_service'] ) ),
			);
			foreach ( $cards as $c ) :
				?>
				<div class="rpsga-dash-card rpsga-dash-card--<?php echo esc_attr( $c[0] ); ?>">
					<span class="rpsga-dash-card-label"><?php echo esc_html( $c[1] ); ?></span>
					<strong class="rpsga-dash-card-value"><?php echo esc_html( (string) $c[2] ); ?></strong>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="rpsga-dash-charts">
			<section class="rpsga-dash-panel">
				<h2><?php esc_html_e( 'Senhas emitidas por hora', 'rpsga' ); ?></h2>
				<div class="rpsga-dash-bars" role="img" aria-label="<?php esc_attr_e( 'Gráfico de senhas emitidas por hora do dia', 'rpsga' ); ?>">
					<?php
					$nz    = array_keys( array_filter( $by_hour ) );
					$start = $nz ? min( 8, min( $nz ) ) : 8;
					$end   = $nz ? max( 18, max( $nz ) ) : 18;
					for ( $h = $start; $h <= $end; $h++ ) :
						?>
						<div class="b" title="<?php echo esc_attr( sprintf( '%02d:00 – %02d:59: %d', $h, $h, $by_hour[ $h ] ) ); ?>">
							<em><?php echo esc_html( $by_hour[ $h ] ? (string) $by_hour[ $h ] : '' ); ?></em>
							<i style="height:<?php echo esc_attr( (string) round( $by_hour[ $h ] / $max_hour * 100, 1 ) ); ?>%"></i>
							<span><?php echo esc_html( sprintf( '%02d', $h ) ); ?></span>
						</div>
					<?php endfor; ?>
				</div>
			</section>
			<section class="rpsga-dash-panel">
				<h2><?php esc_html_e( 'Por dia', 'rpsga' ); ?></h2>
				<div class="rpsga-dash-scroll">
				<table class="rpsga-dash-table">
					<thead><tr><th><?php esc_html_e( 'Data', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Emitidas', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Concluídas', 'rpsga' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $by_day ) : ?>
						<tr><td colspan="3" class="empty"><?php esc_html_e( 'Sem senhas no período.', 'rpsga' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $by_day as $r ) : ?>
						<tr><td><?php echo esc_html( RPSGA_Reports::format_date( $r['date'] ) ); ?></td><td class="n"><?php echo esc_html( (string) $r['issued'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['finished'] ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			</section>
		</div>

		<div class="rpsga-dash-tables">
			<section class="rpsga-dash-panel">
				<h2><?php esc_html_e( 'Produtividade por atendente', 'rpsga' ); ?></h2>
				<div class="rpsga-dash-scroll"><table class="rpsga-dash-table">
					<thead><tr><th><?php esc_html_e( 'Atendente', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Atend.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Concl.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Ausentes', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Transf.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Espera média', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Duração média', 'rpsga' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $by_att ) : ?><tr><td colspan="7" class="empty"><?php esc_html_e( 'Sem atendimentos no período.', 'rpsga' ); ?></td></tr><?php endif; ?>
					<?php foreach ( $by_att as $r ) : ?>
						<tr><td><?php echo esc_html( $r['name'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['attendances'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['finished'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['no_show'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['transferred'] ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_wait'] ) ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_service'] ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			</section>
			<section class="rpsga-dash-panel">
				<h2><?php esc_html_e( 'Por departamento', 'rpsga' ); ?></h2>
				<div class="rpsga-dash-scroll"><table class="rpsga-dash-table">
					<thead><tr><th><?php esc_html_e( 'Departamento', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Emitidas', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Atend.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Concl.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Espera média', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Duração média', 'rpsga' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $by_dep ) : ?><tr><td colspan="6" class="empty"><?php esc_html_e( 'Sem dados no período.', 'rpsga' ); ?></td></tr><?php endif; ?>
					<?php foreach ( $by_dep as $r ) : ?>
						<tr><td><?php echo esc_html( $r['name'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['issued'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['attendances'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['finished'] ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_wait'] ) ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_service'] ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			</section>
			<section class="rpsga-dash-panel">
				<h2><?php esc_html_e( 'Por categoria', 'rpsga' ); ?></h2>
				<div class="rpsga-dash-scroll"><table class="rpsga-dash-table">
					<thead><tr><th><?php esc_html_e( 'Categoria', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Emitidas', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Concl.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Espera média', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Duração média', 'rpsga' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $by_cat ) : ?><tr><td colspan="5" class="empty"><?php esc_html_e( 'Sem dados no período.', 'rpsga' ); ?></td></tr><?php endif; ?>
					<?php foreach ( $by_cat as $r ) : ?>
						<tr><td><?php echo esc_html( $r['name'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['issued'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['finished'] ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_wait'] ) ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_service'] ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			</section>
			<section class="rpsga-dash-panel">
				<h2><?php esc_html_e( 'Por guichê', 'rpsga' ); ?></h2>
				<div class="rpsga-dash-scroll"><table class="rpsga-dash-table">
					<thead><tr><th><?php esc_html_e( 'Guichê', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Atend.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Concl.', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Duração média', 'rpsga' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $by_cnt ) : ?><tr><td colspan="4" class="empty"><?php esc_html_e( 'Sem atendimentos no período.', 'rpsga' ); ?></td></tr><?php endif; ?>
					<?php foreach ( $by_cnt as $r ) : ?>
						<tr><td><?php echo esc_html( $r['name'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['attendances'] ); ?></td><td class="n"><?php echo esc_html( (string) $r['finished'] ); ?></td><td class="n"><?php echo esc_html( $dur( $r['avg_service'] ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			</section>
		</div>

		<section class="rpsga-dash-panel" style="margin-top:12px">
			<h2>
				<?php esc_html_e( 'Senhas do período', 'rpsga' ); ?>
				<small>(<?php echo esc_html( number_format_i18n( $total ) ); ?>)</small>
			</h2>
			<div class="rpsga-dash-scroll"><table class="rpsga-dash-table">
				<thead><tr>
					<th><?php esc_html_e( 'Senha', 'rpsga' ); ?></th><th><?php esc_html_e( 'Departamento', 'rpsga' ); ?></th><th><?php esc_html_e( 'Categoria', 'rpsga' ); ?></th><th><?php esc_html_e( 'Situação', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Emitida em', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Espera', 'rpsga' ); ?></th><th class="n"><?php esc_html_e( 'Duração', 'rpsga' ); ?></th><th><?php esc_html_e( 'Atendente', 'rpsga' ); ?></th><th><?php esc_html_e( 'Guichê', 'rpsga' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $detail ) : ?><tr><td colspan="9" class="empty"><?php esc_html_e( 'Nenhuma senha no período com estes filtros.', 'rpsga' ); ?></td></tr><?php endif; ?>
				<?php foreach ( $detail as $r ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $r['code'] ); ?></strong></td>
						<td><?php echo esc_html( $r['department'] ); ?></td>
						<td><?php echo esc_html( $r['category'] ); ?></td>
						<td><?php echo esc_html( $r['status'] ); ?></td>
						<td><?php echo esc_html( RPSGA_Reports::format_datetime( $r['issued_at'] ) ); ?></td>
						<td class="n"><?php echo esc_html( $dur( $r['wait'] ) ); ?></td>
						<td class="n"><?php echo esc_html( $dur( $r['service'] ) ); ?></td>
						<td><?php echo esc_html( $r['attendant'] ); ?></td>
						<td><?php echo esc_html( $r['counter'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<?php
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => $pages ) ) );
				echo '</div></div>';
			}
			?>
		</section>
	</div>
</div>
