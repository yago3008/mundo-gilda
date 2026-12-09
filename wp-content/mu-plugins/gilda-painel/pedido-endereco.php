<?php
/**
 * Um endereço só no pedido: o de entrega.
 *
 * A loja não usa endereço de cobrança (o pagamento é pela SumUp, e no checkout ele é o mesmo da entrega,
 * a não ser que a cliente marque outro lugar para entregar). Na tela do pedido:
 * - a coluna "Cobrança" vira "Cliente": nome, CPF, e-mail, telefone e pagamento, sem endereço;
 * - "Entrega" fica com o endereço (e sem repetir o telefone, que já está em "Cliente");
 * - na lista de pedidos sai a coluna "Cobrança" (fica "Enviar para").
 * O endereço de cobrança continua gravado no pedido; só deixa de aparecer.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

// Lista de pedidos (tabela nova e antiga): sem a coluna de cobrança.
foreach ( array( 'manage_woocommerce_page_wc-orders_columns', 'manage_edit-shop_order_columns' ) as $gilda_hook ) {
	add_filter(
		$gilda_hook,
		static function ( $columns ) {
			unset( $columns['billing_address'] );
			return $columns;
		},
		20
	);
}

add_action(
	'admin_footer',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		$billing = '#order_data .order_data_column_billing';
		$hide    = array( "$billing > .address", "$billing > h3 .load_customer_billing", '#order_data .order_data_column_shipping .billing-same-as-shipping', '#order_data .order_data_column_shipping > h3 + .woo-better-calc-address' );
		foreach ( array( 'company', 'address_1', 'number', 'address_2', 'neighborhood', 'city', 'postcode', 'country', 'state' ) as $field ) {
			$hide[] = "$billing ._billing_{$field}_field";
		}
		?>
		<style>
			<?php echo implode( ', ', $hide ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- seletores fixos ?> { display: none !important; }
			#order_data .order_data_column_billing > .clear + h3 { display: none !important; }
			#order_data .order_data_column_shipping > .clear + h3 { display: none !important; }
			#order_data .order_data_column_billing .woo-better-calc-address { overflow-wrap: anywhere; }
			#order_data .order_data_column_billing > .edit_address[style*="block"] ~ .woo-better-calc-address { display: none !important; }
		</style>
		<script>
		( function () {
			function title( selector, text ) {
				var h3 = document.querySelector( selector );
				var node = h3 && Array.prototype.find.call( h3.childNodes, function ( n ) { return 3 === n.nodeType && n.textContent.trim(); } );
				if ( node ) { node.textContent = text + ' '; }
			}
			title( '#order_data .order_data_column_billing > h3', 'Cliente' );
		} )();
		</script>
		<?php
	},
	30
);
