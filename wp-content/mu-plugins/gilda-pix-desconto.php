<?php
/**
 * Plugin Name: GILDA; Pix com desconto (SumUp)
 * Description: No checkout, dentro do método da SumUp, a cliente escolhe "Cartão de crédito (até 4x sem juros)" ou "Pix (5% de desconto)". O total já sai com o desconto, a janela da SumUp abre só com o método escolhido e, se um pedido com desconto de Pix for pago com cartão, ele fica "Em espera" em vez de "Processando".
 *
 * Por quê: no plugin da SumUp, cartão e Pix são um método só e a escolha acontece dentro da janela dela,
 * depois que o valor já foi definido. Então a escolha vem antes, aqui, e o valor da cobrança já sai certo.
 *
 * Peças:
 * - Escolha: campo `gilda_sumup_metodo` (cartao|pix) desenhado antes do botão de finalizar e movido para dentro
 *   do quadro da SumUp pelo JS (o plugin não tem gancho dentro do quadro). Fica na sessão.
 * - Desconto: taxa negativa "Desconto no Pix (5%)" sobre os produtos (subtotal menos cupons; o frete não entra).
 * - Janela: o JS embrulha SumUpCard.mount e deixa só os métodos de Pix (ou só os que não são Pix).
 * - Conferência: quando a SumUp confirma o pagamento, consulta a cobrança; se o pedido tinha desconto de Pix e
 *   foi pago com cartão, vai para "Em espera" com uma nota para as donas cobrarem a diferença ou estornarem.
 *
 * Testar de verdade só com a conta SumUp conectada (docs/development/pagamento-sumup.md).
 */

defined( 'ABSPATH' ) || exit;

const GILDA_PIX_GATEWAY = 'sumup';

/** Desconto do Pix (0.05 = 5%). */
function gilda_pix_rate(): float {
	return (float) apply_filters( 'gilda_pix_discount_rate', 0.05 );
}

/** Configurações do método da SumUp (vazio se o plugin não estiver instalado). */
function gilda_pix_sumup_settings(): array {
	return (array) get_option( 'woocommerce_sumup_settings', array() );
}

/** Pix e o desconto valem: SumUp ligada (conta conectada) e com o Pix ligado na tela do plugin. */
function gilda_pix_is_active(): bool {
	$s      = gilda_pix_sumup_settings();
	$active = 'yes' === ( $s['enabled'] ?? 'no' ) && 'yes' === ( $s['enable_pix'] ?? 'no' );
	return (bool) apply_filters( 'gilda_pix_active', $active );
}

/** Número máximo de parcelas da SumUp (tela do plugin). */
function gilda_pix_installments(): int {
	$s = gilda_pix_sumup_settings();
	if ( 'yes' !== ( $s['enable_installments'] ?? 'no' ) ) {
		return 1;
	}
	return max( 1, (int) ( $s['number_of_installments'] ?? 1 ) );
}

/** Escolha atual da cliente: 'pix' ou 'cartao' (padrão). */
function gilda_pix_choice(): string {
	$choice = WC()->session ? (string) WC()->session->get( 'gilda_sumup_metodo', 'cartao' ) : 'cartao';
	return ( 'pix' === $choice && gilda_pix_is_active() ) ? 'pix' : 'cartao';
}

function gilda_pix_set_choice( $value ): void {
	if ( WC()->session ) {
		WC()->session->set( 'gilda_sumup_metodo', 'pix' === $value ? 'pix' : 'cartao' );
	}
}

/** Valor do desconto para o carrinho (sobre os produtos, depois dos cupons). */
function gilda_pix_discount_for_cart( WC_Cart $cart ): float {
	$base = (float) $cart->get_subtotal() - (float) $cart->get_discount_total();
	return $base > 0 ? round( $base * gilda_pix_rate(), wc_get_price_decimals() ) : 0.0;
}

