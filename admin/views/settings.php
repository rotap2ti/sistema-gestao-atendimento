<?php
/**
 * View: Configurações (abas por grupo; TinyMCE e Biblioteca de Mídia).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

$tabs = array(
	'institutional' => __( 'Institucional', 'rpsga' ),
	'service'       => __( 'Atendimento', 'rpsga' ),
	'panel'         => __( 'Painel', 'rpsga' ),
	'audio'         => __( 'Áudio', 'rpsga' ),
	'technical'     => __( 'Técnicas', 'rpsga' ),
);

// phpcs:disable WordPress.Security.NonceVerification
$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'institutional';
if ( ! isset( $tabs[ $current ] ) ) {
	$current = 'institutional';
}
$updated     = isset( $_GET['updated'] );
$purge_error = isset( $_GET['purge_error'] );
$page_error = RPSGA_Admin::consume_error();
// phpcs:enable

$labels = array(
	'institution_name'         => __( 'Nome da instituição', 'rpsga' ),
	'system_name'              => __( 'Nome do sistema', 'rpsga' ),
	'logo_id'                  => __( 'Logotipo', 'rpsga' ),
	'favicon_id'               => __( 'Favicon', 'rpsga' ),
	'color_primary'            => __( 'Cor primária', 'rpsga' ),
	'color_secondary'          => __( 'Cor secundária', 'rpsga' ),
	'font_family'              => __( 'Fonte (font-family)', 'rpsga' ),
	'daily_reset'              => __( 'Reiniciar numeração diariamente', 'rpsga' ),
	'call_display_seconds'     => __( 'Tempo de exibição da chamada (s)', 'rpsga' ),
	'max_wait_minutes'         => __( 'Tempo máximo de espera (min, 0 = sem limite)', 'rpsga' ),
	'totem_welcome_html'       => __( 'Texto de boas-vindas do totem', 'rpsga' ),
	'totem_return_seconds'     => __( 'Segundos até o totem voltar à tela inicial', 'rpsga' ),
	'totem_print'              => __( 'Imprimir comprovante pelo navegador', 'rpsga' ),
	'totem_ask_name'           => __( 'Perguntar o nome no totem (opcional para o cidadão; LGPD)', 'rpsga' ),
	'ticket_paper_mm'          => __( 'Largura do papel do comprovante (mm)', 'rpsga' ),
	'appointment_slot_minutes' => __( 'Agendamentos: intervalo entre horários', 'rpsga' ),
	'appointment_per_slot'     => __( 'Agendamentos: vagas por horário e departamento', 'rpsga' ),
	'appointment_early_min'    => __( 'Agendamentos: pode chegar até X minutos antes', 'rpsga' ),
	'appointment_late_min'     => __( 'Agendamentos: tolerância de atraso (minutos)', 'rpsga' ),
	'appointment_priority'     => __( 'Agendamentos: prioridade mínima da senha (0 = igual às demais)', 'rpsga' ),
	'appointment_totem'        => __( 'Totem: mostrar "Tenho agendamento"', 'rpsga' ),
	'ticket_print_mode'        => __( 'Modo de impressão da senha', 'rpsga' ),
	'ticket_chars'             => __( 'Largura do papel (colunas ESC/POS)', 'rpsga' ),
	'ticket_charset'           => __( 'Caracteres (ESC/POS)', 'rpsga' ),
	'appointment_slot_minutes' => __( 'Agendamentos: intervalo entre horários', 'rpsga' ),
	'appointment_per_slot'     => __( 'Agendamentos: vagas por horário e departamento', 'rpsga' ),
	'appointment_early_min'    => __( 'Agendamentos: pode chegar até X minutos antes', 'rpsga' ),
	'appointment_late_min'     => __( 'Agendamentos: tolerância de atraso (minutos)', 'rpsga' ),
	'appointment_priority'     => __( 'Agendamentos: prioridade mínima da senha (0 = igual às demais)', 'rpsga' ),
	'appointment_totem'        => __( 'Totem: mostrar "Tenho agendamento"', 'rpsga' ),
	'ticket_cut'               => __( 'Cortar o papel após imprimir (ESC/POS)', 'rpsga' ),
	'ticket_lookup_url'        => __( 'Endereço da consulta de senha para QR Code (opcional)', 'rpsga' ),
	'ticket_serial_baud'       => __( 'Velocidade da porta serial (ESC/POS)', 'rpsga' ),
	'ticket_footer'            => __( 'Rodapé do comprovante', 'rpsga' ),
	'panel_header_html'        => __( 'Texto do cabeçalho do painel', 'rpsga' ),
	'panel_ticker_font_px'     => __( 'Tamanho da fonte da faixa (px em tela 1080p; escala com a altura)', 'rpsga' ),
	'panel_ticker_gap_px'      => __( 'Intervalo entre mensagens da faixa (px em 1080p)', 'rpsga' ),
	'panel_ticker_color'       => __( 'Cor do texto da faixa', 'rpsga' ),
	'panel_ticker_bg'          => __( 'Cor de fundo da faixa', 'rpsga' ),
	'panel_color_bg'           => __( 'Cor de fundo do painel', 'rpsga' ),
	'panel_color_accent'       => __( 'Cor de destaque do painel', 'rpsga' ),
	'panel_header_bg'          => __( 'Cor de fundo do cabeçalho', 'rpsga' ),
	'panel_header_color'       => __( 'Cor do texto do cabeçalho', 'rpsga' ),
	'panel_clock_color'        => __( 'Cor do relógio', 'rpsga' ),
	'panel_date_color'         => __( 'Cor da data', 'rpsga' ),
	'panel_frame_bg'           => __( 'Cor de fundo dos quadros', 'rpsga' ),
	'panel_frame_radius'       => __( 'Arredondamento dos quadros (px)', 'rpsga' ),
	'panel_frame_gap'          => __( 'Espaçamento entre quadros (px)', 'rpsga' ),
	'panel_video_volume'       => __( 'Volume dos vídeos (0-100)', 'rpsga' ),
	'panel_media_seconds'      => __( 'Tempo padrão de exibição de imagens (s)', 'rpsga' ),
	'voice_volume'             => __( 'Volume da voz (0-100)', 'rpsga' ),
	'voice_repeat'             => __( 'Repetições do anúncio por voz', 'rpsga' ),
	'voice_name'               => __( 'Voz preferida (nome exato no navegador; vazio = automática)', 'rpsga' ),
	'alert_style'              => __( 'Estilo do alerta sonoro', 'rpsga' ),
	'alert_volume'             => __( 'Volume do alerta sonoro (0 a 100)', 'rpsga' ),
	'alert_repeat'             => __( 'Repetições do alerta (1 a 3)', 'rpsga' ),
	'alert_flash'              => __( 'Piscar a tela do painel a cada chamada (reforço visual)', 'rpsga' ),
	'alert_sound'              => __( 'Tocar alerta sonoro antes da voz', 'rpsga' ),
	'websocket_publish_url'    => __( 'URL de publicação do servidor WebSocket (HTTP, usada pelo servidor WordPress)', 'rpsga' ),
	'websocket_secret'         => __( 'Segredo compartilhado com o servidor WebSocket', 'rpsga' ),
	'panel_no_video_html'      => __( 'Texto institucional (modo sem vídeo)', 'rpsga' ),
	'panel_history_size'       => __( 'Quantidade de chamadas no histórico', 'rpsga' ),
	'panel_video_enabled'      => __( 'Reproduzir vídeos', 'rpsga' ),
	'panel_video_resume_s'     => __( 'Segundos para retomar o vídeo após chamada', 'rpsga' ),
	'panel_show_name'          => __( 'Exibir nome do atendido no painel (LGPD: use com justificativa)', 'rpsga' ),
	'panel_ticker_speed'       => __( 'Velocidade da faixa de mensagens (px/s)', 'rpsga' ),
	'voice_enabled'            => __( 'Anunciar senhas por voz', 'rpsga' ),
	'voice_lang'               => __( 'Idioma da voz', 'rpsga' ),
	'voice_rate'               => __( 'Velocidade da voz (inteiro, 1 = normal)', 'rpsga' ),
	'voice_say_name'           => __( 'Falar o primeiro nome do cliente na chamada (quando informado no totem)', 'rpsga' ),
	'voice_template_named'     => __( 'Mensagem com nome ({nome}, {senha}, {guiche})', 'rpsga' ),
	'voice_gender'             => __( 'Tipo de voz', 'rpsga' ),
	'voice_template'           => __( 'Mensagem ({senha}, {guiche})', 'rpsga' ),
	'poll_interval_ms'         => __( 'Intervalo de polling do painel (ms)', 'rpsga' ),
	'dashboard_refresh_s'      => __( 'Atualização do dashboard (s)', 'rpsga' ),
	'websocket_url'            => __( 'URL do servidor WebSocket (opcional)', 'rpsga' ),
	'telegram_bot_username'    => __( 'Usuário do bot do Telegram (sem @)', 'rpsga' ),
	'telegram_ahead'           => __( 'Avisar no Telegram quando faltarem até N senhas (0 desliga)', 'rpsga' ),
	'totem_members'            => __( 'Totem: permitir identificação de associado (nº + CPF)', 'rpsga' ),
	'telegram_member_checkin'  => __( 'Permitir check-in de associados pelo Telegram (/checkin)', 'rpsga' ),
	'telegram_token'           => __( 'Token do bot do Telegram (opcional)', 'rpsga' ),
	'backup_auto'              => __( 'Backup automático diário (mantém só os mais recentes)', 'rpsga' ),
	'backup_keep'              => __( 'Quantidade de backups automáticos a manter (1 a 60)', 'rpsga' ),
	'log_enabled'              => __( 'Habilitar logs técnicos', 'rpsga' ),
	'remove_data_on_uninstall' => __( 'Remover todos os dados ao desinstalar o plugin', 'rpsga' ),
);
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Configurações', 'rpsga' ); ?></h1>

	<?php if ( $updated ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configurações salvas.', 'rpsga' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $purge_error ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Confirmação incorreta. Nada foi removido.', 'rpsga' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $page_error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $page_error ); ?></p></div><?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $tabs as $slug => $title ) : ?>
			<a class="nav-tab <?php echo $slug === $current ? 'nav-tab-active' : ''; ?>"
				href="<?php echo esc_url( add_query_arg( array( 'page' => 'rpsga-settings', 'tab' => $slug ), admin_url( 'admin.php' ) ) ); ?>">
				<?php echo esc_html( $title ); ?>
			</a>
		<?php endforeach; ?>
	</h2>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="rpsga_save_settings">
		<input type="hidden" name="group" value="<?php echo esc_attr( $current ); ?>">
		<?php wp_nonce_field( 'rpsga_save_settings' ); ?>

		<table class="form-table" role="presentation">
		<?php
		foreach ( RPSGA_Settings::definitions() as $key => $def ) {
			if ( $def[2] !== $current ) {
				continue;
			}
			$type  = $def[1];
			$value = RPSGA_Settings::get( $key );
			$label = $labels[ $key ] ?? $key;
			?>
			<tr>
				<th scope="row"><label for="rpsga_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
				<td>
				<?php
				if ( 'bool' === $type ) {
					printf(
						'<input type="checkbox" id="rpsga_%1$s" name="%1$s" value="1" %2$s>',
						esc_attr( $key ),
						checked( '1', (string) $value, false )
					);
					if ( 'remove_data_on_uninstall' === $key ) {
						echo '<p class="description"><strong>' . esc_html__( 'Ação destrutiva: ao excluir o plugin pela tela de Plugins, todas as tabelas (senhas, atendimentos, auditoria) serão apagadas.', 'rpsga' ) . '</strong> ' . esc_html__( 'Para ligar, marque a caixa e digite REMOVER abaixo. Para desligar, basta desmarcar.', 'rpsga' ) . '</p>';
						echo '<input type="text" name="remove_data_confirm" autocomplete="off" placeholder="REMOVER" class="small-text">';
					}
				} elseif ( 'html' === $type ) {
					wp_editor(
						(string) $value,
						'rpsga_' . $key,
						array(
							'textarea_name' => $key,
							'textarea_rows' => 8,
							'media_buttons' => false,
						)
					);
				} elseif ( 'select' === $type ) {
					printf( '<select id="rpsga_%1$s" name="%1$s">', esc_attr( $key ) );
					foreach ( (array) ( $def[3] ?? array() ) as $opt_value => $opt_label ) {
						printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $opt_value ), selected( (string) $value, (string) $opt_value, false ), esc_html( (string) $opt_label ) );
					}
					echo '</select>';
				} elseif ( 'secret' === $type ) {
					// Nunca devolve o segredo ao navegador: campo em branco = manter o atual.
					?>
					<input type="password" id="rpsga_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="" autocomplete="new-password" class="regular-text"
						placeholder="<?php echo '' !== (string) $value ? esc_attr__( '•••••••• (definido; deixe em branco para manter)', 'rpsga' ) : esc_attr__( 'não definido', 'rpsga' ); ?>">
					<?php if ( '' !== (string) $value ) : ?>
						<label><input type="checkbox" name="clear_<?php echo esc_attr( $key ); ?>" value="1"> <?php esc_html_e( 'Remover', 'rpsga' ); ?></label>
					<?php endif; ?>
					<?php
				} elseif ( in_array( $key, array( 'logo_id', 'favicon_id' ), true ) ) {
					$img = $value ? wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
					?>
					<div class="rpsga-media-field">
						<img src="<?php echo esc_url( (string) $img ); ?>" class="rpsga-media-preview" alt="" <?php echo $img ? '' : 'style="display:none"'; ?>>
						<input type="hidden" id="rpsga_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
						<button type="button" class="button rpsga-pick-media"><?php esc_html_e( 'Selecionar da biblioteca', 'rpsga' ); ?></button>
						<button type="button" class="button-link rpsga-clear-media"><?php esc_html_e( 'Remover', 'rpsga' ); ?></button>
					</div>
					<?php
				} elseif ( 'color' === $type ) {
					printf(
						'<input type="color" id="rpsga_%1$s" name="%1$s" value="%2$s">',
						esc_attr( $key ),
						esc_attr( (string) $value )
					);
				} elseif ( 'float' === $type ) {
					printf(
						'<input type="number" min="0.5" max="2" step="0.1" class="small-text" id="rpsga_%1$s" name="%1$s" value="%2$s">',
						esc_attr( $key ),
						esc_attr( (string) $value )
					);
				} elseif ( 'int' === $type ) {
					printf(
						'<input type="number" min="0" class="small-text" id="rpsga_%1$s" name="%1$s" value="%2$s">',
						esc_attr( $key ),
						esc_attr( (string) $value )
					);
				} else {
					printf(
						'<input type="%3$s" class="regular-text" id="rpsga_%1$s" name="%1$s" value="%2$s" autocomplete="off">',
						esc_attr( $key ),
						esc_attr( (string) $value ),
						'url' === $type ? 'url' : 'text'
					);
				}
				?>
				</td>
			</tr>
			<?php
		}
		?>
		</table>
		<?php submit_button( __( 'Salvar configurações', 'rpsga' ) ); ?>
	</form>
	<?php if ( 'panel' === $current ) : ?>
		<hr><h2><?php esc_html_e( 'Importar e exportar configurações do painel', 'rpsga' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block"><?php wp_nonce_field( 'rpsga_panel_settings_export' ); ?><input type="hidden" name="action" value="rpsga_panel_settings_export"><?php submit_button( __( 'Exportar configurações', 'rpsga' ), 'secondary', 'submit', false ); ?></form>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-left:8px"><?php wp_nonce_field( 'rpsga_panel_settings_import' ); ?><input type="hidden" name="action" value="rpsga_panel_settings_import"><input type="file" name="settings_file" accept="application/json,.json" required><?php submit_button( __( 'Importar configurações', 'rpsga' ), 'secondary', 'submit', false ); ?></form>
	<?php endif; ?>

	<?php if ( 'technical' === $current ) : ?>
		<?php
		// phpcs:disable WordPress.Security.NonceVerification
		$tg_state = isset( $_GET['tg'] ) ? sanitize_key( wp_unslash( $_GET['tg'] ) ) : '';
		$tg_msg   = isset( $_GET['tg_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['tg_msg'] ) ) ) : '';
		// phpcs:enable
		?>
		<hr>
		<h2><?php esc_html_e( 'Avisos por Telegram', 'rpsga' ); ?></h2>
		<?php if ( '' !== $tg_state ) : ?>
			<div class="notice notice-<?php echo 'ok' === $tg_state ? 'success' : 'error'; ?> inline"><p><?php echo esc_html( $tg_msg ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Salve o token e o usuário do bot e depois registre o webhook (exige site em HTTPS). O link "Receber avisos no Telegram" aparece na consulta de senha quando tudo está configurado. As mensagens levam apenas código da senha, guichê e posição na fila.', 'rpsga' ); ?></p>
		<p class="description"><?php esc_html_e( 'Se a URL do WebSocket estiver preenchida, ao registrar o webhook o WordPress deriva a URL HTTP /publish e gera um segredo quando ainda não existem. Copie esse segredo para RPSGA_WS_SECRET no servidor WebSocket e reinicie o serviço; o WordPress não consegue alterar a configuração de outro servidor.', 'rpsga' ); ?></p>
		<?php $ws_secret_once = (string) get_transient( 'rpsga_ws_secret_once_' . get_current_user_id() ); if ( '' !== $ws_secret_once ) : delete_transient( 'rpsga_ws_secret_once_' . get_current_user_id() ); ?><div class="notice notice-warning inline"><p><?php esc_html_e( 'Segredo WebSocket gerado. Copie agora para RPSGA_WS_SECRET no servidor WebSocket; ele será mostrado apenas nesta vez:', 'rpsga' ); ?> <code><?php echo esc_html( $ws_secret_once ); ?></code></p></div><?php endif; ?>
		<p><?php echo esc_html( RPSGA_Telegram_Lib::status() ); ?></p>
		<p><strong><?php echo esc_html( RPSGA_Telegram::enabled() ? __( 'Situação: ativo.', 'rpsga' ) : __( 'Situação: inativo (falta token, usuário do bot ou webhook).', 'rpsga' ) ); ?></strong></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="rpsga_telegram_webhook">
			<?php wp_nonce_field( 'rpsga_telegram_webhook' ); ?>
			<?php submit_button( __( 'Registrar webhook no Telegram', 'rpsga' ), 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-left:8px"><input type="hidden" name="action" value="rpsga_telegram_webhook_remove"><?php wp_nonce_field( 'rpsga_telegram_webhook_remove' ); ?><?php submit_button( __( 'Remover webhook do Telegram', 'rpsga' ), 'secondary', 'submit', false ); ?></form>
	<?php endif; ?>

	<?php if ( 'technical' === $current && RPSGA_Permissions::can( 'rpsga_manage_all' ) ) : ?>
		<hr>
		<h2><?php esc_html_e( 'Zona de perigo — remoção completa dos dados', 'rpsga' ); ?></h2>
		<p><?php esc_html_e( 'Apaga todas as tabelas, perfis e configurações do plugin e o desativa. Esta ação é irreversível. Digite EXCLUIR para confirmar.', 'rpsga' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			onsubmit="return confirm('<?php echo esc_js( __( 'Confirma a exclusão DEFINITIVA de todos os dados do plugin?', 'rpsga' ) ); ?>');">
			<input type="hidden" name="action" value="rpsga_purge_data">
			<?php wp_nonce_field( 'rpsga_purge_data' ); ?>
			<input type="text" name="confirm_text" autocomplete="off" placeholder="EXCLUIR">
			<?php submit_button( __( 'Excluir todos os dados', 'rpsga' ), 'delete', 'submit', false ); ?>
		</form>
	<?php endif; ?>
</div>
