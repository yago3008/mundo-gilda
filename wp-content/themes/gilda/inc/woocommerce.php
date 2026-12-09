<?php
/**
 * WooCommerce integration (Epics 3, 5, 6 and task 11.2).
 *
 * @package gilda
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1.6 Breadcrumb: GILDA; › All Products › [Produto]
 * ---------------------------------------------------------------------- */

/**
 * @param array $defaults Breadcrumb args.
 * @return array
 */
function gilda_breadcrumb_defaults( $defaults ) {
	$defaults['delimiter']   = '<span class="gilda-crumb-sep" aria-hidden="true">›</span>';
	$defaults['wrap_before'] = '<nav class="woocommerce-breadcrumb gilda-breadcrumb" aria-label="' . esc_attr__( 'Você está em', 'gilda' ) . '">';
	$defaults['wrap_after']  = '</nav>';
	$defaults['home']        = 'GILDA;';
	return $defaults;
}
add_filter( 'woocommerce_breadcrumb_defaults', 'gilda_breadcrumb_defaults' );

/**
 * Use a dedicated street-number field in the billing address.
 *
 * @param array $fields Billing fields.
 * @return array
 */
function gilda_checkout_billing_fields( $fields ) {
	if ( isset( $fields['billing_address_1'] ) ) {
		$fields['billing_address_1']['label'] = __( 'Endereço', 'gilda' );
	}
	if ( isset( $fields['billing_address_2'] ) ) {
		$fields['billing_address_2']['label']       = __( 'Complemento', 'gilda' );
		$fields['billing_address_2']['placeholder'] = __( 'Complemento (opcional)', 'gilda' );
		$fields['billing_address_2']['required']    = false;
	}
	return $fields;
}
add_filter( 'woocommerce_billing_fields', 'gilda_checkout_billing_fields' );

/**
 * On product pages always show Home › Shop › Product (no category levels).
 *
 * @param array $crumbs Crumbs as [ label, url ] pairs.
 * @return array
 */
function gilda_breadcrumb_trail( $crumbs ) {
	if ( ! is_product() ) {
		return $crumbs;
	}
	$shop_id = wc_get_page_id( 'shop' );
	return array(
		array( 'GILDA;', home_url( '/' ) ),
		array( $shop_id > 0 ? get_the_title( $shop_id ) : __( 'All Products', 'gilda' ), wc_get_page_permalink( 'shop' ) ),
		array( get_the_title( get_queried_object_id() ), '' ), // Last level: not a link.
	);
}
add_filter( 'woocommerce_get_breadcrumb', 'gilda_breadcrumb_trail' );

/**
 * Add a product thumbnail to each line in the classic checkout summary.
 *
 * @param string $name       Product name HTML.
 * @param array  $cart_item  Cart item data.
 * @param string $cart_key   Cart item key.
 * @return string
 */
function gilda_checkout_item_name( $name, $cart_item, $cart_key ) {
	if ( ! is_checkout() || is_order_received_page() ) {
		return $name;
	}

	$product = $cart_item['data'] ?? null;
	if ( ! $product instanceof WC_Product || ! $product->get_image_id() ) {
		return '<span class="gilda-checkout-item"><span class="gilda-checkout-item__name">' . $name . '</span></span>';
	}

	$image = wp_get_attachment_image(
		$product->get_image_id(),
		'woocommerce_thumbnail',
		false,
		array(
			'class'       => 'gilda-checkout-item__image',
			'alt'         => '',
			'aria-hidden' => 'true',
			'loading'     => 'lazy',
			'decoding'    => 'async',
		)
	);

	return '<span class="gilda-checkout-item">' . $image . '<span class="gilda-checkout-item__name">' . $name . '</span></span>';
}
add_filter( 'woocommerce_cart_item_name', 'gilda_checkout_item_name', 10, 3 );

/* -------------------------------------------------------------------------
 * 5.2 Accessible price label
 * ---------------------------------------------------------------------- */

