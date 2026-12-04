<?php
/**
 * Guia de tamanhos: passa a tabela que estava numa foto (a última da galeria da Bermuda Envolto, da Calça
 * Asas e da Camisa Casulo, vinda do Wix) para as medidas de cada tamanho (gilda-painel/medidas.php), e
 * tira essa foto das galerias: agora o guia é o botão "Guia de tamanhos" da página da peça.
 *
 * Medidas da foto (corpo, cm): PP 88/70/96 · P 92/74/100 · M 96/78/104 · G 100/82/108 · GG 104/86/112.
 * Calças e bermudas usam a numeração 36–44, que corresponde a PP–GG (36 = PP … 44 = GG).
 *
 * SEMENTE: só preenche tamanho sem medida (o que as donas preencherem no painel nunca é trocado).
 *
 * Uso: roda sozinho no ./scripts/setup.sh  (ou: docker compose run --rm wpcli wp eval-file /scripts/import-size-guide.php)
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'gilda_size_measures_save' ) ) {
	WP_CLI::error( 'O mu-plugin gilda-painel (medidas.php) não está carregado.' );
}

/** Foto do guia no Wix (o mesmo arquivo nas três peças). */
const GILDA_SIZE_GUIDE_IMAGE = 'd8382faf95004b6db8debecbe04600d6';

$measures = array(
	'PP' => array( 88, 70, 96 ),
	'P'  => array( 92, 74, 100 ),
	'M'  => array( 96, 78, 104 ),
	'G'  => array( 100, 82, 108 ),
	'GG' => array( 104, 86, 112 ),
);
$numbers  = array(
	'36' => 'PP',
	'38' => 'P',
	'40' => 'M',
	'42' => 'G',
	'44' => 'GG',
);

$filled = 0;
foreach ( get_terms( array( 'taxonomy' => 'pa_tamanho', 'hide_empty' => false ) ) as $term ) {
	$key = strtoupper( trim( $term->name ) );
	$key = $numbers[ $key ] ?? $key;
	if ( ! isset( $measures[ $key ] ) || gilda_size_measures( (int) $term->term_id ) ) {
		continue;
	}
	list( $busto, $cintura, $quadril ) = $measures[ $key ];
	gilda_size_measures_save(
		(int) $term->term_id,
		array(
			'busto'   => (string) $busto,
			'cintura' => (string) $cintura,
			'quadril' => (string) $quadril,
		)
	);
	++$filled;
}
WP_CLI::log( "  • medidas preenchidas em {$filled} tamanho(s)" );

// A foto do guia sai das galerias (continua na biblioteca de mídia).
global $wpdb;
$guide_ids = array_map(
	'intval',
	$wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_gilda_source_url' AND meta_value LIKE %s", '%' . $wpdb->esc_like( GILDA_SIZE_GUIDE_IMAGE ) . '%' ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
);
$removed = 0;
if ( $guide_ids ) {
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'any', 'return' => 'ids' ) ) as $id ) {
		$product = wc_get_product( $id );
		$gallery = $product ? $product->get_gallery_image_ids() : array();
		$kept    = array_values( array_diff( array_map( 'intval', $gallery ), $guide_ids ) );
		if ( count( $kept ) !== count( $gallery ) ) {
			$product->set_gallery_image_ids( $kept );
			$product->save();
			WP_CLI::log( "  • {$product->get_name()} (#{$id}): foto do guia tirada da galeria" );
			++$removed;
		}
	}
}
// E das fotos por cor (gilda-color-gallery): a galeria de cada cor também tinha a foto do guia no fim.
if ( $guide_ids && function_exists( 'gilda_color_gallery_get' ) && function_exists( 'gilda_color_gallery_set' ) ) {
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'any', 'type' => 'variable' ) ) as $product ) {
		$map  = gilda_color_gallery_get( $product );
		$kept = array_map( static fn( $ids ) => array_values( array_diff( array_map( 'intval', $ids ), $guide_ids ) ), $map );
		if ( $kept !== $map ) {
			gilda_color_gallery_set( $product, $kept );
			WP_CLI::log( "  • {$product->get_name()} (#{$product->get_id()}): foto do guia tirada das fotos por cor" );
			++$removed;
		}
	}
}

if ( function_exists( 'gilda_catalog_cache_flush' ) && ( $filled || $removed ) ) {
	gilda_catalog_cache_flush();
}
