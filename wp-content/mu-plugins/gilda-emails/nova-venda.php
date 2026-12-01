<?php
/**
 * E-mail "Nova venda" para as donas (substitui emails/admin-new-order.php do WooCommerce; ver gilda-emails.php).
 *
 * Total em destaque, situação do pagamento, botão "Abrir no painel", o que foi vendido e para quem enviar.
 * Estilos inline (os programas de e-mail ignoram <style>); cabeçalho e rodapé são os da marca.
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 *
 * @package gilda
 */

defined( 'ABSPATH' ) || exit;

$gilda_terra = '#77270C';
$gilda_ink   = '#241A16';
$gilda_muted = '#676767';
$gilda_line  = '#D9D3C2';
$gilda_serif = 'Georgia, "Times New Roman", serif';

$gilda_paid   = $order->is_paid();
$gilda_status = $gilda_paid
	? array( 'pago', '#3E4519', '#EDF0E4' )
	: ( $order->has_status( 'on-hold' ) ? array( 'aguardando pagamento', '#7A4E00', '#F6EBD3' ) : array( mb_strtolower( wc_get_order_status_name( $order->get_status() ) ), $gilda_muted, '#ECE8DC' ) );
$gilda_count  = (int) $order->get_item_count();
$gilda_date   = $order->get_date_created();
$gilda_when   = $gilda_date ? wc_format_datetime( $gilda_date, 'd/m/Y' ) . ' às ' . wc_format_datetime( $gilda_date, 'H:i' ) : '';
$gilda_name   = trim( $order->get_formatted_billing_full_name() );
$gilda_ship   = $order->get_shipping_method();
$gilda_edit   = $order->get_edit_order_url();

$gilda_summary = array_filter(
	array(
		$gilda_count ? sprintf( _n( '%d peça', '%d peças', $gilda_count, 'gilda' ), $gilda_count ) : '',
		$gilda_name,
		$gilda_ship,
	)
);

$gilda_h2 = 'margin:36px 0 12px;font-family:' . $gilda_serif . ';font-size:20px;font-weight:400;color:' . $gilda_terra . ';';
$gilda_td = 'padding:12px 0;border-bottom:1px solid ' . $gilda_line . ';vertical-align:top;';

do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="gilda-sale">
	<tr>
		<td style="text-align:center;padding:0 0 8px;">
			<p style="margin:0 0 8px;font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:<?php echo esc_attr( $gilda_muted ); ?>;">
				<?php echo esc_html( 'Pedido nº ' . $order->get_order_number() . ( $gilda_when ? ' · ' . $gilda_when : '' ) ); ?>
			</p>
			<p class="gilda-sale__total" style="margin:0;font-family:<?php echo esc_attr( $gilda_serif ); ?>;font-size:44px;line-height:1.1;color:<?php echo esc_attr( $gilda_terra ); ?>;">
				<?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?>
			</p>
			<p style="margin:14px 0 0;">
				<span class="gilda-sale__status" style="display:inline-block;padding:5px 12px;font-size:13px;font-weight:600;letter-spacing:.04em;color:<?php echo esc_attr( $gilda_status[1] ); ?>;background:<?php echo esc_attr( $gilda_status[2] ); ?>;">
					<?php echo esc_html( $gilda_status[0] ); ?>
				</span>
			</p>
			<?php if ( $gilda_summary ) : ?>
				<p style="margin:10px 0 0;color:<?php echo esc_attr( $gilda_muted ); ?>;"><?php echo esc_html( implode( ' · ', $gilda_summary ) ); ?></p>
			<?php endif; ?>
			<?php if ( $gilda_edit ) : ?>
				<p style="margin:24px 0 0;">
					<a class="gilda-btn" href="<?php echo esc_url( $gilda_edit ); ?>" style="display:inline-block;padding:14px 30px;background:<?php echo esc_attr( $gilda_terra ); ?>;color:#F7F5E9;font-weight:600;letter-spacing:.06em;text-decoration:none;">
						Abrir no painel
					</a>
				</p>
			<?php endif; ?>
		</td>
	</tr>
</table>

