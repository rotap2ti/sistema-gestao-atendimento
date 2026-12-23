<?php
/**
 * View: Backup e restauração.
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$notice = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
$error = RPSGA_Admin::consume_error();
// phpcs:enable
$notices = array(
	'created'  => __( 'Backup criado.', 'rpsga' ),
	'deleted'  => __( 'Backup excluído.', 'rpsga' ),
	'restored' => __( 'Restauração concluída. Um backup de segurança do estado anterior foi guardado na lista.', 'rpsga' ),
);
$files   = RPSGA_Backup::files();
$kinds   = array(
	'manual' => __( 'Manual', 'rpsga' ),
	'auto'   => __( 'Automático', 'rpsga' ),
	'pre'    => __( 'Segurança (antes de restaurar)', 'rpsga' ),
);
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Backup e restauração', 'rpsga' ); ?></h1>

	<?php if ( isset( $notices[ $notice ] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div>
	<?php endif; ?>
	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>

	<div class="notice notice-warning inline"><p>
		<?php esc_html_e( 'O backup contém dados pessoais (nomes informados no atendimento) e o histórico de atendimentos. Guarde-o em local protegido e apague-o quando não for mais necessário (LGPD).', 'rpsga' ); ?>
		<?php esc_html_e( 'Tokens e segredos (Telegram, WebSocket) não entram no backup. A auditoria entra no arquivo, mas nunca é sobrescrita ao restaurar.', 'rpsga' ); ?>
	</p></div>

	<h2><?php esc_html_e( 'Criar backup agora', 'rpsga' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="rpsga_backup_create">
		<?php wp_nonce_field( 'rpsga_backup_create' ); ?>
		<?php submit_button( __( 'Criar backup', 'rpsga' ), 'primary', 'submit', false ); ?>
		<span class="description">
			<?php
			echo esc_html(
				'1' === (string) RPSGA_Settings::get( 'backup_auto' )
					? sprintf( /* translators: %d: quantity */ __( 'Backup automático diário ativo (mantém os %d mais recentes).', 'rpsga' ), max( 1, min( 60, (int) RPSGA_Settings::get( 'backup_keep' ) ) ) )
					: __( 'Backup automático desativado (Configurações → Técnicas).', 'rpsga' )
			);
			?>
		</span>
	</form>

	<h2><?php esc_html_e( 'Backups guardados no servidor', 'rpsga' ); ?></h2>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Arquivo', 'rpsga' ); ?></th><th><?php esc_html_e( 'Tipo', 'rpsga' ); ?></th>
			<th><?php esc_html_e( 'Data', 'rpsga' ); ?></th><th><?php esc_html_e( 'Tamanho', 'rpsga' ); ?></th><th><?php esc_html_e( 'Ações', 'rpsga' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $files ) : ?>
			<tr><td colspan="5"><?php esc_html_e( 'Nenhum backup ainda.', 'rpsga' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $files as $f ) : ?>
			<tr>
				<td><code><?php echo esc_html( $f['name'] ); ?></code></td>
				<td><?php echo esc_html( $kinds[ $f['kind'] ] ?? $f['kind'] ); ?></td>
				<td><?php echo esc_html( wp_date( 'd/m/Y H:i', $f['time'] ) ); ?></td>
				<td><?php echo esc_html( size_format( $f['size'] ) ); ?></td>
				<td>
					<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'rpsga_backup_download', 'file' => $f['name'] ), admin_url( 'admin-post.php' ) ), 'rpsga_backup_download_' . $f['name'] ) ); ?>"><?php esc_html_e( 'Baixar', 'rpsga' ); ?></a> |
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rpsga_backup_delete&file=' . rawurlencode( $f['name'] ) ), 'rpsga_backup_delete_' . $f['name'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Excluir este backup?', 'rpsga' ) ); ?>');"><?php esc_html_e( 'Excluir', 'rpsga' ); ?></a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Restaurar', 'rpsga' ); ?></h2>
	<p><?php esc_html_e( 'Substitui os dados atuais do plugin (unidades, senhas, atendimentos, painéis, configurações etc.) pelos do backup. O arquivo é validado por inteiro antes; um backup de segurança do estado atual é criado; se algo falhar, nada é alterado. O backup precisa ser da mesma versão de schema.', 'rpsga' ); ?></p>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="rpsga_backup_restore">
		<?php wp_nonce_field( 'rpsga_backup_restore' ); ?>
		<p>
			<label><?php esc_html_e( 'Backup guardado no servidor:', 'rpsga' ); ?>
				<select name="stored_file">
					<option value=""><?php esc_html_e( '— ou envie um arquivo abaixo —', 'rpsga' ); ?></option>
					<?php foreach ( $files as $f ) : ?>
						<option value="<?php echo esc_attr( $f['name'] ); ?>"><?php echo esc_html( $f['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</p>
		<p><label><?php esc_html_e( 'Arquivo de backup (.zip, .jsonl ou .jsonl.gz):', 'rpsga' ); ?> <input type="file" name="backup_file" accept=".zip,.jsonl,.gz"></label></p>
		<p><label><?php esc_html_e( 'Digite RESTAURAR para confirmar:', 'rpsga' ); ?> <input type="text" name="confirm_text" autocomplete="off" placeholder="RESTAURAR" class="small-text"></label></p>
		<?php submit_button( __( 'Restaurar', 'rpsga' ), 'delete', 'submit', false ); ?>
	</form>
</div>
