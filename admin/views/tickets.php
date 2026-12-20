<?php
/**
 * View: Senhas (emissão manual + listagem filtrada e paginada).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$filters = array(
	'unit_id'       => isset( $_GET['f_unit'] ) ? absint( $_GET['f_unit'] ) : 0,
	'department_id' => isset( $_GET['f_dept'] ) ? absint( $_GET['f_dept'] ) : 0,
	'category_id'   => isset( $_GET['f_cat'] ) ? absint( $_GET['f_cat'] ) : 0,
	'status'        => isset( $_GET['f_status'] ) ? sanitize_key( wp_unslash( $_GET['f_status'] ) ) : '',
	'date'          => isset( $_GET['f_date'] ) ? sanitize_text_field( wp_unslash( $_GET['f_date'] ) ) : current_time( 'Y-m-d' ),
);
$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$error = RPSGA_Admin::consume_error();
$issued = isset( $_GET['rpsga_issued'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['rpsga_issued'] ) ) ) : '';
$notice = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
// phpcs:enable

// Escopo do usuário: só as unidades (e, se restrito, os departamentos) que ele pode consultar.
$me          = get_current_user_id();
$visible_ids = RPSGA_Auth::visible_unit_ids( $me );
$search      = $filters;
$search['unit_ids']       = RPSGA_Auth::effective_unit_ids( (int) $filters['unit_id'], $me );
$search['department_ids'] = RPSGA_Auth::restricted_department_ids( $me );
list( $tickets, $total ) = RPSGA_Tickets::search( $search, $page, 30 );
$pages    = (int) ceil( $total / 30 );
$units    = RPSGA_Auth::units_for( $me );
$depts    = array();
foreach ( array_keys( $units ) as $scope_unit ) {
	$depts = array_merge( $depts, RPSGA_Auth::departments_for( $me, (int) $scope_unit ) );
}
$cats      = RPSGA_Categories::map( array( 'status' => 'active' ) );
$all_dept  = RPSGA_Departments::map();
$all_units = RPSGA_Units::map();
$filter_units = null === $visible_ids ? $all_units : array_intersect_key( $all_units, array_flip( $visible_ids ) );
$labels   = RPSGA_Tickets::status_labels();
$can_cancel = RPSGA_Permissions::can( 'rpsga_manage_queue' );
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Senhas', 'rpsga' ); ?></h1>

	<?php if ( $issued ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			/* translators: %s: ticket code */
			echo esc_html( sprintf( __( 'Senha emitida: %s', 'rpsga' ), $issued ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php if ( 'cancelled' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Senha cancelada.', 'rpsga' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Emitir senha', 'rpsga' ); ?></h2>
	<?php if ( ! $units || ! $depts || ! $cats ) : ?>
		<p><?php esc_html_e( 'Cadastre ao menos uma unidade, um departamento ativo e uma categoria ativa para emitir senhas.', 'rpsga' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rpsga-inline-form">
			<input type="hidden" name="action" value="rpsga_ticket_issue">
			<?php wp_nonce_field( 'rpsga_ticket_issue' ); ?>
			<select name="unit_id" required>
				<?php foreach ( $units as $uid => $uname ) : ?>
					<option value="<?php echo esc_attr( (string) $uid ); ?>"><?php echo esc_html( $uname ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="department_id" required>
				<?php foreach ( $depts as $d ) : ?>
					<option value="<?php echo esc_attr( (string) $d->id ); ?>">
						<?php echo esc_html( ( $units[ (int) $d->unit_id ] ?? '?' ) . ' — ' . $d->name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<select name="category_id" required>
				<?php foreach ( $cats as $cid => $cname ) : ?>
					<option value="<?php echo esc_attr( (string) $cid ); ?>"><?php echo esc_html( $cname ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="text" name="client_name" placeholder="<?php esc_attr_e( 'Nome (opcional)', 'rpsga' ); ?>" maxlength="190">
			<?php submit_button( __( 'Emitir', 'rpsga' ), 'primary', 'submit', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'A unidade e o departamento escolhidos devem coincidir; caso contrário a emissão é recusada.', 'rpsga' ); ?></p>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Senhas emitidas', 'rpsga' ); ?></h2>
	<form method="get" class="rpsga-inline-form">
		<input type="hidden" name="page" value="rpsga-tickets">
		<input type="date" name="f_date" value="<?php echo esc_attr( $filters['date'] ); ?>">
		<select name="f_unit">
			<option value="0"><?php esc_html_e( 'Todas as unidades', 'rpsga' ); ?></option>
			<?php foreach ( $filter_units as $fid => $uname ) : ?>
				<option value="<?php echo esc_attr( (string) $fid ); ?>" <?php selected( $filters['unit_id'], $fid ); ?>><?php echo esc_html( $uname ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="f_dept">
			<option value="0"><?php esc_html_e( 'Todos os departamentos', 'rpsga' ); ?></option>
			<?php foreach ( RPSGA_Departments::all( null === $visible_ids ? array() : array(), 'name ASC' ) as $fd ) : ?>
				<?php
				if ( null !== $visible_ids && ! in_array( (int) $fd->unit_id, $visible_ids, true ) ) {
					continue;
				}
				?>
				<option value="<?php echo esc_attr( (string) $fd->id ); ?>" <?php selected( $filters['department_id'], $fd->id ); ?>><?php echo esc_html( $fd->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="f_cat">
			<option value="0"><?php esc_html_e( 'Todas as categorias', 'rpsga' ); ?></option>
			<?php foreach ( RPSGA_Categories::map() as $cid => $cname ) : ?>
				<option value="<?php echo esc_attr( (string) $cid ); ?>" <?php selected( $filters['category_id'], $cid ); ?>><?php echo esc_html( $cname ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="f_status">
			<option value=""><?php esc_html_e( 'Todas as situações', 'rpsga' ); ?></option>
			<?php foreach ( $labels as $s => $l ) : ?>
				<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $filters['status'], $s ); ?>><?php echo esc_html( $l ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filtrar', 'rpsga' ), 'secondary', '', false ); ?>
	</form>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Senha', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Departamento', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Categoria', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Emitida em', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Situação', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Ações', 'rpsga' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! $tickets ) : ?>
			<tr><td colspan="6"><?php esc_html_e( 'Nenhuma senha encontrada.', 'rpsga' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $tickets as $t ) : ?>
			<tr>
				<td><strong><?php echo esc_html( $t->code ); ?></strong></td>
				<td><?php echo esc_html( $all_dept[ (int) $t->queue_department_id ] ?? '—' ); ?></td>
				<td><?php echo esc_html( RPSGA_Categories::map()[ (int) $t->category_id ] ?? '—' ); ?></td>
				<td><?php echo esc_html( $t->issued_at ); ?></td>
				<td><?php echo esc_html( $labels[ $t->status ] ?? $t->status ); ?></td>
				<td>
					<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'rpsga_ticket_reprint', 'id' => (int) $t->id ), admin_url( 'admin-post.php' ) ), 'rpsga_ticket_reprint_' . (int) $t->id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Reimprimir', 'rpsga' ); ?></a>
					<?php if ( $can_cancel && in_array( $t->status, array( 'cancelled', 'called', 'in_progress', 'no_show' ), true ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-left:8px">
							<input type="hidden" name="action" value="rpsga_ticket_readd"><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><?php wp_nonce_field( 'rpsga_ticket_readd_' . (int) $t->id ); ?>
							<button type="submit" class="button-link"><?php esc_html_e( 'Readicionar', 'rpsga' ); ?></button>
						</form>
					<?php endif; ?>
					<?php if ( $can_cancel && 'waiting' === $t->status ) : ?> |
						<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'rpsga_ticket_cancel', 'id' => (int) $t->id ), admin_url( 'admin-post.php' ) ), 'rpsga_ticket_cancel_' . (int) $t->id ) ); ?>"
							onclick="return confirm('<?php echo esc_js( __( 'Cancelar esta senha?', 'rpsga' ) ); ?>');"><?php esc_html_e( 'Cancelar', 'rpsga' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => $pages ) ) );
		echo '</div></div>';
	}
	?>
</div>
