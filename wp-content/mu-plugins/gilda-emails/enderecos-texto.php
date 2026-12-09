<?php
/**
 * Endereços nos e-mails em texto puro: só o de entrega, com telefone e e-mail (ver enderecos.php).
 *
 * @package gilda-emails
 * @var WC_Order $order
 * @var bool     $sent_to_admin
 */

defined( 'ABSPATH' ) || exit;

$gilda_shipping = $order->needs_shipping_address() ? $order->get_formatted_shipping_address() : '';
$gilda_phone    = $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();

echo "\n" . ( $gilda_shipping ? 'ENDEREÇO DE ENTREGA' : 'CONTATO' ) . "\n\n";
if ( $gilda_shipping ) {
	echo wp_strip_all_tags( preg_replace( '#<br\s*/?>#i', "\n", $gilda_shipping ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	do_action( 'woocommerce_email_customer_address_section', 'shipping', $order, $sent_to_admin, true );
} else {
	echo esc_html( $order->get_formatted_billing_full_name() ) . "\n";
}
foreach ( array_filter( array( $gilda_phone, $order->get_billing_email() ) ) as $gilda_line ) {
	echo $gilda_line . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
