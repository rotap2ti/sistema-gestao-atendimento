<?php
/**
 * Template independente do tema do painel eletrônico (sem wp_head/wp_footer).
 *
 * Variáveis: $panel (objeto), $boot (array com root e key).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;

$boot_json = wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
?>
<!doctype html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $panel->name ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( RPSGA_URL . 'public/css/panel.css?ver=' . RPSGA_VERSION ); ?>">
</head>
<body>
	<div class="sgp" id="sgp">
		<header class="sgp-header">
			<div class="sgp-header-text" id="sgp-header-text"></div>
			<div class="sgp-clock" aria-live="off">
				<div class="sgp-time" id="sgp-time">-- : -- : --</div>
				<div class="sgp-date" id="sgp-date">-- : -- : ----</div>
			</div>
		</header>

		<main class="sgp-body">
			<section class="sgp-media" id="sgp-media">
				<video id="sgp-video" playsinline hidden></video>
				<img id="sgp-image" alt="" hidden>
				<div class="sgp-text" id="sgp-text" hidden></div>
				<div class="sgp-hero" id="sgp-hero" hidden aria-live="assertive">
					<div class="sgp-hero-label"><?php esc_html_e( 'Senha', 'rpsga' ); ?></div>
					<div class="sgp-hero-code" id="sgp-hero-code"></div>
					<div class="sgp-hero-counter" id="sgp-hero-counter"></div>
					<div class="sgp-hero-dept" id="sgp-hero-dept"></div>
					<div class="sgp-hero-name" id="sgp-hero-name"></div>
				</div>
			</section>

			<aside class="sgp-calls">
				<div class="sgp-last" id="sgp-last">
					<div class="sgp-last-label"><?php esc_html_e( 'Última chamada', 'rpsga' ); ?></div>
					<div class="sgp-last-code" id="sgp-last-code">---</div>
					<div class="sgp-last-counter" id="sgp-last-counter"></div>
					<div class="sgp-last-dept" id="sgp-last-dept"></div>
					<div class="sgp-last-meta" id="sgp-last-meta"></div>
				</div>
				<ol class="sgp-history" id="sgp-history"></ol>
			</aside>
		</main>

		<footer class="sgp-footer">
			<div class="sgp-ticker" id="sgp-ticker"><div class="sgp-track" id="sgp-track"></div></div>
		</footer>

		<button type="button" class="sgp-start" id="sgp-start"><?php esc_html_e( 'Ativar áudio e tela cheia', 'rpsga' ); ?></button>
	</div>

	<script>window.RPSGA_PANEL = <?php echo $boot_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;</script>
	<script src="<?php echo esc_url( RPSGA_URL . 'public/js/panel.js?ver=' . RPSGA_VERSION ); ?>"></script>
</body>
</html>
