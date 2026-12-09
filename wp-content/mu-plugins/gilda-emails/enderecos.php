<?php
/**
 * Endereços nos e-mails (modelo próprio no lugar de emails/email-addresses.php do WooCommerce).
 *
 * Um cartão só: onde o pedido vai ser entregue, com telefone e e-mail embaixo. Sem "Endereço de
 * cobrança": a loja não cobra por endereço (o pagamento é pela SumUp) e ele repetia o de entrega.
 * Pedido sem endereço de entrega: o cartão mostra só o contato.
 *
 * @package gilda-emails
 * @var WC_Order $order
 * @var bool     $sent_to_admin
 */

defined( 'ABSPATH' ) || exit;

$gilda_shipping = $order->needs_shipping_address() ? $order->get_formatted_shipping_address() : '';
$gilda_phone    = $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();
$gilda_name     = trim( $order->get_formatted_billing_full_name() );
?>
<table id="addresses" cellspacing="0" cellpadding="0" style="width: 100%; vertical-align: top; padding: 0;" border="0" role="presentation">
	<tr>
		<td class="font-family text-align-left" style="border: 0; padding: 0;" valign="top">
			<b class="address-title"><?php echo esc_html( $gilda_shipping ? 'Endereço de entrega' : 'Contato' ); ?></b>
			<address class="address">
				<?php
				if ( $gilda_shipping ) {
					echo wp_kses_post( $gilda_shipping );
					do_action( 'woocommerce_email_customer_address_section', 'shipping', $order, $sent_to_admin, false );
				} elseif ( $gilda_name ) {
					echo esc_html( $gilda_name );
				}
				?>
				<?php if ( $gilda_phone || $order->get_billing_email() ) : ?>
					<div class="gilda-address-contact">
						<?php echo esc_html( implode( ' · ', array_filter( array( $gilda_phone, $order->get_billing_email() ) ) ) ); ?>
					</div>
				<?php endif; ?>
			</address>
		</td>
	</tr>
</table>
<br>
