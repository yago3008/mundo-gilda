<?php
/**
 * Endereços salvos: leitura, validação e gravação (user meta).
 *
 * Cada endereço: id, apelido e os campos do endereço de entrega (CEP, endereço, número, complemento,
 * bairro, cidade, estado e telefone). O id é curto e aleatório, só para identificar o endereço nos links.
 */

defined( 'ABSPATH' ) || exit;

const GILDA_ENDERECOS_META        = 'gilda_enderecos';
const GILDA_ENDERECOS_META_PADRAO = 'gilda_endereco_padrao';
const GILDA_ENDERECOS_MAX         = 10;
const GILDA_ENDERECOS_APELIDO_MAX = 40;

/**
 * Campos de um endereço (chave sem prefixo => rótulo para mensagens de erro).
 *
 * @return array<string,string>
 */
function gilda_enderecos_campos(): array {
	return array(
		'postcode'     => __( 'CEP', 'gilda' ),
		'address_1'    => __( 'Endereço', 'gilda' ),
		'number'       => __( 'Número', 'gilda' ),
		'address_2'    => __( 'Complemento', 'gilda' ),
		'neighborhood' => __( 'Bairro', 'gilda' ),
		'city'         => __( 'Cidade', 'gilda' ),
		'state'        => __( 'Estado', 'gilda' ),
		'phone'        => __( 'Telefone', 'gilda' ),
	);
}

/** Campos que podem ficar vazios. */
function gilda_enderecos_opcionais(): array {
	return array( 'address_2', 'phone' );
}

/**
 * Endereços salvos da cliente, na ordem em que foram criados.
 *
 * Quem já tinha endereço antes deste recurso ganha um endereço "Minha casa" com ele (o de entrega salvo
 * em Minha conta; senão, o do último pedido), na primeira leitura.
 *
 * @return array<string,array> id => endereço.
 */
function gilda_enderecos_get( int $user_id ): array {
	if ( $user_id <= 0 ) {
		return array();
	}
	$list = get_user_meta( $user_id, GILDA_ENDERECOS_META, true );
	if ( is_array( $list ) ) {
		return array_filter( $list, 'is_array' );
	}
	// Ainda sem lista (nem vazia): migra o endereço que a cliente já tinha.
	$migrado = gilda_enderecos_do_cliente( $user_id );
	$list    = array();
	if ( $migrado ) {
		$id          = gilda_enderecos_novo_id();
		$list[ $id ] = array_merge( array( 'id' => $id, 'apelido' => __( 'Minha casa', 'gilda' ) ), $migrado );
		update_user_meta( $user_id, GILDA_ENDERECOS_META_PADRAO, $id );
	}
	update_user_meta( $user_id, GILDA_ENDERECOS_META, $list );
	return $list;
}

/** Id do endereço padrão (o primeiro, se o salvo sumiu). */
function gilda_enderecos_padrao_id( int $user_id ): string {
	$list = gilda_enderecos_get( $user_id );
	$id   = (string) get_user_meta( $user_id, GILDA_ENDERECOS_META_PADRAO, true );
	if ( isset( $list[ $id ] ) ) {
		return $id;
	}
	return $list ? (string) array_key_first( $list ) : '';
}

/** Endereço padrão, ou null. */
function gilda_enderecos_padrao( int $user_id ): ?array {
	$list = gilda_enderecos_get( $user_id );
	$id   = gilda_enderecos_padrao_id( $user_id );
	return $list[ $id ] ?? null;
}

/**
 * Grava a lista e o padrão, e copia o padrão para o endereço do cliente no WooCommerce.
 *
 * @param array<string,array> $list Endereços.
 */
