<?php
/**
 * Painel das donas: Pedidos → "Cancelamentos e devoluções" (fila com contador no menu), a tela de resposta de
 * cada pedido (aprovar, recusar, código de postagem, peça recebida), as instruções de devolução e o prazo, e o
 * destaque na tela do pedido e na lista de pedidos.
 *
 * Aprovar o cancelamento chama gilda_sol_aprovar_cancelamento() (nucleo.php): reembolso pelo WooCommerce, com
 * estorno pela API da SumUp no cartão (Gilda_Gateway_SumUp_Refund) e só registro no Pix (estornado antes no
 * app/site da SumUp, como orienta o botão Reembolso) e em meios sem estorno automático.
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

/** Endereço da fila (com o pedido aberto, se houver). */
function gilda_sol_admin_url( int $order_id = 0, array $args = array() ): string {
	$base = admin_url( 'admin.php?page=' . GILDA_SOL_PAGE );
	return add_query_arg( array_merge( $order_id ? array( 'pedido' => $order_id ) : array(), $args ), $base );
}

/* -------------------------------------------------------------------------
 * Menu: Pedidos → Cancelamentos e devoluções (com contador)
 * ---------------------------------------------------------------------- */

add_action(
	'admin_menu',
	static function () {
		$count = function_exists( 'wc_get_orders' ) ? gilda_sol_contar_abertas() : 0;
		$badge = $count ? sprintf( ' <span class="awaiting-mod count-%1$d gilda-sol-count"><span class="pending-count">%1$d</span></span>', $count ) : '';
		$label = 'Cancelamentos e devoluções';
		$hook  = add_submenu_page( 'woocommerce', $label, $label . $badge, 'edit_shop_orders', GILDA_SOL_PAGE, 'gilda_sol_screen' );
		add_action( 'load-' . $hook, 'gilda_sol_load' );

		// Menu enxuto da dona (gilda-painel/role.php, prioridade 9999): o item entra em Pedidos.
		if ( function_exists( 'gilda_is_owner' ) && gilda_is_owner() ) {
			global $submenu, $menu;
			$orders = 'edit.php?post_type=shop_order';
			if ( isset( $submenu[ $orders ] ) ) {
				$submenu[ $orders ][] = array( $label . $badge, 'edit_shop_orders', 'admin.php?page=' . GILDA_SOL_PAGE, $label ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
			// Contador também no próprio "Pedidos" (visível com o menu fechado).
			if ( $count ) {
				foreach ( (array) $menu as $i => $item ) {
					if ( isset( $item[2] ) && $orders === $item[2] ) {
						// Só o número no texto (a seta vem do CSS abaixo): o rótulo do menu continua "Pedidos N", como os outros contadores.
						$menu[ $i ][0] .= sprintf( ' <span class="awaiting-mod gilda-sol-count gilda-sol-count--menu" title="%2$s" aria-label="%2$s"><span class="pending-count">%1$d</span></span>', $count, esc_attr( sprintf( _n( '%d cancelamento ou devolução esperando resposta', '%d cancelamentos ou devoluções esperando resposta', $count, 'gilda' ), $count ) ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
					}
				}
			}
		}
	},
	10001
);

// Seta "↩" antes do número no selo de "Pedidos" (fora do texto, para não mudar o rótulo do menu).
add_action(
	'admin_head',
	static function () {
		echo '<style>#adminmenu .gilda-sol-count--menu .pending-count::before{content:"\21A9\00a0"}</style>' . "\n";
	}
);

function gilda_sol_load(): void {
	if ( function_exists( 'gilda_painel_enqueue_ui' ) ) {
		gilda_painel_enqueue_ui();
	}
	wp_enqueue_style( 'gilda-solicitacoes', GILDA_SOL_URL . 'painel.css', array(), (string) @filemtime( GILDA_SOL_DIR . 'painel.css' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
}

// Na tela da fila, o menu da dona acende "Pedidos → Cancelamentos e devoluções".
add_action(
	'admin_footer',
	static function () {
		global $plugin_page;
		if ( GILDA_SOL_PAGE !== $plugin_page || ! function_exists( 'gilda_is_owner' ) || ! gilda_is_owner() ) {
			return;
		}
		?>
		<script>
		( function () {
			var item = document.querySelector( '#adminmenu a[href="edit.php?post_type=shop_order"]' );
			var li = item && item.closest( 'li.menu-top' );
			if ( ! li ) { return; }
			document.querySelectorAll( '#adminmenu li.wp-has-current-submenu' ).forEach( function ( other ) {
				other.classList.remove( 'wp-has-current-submenu', 'wp-menu-open' );
				other.classList.add( 'wp-not-current-submenu' );
			} );
			li.classList.remove( 'wp-not-current-submenu' );
			li.classList.add( 'wp-has-current-submenu', 'wp-menu-open' );
			item.classList.add( 'wp-has-current-submenu' );
			var sub = li.querySelector( '.wp-submenu a[href*="page=<?php echo esc_js( GILDA_SOL_PAGE ); ?>"]' );
			if ( sub ) { sub.parentNode.classList.add( 'current' ); sub.setAttribute( 'aria-current', 'page' ); }
		} )();
		</script>
		<?php
	}
);

/* -------------------------------------------------------------------------
 * Ações (admin-post)
 * ---------------------------------------------------------------------- */

/** Confere permissão e nonce e devolve o pedido. */
function gilda_sol_admin_order(): WC_Order {
	$order_id = absint( $_POST['pedido'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! current_user_can( 'edit_shop_orders' ) ) {
		wp_die( 'Sem permissão.', 403 );
	}
	check_admin_referer( 'gilda_sol_acao_' . $order_id );
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		wp_die( 'Pedido não encontrado.' );
	}
	return $order;
}

/** Volta para a tela do pedido na fila, com o resultado. */
function gilda_sol_admin_back( WC_Order $order, $result, string $ok ): void {
	if ( is_wp_error( $result ) ) {
		set_transient( 'gilda_sol_err_' . get_current_user_id(), $result->get_error_message(), 120 );
		wp_safe_redirect( gilda_sol_admin_url( $order->get_id(), array( 'erro' => 1 ) ) );
	} else {
		wp_safe_redirect( gilda_sol_admin_url( $order->get_id(), array( 'feito' => $ok ) ) );
	}
	exit;
}

add_action(
	'admin_post_gilda_sol_aprovar',
	static function () {
		$order = gilda_sol_admin_order();
		gilda_sol_admin_back( $order, gilda_sol_aprovar_cancelamento( $order, ! empty( $_POST['ja_devolvido'] ) ), 'aprovado' ); // phpcs:ignore WordPress.Security.NonceVerification
	}
);
add_action(
	'admin_post_gilda_sol_recusar',
	static function () {
		$order = gilda_sol_admin_order();
		gilda_sol_admin_back( $order, gilda_sol_recusar( $order, sanitize_textarea_field( wp_unslash( $_POST['justificativa'] ?? '' ) ) ), 'recusado' ); // phpcs:ignore WordPress.Security.NonceVerification
	}
);
add_action(
	'admin_post_gilda_sol_recebida',
	static function () {
		$order = gilda_sol_admin_order();
		gilda_sol_admin_back( $order, gilda_sol_marcar_recebida( $order ), 'recebida' );
	}
);
add_action(
	'admin_post_gilda_sol_codigo',
	static function () {
		$order = gilda_sol_admin_order();
		gilda_sol_admin_back( $order, gilda_sol_definir_codigo( $order, sanitize_text_field( wp_unslash( $_POST['codigo'] ?? '' ) ) ), 'codigo' ); // phpcs:ignore WordPress.Security.NonceVerification
	}
);
add_action(
	'admin_post_gilda_sol_opcoes',
	static function () {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( 'Sem permissão.', 403 );
		}
		check_admin_referer( 'gilda_sol_opcoes' );
		update_option(
			'gilda_solicitacoes_opcoes',
			array(
				'dias'       => max( 7, absint( $_POST['dias'] ?? 7 ) ),
				'instrucoes' => sanitize_textarea_field( wp_unslash( $_POST['instrucoes'] ?? '' ) ),
			),
			false
		);
		wp_safe_redirect( gilda_sol_admin_url( 0, array( 'feito' => 'opcoes' ) ) . '#gilda-sol-opcoes' );
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Tela
 * ---------------------------------------------------------------------- */

/** Mensagem do resultado da última ação. */
function gilda_sol_admin_messages(): void {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( isset( $_GET['erro'] ) ) {
		$msg = (string) get_transient( 'gilda_sol_err_' . get_current_user_id() );
		delete_transient( 'gilda_sol_err_' . get_current_user_id() );
		echo '<div class="gilda-notice gilda-notice--err notice-error" role="alert"><p>' . esc_html( $msg ? $msg : 'Não deu certo. Tente de novo.' ) . '</p></div>';
	}
	$ok = array(
		'aprovado' => 'Cancelamento aprovado. O reembolso foi registrado, as peças voltaram ao estoque e a cliente recebeu o e-mail.',
		'recusado' => 'Recusado. A cliente recebeu o e-mail com a justificativa.',
		'recebida' => 'Marcado como recebido. Agora faça o reembolso pelo botão "Reembolso" do pedido.',
		'codigo'   => 'As instruções de devolução foram enviadas de novo para a cliente.',
		'opcoes'   => 'Instruções e prazo salvos.',
	);
	$done = sanitize_key( wp_unslash( $_GET['feito'] ?? '' ) );
	if ( isset( $ok[ $done ] ) ) {
		echo '<div class="gilda-notice gilda-notice--ok notice-success" role="status"><p>' . esc_html( $ok[ $done ] ) . '</p></div>';
	}
	// phpcs:enable
}

function gilda_sol_screen(): void {
	$order_id = absint( $_GET['pedido'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( $order && gilda_sol_get( $order ) ) {
		gilda_sol_screen_pedido( $order );
		return;
	}
	$abertas = gilda_sol_abertas();
	?>
	<div class="wrap gilda-panel gilda-sol-admin">
		<header class="gilda-page-head">
			<h1 class="gilda-display">cancelamentos e devoluções;</h1>
			<p class="gilda-lead">Pedidos em que a cliente pediu para cancelar (antes do envio) ou para devolver (direito de arrependimento: 7 dias a partir do recebimento). Abra cada um para responder.</p>
		</header>
		<?php gilda_sol_admin_messages(); ?>

		<section class="gilda-card" aria-labelledby="gilda-sol-open-title">
			<h2 class="gilda-h2" id="gilda-sol-open-title">Esperando resposta <span class="gilda-sol-admin__n"><?php echo (int) count( $abertas ); ?></span></h2>
			<?php if ( ! $abertas ) : ?>
				<p class="gilda-empty">Nenhum pedido de cancelamento ou devolução esperando resposta.</p>
			<?php else : ?>
				<ul class="gilda-sol-admin__list">
					<?php foreach ( $abertas as $o ) : ?>
						<?php gilda_sol_admin_row( $o ); ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<?php $respondidas = gilda_sol_respondidas(); ?>
		<?php if ( $respondidas ) : ?>
			<section class="gilda-card" aria-labelledby="gilda-sol-done-title">
				<h2 class="gilda-h2" id="gilda-sol-done-title">Já respondidos</h2>
				<ul class="gilda-sol-admin__list gilda-sol-admin__list--done">
					<?php foreach ( $respondidas as $o ) : ?>
						<?php gilda_sol_admin_row( $o ); ?>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php $opts = gilda_sol_opcoes(); ?>
		<section class="gilda-card" id="gilda-sol-opcoes" aria-labelledby="gilda-sol-opts-title">
			<h2 class="gilda-h2" id="gilda-sol-opts-title">Instruções de devolução</h2>
			<p class="gilda-muted">A cliente vê este texto na tela do pedido e recebe por e-mail logo que pede a devolução. Diga como ela vai mandar a peça (código de postagem dos Correios, que vocês mandam depois na tela do pedido, ou outro jeito). Pelo Código de Defesa do Consumidor, no arrependimento o frete da devolução é da loja.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gilda_sol_opcoes">
				<?php wp_nonce_field( 'gilda_sol_opcoes' ); ?>
				<p class="gilda-field">
					<label class="gilda-label" for="gilda-sol-instrucoes">Texto das instruções</label>
					<textarea class="gilda-input" id="gilda-sol-instrucoes" name="instrucoes" rows="8"><?php echo esc_textarea( $opts['instrucoes'] ); ?></textarea>
				</p>
				<p class="gilda-field">
					<label class="gilda-label" for="gilda-sol-dias">Prazo para desistir (dias corridos depois do recebimento)</label>
					<input class="gilda-input gilda-sol-admin__days" type="number" id="gilda-sol-dias" name="dias" min="7" max="90" value="<?php echo (int) $opts['dias']; ?>">
					<span class="gilda-help">Mínimo 7, o da lei. Sem a entrega confirmada pelos Correios, o prazo conta de quando o pedido foi marcado Concluído.</span>
				</p>
				<button type="submit" class="gilda-btn">Salvar instruções</button>
			</form>
		</section>
	</div>
	<?php
}

/** Uma linha da fila. */
function gilda_sol_admin_row( WC_Order $o ): void {
	$sol = gilda_sol_get( $o );
	if ( ! $sol ) {
		return;
	}
	$dev = 'devolucao' === $sol['tipo'];
	?>
	<li class="gilda-sol-admin__row" data-pedido="<?php echo (int) $o->get_id(); ?>">
		<a class="gilda-sol-admin__link" href="<?php echo esc_url( gilda_sol_admin_url( $o->get_id() ) ); ?>">
			<span class="gilda-sol-admin__num">#<?php echo esc_html( $o->get_order_number() ); ?></span>
			<span class="gilda-sol-admin__who">
				<strong><?php echo esc_html( trim( $o->get_formatted_billing_full_name() ) ); ?></strong>
				<span><?php echo esc_html( sprintf( 'Solicitado em %s · %s', gilda_sol_data( (int) $sol['criada'] ), wp_strip_all_tags( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) ) ) ); ?></span>
				<?php if ( '' !== (string) $sol['motivo'] ) : ?>
					<em><?php echo esc_html( wp_trim_words( $sol['motivo'], 18 ) ); ?></em>
				<?php endif; ?>
			</span>
			<span class="gilda-tag gilda-sol-admin__tipo gilda-sol-admin__tipo--<?php echo esc_attr( $sol['tipo'] ); ?>"><?php echo esc_html( gilda_sol_estado_label( $sol ) ); ?></span>
			<span class="gilda-sol-admin__go" aria-hidden="true"><?php echo gilda_sol_is_open( $sol ) ? 'Responder →' : 'Ver →'; ?></span>
		</a>
	</li>
	<?php
}

/** Tela de resposta de um pedido. */
function gilda_sol_screen_pedido( WC_Order $order ): void {
	$sol   = gilda_sol_get( $order );
	$dev   = 'devolucao' === $sol['tipo'];
	$id    = $order->get_id();
	$mode  = gilda_sol_modo_estorno( $order );
	$left  = max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );
	$money = wp_strip_all_tags( wc_price( $left, array( 'currency' => $order->get_currency() ) ) );
	$form  = static function ( string $action ) use ( $id ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="pedido" value="' . (int) $id . '">';
		wp_nonce_field( 'gilda_sol_acao_' . $id );
	};
	$post  = admin_url( 'admin-post.php' );
	?>
	<div class="wrap gilda-panel gilda-sol-admin gilda-sol-admin--pedido">
		<a class="gilda-back" href="<?php echo esc_url( gilda_sol_admin_url() ); ?>">← Cancelamentos e devoluções</a>
		<header class="gilda-page-head">
			<p class="gilda-eyebrow"><?php echo esc_html( gilda_sol_estado_label( $sol ) ); ?></p>
			<h1 class="gilda-display"><?php echo esc_html( sprintf( 'pedido #%s;', $order->get_order_number() ) ); ?></h1>
		</header>
		<?php gilda_sol_admin_messages(); ?>

		<section class="gilda-card">
			<h2 class="gilda-h2"><?php echo esc_html( $dev ? 'O que a cliente pediu: devolução' : 'O que a cliente pediu: cancelamento' ); ?></h2>
			<dl class="gilda-sol-admin__facts">
				<dt>Cliente</dt><dd><?php echo esc_html( trim( $order->get_formatted_billing_full_name() ) . ' · ' . $order->get_billing_email() ); ?></dd>
				<dt>Pedido</dt><dd><?php echo esc_html( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ) . ' · ' . $order->get_payment_method_title() . ' · ' . wc_get_order_status_name( $order->get_status() ) ); ?> · <a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">Abrir o pedido</a></dd>
				<dt>Solicitado em</dt><dd><?php echo esc_html( gilda_sol_data( (int) $sol['criada'] ) ); ?></dd>
				<?php if ( $dev && ! empty( $sol['prazo'] ) ) : ?>
					<dt>Prazo do arrependimento</dt><dd>até <?php echo esc_html( gilda_sol_data( (int) $sol['prazo'] ) ); ?> (pedido dentro do prazo)</dd>
				<?php endif; ?>
				<dt>Motivo</dt><dd><?php echo '' !== (string) $sol['motivo'] ? nl2br( esc_html( $sol['motivo'] ) ) : '<span class="gilda-muted">Não informado.</span>'; ?></dd>
				<?php if ( $dev ) : ?>
					<dt>Peças</dt>
					<dd><ul class="gilda-sol-admin__pieces">
						<?php foreach ( gilda_sol_email_itens( $order, (array) $sol['itens'] ) as $item ) : ?>
							<li><strong><?php echo esc_html( $item['name'] ); ?></strong> × <?php echo (int) $item['qty']; ?><?php echo '' !== $item['meta'] ? ' <span class="gilda-muted">(' . esc_html( $item['meta'] ) . ')</span>' : ''; ?></li>
						<?php endforeach; ?>
					</ul></dd>
					<?php if ( '' !== (string) ( $sol['codigo'] ?? '' ) ) : ?>
						<dt>Código de postagem</dt><dd><?php echo esc_html( $sol['codigo'] ); ?></dd>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( 'recusada' === $sol['estado'] ) : ?>
					<dt>Justificativa enviada</dt><dd><?php echo nl2br( esc_html( (string) $sol['resposta'] ) ); ?></dd>
				<?php endif; ?>
				<?php if ( ! empty( $sol['respondida'] ) ) : ?>
					<dt>Respondido em</dt><dd><?php echo esc_html( gilda_sol_data( (int) $sol['respondida'] ) ); ?></dd>
				<?php endif; ?>
			</dl>
		</section>

		<?php if ( ! $dev && 'pendente' === $sol['estado'] ) : ?>
			<?php if ( gilda_sol_foi_enviado( $order ) ) : ?>
				<div class="gilda-notice notice-warning" data-gilda-keep><p><strong>Atenção:</strong> este pedido já tem etiqueta, código de rastreio ou está Concluído. Se o pacote já saiu, recuse e explique; a cliente pode pedir a devolução quando receber.</p></div>
			<?php endif; ?>
			<div class="gilda-sol-admin__decide">
				<section class="gilda-card gilda-sol-admin__approve">
					<h2 class="gilda-h2">Aprovar o cancelamento</h2>
					<form method="post" action="<?php echo esc_url( $post ); ?>">
						<?php $form( 'gilda_sol_aprovar' ); ?>
						<?php if ( 'api' === $mode ) : ?>
							<p><?php echo esc_html( sprintf( 'Pago com cartão pela SumUp. Ao aprovar, %s voltam para o cartão da cliente pela SumUp, as peças voltam ao estoque, o pedido fica Reembolsado e a cliente recebe o e-mail de reembolso.', $money ) ); ?></p>
							<p class="gilda-muted">Se a SumUp recusar o estorno, nada é registrado e o motivo aparece aqui.</p>
						<?php elseif ( 'pix' === $mode ) : ?>
							<p>Pago com Pix. A SumUp só devolve Pix pelo app ou pelo site dela:</p>
							<ol class="gilda-sol-admin__steps">
								<li>Na SumUp: Vendas → abra a venda → Estornar (<?php echo esc_html( $money ); ?>).<?php echo '' !== (string) $order->get_transaction_id() ? ' Código da venda: <strong>' . esc_html( $order->get_transaction_id() ) . '</strong>.' : ''; ?> <a href="https://me.sumup.com/" target="_blank" rel="noopener noreferrer">Abrir a SumUp ↗</a></li>
								<li>Volte aqui, marque a caixa abaixo e aprove. O reembolso é registrado na loja, as peças voltam ao estoque e a cliente recebe o e-mail.</li>
							</ol>
							<label class="gilda-check"><input type="checkbox" name="ja_devolvido" value="1" required> Já estornei o Pix na SumUp</label>
						<?php else : ?>
							<p><?php echo esc_html( sprintf( 'Este pagamento (%s) não tem estorno automático. Devolva %s à cliente por fora, marque a caixa e aprove: o reembolso é registrado na loja, as peças voltam ao estoque e a cliente recebe o e-mail.', $order->get_payment_method_title(), $money ) ); ?></p>
							<label class="gilda-check"><input type="checkbox" name="ja_devolvido" value="1" required> Já devolvi o dinheiro à cliente</label>
						<?php endif; ?>
						<p><button type="submit" class="gilda-btn gilda-sol-admin__approve-btn"><?php echo esc_html( 'api' === $mode ? sprintf( 'Aprovar e estornar %s', $money ) : 'Aprovar cancelamento' ); ?></button></p>
					</form>
				</section>
				<?php gilda_sol_admin_decline_form( $order, $form, $post ); ?>
			</div>
		<?php elseif ( $dev && 'pendente' === $sol['estado'] ) : ?>
			<div class="gilda-sol-admin__decide">
				<section class="gilda-card">
					<h2 class="gilda-h2">1. Mandar o código de postagem</h2>
					<p>A cliente já recebeu as instruções. Quando tiverem o código de postagem reversa dos Correios, ponham aqui: ela recebe de novo o e-mail, agora com o código.</p>
					<form method="post" action="<?php echo esc_url( $post ); ?>">
						<?php $form( 'gilda_sol_codigo' ); ?>
						<p class="gilda-field">
							<label class="gilda-label" for="gilda-sol-codigo">Código de postagem</label>
							<input class="gilda-input" type="text" id="gilda-sol-codigo" name="codigo" value="<?php echo esc_attr( (string) ( $sol['codigo'] ?? '' ) ); ?>" maxlength="40" autocomplete="off">
						</p>
						<button type="submit" class="gilda-btn gilda-btn--ghost">Mandar para a cliente</button>
					</form>
				</section>
				<section class="gilda-card">
					<h2 class="gilda-h2">2. A peça chegou?</h2>
					<p>Confiram a peça. Se estiver tudo certo, marquem como recebida e depois façam o reembolso pelo botão "Reembolso" do pedido.</p>
					<form method="post" action="<?php echo esc_url( $post ); ?>">
						<?php $form( 'gilda_sol_recebida' ); ?>
						<button type="submit" class="gilda-btn">Marcar como recebida</button>
					</form>
				</section>
			</div>
			<?php gilda_sol_admin_decline_form( $order, $form, $post ); ?>
		<?php elseif ( $dev && 'recebida' === $sol['estado'] ) : ?>
			<section class="gilda-card gilda-sol-admin__refund">
				<h2 class="gilda-h2">Fazer o reembolso</h2>
				<p>Abram o pedido e cliquem em <strong>Reembolso</strong>, logo abaixo das peças:</p>
				<ul class="gilda-sol-admin__steps">
					<li>Ponham a quantidade das peças devolvidas e deixem marcado <strong>Repor os itens</strong> (a peça volta ao estoque).</li>
					<li>Se ela devolveu o pedido todo, incluam também o frete da entrega (ou usem <strong>Preencher tudo</strong>): no arrependimento a lei manda devolver o valor total pago.</li>
					<li>Cartão: "Reembolsar … via Cartão ou Pix" estorna na SumUp. Pix: estornem no app da SumUp e usem "Reembolsar manualmente".</li>
				</ul>
				<p>Feito o reembolso, a cliente recebe o e-mail e a devolução sai desta fila sozinha.</p>
				<p><a class="gilda-btn" href="<?php echo esc_url( $order->get_edit_order_url() . '#woocommerce-order-items' ); ?>">Abrir o pedido para reembolsar</a></p>
			</section>
			<?php gilda_sol_admin_decline_form( $order, $form, $post ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/** Caixa "Recusar". */
function gilda_sol_admin_decline_form( WC_Order $order, callable $form, string $post ): void {
	$sol = gilda_sol_get( $order );
	$dev = 'devolucao' === $sol['tipo'];
	?>
	<section class="gilda-card gilda-sol-admin__decline">
		<h2 class="gilda-h2"><?php echo esc_html( $dev ? 'Recusar a devolução' : 'Recusar o cancelamento' ); ?></h2>
		<form method="post" action="<?php echo esc_url( $post ); ?>">
			<?php $form( 'gilda_sol_recusar' ); ?>
			<p class="gilda-field">
				<label class="gilda-label" for="gilda-sol-justificativa">Por quê? A cliente recebe este texto por e-mail.</label>
				<textarea class="gilda-input" id="gilda-sol-justificativa" name="justificativa" rows="4" required placeholder="<?php echo esc_attr( $dev ? 'Ex.: a peça chegou com sinais de uso e sem as etiquetas.' : 'Ex.: o pedido já tinha sido postado nos Correios. Quando receber, você pode pedir a devolução pela sua conta.' ); ?>"></textarea>
			</p>
			<button type="submit" class="gilda-btn gilda-btn--danger">Recusar e avisar a cliente</button>
		</form>
	</section>
	<?php
}

/* -------------------------------------------------------------------------
 * Tela do pedido e lista de pedidos: o mesmo destaque
 * ---------------------------------------------------------------------- */

/** O pedido aberto na tela de edição (HPOS ou post), ou null. */
function gilda_sol_current_order(): ?WC_Order {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'shop_order' ), true ) ) {
		return null;
	}
	// phpcs:disable WordPress.Security.NonceVerification
	$id = 'shop_order' === $screen->id ? absint( $_GET['post'] ?? 0 ) : ( 'edit' === ( $_GET['action'] ?? '' ) ? absint( $_GET['id'] ?? 0 ) : 0 );
	// phpcs:enable
	$order = $id ? wc_get_order( $id ) : null;
	return $order instanceof WC_Order ? $order : null;
}

add_action(
	'all_admin_notices',
	static function () {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = gilda_sol_current_order();
		if ( $order ) {
			$sol = gilda_sol_get( $order );
			if ( gilda_sol_is_open( $sol ) ) {
				printf(
					'<div class="notice notice-warning gilda-sol-banner" data-gilda-keep><p><strong>%1$s.</strong> %2$s <a class="button button-primary" href="%3$s">%4$s</a></p></div>',
					esc_html( gilda_sol_estado_label( $sol ) ),
					esc_html( 'devolucao' === $sol['tipo'] ? ( 'recebida' === $sol['estado'] ? 'A peça chegou: falta o reembolso (botão Reembolso, abaixo das peças).' : 'A cliente quer devolver peças deste pedido (direito de arrependimento).' ) : 'A cliente pediu para cancelar este pedido antes do envio.' ),
					esc_url( gilda_sol_admin_url( $order->get_id() ) ),
					esc_html__( 'Responder', 'gilda' )
				);
			}
			return;
		}
		$screen = get_current_screen();
		$list   = $screen && ( 'edit-shop_order' === $screen->id || ( 'woocommerce_page_wc-orders' === $screen->id && empty( $_GET['action'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$home   = $screen && false !== strpos( $screen->id, 'gilda-painel' );
		$count  = ( $list || $home ) ? gilda_sol_contar_abertas() : 0;
		if ( $count ) {
			printf(
				'<div class="notice notice-warning gilda-sol-banner" data-gilda-keep><p><strong>%1$s</strong> <a class="button button-primary" href="%2$s">%3$s</a></p></div>',
				esc_html( sprintf( _n( '%d pedido de cancelamento ou devolução esperando resposta.', '%d pedidos de cancelamento ou devolução esperando resposta.', $count, 'gilda' ), $count ) ),
				esc_url( gilda_sol_admin_url() ),
				esc_html__( 'Ver a fila', 'gilda' )
			);
		}
	},
	5
);

// Caixa na lateral da tela do pedido: a situação, sempre que houver solicitação (aberta ou respondida).
add_action(
	'add_meta_boxes',
	static function () {
		$order  = gilda_sol_current_order();
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		if ( ! $order || ! gilda_sol_get( $order ) ) {
			return;
		}
		add_meta_box(
			'gilda-solicitacao',
			'Cancelamento / devolução',
			static function () use ( $order ) {
				$sol = gilda_sol_get( $order );
				echo '<p><strong>' . esc_html( gilda_sol_estado_label( $sol ) ) . '</strong><br>' . esc_html( sprintf( 'Pedido pela cliente em %s.', gilda_sol_data( (int) $sol['criada'] ) ) ) . '</p>';
				if ( '' !== (string) $sol['motivo'] ) {
					echo '<p><em>' . esc_html( $sol['motivo'] ) . '</em></p>';
				}
				printf( '<p><a class="button%2$s" href="%1$s">%3$s</a></p>', esc_url( gilda_sol_admin_url( $order->get_id() ) ), gilda_sol_is_open( $sol ) ? ' button-primary' : '', gilda_sol_is_open( $sol ) ? 'Responder' : 'Ver detalhes' );
			},
			$screen,
			'side',
			'high'
		);
	},
	20
);
