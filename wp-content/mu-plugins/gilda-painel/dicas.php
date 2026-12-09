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
					<li><strong>Destaque no início</strong>: clique na estrela para pôr ou tirar a peça da página inicial (até 3 aparecem lado a lado; com mais, viram um carrossel com setas).</li>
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

/* ---------- Explicações do WordPress/WooCommerce em linguagem simples (aparecem no "?") ---------- */

/*
 * Categorias, Cores e Tamanhos: os textos de ajuda do formulário (Nome, Slug, Categoria ascendente,
 * Descrição) vêm dos rótulos da taxonomia, montados antes de saber quem está logado; aqui eles são
 * trocados na hora de abrir a tela, só para a dona, com exemplos da loja.
 */
add_action(
	'current_screen',
	static function ( $screen ) {
		if ( ! gilda_is_owner() || ! $screen || empty( $screen->taxonomy ) ) {
			return;
		}
		$tax = get_taxonomy( $screen->taxonomy );
		if ( ! $tax ) {
			return;
		}
		$examples = array(
			'product_cat' => array( 'Camisas Sociais', 'camisas-sociais', 'a página dela é mundogilda.com.br/categoria/camisas-sociais', '"Camisas"' ),
			'pa_cor'      => array( 'Azul Claro', 'azul-claro', 'o filtro da loja usa azul-claro no link', '"Azul"' ),
			'pa_tamanho'  => array( 'Tamanho Único', 'tamanho-unico', 'o filtro da loja usa tamanho-unico no link', '"M"' ),
		);
		$ex = $examples[ $screen->taxonomy ] ?? $examples['product_cat'];
		$tax->labels->name_field_description = sprintf( 'É o nome que aparece no site para as clientes. Exemplo: %s.', $ex[3] );
		$tax->labels->slug_field_description = sprintf(
			'É o nome usado no endereço (o link), sem acentos, sem espaços e em minúsculas, com hífen no lugar do espaço. Exemplo: "%1$s" vira %2$s, e %3$s. Pode deixar em branco: o site cria sozinho a partir do nome. Depois de criado, evite mudar: links antigos (Instagram, WhatsApp) param de abrir.',
			$ex[0],
			$ex[1],
			$ex[2]
		);
		$tax->labels->parent_field_description = 'Serve para pôr uma categoria dentro de outra. Exemplo: "Camisas Sociais" dentro de "Camisas"; no site, quem abre Camisas vê também as sociais. Se não for dentro de nenhuma, deixe "Nenhum".';
		$tax->labels->desc_field_description   = 'Texto opcional. Hoje o site da GILDA; não mostra esse texto, então pode deixar em branco.';
		// Cores e tamanhos: nomes da loja no lugar de "Atributo "Cor" de produto" / "Adicionar novo(a) Cor".
		$names = array(
			'pa_cor'     => array( 'Cores', 'cor', 'nova cor', 'cores' ),
			'pa_tamanho' => array( 'Tamanhos', 'tamanho', 'novo tamanho', 'tamanhos' ),
		);
		if ( isset( $names[ $screen->taxonomy ] ) ) {
			list( $plural, $singular, $new, $lower ) = $names[ $screen->taxonomy ];
			$tax->labels->name          = $plural;
			$tax->labels->menu_name     = $plural;
			$tax->labels->singular_name = ucfirst( $singular );
			$tax->labels->add_new_item  = 'Adicionar ' . $new;
			$tax->labels->new_item_name = ( 'cor' === $singular ? 'Nome da ' : 'Nome do ' ) . $new;
			$tax->labels->search_items  = 'Pesquisar ' . $lower;
			$tax->labels->edit_item     = 'Editar ' . $singular;
			$tax->labels->update_item   = 'Salvar ' . $singular;
			$tax->labels->not_found     = 'Nenhum' . ( 'cor' === $singular ? 'a cor' : ' tamanho' ) . ' ainda.';
		}
	},
	20
);

/* Texto do WooCommerce no alto de Categorias (impresso na hora, dá para trocar pela tradução). */
add_filter(
	'gettext',
	static function ( $translation, $text, $domain ) {
		if ( 'woocommerce' === $domain && str_starts_with( $text, 'Attribute terms can be assigned to products and variations.' ) && is_admin() && did_action( 'current_screen' ) && gilda_is_owner() ) {
			$screen = get_current_screen();
			$intro  = ( $screen && 'pa_tamanho' === $screen->taxonomy )
				? 'Aqui ficam os tamanhos das peças, na ordem em que aparecem na loja (arraste as linhas para mudar a ordem). As medidas de cada tamanho vão para o botão "Guia de tamanhos" das peças.'
				: 'Aqui ficam as cores das peças, que aparecem nas bolinhas da página da peça e no filtro da loja. A cor da bolinha é escolhida em "Cor da bolinha".';
			return $intro . '<br/><br/><b>Atenção</b>: apagar uma cor ou um tamanho tira ele de todas as peças que usam (as combinações com ele somem da loja). Criar de novo com o mesmo nome não devolve para as peças: seria preciso marcar de novo em cada uma.';
		}
		if ( 'woocommerce' === $domain && str_starts_with( $text, 'Product categories for your store can be managed here.' ) && is_admin() && did_action( 'current_screen' ) && gilda_is_owner() ) {
			return 'Aqui ficam as categorias das peças (Camisas, Calças, Lenços…). Para criar, preencha "Adicionar nova categoria" e clique no botão no fim do formulário. Para mudar a ordem em que aparecem na loja, arraste as linhas da lista.';
		}
		return $translation;
	},
	30,
	3
);