function gilda_enderecos_salvar_lista( int $user_id, array $list, string $padrao ): void {
	if ( ! isset( $list[ $padrao ] ) ) {
		$padrao = $list ? (string) array_key_first( $list ) : '';
	}
	update_user_meta( $user_id, GILDA_ENDERECOS_META, $list );
	update_user_meta( $user_id, GILDA_ENDERECOS_META_PADRAO, $padrao );
	if ( $padrao && class_exists( 'WC_Customer' ) ) {
		$customer = new WC_Customer( $user_id );
		gilda_enderecos_aplicar_no_cliente( $customer, $list[ $padrao ] );
		$customer->save();
	}
}

/**
 * Põe um endereço como endereço de entrega (shipping_*) e endereço de cobrança (billing_*, sem mexer no
 * telefone de contato) do cliente. Não salva: quem chama decide.
 */
function gilda_enderecos_aplicar_no_cliente( WC_Customer $customer, array $endereco ): void {
	foreach ( array( 'shipping', 'billing' ) as $tipo ) {
		$customer->{"set_{$tipo}_country"}( 'BR' );
		foreach ( array( 'postcode', 'address_1', 'address_2', 'city', 'state' ) as $campo ) {
			$customer->{"set_{$tipo}_{$campo}"}( (string) ( $endereco[ $campo ] ?? '' ) );
		}
		// Número e bairro são campos do plugin de checkout brasileiro: meta com o prefixo.
		$customer->update_meta_data( "{$tipo}_number", (string) ( $endereco['number'] ?? '' ) );
		$customer->update_meta_data( "{$tipo}_neighborhood", (string) ( $endereco['neighborhood'] ?? '' ) );
	}
	if ( ! empty( $endereco['phone'] ) ) {
		$customer->set_shipping_phone( (string) $endereco['phone'] );
	}
}

/**
 * Endereço que o cliente já tinha no WooCommerce (entrega; senão, cobrança), ou null.
 */
function gilda_enderecos_do_cliente( int $user_id ): ?array {
	foreach ( array( 'shipping', 'billing' ) as $tipo ) {
		if ( '' === (string) get_user_meta( $user_id, "{$tipo}_postcode", true ) || '' === (string) get_user_meta( $user_id, "{$tipo}_address_1", true ) ) {
			continue;
		}
		$endereco = array();
		foreach ( array_keys( gilda_enderecos_campos() ) as $campo ) {
			$endereco[ $campo ] = (string) get_user_meta( $user_id, "{$tipo}_{$campo}", true );
		}
		if ( '' === $endereco['phone'] ) {
			$endereco['phone'] = (string) get_user_meta( $user_id, 'billing_phone', true );
		}
		return $endereco;
	}
	return null;
}

function gilda_enderecos_novo_id(): string {
	return strtolower( wp_generate_password( 8, false, false ) );
}

/**
 * Limpa e valida um endereço vindo de formulário.
 *
 * @param array  $raw     Valores sem prefixo (postcode, address_1, …) e 'apelido'.
 * @param bool   $apelido Se o apelido é obrigatório.
 * @return array{0: array, 1: string[]} Endereço limpo e mensagens de erro.
 */
function gilda_enderecos_validar( array $raw, bool $apelido = true ): array {
	$erros    = array();
	$endereco = array(
		'apelido' => trim( sanitize_text_field( (string) ( $raw['apelido'] ?? '' ) ) ),
	);
	if ( function_exists( 'mb_substr' ) ) {
		$endereco['apelido'] = mb_substr( $endereco['apelido'], 0, GILDA_ENDERECOS_APELIDO_MAX );
	}
	if ( $apelido && '' === $endereco['apelido'] ) {
		$erros[] = __( 'Dê um apelido para o endereço, por exemplo "Minha casa".', 'gilda' );
	}
	foreach ( gilda_enderecos_campos() as $campo => $rotulo ) {
		$valor = trim( sanitize_text_field( (string) ( $raw[ $campo ] ?? '' ) ) );
		if ( '' === $valor && ! in_array( $campo, gilda_enderecos_opcionais(), true ) ) {
			/* translators: %s: nome do campo */
			$erros[] = sprintf( __( 'Preencha o campo %s.', 'gilda' ), $rotulo );
		}
		$endereco[ $campo ] = $valor;
	}
	if ( '' !== $endereco['postcode'] ) {
		if ( class_exists( 'WC_Validation' ) && ! WC_Validation::is_postcode( $endereco['postcode'], 'BR' ) ) {
			$erros[] = __( 'Confira o CEP: ele tem 8 números.', 'gilda' );
		} else {
			$endereco['postcode'] = wc_format_postcode( $endereco['postcode'], 'BR' );
		}
	}
	if ( '' !== $endereco['state'] ) {
		$endereco['state'] = strtoupper( $endereco['state'] );
		$estados           = function_exists( 'WC' ) ? (array) WC()->countries->get_states( 'BR' ) : array();
		if ( $estados && ! isset( $estados[ $endereco['state'] ] ) ) {
			$erros[] = __( 'Escolha um estado da lista.', 'gilda' );
		}
	}
	if ( '' !== $endereco['phone'] && class_exists( 'WC_Validation' ) && ! WC_Validation::is_phone( $endereco['phone'] ) ) {
		$erros[] = __( 'Confira o telefone.', 'gilda' );
	}
	return array( $endereco, $erros );
}

