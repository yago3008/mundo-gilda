<?php
/**
 * Plugin Name: GILDA; Estorno pela SumUp no painel
 * Description: O botão "Reembolso" do pedido passa a estornar de verdade na SumUp (cartão e, se a SumUp aceitar, Pix), em vez de só registrar o reembolso na loja.
 *
 * Por quê: o plugin oficial da SumUp não estorna pelo WooCommerce; o botão "Reembolso" só registrava o valor e o
 * dinheiro não voltava para a cliente (teste de 08/12/2026). Aqui o método "sumup" ganha o estorno pela API da
 * SumUp (POST /v1.0/merchants/{merchant_code}/payments/{transaction_id}/refunds; sem corpo = total, com amount
 * em centavos = parcial), com a mesma chave que o plugin guarda ao conectar a conta.
 *
 * Como: o plugin registra o método pelo nome da classe (WC_Gateway_Sumup); trocamos pelo nome de uma classe que
 * estende a dele e só acrescenta process_refund. Todo o resto é o código do plugin.
 *
 * No painel: Pedido → Reembolso → "Reembolsar R$ X via Cartão ou Pix" estorna na SumUp (cartão). Pix NÃO tem
 * estorno pela API (a SumUp responde 409 mesmo com a venda paga; teste de 08/12/2026): para pedido de Pix o botão
 * some; o botão "Reembolso" abre uma janela explicando que o estorno é pelo app/site da SumUp e, com "Já estornei,
 * registrar aqui", segue para o "Reembolsar manualmente". O "Reembolsar
 * manualmente" continua existindo (só registra; para quando o estorno já foi feito no painel da SumUp).
 * Se a SumUp recusar (ex.: Pix sem estorno pela API, venda já estornada), o reembolso não é registrado e a tela
 * mostra o motivo.
 */

defined( 'ABSPATH' ) || exit;

