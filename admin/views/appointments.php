<?php
/**
 * View: Agendamentos (senhas agendadas).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$date   = isset( $_GET['f_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['f_date'] ) ? sanitize_text_field( wp_unslash( $_GET['f_date'] ) ) : current_time( 'Y-m-d' );
$f_unit = isset( $_GET['f_unit'] ) ? absint( $_GET['f_unit'] ) : 0;
$f_stat = isset( $_GET['f_status'] ) ? sanitize_key( wp_unslash( $_GET['f_status'] ) ) : '';
$error = RPSGA_Admin::consume_error();
$notice = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
$code   = isset( $_GET['rpsga_code'] ) ? sanitize_text_field( wp_unslash( $_GET['rpsga_code'] ) ) : '';
// phpcs:enable

$me        = get_current_user_id();
$can_edit  = RPSGA_Permissions::can( 'rpsga_manage_queue' );
$units     = RPSGA_Auth::units_for( $me );
$cats      = RPSGA_Categories::map( array( 'status' => 'active' ) );
$all_dept  = RPSGA_Departments::map();
$all_units = RPSGA_Units::map();
$dept_opts = array();
foreach ( array_keys( $units ) as $uid_ ) {
	foreach ( RPSGA_Auth::departments_for( $me, (int) $uid_ ) as $d ) {
		$dept_opts[] = array( 'unit' => (int) $uid_, 'id' => (int) $d->id, 'label' => $units[ $uid_ ] . ' — ' . $d->name );
	}
}
$unit_scope = RPSGA_Auth::effective_unit_ids( $f_unit, $me );
$rows       = RPSGA_Appointments::query(
	array(
		'date'           => $date,
		'unit_ids'       => $unit_scope,
		'department_ids' => RPSGA_Auth::restricted_department_ids( $me ),
		'status'         => $f_stat,
	)
);
$stats  = RPSGA_Appointments::stats( $date, $unit_scope );
$labels = array(
	'scheduled'  => __( 'Agendado', 'rpsga' ),
	'checked_in' => __( 'Chegou', 'rpsga' ),
	'cancelled'  => __( 'Cancelado', 'rpsga' ),
	'no_show'    => __( 'Não compareceu', 'rpsga' ),
);
$notices = array(
	'created'    => __( 'Agendamento criado. Entregue o código à pessoa:', 'rpsga' ),
	'cancelled'  => __( 'Agendamento cancelado.', 'rpsga' ),
	'no_show'    => __( 'Marcado como não compareceu.', 'rpsga' ),
	'checked_in' => __( 'Chegada confirmada. Senha emitida:', 'rpsga' ),
);
$link = static function ( string $op, int $id, array $extra = array() ): string {
	return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'rpsga_appointment_action', 'op' => $op, 'id' => $id ), $extra ), admin_url( 'admin-post.php' ) ), 'rpsga_appt_' . $op . '_' . $id );
};
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Agendamentos', 'rpsga' ); ?></h1>

	<?php if ( isset( $notices[ $notice ] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notices[ $notice ] ); ?> <?php if ( '' !== $code ) : ?><strong style="font-size:1.4em;letter-spacing:2px"><?php echo esc_html( $code ); ?></strong><?php endif; ?></p></div>
	<?php endif; ?>
	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( $can_edit ) : ?>
	<h2><?php esc_html_e( 'Novo agendamento', 'rpsga' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rpsga-form">
		<input type="hidden" name="action" value="rpsga_appointment_save">
		<?php wp_nonce_field( 'rpsga_appointment_save' ); ?>
		<table class="form-table"><tbody>
			<tr><th><label for="ap_dept"><?php esc_html_e( 'Unidade / departamento', 'rpsga' ); ?></label></th><td>
				<select id="ap_dept" name="department_id" required>
					<?php foreach ( $dept_opts as $o ) : ?>
						<option value="<?php echo (int) $o['id']; ?>" data-unit="<?php echo (int) $o['unit']; ?>"><?php echo esc_html( $o['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="hidden" name="unit_id" id="ap_unit" value="<?php echo (int) ( $dept_opts[0]['unit'] ?? 0 ); ?>">
			</td></tr>
			<tr><th><label for="ap_cat"><?php esc_html_e( 'Categoria', 'rpsga' ); ?></label></th><td>
				<select id="ap_cat" name="category_id" required>
					<?php foreach ( $cats as $cid => $cname ) : ?>
						<option value="<?php echo (int) $cid; ?>"><?php echo esc_html( $cname ); ?></option>
					<?php endforeach; ?>
				</select>
			</td></tr>
			<tr><th><label for="ap_date"><?php esc_html_e( 'Data e horário', 'rpsga' ); ?></label></th><td>
				<input type="date" id="ap_date" name="scheduled_date" min="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( max( $date, current_time( 'Y-m-d' ) ) ); ?>" required>
				<input type="time" name="scheduled_time" step="<?php echo (int) RPSGA_Appointments::slot_minutes() * 60; ?>" required>
				<span class="description"><?php echo esc_html( sprintf( /* translators: 1: minutes, 2: slots */ __( 'Horários de %1$d em %1$d minutos; %2$d vaga(s) por horário.', 'rpsga' ), RPSGA_Appointments::slot_minutes(), RPSGA_Appointments::per_slot() ) ); ?></span>
			</td></tr>
			<tr><th><label for="ap_name"><?php esc_html_e( 'Nome (opcional)', 'rpsga' ); ?></label></th><td><input type="text" id="ap_name" name="client_name" maxlength="190" class="regular-text" autocomplete="off"></td></tr>
			<tr><th><label for="ap_notes"><?php esc_html_e( 'Observações (opcional)', 'rpsga' ); ?></label></th><td><textarea id="ap_notes" name="notes" rows="2" class="large-text"></textarea></td></tr>
		</tbody></table>
		<?php submit_button( __( 'Agendar', 'rpsga' ) ); ?>
	</form>
	<script>
	(function(){var s=document.getElementById('ap_dept'),u=document.getElementById('ap_unit');if(!s||!u){return;}function f(){var o=s.options[s.selectedIndex];u.value=o?o.getAttribute('data-unit'):'';}s.addEventListener('change',f);f();})();
	</script>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Agenda do dia', 'rpsga' ); ?></h2>
	<form method="get" class="tablenav top">
		<input type="hidden" name="page" value="rpsga-appointments">
		<input type="date" name="f_date" value="<?php echo esc_attr( $date ); ?>">
		<select name="f_unit"><option value="0"><?php esc_html_e( 'Todas as unidades', 'rpsga' ); ?></option>
			<?php foreach ( $units as $uid_ => $uname ) : ?><option value="<?php echo (int) $uid_; ?>" <?php selected( $f_unit, (int) $uid_ ); ?>><?php echo esc_html( $uname ); ?></option><?php endforeach; ?>
		</select>
		<select name="f_status"><option value=""><?php esc_html_e( 'Todas as situações', 'rpsga' ); ?></option>
			<?php foreach ( $labels as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f_stat, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filtrar', 'rpsga' ), 'secondary', '', false ); ?>
	</form>
	<p>
		<?php
		printf(
			/* translators: 1..4: counts */
			esc_html__( 'Agendados: %1$d · Chegaram: %2$d · Não compareceram: %3$d · Cancelados: %4$d', 'rpsga' ),
			(int) $stats['scheduled'],
			(int) $stats['checked_in'],
			(int) $stats['no_show'],
			(int) $stats['cancelled']
		);
		if ( null !== $stats['avg_delta_min'] ) {
			echo ' · ' . esc_html( sprintf( /* translators: %d: minutes */ __( 'Chegada média: %+d min em relação ao horário', 'rpsga' ), (int) $stats['avg_delta_min'] ) );
		}
		?>
	</p>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Horário', 'rpsga' ); ?></th><th><?php esc_html_e( 'Código', 'rpsga' ); ?></th><th><?php esc_html_e( 'Unidade / departamento', 'rpsga' ); ?></th>
			<th><?php esc_html_e( 'Categoria', 'rpsga' ); ?></th><th><?php esc_html_e( 'Nome', 'rpsga' ); ?></th><th><?php esc_html_e( 'Situação', 'rpsga' ); ?></th><th><?php esc_html_e( 'Ações', 'rpsga' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?><tr><td colspan="7"><?php esc_html_e( 'Nenhum agendamento.', 'rpsga' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $rows as $a ) : ?>
			<tr>
				<td><?php echo esc_html( substr( $a->scheduled_time, 0, 5 ) ); ?></td>
				<td><code><?php echo esc_html( $a->booking_code ); ?></code></td>
				<td><?php echo esc_html( ( $all_units[ $a->unit_id ] ?? '' ) . ' — ' . ( $all_dept[ $a->department_id ] ?? '' ) ); ?></td>
				<td><?php echo esc_html( $cats[ $a->category_id ] ?? '' ); ?></td>
				<td><?php echo esc_html( (string) $a->client_name ); ?></td>
				<td><?php echo esc_html( $labels[ $a->status ] ?? $a->status ); ?></td>
				<td>
					<?php if ( 'scheduled' === $a->status ) : ?>
						<?php if ( current_time( 'Y-m-d' ) === $a->scheduled_date ) : ?>
							<a href="<?php echo esc_url( $link( 'checkin', (int) $a->id ) ); ?>"><?php esc_html_e( 'Confirmar chegada', 'rpsga' ); ?></a>
							<?php if ( $can_edit ) : ?> (<a href="<?php echo esc_url( $link( 'checkin', (int) $a->id, array( 'force' => 1 ) ) ); ?>" title="<?php esc_attr_e( 'Ignora a janela de horário', 'rpsga' ); ?>"><?php esc_html_e( 'forçar', 'rpsga' ); ?></a>)<?php endif; ?> |
						<?php endif; ?>
						<?php if ( $can_edit ) : ?>
							<a href="<?php echo esc_url( $link( 'noshow', (int) $a->id ) ); ?>"><?php esc_html_e( 'Não compareceu', 'rpsga' ); ?></a> |
							<a href="<?php echo esc_url( $link( 'cancel', (int) $a->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Cancelar este agendamento?', 'rpsga' ) ); ?>');"><?php esc_html_e( 'Cancelar', 'rpsga' ); ?></a>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