/**
 * @param string $html Price HTML.
 * @return string
 */
function gilda_price_label( $html ) {
	if ( '' === $html || false !== strpos( $html, 'gilda-price-label' ) ) {
		return $html;
	}
	return '<span class="screen-reader-text gilda-price-label">' . esc_html__( 'Preço', 'gilda' ) . '</span>' . $html;
}
add_filter( 'woocommerce_get_price_html', 'gilda_price_label', 20 );

/* -------------------------------------------------------------------------
 * 11.2 Sold out ("Esgotado") everywhere
 * ---------------------------------------------------------------------- */

/**
 * Loop button label.
 *
 * @param string     $text    Label.
 * @param WC_Product $product Product.
 * @return string
 */
function gilda_loop_add_to_cart_text( $text, $product ) {
	if ( $product && ! $product->is_in_stock() ) {
		return __( 'Esgotado', 'gilda' );
	}
	if ( $product && $product->is_type( 'simple' ) && $product->is_purchasable() ) {
		return __( 'Adicionar', 'gilda' ); // curto: cabe numa linha na faixa da foto no celular (o nome completo vai no aria-label)
	}
	return $text;
}
add_filter( 'woocommerce_product_add_to_cart_text', 'gilda_loop_add_to_cart_text', 10, 2 );

/**
 * Checkout/carrinho sem CEP: "Informe o CEP para ver as opções de entrega" no lugar de "Não existem métodos
 * de entrega disponíveis" (que assustava antes mesmo de a cliente digitar o CEP).
 *
 * @param string $html Mensagem padrão.
 * @return string
 */
function gilda_no_shipping_message( $html ) {
	$customer = function_exists( 'WC' ) && WC()->customer ? WC()->customer : null;
	if ( $customer && '' === trim( (string) $customer->get_shipping_postcode() ) ) {
		return esc_html__( 'Informe o CEP para ver as opções de entrega.', 'gilda' );
	}
	return $html;
}
add_filter( 'woocommerce_no_shipping_available_html', 'gilda_no_shipping_message' );
add_filter( 'woocommerce_cart_no_shipping_available_html', 'gilda_no_shipping_message' );

/**
 * Single product button label (5.8).
 *
 * @return string
 */
function gilda_single_add_to_cart_text() {
	return __( 'Adicionar ao carrinho', 'gilda' );
}
add_filter( 'woocommerce_product_single_add_to_cart_text', 'gilda_single_add_to_cart_text' );

/**
 * Resolve the product of a block from its context.
 *
 * @param WP_Block|null $instance Block instance.
 * @return WC_Product|null
 */
function gilda_block_product( $instance ) {
	$id = ( $instance instanceof WP_Block && ! empty( $instance->context['postId'] ) ) ? (int) $instance->context['postId'] : get_the_ID();
	$product = $id ? wc_get_product( $id ) : null;
	return $product instanceof WC_Product ? $product : null;
}

/**
 * Product image in collections: secondary hover image + sold-out badge.
 *
 * @param string        $content  Block HTML.
 * @param array         $block    Parsed block.
 * @param WP_Block|null $instance Block instance.
 * @return string
 */
