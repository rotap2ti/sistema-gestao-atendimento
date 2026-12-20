<?php
/**
 * View: Filas (senhas aguardando hoje, na ordem de chamada).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification
$unit_id     = isset( $_GET['f_unit'] ) ? absint( $_GET['f_unit'] ) : 0;
$me          = get_current_user_id();
$visible_ids = RPSGA_Auth::visible_unit_ids( $me );
// Unidade pedida fora do escopo => nada é exibido (não cai em "todas").
$eff_units   = RPSGA_Auth::effective_unit_ids( $unit_id, $me );
$restricted  = RPSGA_Auth::restricted_department_ids( $me );
$all_units   = RPSGA_Units::map();
$filter_units = null === $visible_ids ? $all_units : array_intersect_key( $all_units, array_flip( $visible_ids ) );
$depts       = array();
if ( null === $eff_units || $eff_units ) {
	foreach ( RPSGA_Departments::all( array(), 'name ASC' ) as $d ) {
		if ( null !== $eff_units && ! in_array( (int) $d->unit_id, $eff_units, true ) ) {
			continue;
		}
		if ( $restricted && ! in_array( (int) $d->id, $restricted, true ) ) {
			continue;
		}
		$depts[] = $d;
	}
}
$counts = array();
foreach ( null === $eff_units ? array( 0 ) : $eff_units as $cu ) {
	$counts += RPSGA_Queues::waiting_counts( (int) $cu );
}
$cats = RPSGA_Categories::map();
$can_rules = RPSGA_Permissions::can( 'rpsga_manage_unit' );
$modes     = array(
	'priority_first' => __( 'Prioridade primeiro (padrão)', 'rpsga' ),
	'fifo'           => __( 'Ordem de chegada (ignora prioridade)', 'rpsga' ),
	'ratio'          => __( 'Proporção: N prioritárias para 1 comum', 'rpsga' ),
);
// phpcs:disable WordPress.Security.NonceVerification
$q_error = RPSGA_Admin::consume_error();
$q_notice = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
// phpcs:enable
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Filas', 'rpsga' ); ?></h1>

	<?php if ( 'rules_saved' === $q_notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Regras da fila salvas.', 'rpsga' ); ?></p></div><?php endif; ?>
	<?php if ( '' !== $q_error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $q_error ); ?></p></div><?php endif; ?>

	<form method="get" class="rpsga-inline-form">
		<input type="hidden" name="page" value="rpsga-queues">
		<select name="f_unit">
			<option value="0"><?php esc_html_e( 'Todas as unidades', 'rpsga' ); ?></option>
			<?php foreach ( $filter_units as $uid => $uname ) : ?>
				<option value="<?php echo esc_attr( (string) $uid ); ?>" <?php selected( $unit_id, $uid ); ?>><?php echo esc_html( $uname ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filtrar', 'rpsga' ), 'secondary', '', false ); ?>
	</form>

	<?php if ( ! $depts ) : ?>
		<p><?php esc_html_e( 'Nenhum departamento cadastrado.', 'rpsga' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $depts as $d ) : ?>
		<?php $queue = RPSGA_Queues::waiting( (int) $d->unit_id, (int) $d->id, 50 ); ?>
		<h2>
			<?php echo esc_html( $d->name ); ?>
			<small>(<?php echo esc_html( (string) ( $counts[ (int) $d->id ] ?? 0 ) ); ?> <?php esc_html_e( 'aguardando', 'rpsga' ); ?>)</small>
		</h2>
		<?php $cfg = RPSGA_Queue_Rules::config( (int) $d->id ); ?>
		<p class="description">
			<?php
			$r = $cfg['rules'];
			echo esc_html(
				$cfg['active']
					? sprintf(
						/* translators: 1: mode, 2: ratio, 3: aging */
						__( 'Regras ativas: %1$s%2$s%3$s.', 'rpsga' ),
						$modes[ $r['mode'] ],
						'ratio' === $r['mode'] ? sprintf( ' (%d:1)', (int) $r['ratio'] ) : '',
						$r['aging_minutes'] > 0 ? sprintf( /* translators: %d: minutes */ __( ' · quem espera %d min ou mais passa à frente', 'rpsga' ), (int) $r['aging_minutes'] ) : ''
					)
					: __( 'Regras: padrão (prioridade primeiro).', 'rpsga' )
			);
			?>
		</p>
		<?php if ( $can_rules ) : ?>
			<details class="rpsga-rules"><summary><?php esc_html_e( 'Editar regras', 'rpsga' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="rpsga_queue_rules_save">
					<input type="hidden" name="department_id" value="<?php echo (int) $d->id; ?>">
					<?php wp_nonce_field( 'rpsga_queue_rules_' . (int) $d->id ); ?>
					<label><input type="checkbox" name="active" value="1" <?php checked( $cfg['active'] ); ?>> <?php esc_html_e( 'Ativar regras', 'rpsga' ); ?></label>
					<select name="mode"><?php foreach ( $modes as $mk => $ml ) : ?><option value="<?php echo esc_attr( $mk ); ?>" <?php selected( $r['mode'], $mk ); ?>><?php echo esc_html( $ml ); ?></option><?php endforeach; ?></select>
					<label><?php esc_html_e( 'N (proporção):', 'rpsga' ); ?> <input type="number" name="ratio" min="1" max="10" value="<?php echo (int) $r['ratio']; ?>" class="small-text"></label>
					<label><?php esc_html_e( 'Passa à frente após (min, 0 = desligado):', 'rpsga' ); ?> <input type="number" name="aging_minutes" min="0" max="480" value="<?php echo (int) $r['aging_minutes']; ?>" class="small-text"></label>
					<?php submit_button( __( 'Salvar regras', 'rpsga' ), 'secondary small', 'submit', false ); ?>
				</form>
			</details>
		<?php endif; ?>
		<?php if ( ! $queue ) : ?>
			<p class="description"><?php esc_html_e( 'Fila vazia.', 'rpsga' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th>#</th><th><?php esc_html_e( 'Senha', 'rpsga' ); ?></th><th><?php esc_html_e( 'Categoria', 'rpsga' ); ?></th><th><?php esc_html_e( 'Emitida em', 'rpsga' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $queue as $pos => $t ) : ?>
					<tr>
						<td><?php echo esc_html( (string) ( $pos + 1 ) ); ?></td>
						<td><strong><?php echo esc_html( $t->code ); ?></strong></td>
						<td><?php echo esc_html( $cats[ (int) $t->category_id ] ?? '—' ); ?></td>
						<td><?php echo esc_html( $t->issued_at ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endforeach; ?>
</div>