<h2 style="<?php echo esc_attr( $gilda_h2 ); ?>">O que foi vendido</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="gilda-sale__items" style="border-top:1px solid <?php echo esc_attr( $gilda_line ); ?>;">
	<?php
	foreach ( $order->get_items() as $gilda_item ) :
		/** @var WC_Order_Item_Product $gilda_item */
		$gilda_product = $gilda_item->get_product();
		$gilda_parent  = $gilda_product && $gilda_product->get_parent_id() ? wc_get_product( $gilda_product->get_parent_id() ) : null;
		$gilda_title   = $gilda_parent ? $gilda_parent->get_name() : ( $gilda_product ? $gilda_product->get_name() : $gilda_item->get_name() );
		$gilda_img_id  = $gilda_product ? ( $gilda_product->get_image_id() ? $gilda_product->get_image_id() : ( $gilda_parent ? $gilda_parent->get_image_id() : 0 ) ) : 0;
		$gilda_img     = $gilda_img_id ? wp_get_attachment_image_url( (int) $gilda_img_id, 'thumbnail' ) : '';
		$gilda_meta    = array();
		foreach ( $gilda_item->get_formatted_meta_data( '_', true ) as $gilda_m ) {
			$gilda_meta[] = trim( wp_strip_all_tags( (string) $gilda_m->display_value ) );
		}
		$gilda_sku = $gilda_product ? $gilda_product->get_sku() : '';
		?>
		<tr>
			<td width="64" style="<?php echo esc_attr( $gilda_td ); ?>padding-right:14px;">
				<?php if ( $gilda_img ) : ?>
					<img src="<?php echo esc_url( $gilda_img ); ?>" alt="" width="56" height="72" style="display:block;width:56px;height:72px;object-fit:cover;border:0;">
				<?php endif; ?>
			</td>
			<td style="<?php echo esc_attr( $gilda_td ); ?>">
				<p style="margin:0;font-family:<?php echo esc_attr( $gilda_serif ); ?>;font-size:17px;color:<?php echo esc_attr( $gilda_ink ); ?>;"><?php echo esc_html( $gilda_title ); ?></p>
				<?php if ( $gilda_meta ) : ?>
					<p style="margin:4px 0 0;color:<?php echo esc_attr( $gilda_muted ); ?>;"><?php echo esc_html( implode( ' · ', array_filter( $gilda_meta ) ) ); ?></p>
				<?php endif; ?>
				<?php if ( $gilda_sku ) : ?>
					<p style="margin:2px 0 0;font-size:12px;letter-spacing:.06em;color:<?php echo esc_attr( $gilda_muted ); ?>;"><?php echo esc_html( $gilda_sku ); ?></p>
				<?php endif; ?>
			</td>
			<td style="<?php echo esc_attr( $gilda_td ); ?>text-align:right;white-space:nowrap;color:<?php echo esc_attr( $gilda_muted ); ?>;padding-left:12px;">×<?php echo esc_html( (string) $gilda_item->get_quantity() ); ?></td>
			<td style="<?php echo esc_attr( $gilda_td ); ?>text-align:right;white-space:nowrap;padding-left:12px;color:<?php echo esc_attr( $gilda_ink ); ?>;"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $gilda_item ) ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="gilda-sale__totals" style="margin-top:8px;">
	<?php
	foreach ( $order->get_order_item_totals() as $gilda_key => $gilda_total ) :
		$gilda_is_total = 'order_total' === $gilda_key;
		$gilda_row      = 'padding:6px 0;' . ( $gilda_is_total ? 'font-weight:700;font-size:17px;color:' . $gilda_ink . ';' : 'color:' . $gilda_muted . ';' );
		?>
		<tr>
			<td style="<?php echo esc_attr( $gilda_row ); ?>"><?php echo esc_html( rtrim( wp_strip_all_tags( (string) $gilda_total['label'] ), ': ' ) ); ?></td>
			<td style="<?php echo esc_attr( $gilda_row ); ?>text-align:right;"><?php echo wp_kses_post( $gilda_total['value'] ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>

<?php
$gilda_address = $order->get_formatted_shipping_address();
$gilda_address = $gilda_address ? $gilda_address : $order->get_formatted_billing_address();
$gilda_phone   = $order->get_billing_phone();
$gilda_digits  = preg_replace( '/\D/', '', (string) $gilda_phone );
$gilda_wa      = ( strlen( $gilda_digits ) >= 10 && strlen( $gilda_digits ) <= 11 ) ? 'https://wa.me/55' . $gilda_digits : '';
if ( $gilda_wa ) { // (41) 98466-2066
	$gilda_phone = sprintf( '(%s) %s-%s', substr( $gilda_digits, 0, 2 ), substr( $gilda_digits, 2, -4 ), substr( $gilda_digits, -4 ) );
}
$gilda_mail    = $order->get_billing_email();
$gilda_note    = trim( (string) $order->get_customer_note() );
?>

<h2 style="<?php echo esc_attr( $gilda_h2 ); ?>">Para quem enviar</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="gilda-sale__ship">
	<tr>
		<td style="padding:16px 18px;background:#FFFFFF;border:1px solid <?php echo esc_attr( $gilda_line ); ?>;line-height:1.6;color:<?php echo esc_attr( $gilda_ink ); ?>;">
			<?php if ( $gilda_address ) : ?>
				<p style="margin:0;"><?php echo wp_kses_post( $gilda_address ); ?></p>
			<?php endif; ?>
			<?php if ( $gilda_ship ) : ?>
				<p style="margin:10px 0 0;color:<?php echo esc_attr( $gilda_muted ); ?>;">Entrega: <?php echo esc_html( $gilda_ship ); ?></p>
			<?php endif; ?>
			<?php if ( $gilda_phone || $gilda_mail ) : ?>
				<p style="margin:10px 0 0;">
					<?php if ( $gilda_phone ) : ?>
						<?php if ( $gilda_wa ) : ?>
							<a href="<?php echo esc_url( $gilda_wa ); ?>"><?php echo esc_html( $gilda_phone ); ?> (WhatsApp)</a>
						<?php else : ?>
							<?php echo esc_html( $gilda_phone ); ?>
						<?php endif; ?>
						<?php echo $gilda_mail ? '<br>' : ''; ?>
					<?php endif; ?>
					<?php if ( $gilda_mail ) : ?>
						<a href="mailto:<?php echo esc_attr( $gilda_mail ); ?>"><?php echo esc_html( $gilda_mail ); ?></a>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $gilda_note ) : ?>
				<p style="margin:12px 0 0;padding-top:12px;border-top:1px solid <?php echo esc_attr( $gilda_line ); ?>;"><strong>Recado da cliente:</strong> <?php echo esc_html( $gilda_note ); ?></p>
			<?php endif; ?>
		</td>
	</tr>
</table>

<?php
// Outros plugins (ex.: Correios) acrescentam informações aqui.
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );

if ( $additional_content ) {
	echo '<div style="margin-top:28px;text-align:center;color:' . esc_attr( $gilda_muted ) . ';">' . wp_kses_post( wpautop( wptexturize( $additional_content ) ) ) . '</div>';
}

do_action( 'woocommerce_email_footer', $email );
