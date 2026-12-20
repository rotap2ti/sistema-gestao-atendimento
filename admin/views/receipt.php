<?php
/**
 * Comprovante para impressão (reimpressão pelo painel). Variável: $r (RPSGA_Receipt::build).
 *
 * @package RPSGA
 */

defined( 'ABSPATH' ) || exit;
$mm = (int) $r['paper_mm'];
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title><?php echo esc_html( 'Senha ' . $r['code'] ); ?></title>
<style>
	@page { size: <?php echo (int) $mm; ?>mm auto; margin: 3mm; }
	body { font-family: Arial, Helvetica, sans-serif; text-align: center; margin: 0 auto; width: <?php echo (int) $mm - 8; ?>mm; color: #000; }
	.inst { font-size: 14pt; font-weight: 700; }
	.code { font-size: 36pt; font-weight: 800; margin: 4mm 0; }
	.small { font-size: 9pt; margin-top: 2mm; }
	@media screen { body { padding: 10mm 0; } }
</style>
</head>
<body onload="window.print()">
	<div class="inst"><?php echo esc_html( '' !== $r['institution'] ? $r['institution'] : $r['unit'] ); ?></div>
	<?php if ( '' !== $r['institution'] ) : ?><div><?php echo esc_html( $r['unit'] ); ?></div><?php endif; ?>
	<div class="code"><?php echo esc_html( $r['code'] ); ?></div>
	<div><?php echo esc_html( $r['department'] ); ?></div>
	<div><?php echo esc_html( $r['category'] ); ?></div>
	<div class="small"><?php echo esc_html( $r['issued_at'] ); ?> — <?php esc_html_e( '2ª via', 'rpsga' ); ?></div>
	<div class="small"><?php echo esc_html( $r['footer'] ); ?></div>
</body>
</html>