// Pedido de Pix: o botão "Reembolso" abre uma janela explicando que o estorno é pela SumUp (o botão "via SumUp"
// não aparece para Pix). "Já estornei, registrar aqui" segue para o reembolso do WooCommerce, onde só existe o
// "Reembolsar manualmente" (registra na loja e devolve a peça ao estoque).
add_action(
	'woocommerce_order_item_add_action_buttons',
	static function ( $order ) {
		if ( ! $order instanceof WC_Order || 'sumup' !== $order->get_payment_method() || ! class_exists( 'Gilda_Gateway_SumUp_Refund' ) || ! Gilda_Gateway_SumUp_Refund::gilda_is_pix_order( $order ) ) {
			return;
		}
		$code = '';
		$tx   = $order->get_transaction_id();
		if ( '' !== (string) $tx ) {
			$code = (string) $tx;
		}
		?>
		<div class="gilda-refund-modal" id="gilda-refund-modal" hidden>
			<div class="gilda-refund-modal__backdrop" data-gilda-refund-close></div>
			<div class="gilda-refund-modal__box" role="dialog" aria-modal="true" aria-labelledby="gilda-refund-modal-title" tabindex="-1">
				<button type="button" class="gilda-refund-modal__x" data-gilda-refund-close aria-label="<?php esc_attr_e( 'Fechar', 'gilda' ); ?>">&times;</button>
				<p class="gilda-refund-modal__brand">GILDA;</p>
				<h2 class="gilda-refund-modal__title" id="gilda-refund-modal-title"><?php esc_html_e( 'O estorno do Pix é feito na SumUp', 'gilda' ); ?></h2>
				<p class="gilda-refund-modal__text"><?php esc_html_e( 'Este pedido foi pago com Pix, e a SumUp só devolve Pix pelo app ou pelo site dela. O dinheiro volta para a conta da cliente.', 'gilda' ); ?></p>
				<ol class="gilda-refund-modal__steps">
					<li><?php esc_html_e( 'Na SumUp: Vendas → abra a venda → Estornar.', 'gilda' ); ?>
						<?php if ( '' !== $code ) : ?>
							<span class="gilda-refund-modal__code"><?php echo esc_html( sprintf( /* translators: %s: SumUp transaction code */ __( 'Código da venda: %s', 'gilda' ), $code ) ); ?></span>
						<?php endif; ?>
					</li>
					<li><?php esc_html_e( 'Volte aqui e clique em "Já estornei, registrar aqui". O pedido fica Reembolsado e a peça volta para o estoque.', 'gilda' ); ?></li>
				</ol>
				<div class="gilda-refund-modal__actions">
					<a class="gilda-refund-modal__btn gilda-refund-modal__btn--primary" href="https://me.sumup.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Abrir a SumUp', 'gilda' ); ?></a>
					<button type="button" class="gilda-refund-modal__btn" data-gilda-refund-continue><?php esc_html_e( 'Já estornei, registrar aqui', 'gilda' ); ?></button>
					<button type="button" class="gilda-refund-modal__link" data-gilda-refund-close><?php esc_html_e( 'Fechar', 'gilda' ); ?></button>
				</div>
			</div>
		</div>
		<style>
			.gilda-refund-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px}
			.gilda-refund-modal[hidden]{display:none}
			.gilda-refund-modal__backdrop{position:absolute;inset:0;background:rgba(36,26,22,.6)}
			.gilda-refund-modal__box{position:relative;width:520px;max-width:100%;max-height:calc(100vh - 32px);overflow:auto;background:#F7F5E9;border:1px solid #D9D3C2;box-shadow:0 24px 60px rgba(36,26,22,.28);padding:28px 28px 22px;color:#241A16;font-family:Jost,"Helvetica Neue",Arial,sans-serif;text-align:left}
			.gilda-refund-modal__x{position:absolute;top:8px;right:8px;width:44px;height:44px;border:0;background:transparent;color:#241A16;font-size:26px;line-height:1;cursor:pointer}
			.gilda-refund-modal__x:hover{color:#77270C}
			.gilda-refund-modal__brand{margin:0 0 12px;color:#77270C;font:italic 400 22px/1 Fraunces,Georgia,serif}
			.gilda-refund-modal__title{margin:0 0 10px;padding:0;color:#241A16;font:400 24px/1.25 Fraunces,Georgia,serif}
			.gilda-refund-modal__text{margin:0 0 14px;color:#4A3F39;font-size:15px;line-height:1.55}
			.gilda-refund-modal__steps{margin:0 0 20px 20px;padding:0;color:#241A16;font-size:15px;line-height:1.55}
			.gilda-refund-modal__steps li{margin:0 0 8px}
			.gilda-refund-modal__code{display:block;margin-top:4px;color:#4A3F39;font-size:13px}
			.gilda-refund-modal__actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
			.gilda-refund-modal__btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 18px;border:1px solid #77270C;background:transparent;color:#77270C;font:500 13px/1 Jost,"Helvetica Neue",Arial,sans-serif;letter-spacing:.1em;text-transform:uppercase;text-decoration:none;cursor:pointer}
			.gilda-refund-modal__btn:hover,.gilda-refund-modal__btn:focus-visible{background:#77270C;color:#fff}
			.gilda-refund-modal__btn--primary{background:#77270C;color:#fff}
			.gilda-refund-modal__btn--primary:hover,.gilda-refund-modal__btn--primary:focus-visible{background:#4E1A08;color:#fff}
			.gilda-refund-modal__link{border:0;background:transparent;color:#4A3F39;font:400 14px/1 Jost,"Helvetica Neue",Arial,sans-serif;text-decoration:underline;cursor:pointer;padding:12px 6px}
			.gilda-refund-modal :focus-visible{outline:2px solid #77270C;outline-offset:2px}
		</style>
		<script>
		( function () {
			var modal = document.getElementById( 'gilda-refund-modal' );
			if ( ! modal || modal.dataset.ready ) { return; }
			modal.dataset.ready = '1';
			document.body.appendChild( modal ); // fora da caixa de itens, que o WooCommerce redesenha
			var allow = false, opener = null;
			function open( btn ) {
				opener = btn;
				modal.hidden = false;
				modal.querySelector( '.gilda-refund-modal__box' ).focus();
			}
			function close() {
				modal.hidden = true;
				if ( opener ) { opener.focus(); }
			}
			// Antes do WooCommerce: o clique em "Reembolso" abre a janela.
			document.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest && e.target.closest( 'button.refund-items' );
				if ( ! btn || allow ) { return; }
				e.preventDefault();
				e.stopImmediatePropagation();
				open( btn );
			}, true );
			modal.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '[data-gilda-refund-close]' ) ) { close(); }
				if ( e.target.closest( '[data-gilda-refund-continue]' ) ) {
					modal.hidden = true;
					allow = true;
					var btn = opener || document.querySelector( 'button.refund-items' );
					if ( btn ) { btn.click(); }
					allow = false;
					// Depois da animação do WooCommerce (~0,3 s): o formulário de reembolso na tela, com o foco
					// no "Preencher tudo" (ou no valor), para a dona não ver a troca de caixas pela metade.
					setTimeout( function () {
						var form = document.querySelector( '#woocommerce-order-items .wc-order-refund-items' );
						if ( ! form ) { return; }
						var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
						form.scrollIntoView( { block: 'nearest', behavior: reduce ? 'auto' : 'smooth' } );
						var target = form.querySelector( '.gilda-refund-all' ) || form.querySelector( '#refund_amount' );
						if ( target ) { target.focus( { preventScroll: true } ); }
					}, 450 );
				}
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( ! modal.hidden && 'Escape' === e.key ) { close(); }
			} );
		} )();
		</script>
		<?php
	}
);

add_filter(
	'woocommerce_payment_gateways',
	static function ( $methods ) {
		if ( ! class_exists( 'WC_Gateway_SumUp' ) ) {
			return $methods;
		}
		if ( ! class_exists( 'Gilda_Gateway_SumUp_Refund' ) ) {
			require_once __DIR__ . '/gilda-sumup-refund/class-gilda-gateway-sumup-refund.php';
		}
		foreach ( $methods as $i => $method ) {
			if ( is_string( $method ) && 0 === strcasecmp( $method, 'WC_Gateway_SumUp' ) ) {
				$methods[ $i ] = 'Gilda_Gateway_SumUp_Refund';
			}
		}
		return $methods;
	},
	20
);
