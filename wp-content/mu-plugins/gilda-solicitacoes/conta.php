<?php
/**
 * Minha conta: "Pedir cancelamento" (pedido pago e ainda não enviado) e "Desistir da compra / devolver"
 * (enviado, dentro do prazo do arrependimento), na lista de pedidos e na tela do pedido, mais a situação da
 * solicitação depois de feita.
 *
 * O formulário fica na tela do pedido (âncora #gilda-solicitar) e é enviado para ela mesma (POST com nonce,
 * tratado no template_redirect). Só a dona da conta que fez o pedido pode pedir.
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

/** Endereço do formulário na tela do pedido. */
function gilda_sol_form_url( WC_Order $order ): string {
	return add_query_arg( 'solicitar', '1', $order->get_view_order_url() ) . '#gilda-solicitar';
}

// Lista de pedidos: botões ao lado de "Visualizar".
add_filter(
	'woocommerce_my_account_my_orders_actions',
	static function ( $actions, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}
		if ( gilda_sol_pode_cancelar( $order ) ) {
			$actions['gilda-cancelar'] = array( 'url' => gilda_sol_form_url( $order ), 'name' => __( 'Pedir cancelamento', 'gilda' ) );
		} elseif ( gilda_sol_pode_devolver( $order ) ) {
			$actions['gilda-devolver'] = array( 'url' => gilda_sol_form_url( $order ), 'name' => __( 'Devolver', 'gilda' ) );
		}
		return $actions;
	},
	20,
	2
);

/** Nome da situação para a cliente: o cancelamento pedido aparece "em análise". */
function gilda_sol_estado_label_cliente( array $sol ): string {
	if ( 'cancelamento' === $sol['tipo'] && 'pendente' === ( $sol['estado'] ?? '' ) ) {
		return __( 'Cancelamento em análise', 'gilda' );
	}
	return gilda_sol_estado_label( $sol );
}

// Lista de pedidos: a situação da solicitação embaixo do status.
add_action(
	'woocommerce_my_account_my_orders_column_order-status',
	static function ( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		echo esc_html( wc_get_order_status_name( $order->get_status() ) );
		$sol = gilda_sol_get( $order );
		if ( $sol && in_array( $sol['estado'], array( 'pendente', 'recebida', 'recusada' ), true ) ) {
			echo '<span class="gilda-sol-tag gilda-sol-tag--' . esc_attr( $sol['estado'] ) . '">' . esc_html( gilda_sol_estado_label_cliente( $sol ) ) . '</span>';
		}
	}
);

// Envio do formulário.
add_action(
	'template_redirect',
	static function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['gilda_sol_tipo'] ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security
			return;
		}
		$order_id = absint( $_POST['gilda_sol_pedido'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		if ( ! $order || (int) $order->get_customer_id() !== get_current_user_id() || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_gilda_sol'] ?? '' ) ), 'gilda_sol_' . $order_id ) ) {
			wc_add_notice( __( 'Não foi possível enviar o pedido. Recarregue a página e tente de novo.', 'gilda' ), 'error' );
			return;
		}
		$tipo   = sanitize_key( wp_unslash( $_POST['gilda_sol_tipo'] ) );
		$motivo = sanitize_textarea_field( wp_unslash( $_POST['gilda_sol_motivo'] ?? '' ) );
		$itens  = array();
		foreach ( (array) wp_unslash( $_POST['gilda_sol_itens'] ?? array() ) as $item_id => $on ) {
			if ( $on ) {
				$itens[ absint( $item_id ) ] = absint( $_POST['gilda_sol_qtd'][ $item_id ] ?? 1 );
			}
		}
		$result = gilda_sol_abrir( $order, $tipo, $motivo, $itens );
		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
			wp_safe_redirect( gilda_sol_form_url( $order ) );
			exit;
		}
		wc_add_notice(
			'devolucao' === $tipo
				? __( 'Pedido de devolução enviado. As instruções para enviar a peça estão abaixo e no seu e-mail.', 'gilda' )
				: __( 'Pedido de cancelamento enviado: ele está em análise e a gente responde por e-mail.', 'gilda' )
		);
		wp_safe_redirect( $order->get_view_order_url() . '#gilda-solicitar' );
		exit;
	}
);

