<?php
/**
 * Tira das descrições das peças a tabela de medidas escrita à mão ("Tamanhos em centímetros:" e as linhas
 * "36: cintura 70 cm; …"): essas medidas ficam no guia de tamanhos (Nova peça → Guia de tamanhos).
 * O resto do texto fica igual. Pode rodar mais de uma vez (peça já limpa não muda).
 *
 * Uso: docker compose run --rm wpcli wp eval-file /scripts/remove-size-text.php
 *      DRY=1 → só mostra o que mudaria. Antes de gravar, imprime o texto original de cada peça alterada
 *      (guarde a saída se quiser desfazer).
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'gilda_description_without_sizes' ) ) {
	WP_CLI::error( 'gilda_description_without_sizes() não encontrada (mu-plugin gilda-painel/medidas.php).' );
}
$dry     = (bool) getenv( 'DRY' );
$changed = 0;
foreach ( wc_get_products( array( 'limit' => -1, 'status' => array( 'publish', 'draft', 'private', 'pending' ) ) ) as $product ) {
	$before = (string) $product->get_description( 'edit' );
	$after  = gilda_description_without_sizes( $before );
	if ( $after === $before ) {
		continue;
	}
	++$changed;
	WP_CLI::log( sprintf( '--- #%d %s (original):', $product->get_id(), $product->get_name() ) );
	WP_CLI::log( $before );
	WP_CLI::log( '--- depois:' );
	WP_CLI::log( $after );
	if ( ! $dry ) {
		$product->set_description( $after );
		$product->save();
	}
}
WP_CLI::success( sprintf( '%d peça(s) %s.', $changed, $dry ? 'mudariam (DRY=1, nada gravado)' : 'atualizada(s)' ) );