function gilda_render_product_image( $content, $block, $instance = null ) {
	$product = gilda_block_product( $instance );
	if ( ! $product || is_product() && (int) get_queried_object_id() === $product->get_id() ) {
		return $content;
	}

	$extra = '';
	$secondary_image = '';
	$gallery_image_ids = $product->get_gallery_image_ids();
	$secondary_image_id = ! empty( $gallery_image_ids ) ? absint( $gallery_image_ids[0] ) : 0;
	if ( $secondary_image_id && $secondary_image_id !== $product->get_image_id() ) {
		$secondary_image = wp_get_attachment_image(
			$secondary_image_id,
			'woocommerce_thumbnail',
			false,
			array(
				'class'       => 'gilda-card-image--hover',
				'alt'         => '',
				'aria-hidden' => 'true',
				'loading'     => 'lazy',
				'decoding'    => 'async',
			)
		);
	}
	if ( ! $product->is_in_stock() ) {
		$extra .= '<span class="gilda-badge gilda-badge--soldout">' . esc_html__( 'Esgotado', 'gilda' ) . '</span>';
		$content = str_replace( 'wc-block-components-product-image', 'wc-block-components-product-image is-soldout', $content );
	}

	return '<div class="gilda-card-media">' . $content . $secondary_image . $extra . '</div>';
}
add_filter( 'render_block_woocommerce/product-image', 'gilda_render_product_image', 10, 3 );

/**
 * Collection add-to-cart button: disabled "Esgotado" when out of stock.
 *
 * @param string        $content  Block HTML.
 * @param array         $block    Parsed block.
 * @param WP_Block|null $instance Block instance.
 * @return string
 */
function gilda_render_product_button( $content, $block, $instance = null ) {
	$product = gilda_block_product( $instance );
	if ( $product && ! $product->is_in_stock() ) {
		return '<div class="wp-block-button wc-block-components-product-button gilda-card-action"><button type="button" class="wp-block-button__link gilda-btn gilda-btn--disabled" disabled>' . esc_html__( 'Esgotado', 'gilda' ) . '</button></div>';
	}
	return str_replace( 'wc-block-components-product-button', 'wc-block-components-product-button gilda-card-action', $content );
}
add_filter( 'render_block_woocommerce/product-button', 'gilda_render_product_button', 10, 3 );

/**
 * Single product: replace "Fora de estoque" with a disabled button.
 *
 * @param string     $html    Stock HTML.
 * @param WC_Product $product Product.
 * @return string
 */
function gilda_stock_html( $html, $product ) {
	if ( $product && ! $product->is_in_stock() && ! $product->is_type( 'variation' ) ) {
		return '<p class="stock out-of-stock"><button type="button" class="gilda-btn gilda-btn--disabled" disabled>' . esc_html__( 'Esgotado', 'gilda' ) . '</button></p>';
	}
	return $html;
}
add_filter( 'woocommerce_get_stock_html', 'gilda_stock_html', 10, 2 );

/* -------------------------------------------------------------------------
 * 5.5 / 5.6 Variation selectors
 * ---------------------------------------------------------------------- */

/**
 * Placeholder "Selecionar" for every attribute dropdown. The colour select
 * (pa_cor) is progressively enhanced into radio swatches by gilda.js.
 *
 * @param array $args Dropdown args.
 * @return array
 */
function gilda_variation_dropdown_args( $args ) {
	$args['show_option_none'] = __( 'Selecionar', 'gilda' );
	$args['class']            = trim( ( $args['class'] ?? '' ) . ' gilda-select' );

	// A página da peça já abre com a primeira cor escolhida (a primeira que tem estoque; se nenhuma tiver,
	// a primeira da lista). Respeita a cor que vier no link (?attribute_pa_cor=…) ou já definida na peça.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$requested = isset( $_REQUEST['attribute_pa_cor'] ) ? sanitize_title( wp_unslash( $_REQUEST['attribute_pa_cor'] ) ) : '';
	$product   = $args['product'] ?? null;
	if ( 'pa_cor' === ( $args['attribute'] ?? '' ) && '' === (string) ( $args['selected'] ?? '' ) && '' === $requested && $product instanceof WC_Product_Variable ) {
		$args['selected'] = gilda_first_color_slug( $product, (array) ( $args['options'] ?? array() ) );
	}
	return $args;
}

/**
 * Primeira cor da peça na ordem em que aparece, de preferência uma com estoque.
 *
 * @param WC_Product_Variable $product Peça.
 * @param string[]            $options Cores (slugs) que a peça usa.
 * @return string Slug da cor, ou '' se a peça não tiver cor.
 */
