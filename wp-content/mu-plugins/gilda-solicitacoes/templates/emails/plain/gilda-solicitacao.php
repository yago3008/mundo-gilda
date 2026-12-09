<?php
/**
 * E-mails do cancelamento e da devolução (texto puro). Mesmo conteúdo do modelo HTML.
 *
 * @var WC_Order|null $order
 * @var array         $sol
 * @var array         $itens
 * @var string        $instrucoes
 * @var string        $painel_url
 * @var string        $pedido_url
 * @var string        $email_heading
 * @var string        $additional_content
 * @var WC_Email      $email
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

$gilda_num  = $order ? $order->get_order_number() : '';
$gilda_name = $order ? trim( $order->get_billing_first_name() ) : '';
$gilda_dev  = 'devolucao' === ( $sol['tipo'] ?? '' );
$gilda_hi   = $gilda_name ? 'Oi, ' . $gilda_name . '!' : 'Oi!';
$gilda_list = '';
foreach ( $itens as $gilda_item ) {
	$gilda_list .= '- ' . $gilda_item['name'] . ' × ' . (int) $gilda_item['qty'] . ( '' !== $gilda_item['meta'] ? ' (' . $gilda_item['meta'] . ')' : '' ) . "\n";
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

switch ( $email->id ) {
	case 'gilda_sol_loja':
		echo esc_html( sprintf( $gilda_dev ? '%1$s pediu a devolução do pedido #%2$s (direito de arrependimento).' : '%1$s pediu o cancelamento do pedido #%2$s, que ainda não foi enviado.', $order ? trim( $order->get_formatted_billing_full_name() ) : 'A cliente', $gilda_num ) ) . "\n\n";
		if ( '' !== (string) ( $sol['motivo'] ?? '' ) ) {
			echo 'Motivo: ' . esc_html( $sol['motivo'] ) . "\n\n";
		}
		echo $gilda_list ? "Peças:\n" . esc_html( $gilda_list ) . "\n" : '';
		echo 'Responder no painel: ' . esc_url_raw( $painel_url ) . "\n\n";
		break;
	case 'gilda_sol_cancelamento':
		echo esc_html( $gilda_hi ) . "\n\n" . esc_html( sprintf( 'Recebemos seu pedido para cancelar o pedido #%s.', $gilda_num ) ) . "\n\n";
		echo "Se ele ainda não saiu do ateliê, a gente cancela e devolve o valor pela mesma forma de pagamento. Você recebe outro e-mail com a resposta.\n\n";
		break;
	case 'gilda_sol_devolucao':
		echo esc_html( $gilda_hi ) . "\n\n" . esc_html( sprintf( 'Recebemos seu pedido de devolução do pedido #%s.', $gilda_num ) ) . "\n\n";
		echo $gilda_list ? "Peças para devolver:\n" . esc_html( $gilda_list ) . "\n" : '';
		if ( '' !== (string) ( $sol['codigo'] ?? '' ) ) {
			echo 'Código de postagem dos Correios: ' . esc_html( $sol['codigo'] ) . "\nLeve o pacote e este código a uma agência dos Correios. Você não paga nada.\n\n";
		}
		echo "COMO ENVIAR\n\n" . esc_html( $instrucoes ) . "\n\n";
		echo 'Ver o pedido: ' . esc_url_raw( $pedido_url ) . "\n\n";
		break;
	case 'gilda_sol_recusada':
		echo esc_html( $gilda_hi ) . "\n\n" . esc_html( sprintf( $gilda_dev ? 'Não conseguimos seguir com a devolução do pedido #%s.' : 'Não conseguimos cancelar o pedido #%s.', $gilda_num ) ) . "\n\n";
		if ( '' !== (string) ( $sol['resposta'] ?? '' ) ) {
			echo esc_html( $sol['resposta'] ) . "\n\n";
		}
		break;
}

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
