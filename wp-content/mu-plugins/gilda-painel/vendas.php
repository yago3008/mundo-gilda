<?php
/**
 * Aviso de venda no painel: com o painel aberto (qualquer tela), uma venda nova aparece na hora num aviso
 * no canto ("nova venda; Pedido nº 470 · R$ 574,80"), com o número de "Pedidos" no menu atualizado, o
 * título da aba piscando e um toque curto. Também avisa quando um pedido que esperava pagamento é pago.
 *
 * - Usa o Heartbeat do WordPress (o painel já fala com o servidor de tempos em tempos): a cada 30 s,
 *   inclusive com a aba em segundo plano.
 * - "Venda" = pedido que entrou em processando / aguardando / concluído (o carrinho abandonado e o pedido
 *   não pago não contam). A hora em que entrou fica em _gilda_sale_at, para que um pagamento que demora a
 *   cair (Pix, boleto) não passe batido.
 * - Só para quem pode ver pedidos (donas e administradores).
 *
 * @package gilda
 */

defined( 'ABSPATH' ) || exit;

/** Situações que contam como venda. */
function gilda_sales_statuses(): array {
	return array( 'processing', 'on-hold', 'completed' );
}

/** Total do pedido em texto simples ("R$ 289,00", com espaço comum: o wc_price usa &nbsp;). Usado também em gilda-emails.php. */
function gilda_plain_price( WC_Order $order ): string {
	$text = html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
	return trim( str_replace( "\u{00A0}", ' ', $text ) );
}

/** Quem vê o aviso. */
function gilda_sales_can_see(): bool {
	return current_user_can( 'edit_shop_orders' );
}

// Hora em que o pedido virou venda (a primeira vez que entrou numa das situações acima).
add_action(
	'woocommerce_order_status_changed',
	static function ( $order_id, $from, $to, $order ) {
		if ( ! in_array( $to, gilda_sales_statuses(), true ) || ! $order instanceof WC_Order || $order->get_meta( '_gilda_sale_at' ) ) {
			return;
		}
		$order->update_meta_data( '_gilda_sale_at', time() );
		$order->save_meta_data();
	},
	10,
	4
);

/**
 * Vendas e pagamentos depois de $since (timestamp), mais antigos primeiro.
 *
 * @return array<int,array<string,mixed>>
 */
function gilda_sales_since( int $since ): array {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}
	$base   = array(
		'type'    => 'shop_order',
		'status'  => array_map( static fn( $s ) => 'wc-' . $s, gilda_sales_statuses() ),
		'limit'   => 10,
		'orderby' => 'date',
		'order'   => 'ASC',
	);
	$orders = array();
	$new    = wc_get_orders(
		$base + array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_gilda_sale_at',
					'value'   => $since,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	foreach ( $new as $order ) {
		$orders[ $order->get_id() ] = array( $order, 'new' );
	}
	foreach ( wc_get_orders( $base + array( 'date_paid' => '>' . $since ) ) as $order ) {
		if ( ! isset( $orders[ $order->get_id() ] ) ) {
			$orders[ $order->get_id() ] = array( $order, 'paid' );
		}
	}

	$out = array();
	foreach ( $orders as $id => list( $order, $event ) ) {
		$paid  = $order->is_paid();
		$count = (int) $order->get_item_count();
		$name  = trim( (string) $order->get_billing_first_name() );
		if ( 'new' === $event ) {
			$title = $paid ? 'nova venda' : 'novo pedido';
		} else {
			$title = 'pagamento confirmado';
		}
		$status = $paid ? 'pago' : ( $order->has_status( 'on-hold' ) ? 'aguardando pagamento' : mb_strtolower( wc_get_order_status_name( $order->get_status() ) ) );
		$out[]  = array(
			'key'    => $id . '-' . ( $paid ? 'paid' : 'new' ),
			'id'     => $id,
			'title'  => $title,
			'line'   => sprintf( 'Pedido nº %s · %s', $order->get_order_number(), gilda_plain_price( $order ) ),
			'detail' => implode( ' · ', array_filter( array( $name, $count ? sprintf( _n( '%d peça', '%d peças', $count, 'gilda' ), $count ) : '', $status ) ) ),
			'paid'   => $paid,
			'url'    => $order->get_edit_order_url(),
		);
	}
	return $out;
}

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( ! gilda_sales_can_see() ) {
			return;
		}
		wp_enqueue_style( 'gilda-vendas', GILDA_PAINEL_URL . 'assets/vendas.css', array(), gilda_painel_ver( 'assets/vendas.css' ) );
		wp_enqueue_script( 'gilda-vendas', GILDA_PAINEL_URL . 'assets/vendas.js', array( 'jquery', 'heartbeat' ), gilda_painel_ver( 'assets/vendas.js' ), true );
		wp_add_inline_script( 'gilda-vendas', 'window.gildaVendas = ' . wp_json_encode( array( 'since' => time() ) ) . ';', 'before' );
	}
);

// A cada 30 s, e sem parar quando a aba fica em segundo plano (o aviso não pode esperar a dona voltar).
add_filter(
	'heartbeat_settings',
	static function ( $settings ) {
		if ( is_admin() && gilda_sales_can_see() ) {
			$settings['interval']   = 30;
			$settings['suspension'] = 'disable';
		}
		return $settings;
	}
);

add_filter(
	'heartbeat_received',
	static function ( $response, $data ) {
		if ( empty( $data['gilda_sales'] ) || ! is_array( $data['gilda_sales'] ) || ! gilda_sales_can_see() ) {
			return $response;
		}
		$now   = time();
		$since = absint( $data['gilda_sales']['since'] ?? 0 );
		$since = $since ? max( $since, $now - DAY_IN_SECONDS ) : $now;

		$response['gilda_sales'] = array(
			'now'     => $now,
			'orders'  => $since < $now ? gilda_sales_since( $since ) : array(),
			'to_ship' => function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'processing' ) : 0,
		);
		return $response;
	},
	10,
	2
);
