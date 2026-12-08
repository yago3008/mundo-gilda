<?php
/**
 * Clareza nas telas do WordPress/WooCommerce que a Dona da loja usa (só para gilda_dona):
 *
 * - Peças: a lista se chama "Peças" e o botão "+ Nova peça" (antes "Produtos" / "Adicionar novo produto");
 *   a coluna da estrelinha vira "Destaque no início".
 * - Pedidos: aparecem "Enviar para" (endereço e entrega) e o botão "Marcar como concluído"; somem
 *   "Origem" e "Cobrança". Na tela do pedido somem as caixas técnicas (atribuição, downloads, campos
 *   personalizados).
 * - Cupons: some a coluna "ID do produto".
 * - Dicas curtas no alto de Pedidos, do pedido, de Peças e de Cupons (o que cada coisa quer dizer e
 *   onde ficam reembolso, etiqueta, rastreio e a promoção em destaque).
 *
 * O visual (letra maior, ações das linhas sempre visíveis, botões com texto) está em assets/owner.css.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Peças: nomes que a dona usa ---------- */

add_action(
	'current_screen',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		$type = get_post_type_object( 'product' );
		if ( ! $type ) {
			return;
		}
		foreach (
			array(
				'name'               => 'Peças',
				'singular_name'      => 'Peça',
				'menu_name'          => 'Peças',
				'all_items'          => 'Todas as peças',
				'add_new'            => '+ Nova peça',
				'add_new_item'       => '+ Nova peça',
				'edit_item'          => 'Editar peça',
				'new_item'           => 'Nova peça',
				'view_item'          => 'Ver peça',
				'view_items'         => 'Ver peças',
				'search_items'       => 'Pesquisar peças',
				'not_found'          => 'Nenhuma peça encontrada.',
				'not_found_in_trash' => 'Nenhuma peça na lixeira.',
				'items_list'         => 'Lista de peças',
			) as $key => $label
		) {
			$type->labels->$key = $label;
		}
	}
);

add_filter(
	'manage_edit-product_columns',
	static function ( $columns ) {
		if ( gilda_is_owner() && isset( $columns['featured'] ) ) {
			$columns['featured'] = 'Destaque no início';
		}
		return $columns;
	},
	99
);

/* ---------- Colunas das listas ---------- */

add_filter(
	'hidden_columns',
	static function ( $hidden, $screen ) {
		if ( ! gilda_is_owner() || ! $screen ) {
			return $hidden;
		}
		$hidden = (array) $hidden;
		if ( in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
			$hidden = array_values( array_diff( $hidden, array( 'shipping_address', 'wc_actions' ) ) );
			// "Rastreio" só mostra o código (que também está no pedido); sem ela a lista cabe na tela.
			$hidden = array_unique( array_merge( $hidden, array( 'origin', 'billing_address', 'infixs-correios-automatico-tracking-column' ) ) );

		}
		if ( 'edit-shop_coupon' === $screen->id ) {
			$hidden = array_unique( array_merge( $hidden, array( 'products' ) ) );
		}
		return $hidden;
	},
	20,
	2
);

/* ---------- Tela do pedido: só as caixas que a dona usa ---------- */

add_action(
	'add_meta_boxes',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		foreach ( array( 'woocommerce_page_wc-orders', 'shop_order' ) as $screen ) {
			remove_meta_box( 'woocommerce-order-source-data', $screen, 'side' );
			remove_meta_box( 'woocommerce-order-downloads', $screen, 'normal' );
			remove_meta_box( 'order_custom', $screen, 'normal' );
			remove_meta_box( 'postcustom', $screen, 'normal' );
		}
	},
	999
);

/* ---------- Dicas no alto das telas ---------- */

/** Qual dica mostrar nesta tela ('' = nenhuma). */
function gilda_tip_for_screen(): string {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return '';
	}
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'woocommerce_page_wc-orders' === $screen->id ) {
		return in_array( $action, array( 'edit', 'new' ), true ) ? ( 'edit' === $action ? 'order' : '' ) : 'orders';
	}
	if ( 'edit-shop_order' === $screen->id ) {
		return 'orders';
	}
	if ( 'shop_order' === $screen->id && 'edit' === $action ) {
		return 'order';
	}
	if ( 'edit-product' === $screen->id ) {
		return 'products';
	}
	if ( 'edit-shop_coupon' === $screen->id ) {
		return 'coupons';
	}
	return '';
}

add_action(
	'all_admin_notices',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		$tip = gilda_tip_for_screen();
		if ( ! $tip ) {
			return;
		}
		echo '<div class="notice gilda-tip" data-gilda-tip="' . esc_attr( $tip ) . '">';
		switch ( $tip ) {
			case 'orders':
				?>
				<strong class="gilda-tip__title">Como ler os pedidos</strong>
				<ul>
					<li><strong>Processando</strong> = pago, falta separar e enviar.</li>
					<li><strong>Aguardando</strong> = esperando o pagamento cair (Pix ou cartão em análise).</li>
					<li><strong>Concluído</strong> = já enviado. Use o botão <strong>✓ Marcar como concluído</strong> depois de postar.</li>
					<li>Clique no <strong>número do pedido</strong> para ver tudo, imprimir a etiqueta, pôr o rastreio ou fazer <strong>reembolso</strong>.</li>
				</ul>
				<?php
				break;
			case 'order':
				?>
				<strong class="gilda-tip__title">O que dá para fazer aqui</strong>
				<ul>
					<li><strong>Mudar a situação:</strong> escolha em <em>Status</em> e clique em <strong>Atualizar</strong> (à direita).</li>
					<li><strong>Devolver dinheiro:</strong> botão <a href="#woocommerce-order-items" data-gilda-scroll=".refund-items">Reembolso</a>, logo abaixo das peças.</li>
					<li><strong>Etiqueta e rastreio:</strong> caixas <em>Etiqueta e Declaração</em> e <em>Código de Rastreio</em>, à direita.</li>
					<li><strong>Reenviar e-mail à cliente:</strong> em <em>Ações do pedido</em>, escolha e clique na setinha.</li>
				</ul>
				<?php
				break;
			case 'products':
				?>
				<strong class="gilda-tip__title">Peças</strong>
				<ul>
					<li>Para cadastrar, use <a href="<?php echo esc_url( gilda_peca_edit_url() ); ?>"><strong>+ Nova peça</strong></a>.</li>
					<li>Clique no <strong>nome</strong> (ou em <em>Editar</em>) para mudar fotos, preço, cores, tamanhos e estoque.</li>
					<li><strong>Destaque no início</strong>: clique na estrela para pôr ou tirar a peça da página inicial.</li>
					<li>Quem pediu aviso de peça esgotada: <a href="<?php echo esc_url( admin_url( 'admin.php?page=gilda-stock-alerts' ) ); ?>">Avise-me</a>.</li>
				</ul>
				<?php
				break;
			case 'coupons':
				$promo = function_exists( 'gilda_promo_message' ) ? gilda_promo_message() : '';
				?>
				<strong class="gilda-tip__title">Promoção em destaque</strong>
				<p><?php echo $promo ? 'Hoje o site anuncia: <strong>' . esc_html( $promo ) . '</strong>.' : 'Hoje o site não anuncia nenhum cupom.'; ?> Para trocar o cupom anunciado na faixa do topo e no banner:</p>
				<a class="gilda-tip__go" href="<?php echo esc_url( admin_url( 'admin.php?page=' . GILDA_PROMO_PAGE ) ); ?>">Escolher a promoção em destaque →</a>
				<?php
				break;
		}
		echo '</div>';
	}
);
