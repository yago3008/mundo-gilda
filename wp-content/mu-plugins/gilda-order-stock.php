<?php
/**
 * Plugin Name: GILDA; Estoque nos pedidos
 * Description: Pedido marcado como "Reembolsado" devolve as peças ao estoque, e pedido da SumUp aguardando Pix não é cancelado sozinho antes de a cobrança vencer (ou de 24 h, quando a SumUp não informa a validade).
 *
 * Como o WooCommerce mexe no estoque (conferido no 8080):
 * - baixa quando o pedido é pago (Processando), concluído ou fica Em espera;
 * - devolve quando é cancelado, volta para Aguardando pagamento ou falha depois de ter baixado;
 * - NÃO devolvia ao marcar "Reembolsado": só o botão de reembolso do pedido, com "Devolver ao estoque" marcado.
 *   Com a SumUp o estorno é feito no painel dela e as donas marcam o pedido como Reembolsado, então as peças
 *   ficavam fora do estoque. Agora voltam. O WooCommerce anota quanto de cada item já voltou, então um
 *   reembolso feito pelo botão (com "Devolver ao estoque") não devolve duas vezes.
 *   Se a peça NÃO voltou (ex.: extravio nos Correios), ajustar o estoque da peça à mão depois.
 *
 * Pix da SumUp: o WooCommerce cancela pedidos não pagos depois do tempo de "manter estoque" (60 min). Se a
 * cliente pagasse o Pix depois disso, o plugin da SumUp ignoraria o aviso (pedido cancelado) e o pedido
 * ficaria cancelado com o dinheiro recebido. Enquanto a cobrança da SumUp (valid_until) ainda vale, o pedido
 * não é cancelado; sem validade informada, espera 24 h desde a criação. Depois, segue a regra normal.
 *
 * Reserva da própria cliente: ao finalizar a compra, o WooCommerce reserva as peças por 60 min ("manter
 * estoque"). Quando a cliente vai para a página da SumUp e volta sem pagar, o WooCommerce cria um pedido novo
 * e o pedido anterior DELA continuava reservando a peça: com 1 unidade, o checkout dizia "não há estoque" por
 * até 1 h, enquanto a página do produto mostrava a peça disponível (dez/2026, pedidos #191 a #194). Agora as
 * reservas de pedidos não pagos da mesma cliente (mesma sessão do navegador ou mesma conta logada) não
 * bloqueiam ela mesma. Reservas de outras clientes continuam valendo. Recurso do próprio WooCommerce 11.3,
 * que vem desligado (risco aceito: se a cliente pagar os dois pedidos, vende uma peça a mais).
 */

defined( 'ABSPATH' ) || exit;

// 0 = a reserva antiga da própria cliente deixa de contar na hora (filtro gilda_own_stock_hold_minutes).
add_filter(
	'woocommerce_own_stock_hold_exclusion_threshold_minutes',
	static fn() => max( 0, (int) apply_filters( 'gilda_own_stock_hold_minutes', 0 ) )
);

// Reembolsado devolve ao estoque o que ainda não voltou (wc_maybe_increase_stock_levels só age se o pedido
// tinha baixado o estoque, e só devolve o que sobrou em _reduced_stock de cada item).
add_action( 'woocommerce_order_status_refunded', 'wc_maybe_increase_stock_levels' );

add_filter(
	'woocommerce_cancel_unpaid_order',
	static function ( $cancel, $order ) {
		if ( ! $cancel || ! $order instanceof WC_Order || 'sumup' !== $order->get_payment_method() ) {
			return $cancel;
		}
		// A cobrança da SumUp nem sempre traz a validade (o Pix de teste de 12/2026 veio sem valid_until). Sem ela,
		// o pedido espera 24 h (filtro gilda_sumup_unpaid_hours) antes de ser cancelado. Aguardando pagamento não
		// baixa o estoque, então esperar não prende peça nenhuma.
		$checkout = $order->get_meta( '_sumup_checkout_data' );
		$until    = is_array( $checkout ) && is_string( $checkout['valid_until'] ?? null ) ? strtotime( $checkout['valid_until'] ) : false;
		if ( false === $until && $order->get_date_created() ) {
			$until = $order->get_date_created()->getTimestamp() + (int) apply_filters( 'gilda_sumup_unpaid_hours', 24 ) * HOUR_IN_SECONDS;
		}
		return ( false !== $until && $until > time() ) ? false : $cancel;
	},
	10,
	2
);