function gilda_first_color_slug( $product, array $options ) {
	$terms = wc_get_product_terms( $product->get_id(), 'pa_cor', array( 'fields' => 'all' ) );
	$order = array();
	foreach ( $terms as $term ) {
		if ( in_array( $term->slug, $options, true ) ) {
			$order[] = $term->slug;
		}
	}
	if ( ! $order ) {
		return '';
	}
	$in_stock = array();
	foreach ( $product->get_children() as $child_id ) {
		$variation = wc_get_product( $child_id );
		if ( $variation && $variation->is_in_stock() && $variation->is_purchasable() ) {
			$color = (string) ( $variation->get_attributes()['pa_cor'] ?? '' );
			if ( '' === $color ) {
				return $order[0]; // variação que vale para qualquer cor: a primeira serve
			}
			$in_stock[ $color ] = true;
		}
	}
	foreach ( $order as $slug ) {
		if ( isset( $in_stock[ $slug ] ) ) {
			return $slug;
		}
	}
	return $order[0];
}
add_filter( 'woocommerce_dropdown_variation_attribute_options_args', 'gilda_variation_dropdown_args' );

/*
 * Guia de tamanhos: botão "Guia de tamanhos" (o gilda.js põe ao lado de "Tamanho") e a tabela num
 * <dialog>, montada com os tamanhos da peça e as medidas que as donas preenchem no painel
 * (gilda-painel/medidas.php). Sem medidas, nada aparece.
 */
add_action(
	'woocommerce_after_variations_table',
	static function () {
		global $product;
		$guide = function_exists( 'gilda_product_size_guide' ) ? gilda_product_size_guide( $product ) : array();
		if ( ! $guide ) {
			return;
		}
		$whatsapp = function_exists( 'gilda_store_whatsapp_url' ) ? gilda_store_whatsapp_url() : '';
		?>
		<button type="button" class="gilda-guide-open" data-gilda-guide-open aria-haspopup="dialog" aria-controls="gilda-size-guide"><?php esc_html_e( 'Guia de tamanhos', 'gilda' ); ?></button>
		<dialog class="gilda-guide" id="gilda-size-guide" aria-labelledby="gilda-size-guide-title">
			<div class="gilda-guide__inner">
				<button type="button" class="gilda-guide__close" data-gilda-guide-close aria-label="<?php esc_attr_e( 'Fechar guia de tamanhos', 'gilda' ); ?>">×</button>
				<h2 class="gilda-guide__title" id="gilda-size-guide-title"><?php esc_html_e( 'guia de tamanhos', 'gilda' ); ?><span aria-hidden="true">;</span></h2>
				<p class="gilda-guide__lead"><?php esc_html_e( 'Medidas do corpo, em centímetros.', 'gilda' ); ?></p>
				<table class="gilda-guide__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Tamanho', 'gilda' ); ?></th>
							<?php foreach ( $guide['columns'] as $label ) : ?>
								<th scope="col"><?php echo esc_html( $label ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $guide['rows'] as $row ) : ?>
							<tr data-size="<?php echo esc_attr( $row['slug'] ); ?>">
								<th scope="row"><?php echo esc_html( $row['name'] ); ?></th>
								<?php foreach ( array_keys( $guide['columns'] ) as $key ) : ?>
									<td><?php echo isset( $row['values'][ $key ] ) ? esc_html( $row['values'][ $key ] ) : '<span aria-label="' . esc_attr__( 'sem medida', 'gilda' ) . '">—</span>'; ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="gilda-guide__help">
					<?php esc_html_e( 'Meça com a fita rente ao corpo, sem apertar: o busto na parte mais cheia, a cintura na parte mais fina e o quadril na parte mais larga.', 'gilda' ); ?>
					<?php if ( $whatsapp ) : ?>
						<?php
						printf(
							/* translators: %s: link do WhatsApp da loja */
							esc_html__( 'Ficou entre dois tamanhos? %s', 'gilda' ),
							'<a href="' . esc_url( $whatsapp ) . '" target="_blank" rel="noopener">' . esc_html__( 'Fale com a gente no WhatsApp', 'gilda' ) . '</a>.'
						);
						?>
					<?php endif; ?>
				</p>
			</div>
		</dialog>
		<?php
	}
);

