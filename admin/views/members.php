<?php
/**
 * View: Associados.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$f_stat = isset( $_GET['f_status'] ) ? sanitize_key( wp_unslash( $_GET['f_status'] ) ) : '';
$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$edit   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
$error = RPSGA_Admin::consume_error();
$notice = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
// phpcs:enable

$notices = array(
	'created'    => __( 'Associado cadastrado.', 'rpsga' ),
	'present'    => __( 'Presença registrada para hoje.', 'rpsga' ),
	'absent'     => __( 'Ausência registrada para hoje.', 'rpsga' ),
	'updated'    => __( 'Cadastro atualizado.', 'rpsga' ),
	'activate'   => __( 'Cadastro ativado.', 'rpsga' ),
	'deactivate' => __( 'Cadastro desativado.', 'rpsga' ),
	'unlink_tg'  => __( 'Telegram desvinculado.', 'rpsga' ),
	'delete'     => __( 'Associado excluído definitivamente.', 'rpsga' ),
);
$per    = 30;
$res    = RPSGA_Members::query( $search, $f_stat, $paged, $per );
$member_ids = array_map( static fn( $row ) => (int) $row->id, $res['rows'] );
$attendance = RPSGA_Members::attendance_map( $member_ids, current_time( 'Y-m-d' ) );
$active_tickets = RPSGA_Members::active_tickets_map( $member_ids );
$m      = $edit ? RPSGA_Members::find( $edit ) : null;
$cur    = $m ? RPSGA_Members::reveal( $m ) : null;
$member_categories = RPSGA_Categories::all( array( 'status' => 'active' ), 'name ASC' );
$category_map = RPSGA_Categories::map();
$can_del = RPSGA_Permissions::can( 'rpsga_manage_all' );
$link   = static function ( string $op, int $id ): string {
	return wp_nonce_url( add_query_arg( array( 'action' => 'rpsga_member_action', 'op' => $op, 'id' => $id ), admin_url( 'admin-post.php' ) ), 'rpsga_member_' . $op . '_' . $id );
};
$v = static function ( string $k ) use ( $cur ): string {
	return $cur ? (string) $cur->$k : '';
};
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Associados', 'rpsga' ); ?></h1>
	<?php if ( isset( $notices[ $notice ] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div><?php endif; ?>
	<?php if ( '' !== $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>

	<h2><?php esc_html_e( 'Cadastros', 'rpsga' ); ?></h2>
	<button type="button" class="button button-primary" id="rpsga-member-open"><?php echo $cur ? esc_html__( 'Editar associado', 'rpsga' ) : esc_html__( 'Novo associado', 'rpsga' ); ?></button>
	<dialog id="rpsga-member-dialog" class="rpsga-member-dialog">
	<button type="button" class="button-link rpsga-dialog-close" aria-label="Fechar">×</button>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rpsga-form">
		<input type="hidden" name="action" value="rpsga_member_save">
		<input type="hidden" name="id" value="<?php echo (int) $edit; ?>">
		<?php wp_nonce_field( 'rpsga_member_save' ); ?>
		<table class="form-table"><tbody>
			<tr><th><label for="m_num"><?php esc_html_e( 'Nº de associado *', 'rpsga' ); ?></label></th><td><input type="text" id="m_num" name="member_number" value="<?php echo esc_attr( $v( 'member_number' ) ); ?>" maxlength="30" required class="regular-text" autocomplete="off"></td></tr>
			<tr><th><label for="m_category"><?php esc_html_e( 'Categoria do associado *', 'rpsga' ); ?></label></th><td><select id="m_category" name="category_id" required><option value=""><?php esc_html_e( 'Selecione uma categoria', 'rpsga' ); ?></option><?php foreach ( $member_categories as $category ) : ?><option value="<?php echo (int) $category->id; ?>" <?php selected( $cur ? (int) $cur->category_id : 0, (int) $category->id ); ?>><?php echo esc_html( $category->name ); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e( 'No totem, associados identificados recebem automaticamente a categoria selecionada.', 'rpsga' ); ?></p></td></tr>
			<tr><th><label for="m_name"><?php esc_html_e( 'Nome completo *', 'rpsga' ); ?></label></th><td><input type="text" id="m_name" name="full_name" value="<?php echo esc_attr( $v( 'full_name' ) ); ?>" maxlength="190" required class="regular-text" autocomplete="off">
				<p class="description"><?php esc_html_e( 'No painel aparecem somente o primeiro nome e a senha, e apenas se o associado permitir.', 'rpsga' ); ?></p></td></tr>
			<tr><th><label for="m_addr"><?php esc_html_e( 'Endereço', 'rpsga' ); ?></label></th><td><textarea id="m_addr" name="address" rows="2" maxlength="300" class="large-text"><?php echo esc_textarea( $v( 'address' ) ); ?></textarea></td></tr>
			<tr><th><label for="m_cpf"><?php esc_html_e( 'CPF *', 'rpsga' ); ?></label></th><td><input type="text" id="m_cpf" name="cpf" value="<?php echo esc_attr( $cur ? RPSGA_Members::format_cpf( $cur->cpf ) : '' ); ?>" required inputmode="numeric" maxlength="14" class="regular-text" autocomplete="off"></td></tr>
			<tr><th><label for="m_phone"><?php esc_html_e( 'Telefone', 'rpsga' ); ?></label></th><td><input type="text" id="m_phone" name="phone" value="<?php echo esc_attr( $v( 'phone' ) ); ?>" inputmode="tel" maxlength="20" class="regular-text" autocomplete="off"></td></tr>
			<tr><th><label for="m_tg"><?php esc_html_e( 'ID do Telegram', 'rpsga' ); ?></label></th><td><input type="text" id="m_tg" name="telegram_id" value="<?php echo esc_attr( $v( 'telegram_id' ) ); ?>" inputmode="numeric" maxlength="15" class="regular-text" autocomplete="off">
				<p class="description"><?php esc_html_e( 'Opcional. O associado também pode se vincular sozinho no bot com /vincular (nº de associado + CPF).', 'rpsga' ); ?></p></td></tr>
			<tr><th><?php esc_html_e( 'Preferências', 'rpsga' ); ?></th><td>
				<label><input type="checkbox" name="show_name" value="1" <?php checked( ! $cur || (int) $cur->show_name ); ?>> <?php esc_html_e( 'Permitir exibir o primeiro nome no painel', 'rpsga' ); ?></label><br>
				<label><input type="checkbox" name="inactive" value="1" <?php checked( $cur && 'inactive' === $cur->status ); ?>> <?php esc_html_e( 'Cadastro inativo', 'rpsga' ); ?></label>
			</td></tr>
		</tbody></table>
		<?php submit_button( $cur ? __( 'Salvar alterações', 'rpsga' ) : __( 'Cadastrar', 'rpsga' ), 'primary', 'submit', false ); ?>
		<?php if ( $cur ) : ?> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rpsga-members' ) ); ?>"><?php esc_html_e( 'Cancelar', 'rpsga' ); ?></a><?php endif; ?>
	</form>
	</dialog>
	<h2><?php esc_html_e( 'Associados cadastrados', 'rpsga' ); ?></h2>
	<form method="get" class="tablenav top">
		<input type="hidden" name="page" value="rpsga-members">
		<input type="search" id="rpsga-member-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Buscar por nome ou nº de associado', 'rpsga' ); ?>" class="regular-text" autocomplete="off">
		<select name="f_status"><option value=""><?php esc_html_e( 'Todos', 'rpsga' ); ?></option>
			<option value="active" <?php selected( $f_stat, 'active' ); ?>><?php esc_html_e( 'Ativos', 'rpsga' ); ?></option>
			<option value="inactive" <?php selected( $f_stat, 'inactive' ); ?>><?php esc_html_e( 'Inativos', 'rpsga' ); ?></option></select>
		<noscript><?php submit_button( __( 'Buscar', 'rpsga' ), 'secondary', '', false ); ?></noscript>
	</form>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Nº', 'rpsga' ); ?></th><th><?php esc_html_e( 'Nome', 'rpsga' ); ?></th><th><?php esc_html_e( 'Categoria', 'rpsga' ); ?></th><th><?php esc_html_e( 'CPF', 'rpsga' ); ?></th><th><?php esc_html_e( 'Telegram', 'rpsga' ); ?></th><th><?php esc_html_e( 'Painel', 'rpsga' ); ?></th><th><?php esc_html_e( 'Situação', 'rpsga' ); ?></th><th><?php esc_html_e( 'Ações', 'rpsga' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $res['rows'] ) : ?><tr><td colspan="8"><?php esc_html_e( 'Nenhum associado encontrado.', 'rpsga' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $res['rows'] as $r ) : ?>
			<?php $id = (int) $r->id; $month_attendance = $attendance[ $id ] ?? null; $active_ticket = $active_tickets[ $id ] ?? null; ?>
			<tr>
				<td><code><?php echo esc_html( $r->member_number ); ?></code></td>
				<td><?php echo esc_html( $r->full_name ); ?></td>
				<td><?php echo esc_html( $category_map[ (int) $r->category_id ] ?? '—' ); ?></td>
				<td><?php echo esc_html( RPSGA_Members::mask_cpf( RPSGA_Crypto::decrypt( (string) $r->cpf_enc ) ) ); ?></td>
				<td><?php echo '' !== (string) $r->telegram_enc ? esc_html__( 'Vinculado', 'rpsga' ) : '—'; ?></td>
				<td><?php echo (int) $r->show_name ? esc_html__( 'Primeiro nome', 'rpsga' ) : esc_html__( 'Só a senha', 'rpsga' ); ?></td>
				<td><?php echo 'active' === $r->status ? esc_html__( 'Ativo', 'rpsga' ) : esc_html__( 'Inativo', 'rpsga' ); ?></td>
				<td>
					<?php foreach ( array( 1 => __( 'Presente', 'rpsga' ), 0 => __( 'Ausente', 'rpsga' ) ) as $flag => $label ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
						<input type="hidden" name="action" value="rpsga_member_attendance"><input type="hidden" name="id" value="<?php echo $id; ?>"><input type="hidden" name="present" value="<?php echo (int) $flag; ?>"><?php wp_nonce_field( 'rpsga_member_attendance_' . $id ); ?>
						<button type="submit" class="button button-small" <?php disabled( 0 === $flag && null !== $month_attendance && false === $month_attendance ); ?>><?php echo esc_html( 1 === $flag && $active_ticket ? sprintf( /* translators: %s: ticket code */ __( 'Senha %s', 'rpsga' ), $active_ticket->code ) : $label ); ?></button>
					</form>
					<?php endforeach; ?>
					<br>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'rpsga-members', 'edit' => $id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Editar', 'rpsga' ); ?></a>
					| <?php if ( 'active' === $r->status ) : ?><a href="<?php echo esc_url( $link( 'deactivate', $id ) ); ?>"><?php esc_html_e( 'Desativar', 'rpsga' ); ?></a><?php else : ?><a href="<?php echo esc_url( $link( 'activate', $id ) ); ?>"><?php esc_html_e( 'Ativar', 'rpsga' ); ?></a><?php endif; ?>
					<?php if ( '' !== (string) $r->telegram_enc ) : ?>| <a href="<?php echo esc_url( $link( 'unlink_tg', $id ) ); ?>"><?php esc_html_e( 'Desvincular Telegram', 'rpsga' ); ?></a><?php endif; ?>
					<?php if ( $can_del ) : ?>| <a href="<?php echo esc_url( $link( 'delete', $id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Excluir definitivamente este associado? Esta ação não pode ser desfeita.', 'rpsga' ) ); ?>');"><?php esc_html_e( 'Excluir', 'rpsga' ); ?></a><?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	$pages = (int) ceil( $res['total'] / $per );
	if ( $pages > 1 ) {
		echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) );
	}
	?>
</div>
<script>(function(){var d=document.getElementById('rpsga-member-dialog'),b=document.getElementById('rpsga-member-open');if(!d||!b)return;b.addEventListener('click',function(){d.showModal()});d.querySelector('.rpsga-dialog-close').addEventListener('click',function(){d.close()});<?php if ( $cur ) : ?>d.showModal();<?php endif; ?>var i=document.getElementById('rpsga-member-search'),f=i&&i.form,t;if(i){i.addEventListener('input',function(){clearTimeout(t);t=setTimeout(function(){f.submit()},450)})}})();</script>