// Tela do pedido: situação e formulário, antes dos detalhes.
add_action(
	'woocommerce_view_order',
	static function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		$sol = gilda_sol_get( $order );
		if ( $sol ) {
			gilda_sol_render_situacao( $order, $sol );
		}
		if ( gilda_sol_pode_cancelar( $order ) ) {
			gilda_sol_render_form( $order, 'cancelamento' );
		} elseif ( gilda_sol_pode_devolver( $order ) ) {
			gilda_sol_render_form( $order, 'devolucao' );
		}
	},
	5
);

/** Caixa com a situação da solicitação. */
function gilda_sol_render_situacao( WC_Order $order, array $sol ): void {
	$dev = 'devolucao' === $sol['tipo'];
	?>
	<section class="gilda-sol gilda-sol--<?php echo esc_attr( $sol['estado'] ); ?>" id="gilda-solicitar" aria-labelledby="gilda-sol-title">
		<h2 class="gilda-sol__title" id="gilda-sol-title"><?php echo esc_html( gilda_sol_estado_label_cliente( $sol ) ); ?></h2>
		<?php
		switch ( $sol['estado'] ) {
			case 'pendente':
				if ( ! $dev ) {
					echo '<p>' . esc_html( sprintf( 'Você pediu o cancelamento em %s e ele está em análise. A gente confere se o pacote ainda não saiu do ateliê: aprovado, devolvemos o valor inteiro (peças e frete) pela mesma forma de pagamento e avisamos por e-mail.', gilda_sol_data( (int) $sol['criada'] ) ) ) . '</p>';
					break;
				}
				echo '<p>' . esc_html( sprintf( 'Você pediu a devolução em %s de:', gilda_sol_data( (int) $sol['criada'] ) ) ) . '</p>';
				gilda_sol_render_itens( $order, (array) $sol['itens'] );
				if ( '' !== (string) ( $sol['codigo'] ?? '' ) ) {
					echo '<p class="gilda-sol__code"><span>' . esc_html__( 'Código de postagem dos Correios', 'gilda' ) . '</span><strong>' . esc_html( $sol['codigo'] ) . '</strong></p>';
				}
				echo '<h3 class="gilda-sol__subtitle">' . esc_html__( 'Como enviar', 'gilda' ) . '</h3>';
				echo wp_kses_post( wpautop( esc_html( gilda_sol_opcoes()['instrucoes'] ) ) );
				break;
			case 'recebida':
				echo '<p>' . esc_html__( 'A peça chegou aqui no ateliê. Assim que for conferida, fazemos o reembolso pela mesma forma de pagamento e você recebe um e-mail.', 'gilda' ) . '</p>';
				break;
			case 'aprovada':
				echo '<p>' . esc_html__( 'O pedido foi cancelado e o valor foi devolvido pela mesma forma de pagamento. No cartão, o prazo para aparecer na fatura depende do banco.', 'gilda' ) . '</p>';
				break;
			case 'concluida':
				echo '<p>' . esc_html( $dev ? __( 'Recebemos a peça e fizemos o reembolso. No cartão, o prazo para aparecer na fatura depende do banco.', 'gilda' ) : __( 'O pedido foi cancelado.', 'gilda' ) ) . '</p>';
				break;
			case 'recusada':
				echo '<p>' . esc_html( $dev ? __( 'Não conseguimos seguir com a devolução:', 'gilda' ) : __( 'Não conseguimos cancelar o pedido:', 'gilda' ) ) . '</p>';
				echo '<blockquote class="gilda-sol__answer">' . nl2br( esc_html( (string) ( $sol['resposta'] ?? '' ) ) ) . '</blockquote>';
				echo '<p class="gilda-sol__help">' . esc_html__( 'Quer conversar? Responda o e-mail que mandamos ou chame a gente no WhatsApp.', 'gilda' ) . '</p>';
				break;
		}
		?>
	</section>
	<?php
}

/** Lista simples das peças escolhidas. */
function gilda_sol_render_itens( WC_Order $order, array $itens ): void {
	echo '<ul class="gilda-sol__items">';
	foreach ( $itens as $id => $qty ) {
		$item = $order->get_item( (int) $id );
		if ( $item ) {
			echo '<li>' . esc_html( $item->get_name() ) . ' <span>× ' . (int) $qty . '</span></li>';
		}
	}
	echo '</ul>';
}