/* -------------------------------------------------------------------------
 * 1.5 Header cart counter stays in sync with classic AJAX add-to-cart
 * ---------------------------------------------------------------------- */

/**
 * @param array $fragments Fragments.
 * @return array
 */
function gilda_cart_fragments( $fragments ) {
	$fragments['a.gilda-cart-link'] = gilda_cart_link_html();
	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'gilda_cart_fragments' );

/* -------------------------------------------------------------------------
 * 11.5 Order received copy
 * ---------------------------------------------------------------------- */

/**
 * @return string
 */
function gilda_thankyou_text() {
	return __( 'Um novo capítulo começa. Enviamos a confirmação do pedido para o seu e-mail.', 'gilda' );
}
add_filter( 'woocommerce_thankyou_order_received_text', 'gilda_thankyou_text' );

/* -------------------------------------------------------------------------
 * Misc
 * ---------------------------------------------------------------------- */

// 4.6: four products per row on the classic fallback, 12 per page.
add_filter( 'loop_shop_columns', static fn() => 4 );
add_filter( 'loop_shop_per_page', static fn() => 12 );

/**
 * Related products: up to 8 for the carousel (5.12).
 *
 * @param array $args Args.
 * @return array
 */
function gilda_related_products_args( $args ) {
	$args['posts_per_page'] = 8;
	return $args;
}
add_filter( 'woocommerce_output_related_products_args', 'gilda_related_products_args' );

/**
 * "você também vai gostar" (templates/single-product.html, grupo .gilda-related) some inteiro quando
 * não há peças relacionadas (ex.: a única peça de uma categoria nova), em vez de mostrar o título sobre
 * um espaço vazio.
 *
 * @param string $content HTML do bloco.
 * @param array  $block   Bloco.
 * @return string
 */
function gilda_hide_empty_related( $content, $block ) {
	if ( false === strpos( (string) ( $block['attrs']['className'] ?? '' ), 'gilda-related' ) ) {
		return $content;
	}
	if ( false === strpos( (string) $content, 'wc-block-product ' ) ) {
		return '';
	}
	// Dados para o related.js reordenar pela cor escolhida (fotos por cor, nome da cor, mesmo capítulo).
	$data = gilda_related_client_data( (int) get_queried_object_id() );
	return $data ? $content . '<script type="application/json" class="gilda-related-data">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>' : $content;
}
add_filter( 'render_block_core/group', 'gilda_hide_empty_related', 10, 2 );

/*
 * "você também vai gostar": em vez do padrão do WooCommerce (mesma categoria ou tag, em ordem aleatória,
 * que com poucas peças mostrava uma só), todas as outras peças do catálogo, das mais próximas para as mais
 * distantes. Pontos: mesmo capítulo 3, alguma cor em comum 2, mesmo tipo (categoria) 1, em estoque 1.
 * Empate: a ordem do catálogo. Na página, ao escolher a cor, o related.js põe na frente as peças que
 * existem naquela cor, já com a foto dessa cor.
 */

/** Cores (slugs de pa_cor) de uma peça, das variações ou do atributo. */
function gilda_related_colors( WC_Product $product ): array {
	if ( function_exists( 'gilda_color_gallery_colors' ) && $product->is_type( 'variable' ) ) {
		return array_keys( gilda_color_gallery_colors( $product ) );
	}
	return array_values( array_filter( array_map( 'strval', wc_get_product_terms( $product->get_id(), 'pa_cor', array( 'fields' => 'slugs' ) ) ) ) );
}