/** Só no checkout (página e as chamadas dele), não no carrinho nem no mini-carrinho. */
function gilda_pix_in_checkout_context(): bool {
	$ajax = isset( $_REQUEST['wc-ajax'] ) ? sanitize_key( wp_unslash( $_REQUEST['wc-ajax'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	return in_array( $ajax, array( 'update_order_review', 'checkout' ), true ) || ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-pay' ) );
}

/* ---------------------------------------------------------------------------
 * Escolha no checkout
 * ------------------------------------------------------------------------ */
add_action(
	'woocommerce_review_order_before_submit',
	static function () {
		if ( ! gilda_pix_is_active() ) {
			return;
		}
		$cart = WC()->cart;
		if ( ! $cart ) {
			return;
		}
		$choice   = gilda_pix_choice();
		$discount = gilda_pix_discount_for_cart( $cart );
		$total    = (float) $cart->get_total( 'edit' );
		// O total já tem o desconto só se a SumUp está selecionada e a escolha é Pix.
		$applied      = 'pix' === $choice && WC()->session && GILDA_PIX_GATEWAY === WC()->session->get( 'chosen_payment_method' );
		$pix_total    = $applied ? $total : max( 0, $total - $discount );
		$card_total   = $applied ? $total + $discount : $total;
		$installments = gilda_pix_installments();
		$pct          = wc_format_localized_decimal( round( gilda_pix_rate() * 100, 2 ) );
		?>
		<fieldset class="gilda-paymode" data-gilda-paymode hidden>
			<legend class="gilda-paymode__legend"><?php esc_html_e( 'Como você quer pagar?', 'gilda' ); ?></legend>
			<label class="gilda-paymode__option">
				<input type="radio" name="gilda_sumup_metodo" value="cartao" <?php checked( 'cartao', $choice ); ?> />
				<span class="gilda-paymode__text">
					<span class="gilda-paymode__title"><?php esc_html_e( 'Cartão de crédito ou débito', 'gilda' ); ?></span>
					<span class="gilda-paymode__detail">
						<?php
						if ( $installments > 1 ) {
							/* translators: 1: number of installments, 2: installment value */
							echo wp_kses_post( sprintf( __( 'em até %1$dx de %2$s sem juros', 'gilda' ), $installments, wc_price( $card_total / $installments ) ) );
						} else {
							echo wp_kses_post( wc_price( $card_total ) );
						}
						?>
					</span>
				</span>
			</label>
			<label class="gilda-paymode__option">
				<input type="radio" name="gilda_sumup_metodo" value="pix" <?php checked( 'pix', $choice ); ?> />
				<span class="gilda-paymode__text">
					<span class="gilda-paymode__title">
						<?php esc_html_e( 'Pix', 'gilda' ); ?>
						<span class="gilda-paymode__badge">
							<?php
							/* translators: %s: discount percent */
							echo esc_html( sprintf( __( '%s%% de desconto', 'gilda' ), $pct ) );
							?>
						</span>
					</span>
					<span class="gilda-paymode__detail"><?php echo wp_kses_post( wc_price( $pix_total ) ); ?></span>
				</span>
			</label>
		</fieldset>
		<?php
	}
);

// A cada recálculo do checkout (troca de método, frete, cupom), guarda a escolha.
add_action(
	'woocommerce_checkout_update_order_review',
	static function ( $post_data ) {
		parse_str( (string) $post_data, $data );
		if ( isset( $data['gilda_sumup_metodo'] ) ) {
			gilda_pix_set_choice( sanitize_key( $data['gilda_sumup_metodo'] ) );
		}
	}
);

// Ao finalizar: antes de o WooCommerce recalcular os totais e criar o pedido.
add_action(
	'woocommerce_checkout_process',
	static function () {
		if ( isset( $_POST['gilda_sumup_metodo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- o checkout do WooCommerce já confere o nonce.
			gilda_pix_set_choice( sanitize_key( wp_unslash( $_POST['gilda_sumup_metodo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}
);

/* ---------------------------------------------------------------------------
 * Desconto
 * ------------------------------------------------------------------------ */
add_action(
	'woocommerce_cart_calculate_fees',
	static function ( WC_Cart $cart ) {
		if ( ! gilda_pix_in_checkout_context() || ! WC()->session ) {
			return;
		}
		if ( GILDA_PIX_GATEWAY !== WC()->session->get( 'chosen_payment_method' ) || 'pix' !== gilda_pix_choice() ) {
			return;
		}
		$discount = gilda_pix_discount_for_cart( $cart );
		if ( $discount > 0 ) {
			/* translators: %s: discount percent */
			$cart->add_fee( sprintf( __( 'Desconto no Pix (%s%%)', 'gilda' ), wc_format_localized_decimal( round( gilda_pix_rate() * 100, 2 ) ) ), -$discount, false );
		}
	}
);

// No pedido: guarda a escolha e deixa claro no título do pagamento (painel, e-mails, Minha conta).
add_action(
	'woocommerce_checkout_create_order',
	static function ( WC_Order $order ) {
		if ( GILDA_PIX_GATEWAY !== $order->get_payment_method() ) {
			return;
		}
		$choice = gilda_pix_choice();
		$order->update_meta_data( '_gilda_sumup_metodo', $choice );
		$order->set_payment_method_title( 'pix' === $choice ? __( 'Pix (SumUp)', 'gilda' ) : __( 'Cartão de crédito ou débito (SumUp)', 'gilda' ) );
	}
);

/* ---------------------------------------------------------------------------
 * Página da peça: "R$ X no Pix" e "ou Nx de R$ Y sem juros" abaixo do preço
 * ------------------------------------------------------------------------ */
add_filter(
	'woocommerce_get_price_html',
	static function ( $html, $product ) {
		if ( '' === $html || ! $product instanceof WC_Product || ! function_exists( 'is_product' ) || ! is_product() || ! gilda_pix_is_active() ) {
			return $html;
		}
		// Só a peça da página (e as variações dela), não os cards de "Você também vai gostar".
		$page_id = (int) get_queried_object_id();
		if ( $product->get_id() !== $page_id && $product->get_parent_id() !== $page_id ) {
			return $html;
		}
		$price = (float) $product->get_price();
		if ( $price <= 0 ) {
			return $html;
		}
		$from         = $product->is_type( 'variable' ) && (float) $product->get_variation_price( 'min' ) !== (float) $product->get_variation_price( 'max' );
		$pix          = round( $price * ( 1 - gilda_pix_rate() ), wc_get_price_decimals() );
		$installments = gilda_pix_installments();
		$pct          = wc_format_localized_decimal( round( gilda_pix_rate() * 100, 2 ) );

		$lines = '<span class="gilda-price-pix">' . ( $from ? esc_html__( 'a partir de', 'gilda' ) . ' ' : '' )
			. wp_kses_post( wc_price( $pix ) ) . ' ' . esc_html__( 'no Pix', 'gilda' )
			/* translators: %s: discount percent */
			. ' <span class="gilda-price-pix__off">' . esc_html( sprintf( __( '(%s%% de desconto)', 'gilda' ), $pct ) ) . '</span></span>';
		if ( $installments > 1 ) {
			$lines .= '<span class="gilda-price-installments">'
				/* translators: 1: number of installments, 2: installment value */
				. wp_kses_post( sprintf( __( 'ou %1$dx de %2$s sem juros no cartão', 'gilda' ), $installments, wc_price( $price / $installments ) ) )
				. '</span>';
		}
		return $html . '<span class="gilda-price-pay">' . $lines . '</span>';
	},
	20,
	2
);

/* ---------------------------------------------------------------------------
 * Janela da SumUp só com o método escolhido
 * ------------------------------------------------------------------------ */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! gilda_pix_is_active() ) {
			return;
		}
		$order_choice = '';
		$order_id     = 0;
		$order_key    = '';
		$order_amount = 0.0;
		if ( is_wc_endpoint_url( 'order-pay' ) ) {
			$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
			// Só com a chave certa no endereço (é o que o WooCommerce exige para pagar o pedido).
			$given = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $order && '' !== $given && hash_equals( $order->get_order_key(), $given ) ) {
				$order_choice = (string) $order->get_meta( '_gilda_sumup_metodo' );
				$order_id     = $order->get_id();
				$order_key    = $order->get_order_key();
				$order_amount = (float) $order->get_total();
			}
		}
		wp_enqueue_script(
			'gilda-pix-desconto',
			plugins_url( 'gilda-pix-desconto/checkout.js', __FILE__ ),
			array( 'jquery' ),
			(string) filemtime( __DIR__ . '/gilda-pix-desconto/checkout.js' ),
			true
		);
		wp_localize_script(
			'gilda-pix-desconto',
			'gildaPix',
			array(
				'gateway'     => GILDA_PIX_GATEWAY,
				'orderChoice' => 'pix' === $order_choice ? 'pix' : ( 'cartao' === $order_choice ? 'cartao' : '' ),
				'orderId'     => $order_id,
				'orderKey'    => $order_key,
				'orderAmount' => $order_amount,
				'statusUrl'   => WC_AJAX::get_endpoint( 'gilda_sumup_status' ),
			)
		);
	}
);

/* ---------------------------------------------------------------------------
 * A tela segue sozinha depois do pagamento
 *
 * O plugin da SumUp deixa o QR Code do Pix na janela e não acompanha o pagamento: a cliente pagava e a tela
 * ficava parada. E o aviso da SumUp (webhook) entra numa fila de 60 s que depende do agendamento do
 * WordPress. Então, com a janela aberta, o checkout.js pergunta aqui a cada 4 s se o pedido já foi pago
 * (com o número e a chave do pedido, que só a cliente tem). Com o pedido ainda aguardando, este endpoint
 * confere a cobrança na SumUp (no máximo a cada 6 s por pedido) pelo mesmo caminho do aviso
 * (handle_webhook_order_with_retry, que consulta a API e trava o pedido), e responde com a página de
 * pedido recebido quando estiver pago.
 * ------------------------------------------------------------------------ */
add_action(
	'wc_ajax_gilda_sumup_status',
	static function () {
		$order_id  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- a chave do pedido é a credencial.
		$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$order     = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || '' === $order_key || ! hash_equals( $order->get_order_key(), $order_key ) || GILDA_PIX_GATEWAY !== $order->get_payment_method() ) {
			wp_send_json_error( null, 403 );
		}
		if ( $order->has_status( 'pending' ) ) {
			$throttle = 'gilda_sumup_poll_' . $order->get_id();
			if ( ! get_transient( $throttle ) ) {
				set_transient( $throttle, 1, 6 );
				$checkout = $order->get_meta( '_sumup_checkout_data' );
				$id       = is_array( $checkout ) ? (string) ( $checkout['id'] ?? '' ) : '';
				$gateway  = WC()->payment_gateways()->payment_gateways()[ GILDA_PIX_GATEWAY ] ?? null;
				if ( '' !== $id && $gateway && method_exists( $gateway, 'handle_webhook_order_with_retry' ) ) {
					try {
						// Tentativa "99": se der erro, não agenda novas tentativas (a fila do aviso continua valendo).
						$gateway->handle_webhook_order_with_retry(
							array(
								'id'         => $id,
								'event_type' => 'CHECKOUT_STATUS_CHANGED',
							),
							99
						);
					} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- a próxima pergunta tenta de novo.
					}
					$order = wc_get_order( $order->get_id() );
				}
			}
		}
		$done = $order->is_paid() || $order->has_status( 'on-hold' );
		wp_send_json_success(
			array(
				'paid'     => $done,
				'redirect' => $done ? $order->get_checkout_order_received_url() : '',
			)
		);
	}
);

/* ---------------------------------------------------------------------------
 * Conferência quando a SumUp confirma o pagamento
 * ------------------------------------------------------------------------ */

/**
 * Como a SumUp diz que o pedido foi pago: 'pix', 'card' ou '' (não deu para saber).
 * Consulta a cobrança pela API, com as funções do próprio plugin.
 */
function gilda_pix_paid_method( WC_Order $order ): string {
	/** Permite informar o método sem consultar a API (testes). */
	$forced = apply_filters( 'gilda_pix_paid_method', null, $order );
	if ( null !== $forced ) {
		return (string) $forced;
	}
	$stored = $order->get_meta( '_sumup_checkout_data' );
	$id     = is_array( $stored ) ? (string) ( $stored['id'] ?? '' ) : '';
	if ( '' === $id || ! class_exists( 'Wc_Sumup_Checkout' ) || ! class_exists( 'Wc_Sumup_Access_Token' ) ) {
		return '';
	}
	$s     = gilda_pix_sumup_settings();
	$token = Wc_Sumup_Access_Token::get( $s['client_id'] ?? '', $s['client_secret'] ?? '', $s['api_key'] ?? '', false );
	if ( empty( $token['access_token'] ) ) {
		return '';
	}
	$remote = Wc_Sumup_Checkout::get( $id, $token['access_token'] );
	if ( ! is_array( $remote ) || empty( $remote['transactions'] ) || ! is_array( $remote['transactions'] ) ) {
		return '';
	}
	foreach ( $remote['transactions'] as $t ) {
		if ( ! is_array( $t ) || 'SUCCESSFUL' !== ( $t['status'] ?? '' ) ) {
			continue;
		}
		$kind = strtoupper( (string) ( $t['payment_type'] ?? '' ) . ' ' . (string) ( $t['entry_mode'] ?? '' ) );
		if ( false !== strpos( $kind, 'PIX' ) ) {
			return 'pix';
		}
		if ( ! empty( $t['card'] ) || false !== strpos( $kind, 'CUSTOMER_ENTRY' ) ) {
			return 'card';
		}
	}
	return '';
}

add_filter(
	'woocommerce_payment_complete_order_status',
	static function ( $status, $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || GILDA_PIX_GATEWAY !== $order->get_payment_method() || 'pix' !== $order->get_meta( '_gilda_sumup_metodo' ) ) {
			return $status;
		}
		$paid = gilda_pix_paid_method( $order );
		if ( 'card' === $paid ) {
			$discount = 0.0;
			foreach ( $order->get_fees() as $fee ) {
				if ( (float) $fee->get_total() < 0 ) {
					$discount += -(float) $fee->get_total();
				}
			}
			$order->add_order_note(
				sprintf(
					/* translators: %s: discount amount */
					__( 'Atenção: este pedido teve o desconto do Pix (%s), mas a SumUp registrou o pagamento com CARTÃO. Ele ficou "Em espera": cobrem a diferença da cliente ou estornem pelo painel da SumUp antes de enviar.', 'gilda' ),
					html_entity_decode( wp_strip_all_tags( wc_price( $discount ) ), ENT_QUOTES, 'UTF-8' )
				)
			);
			return 'on-hold';
		}
		$order->add_order_note(
			'pix' === $paid
				? __( 'Pagamento conferido: a SumUp registrou Pix, como escolhido no checkout (com o desconto do Pix).', 'gilda' )
				: __( 'Pedido com desconto do Pix: não deu para confirmar automaticamente o método na SumUp. Confiram no painel da SumUp que foi pago com Pix.', 'gilda' )
		);
		return $status;
	},
	10,
	3
);
