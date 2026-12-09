<?php
/**
 * Plugin Name: GILDA; Checkout com os dados da conta
 * Description: Cliente logada chega ao checkout com nome, sobrenome, CPF e telefone já preenchidos a partir da conta (o endereço vem dos endereços salvos, gilda-enderecos.php).
 *
 * Por que faltava: "Detalhes da conta" grava o nome em first_name/last_name e o cadastro grava o CPF à parte,
 * mas o checkout lê billing_first_name, billing_last_name e billing_document. Quem nunca comprou (ou mudou
 * o nome depois) via os campos vazios. Aqui o checkout cai nos dados da conta quando o de compra está vazio.
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'woocommerce_checkout_get_value',
	static function ( $value, $input ) {
		if ( null !== $value || ! is_user_logged_in() ) {
			return $value;
		}
		$user_id = get_current_user_id();
		$atual   = (string) get_user_meta( $user_id, (string) $input, true );
		if ( '' !== $atual ) {
			return $value; // o WooCommerce usa o que já está no perfil de compra
		}
		$user = wp_get_current_user();
		switch ( $input ) {
			case 'billing_first_name':
				return '' !== $user->first_name ? $user->first_name : $value;
			case 'billing_last_name':
				return '' !== $user->last_name ? $user->last_name : $value;
			case 'billing_document':
				$cpf = function_exists( 'gilda_cpf_do_usuario' ) ? gilda_cpf_do_usuario( $user_id ) : '';
				return '' !== $cpf ? $cpf : $value;
			case 'billing_phone':
				$tel = (string) get_user_meta( $user_id, 'shipping_phone', true );
				return '' !== $tel ? $tel : $value;
		}
		return $value;
	},
	20,
	2
);
