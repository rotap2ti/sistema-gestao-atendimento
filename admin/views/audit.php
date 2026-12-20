<?php
/**
 * View: Auditoria (somente leitura, paginada).
 *
 * Variáveis: $rows, $total, $pages, $page.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Auditoria', 'rpsga' ); ?></h1>
	<p class="description"><?php esc_html_e( 'Registro somente leitura: o sistema só insere eventos; não há edição nem exclusão por esta tela.', 'rpsga' ); ?></p>

	<?php
	$a_visible = RPSGA_Auth::visible_unit_ids();
	$a_units   = null === $a_visible ? RPSGA_Units::map() : array_intersect_key( RPSGA_Units::map(), array_flip( $a_visible ) );
	?>
	<form method="get" class="rpsga-inline-form">
		<input type="hidden" name="page" value="rpsga-audit">
		<label><?php esc_html_e( 'De', 'rpsga' ); ?> <input type="date" name="f_from" value="<?php echo esc_attr( (string) $filters['from'] ); ?>"></label>
		<label><?php esc_html_e( 'Até', 'rpsga' ); ?> <input type="date" name="f_to" value="<?php echo esc_attr( (string) $filters['to'] ); ?>"></label>
		<select name="f_unit">
			<option value="0"><?php esc_html_e( 'Todas as unidades', 'rpsga' ); ?></option>
			<?php foreach ( $a_units as $uid => $uname ) : ?>
				<option value="<?php echo esc_attr( (string) $uid ); ?>" <?php selected( $filters['unit_id'], $uid ); ?>><?php echo esc_html( $uname ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="f_user">
			<option value="0"><?php esc_html_e( 'Todos os usuários', 'rpsga' ); ?></option>
			<?php foreach ( RPSGA_Audit::distinct( 'user_id' ) as $uid ) : ?>
				<?php $au = get_userdata( (int) $uid ); ?>
				<option value="<?php echo esc_attr( (string) $uid ); ?>" <?php selected( $filters['user_id'], $uid ); ?>><?php echo esc_html( $au ? $au->display_name : '#' . $uid ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="f_action">
			<option value=""><?php esc_html_e( 'Todas as operações', 'rpsga' ); ?></option>
			<?php foreach ( RPSGA_Audit::distinct( 'action' ) as $act ) : ?>
				<option value="<?php echo esc_attr( $act ); ?>" <?php selected( $filters['action'], $act ); ?>><?php echo esc_html( $act ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="f_object">
			<option value=""><?php esc_html_e( 'Todos os registros', 'rpsga' ); ?></option>
			<?php foreach ( RPSGA_Audit::distinct( 'object_type' ) as $obj ) : ?>
				<option value="<?php echo esc_attr( $obj ); ?>" <?php selected( $filters['object_type'], $obj ); ?>><?php echo esc_html( $obj ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filtrar', 'rpsga' ), 'secondary', '', false ); ?>
	</form>
	<p><?php echo esc_html( sprintf( /* translators: %d: number of events */ _n( '%d evento encontrado.', '%d eventos encontrados.', (int) $total, 'rpsga' ), (int) $total ) ); ?></p>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Data', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Usuário', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Operação', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Registro', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Antes', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Depois', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'Unidade', 'rpsga' ); ?></th>
				<th><?php esc_html_e( 'IP', 'rpsga' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $rows ) ) : ?>
			<tr><td colspan="8"><?php esc_html_e( 'Nenhum registro.', 'rpsga' ); ?></td></tr>
		<?php else : ?>
			<?php foreach ( $rows as $row ) : ?>
				<?php $user = $row->user_id ? get_userdata( (int) $row->user_id ) : false; ?>
				<tr>
					<td><?php echo esc_html( $row->created_at ); ?></td>
					<td><?php echo esc_html( $user ? $user->display_name : '—' ); ?></td>
					<td><?php echo esc_html( $row->action ); ?></td>
					<td><?php echo esc_html( $row->object_type . ( $row->object_id ? ' #' . $row->object_id : '' ) ); ?></td>
					<td><code><?php echo esc_html( (string) $row->before_state ); ?></code></td>
					<td><code><?php echo esc_html( (string) $row->after_state ); ?></code></td>
					<td><?php echo esc_html( $row->unit_id ? ( $a_units[ (int) $row->unit_id ] ?? '#' . (int) $row->unit_id ) : '—' ); ?></td>
					<td><?php echo esc_html( (string) $row->ip_address ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>
	<?php
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $page,
					'total'   => $pages,
				)
			)
		);
		echo '</div></div>';
	}
	?>
</div>
