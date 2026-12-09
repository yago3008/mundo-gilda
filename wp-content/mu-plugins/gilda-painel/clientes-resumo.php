<?php
/**
 * Cartões do topo de Pedidos → Clientes (Análises do WooCommerce), com nomes que as donas entendem:
 * - "Gasto vitalício médio" vira "Gasto médio" (média do que cada cliente já gastou, desde sempre);
 * - "Valor médio por pedido" vira "Gasto médio neste mês": o número também muda e passa a ser o total
 *   vendido no mês corrente (descontados os reembolsos) dividido pelas clientes que compraram no mês.
 *
 * O número sai da mesma tabela das Análises (wc_order_stats) e respeita os status que o WooCommerce
 * deixa fora dos relatórios (pendente, com falha, cancelado).
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

/** Gasto médio por cliente no mês corrente (fuso do site). */
function gilda_clientes_gasto_medio_mes(): float {
	global $wpdb;
	$table = $wpdb->prefix . 'wc_order_stats';
	$start = wp_date( 'Y-m-01 00:00:00' );

	$excluded = (array) get_option( 'woocommerce_excluded_report_order_statuses', array( 'pending', 'failed', 'cancelled' ) );
	$excluded = array_map( static fn( $status ) => 'wc-' . sanitize_key( $status ), array_merge( $excluded, array( 'trash', 'checkout-draft', 'auto-draft' ) ) );
	$in       = implode( ',', array_fill( 0, count( $excluded ), '%s' ) );

	// Pedidos do mês (e os reembolsos deles, que entram negativos no net_total).
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$total = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(net_total),0) FROM {$table} WHERE date_created >= %s AND status NOT IN ({$in})", array_merge( array( $start ), $excluded ) ) );
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT customer_id) FROM {$table} WHERE parent_id = 0 AND customer_id > 0 AND date_created >= %s AND status NOT IN ({$in})", array_merge( array( $start ), $excluded ) ) );
	// phpcs:enable

	return $count > 0 ? round( max( 0, $total ) / $count, 2 ) : 0.0;
}

/* Troca o número do quarto cartão na resposta que a tela usa. */
add_filter(
	'rest_post_dispatch',
	static function ( $response, $server, $request ) {
		if ( ! $response instanceof WP_REST_Response || '/wc-analytics/reports/customers/stats' !== $request->get_route() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) && isset( $data['totals'] ) ) {
			// O WooCommerce às vezes devolve os totais como objeto.
			$totals                        = (array) $data['totals'];
			$totals['avg_avg_order_value'] = gilda_clientes_gasto_medio_mes();
			$data['totals']                = $totals;
			$response->set_data( $data );
		}
		return $response;
	},
	10,
	3
);

/* Troca os nomes dos cartões só na tela de Clientes (a mesma frase aparece em outros relatórios). */
add_action(
	'admin_enqueue_scripts',
	static function () {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'wc-admin' !== $page ) {
			return;
		}
		$labels = array(
			'Gasto vitalício médio'  => 'Gasto médio',
			'Average lifetime spend' => 'Gasto médio',
			'Valor médio por pedido' => 'Gasto médio neste mês',
			'Average order value'    => 'Gasto médio neste mês',
		);
		$script = 'window.addEventListener("DOMContentLoaded",function(){var map=' . wp_json_encode( $labels ) . ';'
			. 'function onCustomers(){return new URLSearchParams(location.search).get("path")==="/customers";}'
			. 'function fix(){if(!onCustomers())return;document.querySelectorAll(".woocommerce-table__summary-label,.woocommerce-summary__item-label").forEach(function(el){var t=el.textContent.trim();if(map[t]&&map[t]!==t)el.textContent=map[t];});}'
			. 'new MutationObserver(fix).observe(document.body,{childList:true,subtree:true,characterData:true});fix();});';
		wp_register_script( 'gilda-clientes-resumo', false, array(), '1', true );
		wp_enqueue_script( 'gilda-clientes-resumo' );
		wp_add_inline_script( 'gilda-clientes-resumo', $script );
	}
);
