<?php
/**
 * View: Dashboard. A marcação é a mesma do shortcode [rpsga_dashboard].
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap rpsga-wrap">
	<h1><?php esc_html_e( 'Gestão de Atendimento — Dashboard', 'rpsga' ); ?></h1>
	<?php echo RPSGA_Dashboard::render(); // phpcs:ignore WordPress.Security.EscapeOutput -- marcação própria, escapada no template. ?>
</div>
