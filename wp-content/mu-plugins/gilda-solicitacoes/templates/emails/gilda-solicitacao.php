<?php
/**
 * E-mails do cancelamento e da devolução (HTML). O texto muda pelo id do e-mail; cabeçalho e rodapé são os da
 * marca (gilda-emails.php). Estilos inline: os programas de e-mail ignoram <style>.
 *
 * @var WC_Order|null $order
 * @var array         $sol        Solicitação (meta _gilda_solicitacao).
 * @var array         $itens      Peças: [name, qty, meta].
 * @var string        $instrucoes Instruções de devolução (Pedidos → Cancelamentos e devoluções).
 * @var string        $painel_url Fila no painel, com o pedido aberto.
 * @var string        $pedido_url Pedido em Minha conta.
 * @var string        $email_heading
 * @var string        $additional_content
 * @var WC_Email      $email
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

$gilda_terra = '#77270C';
$gilda_muted = '#6B5D54';
$gilda_line  = '#D9D3C2';
$gilda_cream = '#F7F5E9';
$gilda_serif = 'Georgia, "Times New Roman", serif';
$gilda_num   = $order ? $order->get_order_number() : '';
$gilda_name  = $order ? trim( $order->get_billing_first_name() ) : '';
$gilda_dev   = 'devolucao' === ( $sol['tipo'] ?? '' );
$gilda_box   = 'margin:20px 0;padding:18px 20px;background:' . $gilda_cream . ';';
$gilda_label = 'margin:0 0 6px;font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:' . $gilda_muted . ';';
$gilda_btn   = 'display:inline-block;padding:14px 30px;background:' . $gilda_terra . ';color:#F7F5E9;font-weight:600;letter-spacing:.06em;text-decoration:none;';

$gilda_items = static function () use ( $itens, $gilda_box, $gilda_label, $gilda_line ) {
	if ( ! $itens ) {
		return;
	}
	echo '<div style="' . esc_attr( $gilda_box ) . '"><p style="' . esc_attr( $gilda_label ) . '">Peças para devolver</p>';
	foreach ( $itens as $i => $item ) {
		echo '<p style="margin:0;padding:8px 0;' . ( $i ? 'border-top:1px solid ' . esc_attr( $gilda_line ) . ';' : '' ) . '"><strong>' . esc_html( $item['name'] ) . '</strong> × ' . (int) $item['qty'];
		if ( '' !== $item['meta'] ) {
			echo '<br><span style="font-size:14px;">' . esc_html( $item['meta'] ) . '</span>';
		}
		echo '</p>';
	}
	echo '</div>';
};

do_action( 'woocommerce_email_header', $email_heading, $email );

switch ( $email->id ) :
	case 'gilda_sol_loja':
		?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					$gilda_dev ? '%1$s pediu a devolução do pedido #%2$s (direito de arrependimento).' : '%1$s pediu o cancelamento do pedido #%2$s, que ainda não foi enviado.',
					$order ? trim( $order->get_formatted_billing_full_name() ) : 'A cliente',
					$gilda_num
				)
			);
			?>
		</p>
		<?php if ( '' !== (string) ( $sol['motivo'] ?? '' ) ) : ?>
			<div style="<?php echo esc_attr( $gilda_box ); ?>"><p style="<?php echo esc_attr( $gilda_label ); ?>">Motivo</p><p style="margin:0;"><?php echo nl2br( esc_html( $sol['motivo'] ) ); ?></p></div>
		<?php endif; ?>
		<?php $gilda_items(); ?>
		<p>
			<?php
			echo esc_html(
				$gilda_dev
					? 'A cliente já recebeu as instruções de envio. Quando a peça chegar, marquem "Recebida" na fila e façam o reembolso pelo botão "Reembolso" do pedido. O frete da devolução é da loja.'
					: 'Se o pacote ainda não saiu, aprovem na fila: o dinheiro volta para a cliente e as peças voltam ao estoque. Se já saiu, recusem e expliquem.'
			);
			?>
		</p>
		<p style="margin:24px 0;"><a class="gilda-btn" href="<?php echo esc_url( $painel_url ); ?>" style="<?php echo esc_attr( $gilda_btn ); ?>">Responder no painel</a></p>
		<?php
		break;

	case 'gilda_sol_cancelamento':
		?>
		<p><?php echo esc_html( $gilda_name ? 'Oi, ' . $gilda_name . '!' : 'Oi!' ); ?></p>
		<p><?php echo esc_html( sprintf( 'Recebemos seu pedido para cancelar o pedido #%s.', $gilda_num ) ); ?></p>
		<p>Se ele ainda não saiu do ateliê, a gente cancela e devolve o valor pela mesma forma de pagamento. Você recebe outro e-mail com a resposta.</p>
		<?php
		break;

	case 'gilda_sol_devolucao':
		$gilda_prazo = (int) ( $sol['prazo'] ?? 0 );
		?>
		<p><?php echo esc_html( $gilda_name ? 'Oi, ' . $gilda_name . '!' : 'Oi!' ); ?></p>
		<p><?php echo esc_html( sprintf( 'Recebemos seu pedido de devolução do pedido #%s.', $gilda_num ) ); ?></p>
		<?php $gilda_items(); ?>
		<?php if ( '' !== (string) ( $sol['codigo'] ?? '' ) ) : ?>
			<div style="<?php echo esc_attr( $gilda_box ); ?>text-align:center;">
				<p style="<?php echo esc_attr( $gilda_label ); ?>">Código de postagem dos Correios</p>
				<p class="gilda-sol-code" style="margin:0;font-family:<?php echo esc_attr( $gilda_serif ); ?>;font-size:26px;letter-spacing:.06em;color:<?php echo esc_attr( $gilda_terra ); ?>;"><?php echo esc_html( $sol['codigo'] ); ?></p>
				<p style="margin:8px 0 0;font-size:14px;">Leve o pacote e este código a uma agência dos Correios. Você não paga nada.</p>
			</div>
		<?php endif; ?>
		<h2 style="margin:28px 0 10px;font-family:<?php echo esc_attr( $gilda_serif ); ?>;font-size:20px;font-weight:400;color:<?php echo esc_attr( $gilda_terra ); ?>;">Como enviar</h2>
		<?php echo wp_kses_post( wpautop( esc_html( $instrucoes ) ) ); ?>
		<?php if ( $gilda_prazo ) : ?>
			<p style="color:<?php echo esc_attr( $gilda_muted ); ?>;font-size:14px;"><?php echo esc_html( sprintf( 'Pedido feito dentro do prazo do direito de arrependimento (até %s).', gilda_sol_data( $gilda_prazo ) ) ); ?></p>
		<?php endif; ?>
		<p style="margin:24px 0;"><a class="gilda-btn" href="<?php echo esc_url( $pedido_url ); ?>" style="<?php echo esc_attr( $gilda_btn ); ?>">Ver o pedido</a></p>
		<?php
		break;

	case 'gilda_sol_recusada':
		?>
		<p><?php echo esc_html( $gilda_name ? 'Oi, ' . $gilda_name . '!' : 'Oi!' ); ?></p>
		<p><?php echo esc_html( sprintf( $gilda_dev ? 'Não conseguimos seguir com a devolução do pedido #%s.' : 'Não conseguimos cancelar o pedido #%s.', $gilda_num ) ); ?></p>
		<?php if ( '' !== (string) ( $sol['resposta'] ?? '' ) ) : ?>
			<div style="<?php echo esc_attr( $gilda_box ); ?>"><p style="margin:0;"><?php echo nl2br( esc_html( $sol['resposta'] ) ); ?></p></div>
		<?php endif; ?>
		<?php
		break;
endswitch;

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