/** Formulário de cancelamento ou de devolução (fechado até a cliente abrir; aberto quando vem do botão). */
function gilda_sol_render_form( WC_Order $order, string $tipo ): void {
	$dev  = 'devolucao' === $tipo;
	$open = isset( $_GET['solicitar'] ) || ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ); // phpcs:ignore WordPress.Security
	$sol  = gilda_sol_get( $order );
	$id   = $sol ? 'gilda-solicitar-form' : 'gilda-solicitar';
	?>
	<details class="gilda-sol gilda-sol--form" id="<?php echo esc_attr( $id ); ?>"<?php echo $open ? ' open' : ''; ?>>
		<summary class="gilda-sol__summary"><?php echo esc_html( $dev ? __( 'Desistir da compra / devolver', 'gilda' ) : __( 'Pedir cancelamento', 'gilda' ) ); ?></summary>
		<form method="post" class="gilda-sol__form" action="<?php echo esc_url( $order->get_view_order_url() ); ?>">
			<?php if ( $dev ) : ?>
				<?php
				$fim  = gilda_sol_prazo_fim( $order );
				$left = gilda_sol_dias_restantes( $fim );
				?>
				<p class="gilda-sol__deadline">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: date, 2: days left */
							0 === $left ? 'Você pode desistir até hoje, %1$s.' : _n( 'Você pode desistir até %1$s (falta %2$d dia).', 'Você pode desistir até %1$s (faltam %2$d dias).', $left, 'gilda' ),
							gilda_sol_data( $fim ),
							$left
						)
					);
					?>
				</p>
				<p><?php esc_html_e( 'Pelo Código de Defesa do Consumidor, você tem 7 dias a partir do recebimento para desistir da compra, sem precisar explicar o motivo. O frete da devolução é por nossa conta e devolvemos o valor pago, com o frete da entrega se você devolver o pedido todo.', 'gilda' ); ?></p>
				<fieldset class="gilda-sol__pieces">
					<legend><?php esc_html_e( 'Quais peças você quer devolver?', 'gilda' ); ?></legend>
					<?php foreach ( gilda_sol_itens_devolviveis( $order ) as $item_id => $max ) : ?>
						<?php $item = $order->get_item( $item_id ); ?>
						<div class="gilda-sol__piece">
							<label>
								<input type="checkbox" name="gilda_sol_itens[<?php echo (int) $item_id; ?>]" value="1"<?php checked( 1 === count( gilda_sol_itens_devolviveis( $order ) ) ); ?>>
								<span><?php echo esc_html( $item->get_name() ); ?></span>
							</label>
							<?php if ( $max > 1 ) : ?>
								<label class="gilda-sol__qty"><?php esc_html_e( 'Quantidade', 'gilda' ); ?>
									<select name="gilda_sol_qtd[<?php echo (int) $item_id; ?>]">
										<?php for ( $q = $max; $q >= 1; $q-- ) : ?>
											<option value="<?php echo (int) $q; ?>"><?php echo (int) $q; ?></option>
										<?php endfor; ?>
									</select>
								</label>
							<?php else : ?>
								<input type="hidden" name="gilda_sol_qtd[<?php echo (int) $item_id; ?>]" value="1">
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</fieldset>
			<?php else : ?>
				<p><?php esc_html_e( 'Seu pedido ainda não foi enviado. Se mudou de ideia, peça o cancelamento: a gente confere e, se o pacote ainda não saiu do ateliê, cancela e devolve o valor pela mesma forma de pagamento.', 'gilda' ); ?></p>
			<?php endif; ?>
			<p class="gilda-sol__field">
				<label for="gilda-sol-motivo"><?php esc_html_e( 'Quer contar o motivo? (opcional)', 'gilda' ); ?></label>
				<textarea id="gilda-sol-motivo" name="gilda_sol_motivo" rows="3" maxlength="1000"></textarea>
			</p>
			<input type="hidden" name="gilda_sol_tipo" value="<?php echo esc_attr( $tipo ); ?>">
			<input type="hidden" name="gilda_sol_pedido" value="<?php echo (int) $order->get_id(); ?>">
			<?php wp_nonce_field( 'gilda_sol_' . $order->get_id(), '_gilda_sol', false ); ?>
			<button type="submit" class="button gilda-sol__submit"><?php echo esc_html( $dev ? __( 'Pedir devolução', 'gilda' ) : __( 'Pedir cancelamento', 'gilda' ) ); ?></button>
		</form>
	</details>
	<?php
}

