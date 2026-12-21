<?php
/**
 * View: Meu Telegram (vínculo do atendente com o bot).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$notice = isset( $_GET['rpsga_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpsga_notice'] ) ) : '';
$code   = isset( $_GET['rpsga_code'] ) ? preg_replace( '/[^A-Z0-9]/', '', strtoupper( sanitize_text_field( wp_unslash( $_GET['rpsga_code'] ) ) ) ) : '';
$error = RPSGA_Admin::consume_error();
// phpcs:enable
$uid    = get_current_user_id();
$linked = RPSGA_Telegram_Staff::is_linked( $uid );
$bot    = RPSGA_Telegram::username();
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Meu Telegram', 'rpsga' ); ?></h1>
	<?php if ( 'code' === $notice && '' !== $code ) : ?>
		<div class="notice notice-success"><p>
			<?php esc_html_e( 'Envie ao bot, em conversa privada (vale por 10 minutos, uso único):', 'rpsga' ); ?>
			<strong style="font-size:1.4em;letter-spacing:2px">/atendente <?php echo esc_html( $code ); ?></strong>
			<?php if ( '' !== $bot ) : ?> — <a href="<?php echo esc_url( 'https://t.me/' . rawurlencode( $bot ) ); ?>" target="_blank" rel="noopener">@<?php echo esc_html( $bot ); ?></a><?php endif; ?>
		</p></div>
	<?php elseif ( 'unlinked' === $notice ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Telegram desvinculado.', 'rpsga' ); ?></p></div>
	<?php elseif ( 'chat_saved' === $notice ) : ?><div class="notice notice-success"><p><?php esc_html_e( 'Chat ID salvo.', 'rpsga' ); ?></p></div>
	<?php endif; ?>
	<?php if ( '' !== $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>

	<p><?php echo $linked ? esc_html__( 'Seu usuário está vinculado a um Telegram. Comandos: /guiche, /chamar, /rechamar, /iniciar, /finalizar, /ausente, /atual, /fila.', 'rpsga' ) : esc_html__( 'Seu usuário ainda não está vinculado. Gere um código e envie ao bot para operar o guichê pelo Telegram, com as mesmas permissões do painel.', 'rpsga' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="rpsga_mytelegram"><input type="hidden" name="op" value="chat_id"><?php wp_nonce_field( 'rpsga_mytelegram' ); ?><label for="rpsga_my_chat_id"><?php esc_html_e( 'Chat ID do Telegram', 'rpsga' ); ?></label> <input id="rpsga_my_chat_id" name="chat_id" type="text" inputmode="numeric" value="<?php echo esc_attr( RPSGA_Telegram_Staff::chat_id( $uid ) ); ?>"><p class="description"><?php esc_html_e( 'Vínculo manual, independente do usuário do bot. Deixe vazio para desvincular.', 'rpsga' ); ?></p><?php submit_button( __( 'Salvar Chat ID', 'rpsga' ), 'secondary', 'submit', false ); ?></form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
		<input type="hidden" name="action" value="rpsga_mytelegram"><input type="hidden" name="op" value="code">
		<?php wp_nonce_field( 'rpsga_mytelegram' ); submit_button( $linked ? __( 'Gerar código para trocar de aparelho', 'rpsga' ) : __( 'Gerar código de vínculo', 'rpsga' ), 'primary', 'submit', false ); ?>
	</form>
	<?php if ( $linked ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
		<input type="hidden" name="action" value="rpsga_mytelegram"><input type="hidden" name="op" value="unlink">
		<?php wp_nonce_field( 'rpsga_mytelegram' ); submit_button( __( 'Desvincular', 'rpsga' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php endif; ?>
</div>
