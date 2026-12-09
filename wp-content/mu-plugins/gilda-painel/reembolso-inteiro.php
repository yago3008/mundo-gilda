<?php
/**
 * Reembolso do pedido inteiro com um clique.
 *
 * Na área "Reembolso" do pedido, a linha "Pedido inteiro" preenche tudo o que ainda pode ser reembolsado: a
 * quantidade de cada peça (o WooCommerce calcula o valor e, com "Repor os itens", devolve ao estoque), o frete e
 * as taxas. Só preenche: o dinheiro só volta quando a dona clica em "Reembolsar ... por SumUp" ou
 * "manualmente", como antes. Se já houve reembolso parcial, preenche só o que falta.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

// Quanto ainda pode ser reembolsado (o WooCommerce redesenha esta área depois de cada mudança nas peças).
add_action(
	'woocommerce_order_item_add_action_buttons',
	static function ( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$available = max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );
		printf(
			'<span class="gilda-refund-all-data" hidden data-available="%s" data-label="%s"></span>',
			esc_attr( wc_format_localized_price( wc_format_decimal( $available, wc_get_price_decimals() ) ) ),
			esc_attr( wp_strip_all_tags( wc_price( $available, array( 'currency' => $order->get_currency() ) ) ) )
		);
	}
);

add_action(
	'admin_footer',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		?>
		<style>
			.gilda-refund-all-row td { padding-bottom: 10px !important; }
			.gilda-refund-all-row .button { font-weight: 600; }
			.gilda-refund-all-row small { display: block; margin-top: 6px; color: #676767; font-size: 13px; line-height: 1.4; }
		</style>
		<script>
		( function ( $ ) {
			if ( ! $ || ! window.accounting || ! window.woocommerce_admin_meta_boxes ) { return; }
			var dec = woocommerce_admin_meta_boxes.mon_decimal_point || ',';
			var places = parseInt( woocommerce_admin_meta_boxes.currency_format_num_decimals, 10 ) || 2;
			function num( v ) { return accounting.unformat( String( v || '' ), dec ) || 0; }
			function fmt( n ) { return accounting.formatNumber( n, places, '', dec ); }

			// Linha "Pedido inteiro" acima de "Total reembolsado".
			function addRow() {
				var $box = $( '#woocommerce-order-items' ), $data = $box.find( '.gilda-refund-all-data' );
				var $amountRow = $box.find( '.wc-order-refund-items #refund_amount' ).closest( 'tr' );
				if ( ! $data.length || ! $amountRow.length || $box.find( '.gilda-refund-all-row' ).length || num( $data.data( 'available' ) ) <= 0 ) { return; }
				$( '<tr class="gilda-refund-all-row"><td class="label">Pedido inteiro:</td><td class="total"></td></tr>' )
					.find( 'td.total' ).append(
						$( '<button type="button" class="button gilda-refund-all"></button>' ).text( 'Preencher tudo · ' + $data.data( 'label' ) ),
						$( '<small>Peças, frete e taxas. Depois escolha como reembolsar.</small>' )
					).end()
					.insertBefore( $amountRow );
			}

			function fillAll() {
				var $box = $( '#woocommerce-order-items' );
				var available = num( $box.find( '.gilda-refund-all-data' ).data( 'available' ) );
				$box.find( 'tbody#order_line_items tr.item' ).each( function () {
					var $row = $( this ), $qty = $row.find( 'input.refund_order_item_qty' );
					if ( ! $qty.length ) { return; }
					var refunded = Math.abs( parseFloat( $row.find( 'td.quantity .refunded' ).text().replace( /[^\d.,-]/g, '' ).replace( ',', '.' ) ) || 0 );
					var left = Math.max( 0, ( parseFloat( $qty.attr( 'max' ) ) || 0 ) - refunded );
					$qty.val( left || '' ).trigger( 'change' );
				} );
				// Frete e taxas: valor da linha menos o que já foi reembolsado dela.
				$box.find( 'tbody#order_shipping_line_items tr.shipping, tbody#order_fee_line_items tr.fee' ).each( function () {
					var $row = $( this ), $input = $row.find( 'input.refund_line_total' );
					if ( ! $input.length ) { return; }
					var total = num( $row.find( 'td.line_cost input.line_total' ).val() );
					var refunded = Math.abs( num( $row.find( 'td.line_cost .refunded' ).text() ) );
					var left = Math.max( 0, total - refunded );
					$input.val( left ? fmt( left ) : '' ).trigger( 'change' );
				} );
				// Nunca passa do disponível (arredondamentos ou reembolso feito só por valor).
				var $amount = $box.find( '#refund_amount' );
				if ( num( $amount.val() ) > available || num( $amount.val() ) <= 0 ) {
					$amount.val( fmt( available ) ).trigger( 'change' );
				}
			}

			$( document.body )
				.on( 'click', '#woocommerce-order-items button.refund-items', function () { setTimeout( addRow, 0 ); } )
				.on( 'click', '#woocommerce-order-items .gilda-refund-all', function ( e ) { e.preventDefault(); fillAll(); } );
			$( addRow );
		} )( window.jQuery );
		</script>
		<?php
	},
	30
);