/** Capítulo da peça (id do post), ou 0. */
function gilda_related_chapter_id( int $product_id ): int {
	$chapter = function_exists( 'gilda_product_chapter' ) ? gilda_product_chapter( $product_id ) : null;
	return $chapter ? (int) $chapter['id'] : 0;
}

/**
 * Ids das peças relacionadas, das mais próximas para as mais distantes (no máximo 8).
 *
 * @param int $product_id Peça da página.
 * @return int[]
 */
function gilda_related_ranked( int $product_id ): array {
	static $memo = array();
	if ( isset( $memo[ $product_id ] ) ) {
		return $memo[ $product_id ];
	}
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return array();
	}
	$colors  = gilda_related_colors( $product );
	$cats    = wc_get_product_term_ids( $product_id, 'product_cat' );
	$chapter = gilda_related_chapter_id( $product_id );
	$ids     = wc_get_products(
		array(
			'limit'      => 60,
			'status'     => 'publish',
			'visibility' => 'catalog',
			'exclude'    => array( $product_id ),
			'orderby'    => array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			),
			'return'     => 'ids',
		)
	);
	$scored = array();
	foreach ( array_values( $ids ) as $position => $id ) {
		$other = wc_get_product( $id );
		if ( ! $other ) {
			continue;
		}
		$score  = ( $chapter && gilda_related_chapter_id( $id ) === $chapter ) ? 3 : 0;
		$score += array_intersect( $colors, gilda_related_colors( $other ) ) ? 2 : 0;
		$score += array_intersect( $cats, wc_get_product_term_ids( $id, 'product_cat' ) ) ? 1 : 0;
		$score += $other->is_in_stock() ? 1 : 0;
		$scored[] = array( $id, $score, $position );
	}
	usort( $scored, static fn( $a, $b ) => array( $b[1], $a[2] ) <=> array( $a[1], $b[2] ) );
	$memo[ $product_id ] = array_slice( array_map( 'intval', array_column( $scored, 0 ) ), 0, 8 );
	return $memo[ $product_id ];
}

add_filter(
	'woocommerce_related_products',
	static function ( $related, $product_id ) {
		$ranked = gilda_related_ranked( (int) $product_id );
		return $ranked ? $ranked : $related;
	},
	20,
	2
);
// A ordem importa (das mais próximas para as mais distantes): sem embaralhar.
add_filter( 'woocommerce_product_related_posts_shuffle', '__return_false' );

/**
 * Dados das peças relacionadas para o related.js: por peça, as cores (nome + 1ª foto daquela cor) e se é
 * do mesmo capítulo.
 *
 * @param int $product_id Peça da página.
 * @return array
 */
function gilda_related_client_data( int $product_id ): array {
	if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
		return array();
	}
	$chapter = gilda_related_chapter_id( $product_id );
	$out     = array();
	foreach ( gilda_related_ranked( $product_id ) as $id ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			continue;
		}
		$names  = function_exists( 'gilda_color_gallery_colors' ) ? gilda_color_gallery_colors( $product ) : array();
		$photos = function_exists( 'gilda_color_gallery_get' ) ? gilda_color_gallery_get( $product ) : array();
		$colors = array();
		foreach ( $names as $slug => $name ) {
			$image = ! empty( $photos[ $slug ][0] ) ? (int) $photos[ $slug ][0] : 0;
			$src   = $image ? wp_get_attachment_image_src( $image, 'large' ) : false;
			$colors[ $slug ] = array(
				'name'   => $name,
				'src'    => $src ? $src[0] : '',
				'srcset' => $image ? (string) wp_get_attachment_image_srcset( $image, 'large' ) : '',
			);
		}
		$out[ (string) $id ] = array(
			'chapter' => $chapter && gilda_related_chapter_id( $id ) === $chapter,
			'colors'  => (object) $colors,
		);
	}
	return $out;
}
