<?php
/**
 * Marcação do dashboard (usada no admin e no shortcode). Os dados chegam por AJAX
 * e são inseridos com .text() — nunca como HTML.
 *
 * Variáveis: $units (id => nome, unidades do usuário).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

$cards = array(
	'issued'            => __( 'Senhas emitidas', 'rpsga' ),
	'waiting'           => __( 'Aguardando', 'rpsga' ),
	'in_progress'       => __( 'Em atendimento', 'rpsga' ),
	'finished'          => __( 'Concluídas', 'rpsga' ),
	'cancelled'         => __( 'Canceladas', 'rpsga' ),
	'no_show'           => __( 'Ausentes', 'rpsga' ),
	'avg_wait'          => __( 'Espera média', 'rpsga' ),
	'avg_service'       => __( 'Duração média', 'rpsga' ),
	'oldest_waiting'    => __( 'Maior espera agora', 'rpsga' ),
	'active_attendants' => __( 'Atendentes em atividade', 'rpsga' ),
);
?>
<div class="rpsga-dash" data-rpsga-dashboard>
	<div class="rpsga-dash-bar">
		<?php if ( count( $units ) > 1 ) : ?>
			<label class="rpsga-dash-unit">
				<span><?php esc_html_e( 'Unidade', 'rpsga' ); ?></span>
				<select data-rpsga-unit>
					<option value="0"><?php esc_html_e( 'Todas', 'rpsga' ); ?></option>
					<?php foreach ( $units as $uid => $uname ) : ?>
						<option value="<?php echo esc_attr( (string) $uid ); ?>"><?php echo esc_html( $uname ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		<?php endif; ?>
		<span class="rpsga-dash-updated" aria-live="off"><?php esc_html_e( 'Atualizado às', 'rpsga' ); ?> <strong data-rpsga-stat="updated">—</strong></span>
		<span class="rpsga-dash-error" data-rpsga-error hidden><?php esc_html_e( 'Sem conexão com o servidor; tentando novamente…', 'rpsga' ); ?></span>
	</div>

	<div class="rpsga-dash-cards">
		<?php foreach ( $cards as $key => $label ) : ?>
			<div class="rpsga-dash-card rpsga-dash-card--<?php echo esc_attr( $key ); ?>">
				<span class="rpsga-dash-card-label"><?php echo esc_html( $label ); ?></span>
				<strong class="rpsga-dash-card-value" data-rpsga-stat="<?php echo esc_attr( $key ); ?>">—</strong>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="rpsga-dash-charts">
		<section class="rpsga-dash-panel">
			<h2><?php esc_html_e( 'Situação das senhas de hoje', 'rpsga' ); ?></h2>
			<div class="rpsga-dash-donut-wrap">
				<div class="rpsga-dash-donut" data-rpsga-donut role="img" aria-label=""></div>
				<ul class="rpsga-dash-legend" data-rpsga-legend></ul>
			</div>
		</section>
		<section class="rpsga-dash-panel">
			<h2><?php esc_html_e( 'Senhas emitidas por hora', 'rpsga' ); ?></h2>
			<div class="rpsga-dash-bars" data-rpsga-hours role="img" aria-label="<?php esc_attr_e( 'Gráfico de senhas emitidas por hora do dia', 'rpsga' ); ?>"></div>
		</section>
	</div>

	<div class="rpsga-dash-tables">
		<section class="rpsga-dash-panel">
			<h2><?php esc_html_e( 'Filas por departamento', 'rpsga' ); ?></h2>
			<div class="rpsga-dash-scroll">
				<table class="rpsga-dash-table" data-rpsga-table="departments">
					<thead><tr>
						<th><?php esc_html_e( 'Departamento', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Aguardando', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Em atendimento', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Concluídas', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Espera média', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Duração média', 'rpsga' ); ?></th>
					</tr></thead>
					<tbody></tbody>
				</table>
			</div>
		</section>
		<section class="rpsga-dash-panel">
			<h2><?php esc_html_e( 'Atendentes', 'rpsga' ); ?></h2>
			<div class="rpsga-dash-scroll">
				<table class="rpsga-dash-table" data-rpsga-table="attendants">
					<thead><tr>
						<th><?php esc_html_e( 'Atendente', 'rpsga' ); ?></th>
						<th><?php esc_html_e( 'Agora', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Concluídos hoje', 'rpsga' ); ?></th>
						<th class="n"><?php esc_html_e( 'Duração média', 'rpsga' ); ?></th>
					</tr></thead>
					<tbody></tbody>
				</table>
			</div>
		</section>
	</div>
</div>
