<?php
/**
 * View genérica de cadastros (lista + formulário).
 *
 * Variáveis: $crud (classe), $entity, $slug, $mode, $id, $row, $notice, $error.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

$fields    = $crud::fields();
$list_cols = array_filter( $fields, static fn( $f ) => ! empty( $f['list'] ) );
$base_args = array( 'page' => $slug );
if ( 'rpsga-configuration' === $slug ) {
	$base_args['entity'] = $entity;
}
$base_url  = add_query_arg( $base_args, admin_url( 'admin.php' ) );
$statuses  = $crud::status_options();
$show_form = in_array( $mode, array( 'new', 'edit' ), true ) && ( 'new' === $mode || $row );

/** Valor legível de um campo para a listagem. */
$display = static function ( string $key, array $f, $value ) use ( $crud ) {
	if ( 'select' === $f['type'] ) {
		$opts = $crud::options_for( $key );
		return $opts[ $value ] ?? '—';
	}
	if ( 'media' === $f['type'] ) {
		return $value ? ( get_the_title( (int) $value ) ?: '#' . (int) $value ) : '—';
	}
	return ( null === $value || '' === $value ) ? '—' : (string) $value;
};
$extra = method_exists( $crud, 'extra_columns' ) ? $crud::extra_columns() : array();
?>
<div class="wrap rpsga-wrap">
	<h1 class="wp-heading-inline"><?php echo esc_html( $crud::title() ); ?></h1>
	<?php if ( ! $show_form && $crud::can_add() ) : ?>
		<a href="<?php echo esc_url( add_query_arg( 'rpsga_mode', 'new', $base_url ) ); ?>" class="page-title-action"><?php esc_html_e( 'Adicionar', 'rpsga' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php if ( 'saved' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Registro salvo.', 'rpsga' ); ?></p></div>
	<?php elseif ( 'deleted' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Registro excluído.', 'rpsga' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<?php if ( $show_form ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="rpsga_crud_save">
			<input type="hidden" name="entity" value="<?php echo esc_attr( $entity ); ?>">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'rpsga_crud_save_' . $entity ); ?>

			<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => $f ) : ?>
					<?php $value = $row->$key ?? ( $f['default'] ?? '' ); ?>
					<tr>
						<th scope="row">
							<label for="rpsga_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $f['label'] ); ?><?php echo ! empty( $f['required'] ) ? ' *' : ''; ?></label>
						</th>
						<td>
						<?php
						$required = ! empty( $f['required'] ) ? 'required' : '';
						switch ( $f['type'] ) {
							case 'textarea':
								printf( '<textarea id="rpsga_%1$s" name="%1$s" rows="3" class="large-text">%2$s</textarea>', esc_attr( $key ), esc_textarea( (string) $value ) );
								break;
							case 'int':
								printf( '<input type="number" min="0" class="small-text" id="rpsga_%1$s" name="%1$s" value="%2$s" %3$s>', esc_attr( $key ), esc_attr( (string) $value ), esc_attr( $required ) );
								break;
							case 'select':
								printf( '<select id="rpsga_%1$s" name="%1$s" %2$s>', esc_attr( $key ), esc_attr( $required ) );
								if ( empty( $f['required'] ) ) {
									echo '<option value="">—</option>';
								}
								foreach ( $crud::options_for( $key ) as $opt_val => $opt_label ) {
									printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $opt_val ), selected( (string) $value, (string) $opt_val, false ), esc_html( $opt_label ) );
								}
								echo '</select>';
								break;
							case 'media':
								$img = $value ? wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
								?>
								<div class="rpsga-media-field" data-type="<?php echo esc_attr( $f['library'] ?? 'image' ); ?>">
									<img src="<?php echo esc_url( (string) $img ); ?>" class="rpsga-media-preview" alt="" <?php echo $img ? '' : 'style="display:none"'; ?>>
									<input type="hidden" id="rpsga_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
									<button type="button" class="button rpsga-pick-media"><?php esc_html_e( 'Selecionar da biblioteca', 'rpsga' ); ?></button>
									<button type="button" class="button-link rpsga-clear-media"><?php esc_html_e( 'Remover', 'rpsga' ); ?></button>
								</div>
								<?php
								break;
							case 'html':
								wp_editor( (string) $value, 'rpsga_' . $key, array( 'textarea_name' => $key, 'textarea_rows' => 6, 'media_buttons' => false ) );
								break;
							case 'prefix':
								printf( '<input type="text" maxlength="5" class="small-text" style="text-transform:uppercase" id="rpsga_%1$s" name="%1$s" value="%2$s" %3$s>', esc_attr( $key ), esc_attr( (string) $value ), esc_attr( $required ) );
								break;
							default:
								printf( '<input type="text" class="regular-text" id="rpsga_%1$s" name="%1$s" value="%2$s" %3$s>', esc_attr( $key ), esc_attr( (string) $value ), esc_attr( $required ) );
						}
						if ( ! empty( $f['help'] ) ) {
							echo '<p class="description">' . esc_html( $f['help'] ) . '</p>';
						}
						?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="rpsga_status"><?php esc_html_e( 'Situação', 'rpsga' ); ?></label></th>
					<td>
						<select id="rpsga_status" name="status">
							<?php foreach ( $statuses as $s_val => $s_label ) : ?>
								<option value="<?php echo esc_attr( $s_val ); ?>" <?php selected( $row->status ?? 'active', $s_val ); ?>><?php echo esc_html( $s_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Salvar', 'rpsga' ), 'primary', 'submit', false ); ?>
			<a href="<?php echo esc_url( $base_url ); ?>" class="button"><?php esc_html_e( 'Cancelar', 'rpsga' ); ?></a>
		</form>
	<?php else : ?>
		<?php $rows = array_filter( $crud::all(), static fn( $r ) => $crud::can_view( $r ) ); ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>#</th>
					<?php foreach ( $list_cols as $f ) : ?>
						<th><?php echo esc_html( $f['label'] ); ?></th>
					<?php endforeach; ?>
					<?php foreach ( $extra as $label ) : ?>
						<th><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
					<th><?php esc_html_e( 'Situação', 'rpsga' ); ?></th>
					<th><?php esc_html_e( 'Ações', 'rpsga' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="<?php echo esc_attr( (string) ( count( $list_cols ) + count( $extra ) + 3 ) ); ?>"><?php esc_html_e( 'Nenhum registro cadastrado.', 'rpsga' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<?php
				$action_url = static function ( string $op ) use ( $entity, $r ) {
					return wp_nonce_url(
						add_query_arg( array( 'action' => 'rpsga_crud_action', 'entity' => $entity, 'op' => $op, 'id' => (int) $r->id ), admin_url( 'admin-post.php' ) ),
						'rpsga_crud_action_' . $entity . '_' . (int) $r->id
					);
				};
				?>
				<tr>
					<td><?php echo esc_html( (string) $r->id ); ?></td>
					<?php foreach ( $list_cols as $key => $f ) : ?>
						<td><?php echo esc_html( $display( $key, $f, $r->$key ) ); ?></td>
					<?php endforeach; ?>
					<?php foreach ( $extra as $ekey => $elabel ) : ?>
						<td><code><?php echo esc_html( $crud::extra_cell( $ekey, $r ) ); ?></code></td>
					<?php endforeach; ?>
					<td><?php echo esc_html( $statuses[ $r->status ] ?? $r->status ); ?></td>
					<td>
					<?php if ( ! $crud::can_manage( $r ) ) : ?>
						<em><?php esc_html_e( 'somente leitura', 'rpsga' ); ?></em>
					<?php else : ?>
						<a href="<?php echo esc_url( add_query_arg( array( 'rpsga_mode' => 'edit', 'id' => (int) $r->id ), $base_url ) ); ?>"><?php esc_html_e( 'Editar', 'rpsga' ); ?></a> |
						<?php if ( 'active' === $r->status ) : ?>
							<a href="<?php echo esc_url( $action_url( 'block' ) ); ?>"><?php esc_html_e( 'Bloquear', 'rpsga' ); ?></a>
						<?php else : ?>
							<a href="<?php echo esc_url( $action_url( 'activate' ) ); ?>"><?php esc_html_e( 'Ativar', 'rpsga' ); ?></a>
						<?php endif; ?>
						|
						<a href="<?php echo esc_url( $action_url( 'delete' ) ); ?>" class="submitdelete"
							onclick="return confirm('<?php echo esc_js( __( 'Excluir este registro?', 'rpsga' ) ); ?>');"><?php esc_html_e( 'Excluir', 'rpsga' ); ?></a>
					<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