/** Mesmo lugar (CEP, número e complemento iguais)? */
function gilda_enderecos_mesmo_lugar( array $a, array $b ): bool {
	$norm = static fn( $v ) => strtolower( preg_replace( '/[^a-z0-9]/i', '', remove_accents( (string) $v ) ) );
	foreach ( array( 'postcode', 'number', 'address_2' ) as $campo ) {
		if ( $norm( $a[ $campo ] ?? '' ) !== $norm( $b[ $campo ] ?? '' ) ) {
			return false;
		}
	}
	return true;
}

/** Endereço em uma linha: "Rua X, 123, apto 4 · Bairro · Cidade/UF · CEP 00000-000". */
function gilda_enderecos_resumo( array $e ): string {
	$rua = trim( implode( ', ', array_filter( array( $e['address_1'] ?? '', $e['number'] ?? '', $e['address_2'] ?? '' ), 'strlen' ) ) );
	$cid = trim( implode( '/', array_filter( array( $e['city'] ?? '', $e['state'] ?? '' ), 'strlen' ) ) );
	$cep = ! empty( $e['postcode'] ) ? sprintf( /* translators: %s: CEP */ __( 'CEP %s', 'gilda' ), $e['postcode'] ) : '';
	return implode( ' · ', array_filter( array( $rua, $e['neighborhood'] ?? '', $cid, $cep ), 'strlen' ) );
}

/**
 * O plugin de campos brasileiros (woo-better-shipping-calculator-for-brazil) põe nos campos "Número" e
 * "Bairro", por JS (no DOMContentLoaded), os valores salvos no perfil (billing_* e shipping_*). Nas nossas
 * telas o campo mostra outro endereço: troca os dados que esse JS usa pelos que a página já trouxe.
 * O script vai no rodapé, que roda antes do DOMContentLoaded.
 *
 * @param string $numero Número que o campo deve mostrar ('' = o plugin não mexe).
 * @param string $bairro Bairro que o campo deve mostrar ('' = o plugin não mexe).
 */
function gilda_enderecos_valores_do_plugin( string $numero, string $bairro ): void {
	add_action(
		'wp_footer',
		static function () use ( $numero, $bairro ) {
			$n = wp_json_encode( $numero );
			$b = wp_json_encode( $bairro );
			echo '<script>(function(){'
				. 'var n=window.wc_better_checkout_shortcode_number_vars;if(n){n.billing_number=' . $n . ';n.shipping_number=' . $n . ';}' // phpcs:ignore WordPress.Security.EscapeOutput -- JSON
				. 'var b=window.WooBetterNeighborhoodData;if(b){b.billing_neighborhood=' . $b . ';b.shipping_neighborhood=' . $b . ';}' // phpcs:ignore WordPress.Security.EscapeOutput -- JSON
				. '})();</script>' . "
";
		},
		1
	);
}