// Visual, só em Minha conta.
add_action(
	'wp_head',
	static function () {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		?>
		<style id="gilda-solicitacoes">
		.woocommerce-account .gilda-sol { background: var(--gilda-acc-white, #fff); border: 1px solid var(--gilda-sand, #d9d3c2); border-top: 3px solid var(--gilda-acc-terracotta, #77270C); margin: 0 0 28px; padding: 22px 24px; color: var(--gilda-acc-ink, #241A16); }
		.woocommerce-account .gilda-sol--recusada { border-top-color: #8A6D00; }
		.woocommerce-account .gilda-sol--aprovada, .woocommerce-account .gilda-sol--concluida { border-top-color: #3E4519; }
		.woocommerce-account .gilda-sol__title { font: italic 400 26px/1.2 var(--gilda-acc-serif, Georgia, serif); margin: 0 0 10px; text-transform: lowercase; }
		.woocommerce-account .gilda-sol__title::after { content: ';'; }
		.woocommerce-account .gilda-sol__subtitle { font: 400 19px/1.3 var(--gilda-acc-serif, Georgia, serif); color: var(--gilda-acc-terracotta, #77270C); margin: 18px 0 8px; }
		.woocommerce-account .gilda-sol p { margin: 0 0 12px; line-height: 1.6; }
		.woocommerce-account .gilda-sol__items { margin: 0 0 14px 18px; }
		.woocommerce-account .gilda-sol__items span { color: var(--gilda-acc-ink-soft, #6B5D54); }
		.woocommerce-account .gilda-sol__code { background: var(--gilda-acc-cream, #F7F5E9); padding: 14px 16px; }
		.woocommerce-account .gilda-sol__code span { display: block; font-size: 12px; letter-spacing: .1em; text-transform: uppercase; color: var(--gilda-acc-ink-soft, #6B5D54); }
		.woocommerce-account .gilda-sol__code strong { font: 400 24px/1.3 var(--gilda-acc-serif, Georgia, serif); letter-spacing: .06em; color: var(--gilda-acc-terracotta, #77270C); }
		.woocommerce-account .gilda-sol__answer { background: var(--gilda-acc-cream, #F7F5E9); border-left: 3px solid var(--gilda-sand, #d9d3c2); margin: 0 0 12px; padding: 12px 16px; font-style: normal; }
		.woocommerce-account .gilda-sol--form { padding: 0; border-top-width: 1px; }
		.woocommerce-account .gilda-sol__summary { cursor: pointer; list-style: none; padding: 18px 24px; font: 500 13px/1.2 var(--gilda-acc-sans, inherit); letter-spacing: .12em; text-transform: uppercase; color: var(--gilda-acc-terracotta, #77270C); }
		.woocommerce-account .gilda-sol__summary::-webkit-details-marker { display: none; }
		.woocommerce-account .gilda-sol__summary::after { content: '+'; float: right; font-size: 18px; line-height: 1; }
		.woocommerce-account .gilda-sol--form[open] .gilda-sol__summary::after { content: '–'; }
		.woocommerce-account .gilda-sol__form { padding: 0 24px 24px; }
		.woocommerce-account .gilda-sol__deadline { font: 400 19px/1.4 var(--gilda-acc-serif, Georgia, serif); color: var(--gilda-acc-terracotta, #77270C); }
		.woocommerce-account .gilda-sol__pieces { border: 0; margin: 0 0 16px; padding: 0; }
		.woocommerce-account .gilda-sol__pieces legend { font-weight: 500; margin: 0 0 8px; padding: 0; }
		.woocommerce-account .gilda-sol__piece { align-items: center; border-top: 1px solid var(--gilda-sand, #d9d3c2); display: flex; flex-wrap: wrap; gap: 8px 18px; justify-content: space-between; padding: 10px 0; }
		.woocommerce-account .gilda-sol__piece label { align-items: center; display: flex; gap: 10px; cursor: pointer; }
		.woocommerce-account .gilda-sol__piece input[type=checkbox] { width: 20px; height: 20px; accent-color: var(--gilda-acc-terracotta, #77270C); }
		.woocommerce-account .gilda-sol__qty select { margin-left: 8px; min-height: 40px; }
		.woocommerce-account .gilda-sol__field label { display: block; font-weight: 500; margin: 0 0 6px; }
		.woocommerce-account .gilda-sol__field textarea { width: 100%; box-sizing: border-box; min-height: 88px; padding: 10px 12px; border: 1px solid var(--gilda-sand, #d9d3c2); font: inherit; }
		.woocommerce-account .gilda-sol-tag { display: block; margin-top: 4px; font-size: 12.5px; font-weight: 500; color: var(--gilda-acc-terracotta, #77270C); }
		.woocommerce-account .gilda-sol-tag--recusada { color: #8A6D00; }
		</style>
		<?php
	},
	100
);
