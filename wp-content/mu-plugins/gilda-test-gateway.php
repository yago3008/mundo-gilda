<?php
/**
 * Plugin Name: GILDA; Pagamento de teste só para os testes automáticos
 * Description: O "Pagamento de teste (ambiente local)" (gateway cheque, ligado só fora de produção pelo setup-store.php) não aparece no checkout para quem visita; só para os testes ponta a ponta, que mandam o cookie gilda_e2e=1 (tests/e2e/global-setup.ts).
 *
 * Por quê: no ambiente de demonstração (8080 e o link do ngrok) o checkout mostrava "Pagamento de teste" ao lado da
 * SumUp. Os testes automáticos continuam fechando pedidos sem dinheiro de verdade por ele. Em produção o método
 * nem existe.
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'woocommerce_available_payment_gateways',
	static function ( $gateways ) {
		if ( ! isset( $gateways['cheque'] ) ) {
			return $gateways;
		}
		$e2e = isset( $_COOKIE['gilda_e2e'] ) && '1' === $_COOKIE['gilda_e2e']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $e2e ) {
			unset( $gateways['cheque'] );
		}
		return $gateways;
	},
	20
);
