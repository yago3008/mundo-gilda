<?php
/**
 * A cliente nunca cancela um pedido direto: todo cancelamento passa pela fila das donas.
 *
 * Por quê: o WooCommerce mostra o botão "Cancelar" em pedido "Pagamento pendente". No cartão da SumUp o pedido
 * fica pendente até a confirmação chegar (o aviso da SumUp entra numa fila e é processado ~1 minuto depois, ou
 * mais, se o site tiver pouco acesso). Nesse intervalo a cliente já pagou, mas o botão aparecia; cancelar levava o
 * pedido direto para Cancelado, a SumUp ignorava o pagamento que chegava depois (ela não mexe em pedido
 * cancelado) e o dinheiro ficava retido sem nada na fila, só dava para estornar na mão.
 *
 * Agora:
 * - o botão "Cancelar" do WooCommerce não existe para a cliente (nem a URL ?cancel_order funciona);
 * - em Minha conta, o pedido da SumUp ainda pendente é conferido na SumUp antes de a página abrir: se já foi pago,
 *   vira Processando e aparece "Pedir cancelamento" (que abre a solicitação na fila);
 * - enquanto a SumUp não confirma, a cliente vê que o pagamento está em confirmação;
 * - antes de o WooCommerce cancelar sozinho um pedido não pago (fim da reserva de estoque), confere na SumUp:
 *   pago, não cancela.
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

// Sem cancelamento direto pela cliente (lista de pedidos, tela do pedido e a URL de cancelar).
add_filter( 'woocommerce_valid_order_statuses_for_cancel', '__return_empty_array', 99 );

/** Pedido da SumUp esperando a confirmação do pagamento? */
function gilda_sol_sumup_pendente( WC_Order $order ): bool {
	if ( 'sumup' !== $order->get_payment_method() || ! $order->has_status( array( 'pending', 'on-hold' ) ) ) {
		return false;
	}
	$data = $order->get_meta( '_sumup_checkout_data' );
	return is_array( $data ) && ! empty( $data['id'] );
}

/**
 * Pergunta à SumUp como está o pagamento do pedido pendente e atualiza o pedido (pelo mesmo caminho do aviso da
 * SumUp: pago vira Processando, recusado vira Falhou). Devolve o pedido relido.
 *
 * @param bool $force Ignora o intervalo mínimo entre consultas (a cada 30 s por pedido).
 */
function gilda_sol_sincronizar_pagamento( WC_Order $order, bool $force = false ): WC_Order {
	if ( ! gilda_sol_sumup_pendente( $order ) || ! function_exists( 'WC' ) ) {
		return $order;
	}
	$key = 'gilda_sol_sync_' . $order->get_id();
	if ( ! $force && get_transient( $key ) ) {
		return $order;
	}
	set_transient( $key, 1, 30 );

	$gateway = WC()->payment_gateways()->payment_gateways()['sumup'] ?? null;
	if ( ! $gateway || ! method_exists( $gateway, 'handle_webhook_order_with_retry' ) ) {
		return $order;
	}
	try {
		// Tentativa "99": processa agora e não agenda novas tentativas (o aviso da própria SumUp já tem as dele).
		$gateway->handle_webhook_order_with_retry(
			array(
				'id'         => (string) $order->get_meta( '_sumup_checkout_data' )['id'],
				'event_type' => 'CHECKOUT_STATUS_CHANGED',
			),
			99
		);
	} catch ( Throwable $e ) {
		return $order;
	}
	return wc_get_order( $order->get_id() ) ?: $order;
}

// Minha conta (lista de pedidos e tela do pedido): confere na SumUp os pedidos pendentes antes de mostrar.
add_action(
	'template_redirect',
	static function () {
		if ( ! is_user_logged_in() || ! function_exists( 'is_wc_endpoint_url' ) ) {
			return;
		}
		if ( is_wc_endpoint_url( 'view-order' ) ) {
			$order = wc_get_order( absint( get_query_var( 'view-order' ) ) );
			if ( $order && (int) $order->get_customer_id() === get_current_user_id() ) {
				gilda_sol_sincronizar_pagamento( $order );
			}
			return;
		}
		if ( is_wc_endpoint_url( 'orders' ) ) {
			$orders = wc_get_orders(
				array(
					'customer_id'    => get_current_user_id(),
					'status'         => array( 'pending', 'on-hold' ),
					'payment_method' => 'sumup',
					'date_created'   => '>' . ( time() - 3 * DAY_IN_SECONDS ),
					'limit'          => 5,
				)
			);
			foreach ( $orders as $order ) {
				gilda_sol_sincronizar_pagamento( $order );
			}
		}
	},
	5
);

// Tela do pedido: pagamento ainda em confirmação na SumUp.
add_action(
	'woocommerce_view_order',
	static function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || (int) $order->get_customer_id() !== get_current_user_id() || ! gilda_sol_sumup_pendente( $order ) ) {
			return;
		}
		?>
		<section class="gilda-sol gilda-sol--pagamento" id="gilda-solicitar" aria-labelledby="gilda-sol-pag-title">
			<h2 class="gilda-sol__title" id="gilda-sol-pag-title"><?php esc_html_e( 'Pagamento em confirmação', 'gilda' ); ?></h2>
			<p><?php esc_html_e( 'A SumUp ainda está confirmando o pagamento deste pedido. Se você já pagou, em alguns minutos ele passa para "Processando" e, se quiser, você pode pedir o cancelamento por aqui. Se o pagamento não for concluído, o pedido é cancelado sozinho, sem cobrança.', 'gilda' ); ?></p>
		</section>
		<?php
	},
	4
);

// Antes de o WooCommerce cancelar um pedido não pago (fim da reserva de estoque): pago na SumUp, não cancela.
add_filter(
	'woocommerce_cancel_unpaid_order',
	static function ( $cancel, $order ) {
		if ( ! $cancel || ! $order instanceof WC_Order || ! gilda_sol_sumup_pendente( $order ) ) {
			return $cancel;
		}
		$order = gilda_sol_sincronizar_pagamento( $order, true );
		return ! $order->is_paid();
	},
	10,
	2
);
