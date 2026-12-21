<?php
/**
 * View: Atendentes e permissões (perfil RPSGA + unidades/departamentos/guichês por usuário).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$edit_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
$mode    = isset( $_GET['rpsga_mode'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_mode'] ) ) : 'list';
$notice  = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
$error = RPSGA_Admin::consume_error();
// phpcs:enable

$roles      = RPSGA_Permissions::roles();
$role_names = array();
foreach ( $roles as $slug => $def ) {
	$role_names[ $slug ] = $def[0];
}
$units_all = RPSGA_Units::map();
$depts_all = RPSGA_Departments::all( array(), 'name ASC' );
$ctrs_all  = RPSGA_Counters::all( array(), 'id ASC' );
$base      = add_query_arg( array( 'page' => 'rpsga-attendants' ), admin_url( 'admin.php' ) );
$names     = static function ( array $ids, array $map ): string {
	$out = array();
	foreach ( $ids as $id ) {
		if ( isset( $map[ $id ] ) ) {
			$out[] = $map[ $id ];
		}
	}
	return $out ? implode( ', ', $out ) : '—';
};
?>
<div class="wrap rpsga-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Atendentes e permissões', 'rpsga' ); ?></h1>
	<?php if ( 'list' === $mode ) : ?>
		<a href="<?php echo esc_url( add_query_arg( 'rpsga_mode', 'edit', $base ) ); ?>" class="page-title-action"><?php esc_html_e( 'Conceder acesso', 'rpsga' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php if ( 'saved' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Alterações salvas.', 'rpsga' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( 'edit' === $mode ) : ?>
		<?php
		$scope     = $edit_id ? RPSGA_Auth::scope( $edit_id ) : array( 'units' => array(), 'departments' => array(), 'counters' => array() );
		$edit_user = $edit_id ? get_userdata( $edit_id ) : false;
		$cur_role  = $edit_user ? ( array_values( array_intersect( array_keys( $roles ), (array) $edit_user->roles ) )[0] ?? 'rpsga_attendant' ) : 'rpsga_attendant';
		$chat_id = $edit_user ? RPSGA_Telegram_Staff::chat_id( $edit_id ) : '';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="rpsga_user_save">
			<?php wp_nonce_field( 'rpsga_user_save' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="rpsga_user_id"><?php esc_html_e( 'Usuário do WordPress', 'rpsga' ); ?></label></th>
					<td>
						<?php if ( $edit_user ) : ?>
							<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $edit_id ); ?>">
							<strong><?php echo esc_html( $edit_user->display_name . ' (' . $edit_user->user_login . ')' ); ?></strong>
						<?php else : ?>
							<select id="rpsga_user_id" name="user_id" required>
								<?php foreach ( get_users( array( 'orderby' => 'display_name', 'number' => 300, 'fields' => array( 'ID', 'display_name', 'user_login' ) ) ) as $u ) : ?>
									<?php if ( ! RPSGA_Auth::is_global( (int) $u->ID ) ) : ?>
										<option value="<?php echo esc_attr( (string) $u->ID ); ?>"><?php echo esc_html( $u->display_name . ' (' . $u->user_login . ')' ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
						<?php endif; ?>
					</td>
				</tr>
				<tr><th scope="row"><label for="rpsga_chat_id"><?php esc_html_e( 'Chat ID do Telegram', 'rpsga' ); ?></label></th><td><input type="text" inputmode="numeric" class="regular-text" id="rpsga_chat_id" name="chat_id" value="<?php echo esc_attr( $chat_id ); ?>"><p class="description"><?php esc_html_e( 'Opcional. Permite vincular o Telegram manualmente, separado do usuário do bot configurado em Configurações. Deixe vazio para desvincular.', 'rpsga' ); ?></p></td></tr>
				<tr>
					<th scope="row"><label for="rpsga_role"><?php esc_html_e( 'Perfil', 'rpsga' ); ?></label></th>
					<td>
						<select id="rpsga_role" name="rpsga_role">
							<?php foreach ( $role_names as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $cur_role, $slug ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Unidades', 'rpsga' ); ?></th>
					<td>
						<?php foreach ( $units_all as $uid => $uname ) : ?>
							<label style="display:block"><input type="checkbox" name="units[]" value="<?php echo esc_attr( (string) $uid ); ?>" <?php checked( in_array( $uid, $scope['units'], true ) ); ?>> <?php echo esc_html( $uname ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Sem unidade marcada, o usuário não opera nenhuma unidade.', 'rpsga' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Departamentos', 'rpsga' ); ?></th>
					<td>
						<?php foreach ( $depts_all as $d ) : ?>
							<label style="display:block"><input type="checkbox" name="departments[]" value="<?php echo esc_attr( (string) $d->id ); ?>" <?php checked( in_array( (int) $d->id, $scope['departments'], true ) ); ?>> <?php echo esc_html( ( $units_all[ (int) $d->unit_id ] ?? '?' ) . ' — ' . $d->name ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Nenhum marcado = todos os departamentos das unidades permitidas.', 'rpsga' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Guichês', 'rpsga' ); ?></th>
					<td>
						<?php foreach ( $ctrs_all as $c ) : ?>
							<label style="display:block"><input type="checkbox" name="counters[]" value="<?php echo esc_attr( (string) $c->id ); ?>" <?php checked( in_array( (int) $c->id, $scope['counters'], true ) ); ?>> <?php echo esc_html( ( $units_all[ (int) $c->unit_id ] ?? '?' ) . ' — ' . $c->display_name ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Nenhum marcado = todos os guichês das unidades permitidas.', 'rpsga' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Salvar', 'rpsga' ), 'primary', 'submit', false ); ?>
			<a href="<?php echo esc_url( $base ); ?>" class="button"><?php esc_html_e( 'Cancelar', 'rpsga' ); ?></a>
		</form>
	<?php else : ?>
		<?php $users = get_users( array( 'role__in' => array_keys( $roles ), 'orderby' => 'display_name' ) ); ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Usuário', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Perfil', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Unidades', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Departamentos', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Guichês', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Ações', 'rpsga' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $users ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'Nenhum usuário com perfil do RPSGA. Use "Conceder acesso".', 'rpsga' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $users as $u ) : ?>
				<?php
				$sc    = RPSGA_Auth::scope( (int) $u->ID );
				$my    = array_values( array_intersect( array_keys( $roles ), (array) $u->roles ) );
				$dmap  = array();
				$cmap  = array();
				foreach ( $depts_all as $d ) {
					$dmap[ (int) $d->id ] = $d->name;
				}
				foreach ( $ctrs_all as $c ) {
					$cmap[ (int) $c->id ] = $c->display_name;
				}
				?>
				<tr>
					<td><?php echo esc_html( $u->display_name . ' (' . $u->user_login . ')' ); ?></td>
					<td><?php echo esc_html( $my ? $role_names[ $my[0] ] : '—' ); ?></td>
					<td><?php echo esc_html( $names( $sc['units'], $units_all ) ); ?></td>
					<td><?php echo esc_html( $sc['departments'] ? $names( $sc['departments'], $dmap ) : __( 'Todos', 'rpsga' ) ); ?></td>
					<td><?php echo esc_html( $sc['counters'] ? $names( $sc['counters'], $cmap ) : __( 'Todos', 'rpsga' ) ); ?></td>
					<td>
						<a href="<?php echo esc_url( add_query_arg( array( 'rpsga_mode' => 'edit', 'user_id' => (int) $u->ID ), $base ) ); ?>"><?php esc_html_e( 'Editar', 'rpsga' ); ?></a> |
						<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'rpsga_user_remove', 'user_id' => (int) $u->ID ), admin_url( 'admin-post.php' ) ), 'rpsga_user_remove_' . (int) $u->ID ) ); ?>"
							onclick="return confirm('<?php echo esc_js( __( 'Remover o acesso deste usuário ao RPSGA?', 'rpsga' ) ); ?>');"><?php esc_html_e( 'Remover acesso', 'rpsga' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Administradores do WordPress têm acesso total e não aparecem aqui.', 'rpsga' ); ?></p>
	<?php endif; ?>
</div>
