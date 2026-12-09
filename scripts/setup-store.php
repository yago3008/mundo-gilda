<?php
/**
 * Configuração da loja GILDA; (WooCommerce). Pode rodar quantas vezes quiser.
 * Uso: docker compose run --rm wpcli wp eval-file /scripts/setup-store.php
 *
 * Duas regras:
 * - TÉCNICO (moeda, checkout BR, URLs, frete PAC/SEDEX, atributos…): aplicado em toda execução.
 * - CONTEÚDO que as donas podem mudar no painel (endereço da loja, remetente dos e-mails, avisos de
 *   privacidade, cupom, dados do remetente dos Correios, títulos das páginas): só é preenchido quando
 *   está vazio ou ainda com o padrão do WooCommerce. Depois disso, quem manda é o painel.
 *
 * Endereço de origem da loja (frete) vem de STORE_ADDRESS, STORE_CITY, STORE_STATE e STORE_CEP do .env.
 */

defined( 'ABSPATH' ) || exit;

$env = static fn( $k, $default = '' ) => getenv( $k ) !== false && getenv( $k ) !== '' ? getenv( $k ) : $default;
$log = static fn( $msg ) => WP_CLI::log( "  • $msg" );

// Semente: grava só se a opção está vazia ou com um dos valores "de fábrica" informados.
$seed_option = static function ( string $key, $value, array $factory = array() ): bool {
	$current = get_option( $key, null );
	$empty   = null === $current || false === $current || '' === $current || array() === $current;
	if ( $empty || in_array( $current, $factory, true ) ) {
		update_option( $key, $value );
		return true;
	}
	return false;
};

WP_CLI::log( 'Loja:' );

/* ---------------------------------------------------------------------------
 * Geral: Brasil, Real, formato de preço brasileiro
 * ------------------------------------------------------------------------ */
$state = strtoupper( $env( 'STORE_STATE', 'PR' ) );
// Endereço da loja (requisito 10.1: Curitiba/PR, CEP 82015-384): conteúdo, só na primeira vez.
// Os valores antigos de fallback (São Paulo) contam como "de fábrica" e são corrigidos.
$seed_option( 'woocommerce_store_address', $env( 'STORE_ADDRESS', 'Endereço a definir' ) );
$seed_option( 'woocommerce_store_city', $env( 'STORE_CITY', 'Curitiba' ), array( 'São Paulo' ) );
$seed_option( 'woocommerce_store_postcode', $env( 'STORE_CEP', '82015-384' ), array( '01001-000' ) );
$seed_option( 'woocommerce_default_country', "BR:$state", array( 'US:CA', 'BR:SP' ) );
$options = array(
	'woocommerce_allowed_countries'       => 'specific',
	'woocommerce_specific_allowed_countries' => array( 'BR' ),
	'woocommerce_ship_to_countries'       => 'specific',
	'woocommerce_specific_ship_to_countries' => array( 'BR' ),
	'woocommerce_default_customer_address' => 'base',
	'woocommerce_currency'                => 'BRL',
	'woocommerce_currency_pos'            => 'left_space',
	'woocommerce_price_thousand_sep'      => '.',
	'woocommerce_price_decimal_sep'       => ',',
	'woocommerce_price_num_decimals'      => 2,
	'woocommerce_weight_unit'             => 'kg',
	'woocommerce_dimension_unit'          => 'cm',
	'woocommerce_calc_taxes'              => 'no',
	'woocommerce_enable_coupons'          => 'yes',
	'woocommerce_enable_reviews'          => 'no', // o site atual não tem avaliações
	'woocommerce_calc_discounts_sequentially' => 'no',

	// Estoque
	'woocommerce_manage_stock'            => 'yes',
	'woocommerce_hold_stock_minutes'      => 60,
	'woocommerce_notify_low_stock_amount' => 1,
	'woocommerce_notify_no_stock_amount'  => 0,
	'woocommerce_hide_out_of_stock_items' => 'no', // mantém "Esgotado" visível, como no site atual
	'woocommerce_stock_format'            => 'no_amount',

	// Frete
	'woocommerce_enable_shipping_calc'    => 'yes',
	'woocommerce_shipping_cost_requires_address' => 'no',
	'woocommerce_ship_to_destination'     => 'billing',

	// Contas de cliente
	'woocommerce_enable_guest_checkout'               => 'yes',
	'woocommerce_enable_checkout_login_reminder'      => 'yes',
	'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
	'woocommerce_enable_myaccount_registration'       => 'yes',
	'woocommerce_registration_generate_username'      => 'yes',
	'woocommerce_registration_generate_password'      => 'no', // cliente escolhe a própria senha
	'woocommerce_erasure_request_removes_order_data'  => 'no',
	'woocommerce_allow_bulk_remove_personal_data'     => 'no',

	// Sem assistente de configuração / marketplace / rastreamento
	'woocommerce_onboarding_profile'      => array( 'skipped' => true ),
	'woocommerce_task_list_hidden'        => 'yes',
	'woocommerce_task_list_complete'      => 'yes',
	'woocommerce_show_marketplace_suggestions' => 'no',
	'woocommerce_allow_tracking'          => 'no',
	'woocommerce_analytics_enabled'       => 'yes',
	'woocommerce_coming_soon'             => 'no',
);
foreach ( $options as $key => $value ) {
	update_option( $key, $value );
}

// Avisos de privacidade do cadastro e do checkout (conteúdo). O WooCommerce salva o padrão em inglês
// quando é instalado antes da tradução: esse padrão conta como "de fábrica". [privacy_policy] vira o link.
$wc_default_privacy = array(
	'Your personal data will be used to support your experience throughout this website, to manage access to your account, and for other purposes described in our [privacy_policy].',
	'Your personal data will be used to process your order, support your experience throughout this website, and for other purposes described in our [privacy_policy].',
);
$seed_option( 'woocommerce_registration_privacy_policy_text', 'Seus dados pessoais serão usados para melhorar a sua experiência no site, gerenciar o acesso à sua conta e para outros fins descritos na nossa [privacy_policy].', $wc_default_privacy );
$seed_option( 'woocommerce_checkout_privacy_policy_text', 'Seus dados pessoais serão usados para processar o seu pedido, melhorar a sua experiência no site e para outros fins descritos na nossa [privacy_policy].', $wc_default_privacy );

// Remetente dos e-mails (conteúdo): o padrão do WooCommerce é o nome do site e o e-mail do admin.
$seed_option( 'woocommerce_email_from_name', 'GILDA;', array( get_option( 'blogname' ) ) );
$seed_option( 'woocommerce_email_from_address', $env( 'MAIL_FROM', get_option( 'admin_email' ) ), array( get_option( 'admin_email' ) ) );

$log( 'Brasil / R$ / kg-cm / sem impostos / estoque ativo' );
$log( 'Contas: cadastro em Minha Conta e no checkout, compra como visitante liberada' );

/* ---------------------------------------------------------------------------
 * Campos brasileiros no checkout (plugin "Campos Checkout Brasileiro")
 * ------------------------------------------------------------------------ */
$br = array(
	'woo_better_calc_person_type_select'        => 'physical', // CPF (necessário p/ nota fiscal e etiqueta de envio)
	'woo_better_calc_apply_cpf_mask'            => 'yes',
	'woo_better_calc_number_required'           => 'yes',
	'woo_better_calc_enable_neighborhood_field' => 'yes',
	'woo_better_calc_enable_auto_address_fill'  => 'yes', // preenche rua/bairro/cidade pelo CEP
	'woo_better_calc_cep_field_position'        => 'yes', // CEP primeiro
	'woo_better_calc_contact_required'          => 'yes', // telefone obrigatório
	'woo_better_calc_apply_phone_mask'          => 'yes',
	'woo_better_calc_validate_ddd'              => 'yes',
	'woo_better_calc_enable_order_details'      => 'yes',
);
foreach ( $br as $key => $value ) {
	update_option( $key, $value );
}
$log( 'Checkout BR: CPF, número, bairro, telefone e autopreenchimento por CEP' );

/* ---------------------------------------------------------------------------
 * Páginas do WooCommerce (Loja, Carrinho, Finalizar compra, Minha conta)
 * ------------------------------------------------------------------------ */
WC_Install::create_pages();

// Imagem "sem foto" do WooCommerce: recria se o arquivo sumiu (ex.: volume novo).
$placeholder_id = (int) get_option( 'woocommerce_placeholder_image', 0 );
if ( ! $placeholder_id || ! file_exists( (string) get_attached_file( $placeholder_id ) ) ) {
	if ( $placeholder_id ) {
		wp_delete_attachment( $placeholder_id, true );
	}
	delete_option( 'woocommerce_placeholder_image' );
	$src = WC()->plugin_path() . '/assets/images/placeholder.webp';
	$src = file_exists( $src ) ? $src : WC()->plugin_path() . '/assets/images/placeholder.png';
	$upl = wp_upload_dir();
	$dst = trailingslashit( $upl['basedir'] ) . 'woocommerce-placeholder.' . pathinfo( $src, PATHINFO_EXTENSION );
	if ( file_exists( $src ) && wp_mkdir_p( $upl['basedir'] ) && copy( $src, $dst ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$att = wp_insert_attachment( array( 'post_mime_type' => wp_check_filetype( $dst )['type'], 'post_title' => 'woocommerce-placeholder', 'post_status' => 'inherit' ), $dst );
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $dst ) );
		update_option( 'woocommerce_placeholder_image', $att );
	}
}
$pt_pages = array(
	'woocommerce_shop_page_id'      => array( 'Loja', 'loja' ),
	'woocommerce_cart_page_id'      => array( 'Carrinho', 'carrinho' ),
	'woocommerce_checkout_page_id'  => array( 'Finalizar compra', 'finalizar-compra' ),
	'woocommerce_myaccount_page_id' => array( 'Minha conta', 'minha-conta' ),
	'woocommerce_refund_returns_page_id' => array( 'Trocas e devoluções', 'trocas-e-devolucoes' ),
	'wp_page_for_privacy_policy'    => array( 'Política de privacidade', 'politica-de-privacidade' ),
);
foreach ( $pt_pages as $opt => [ $title, $slug ] ) {
	$id   = (int) get_option( $opt );
	$page = $id ? get_post( $id ) : null;
	// Só traduz título/URL na primeira vez (enquanto a página ainda tem o slug em inglês do WooCommerce).
	if ( $page && $page->post_name !== $slug && ! get_post_meta( $id, '_gilda_seeded_title', true ) ) {
		wp_update_post( array( 'ID' => $id, 'post_title' => $title, 'post_name' => $slug ) );
	}
	if ( $page ) {
		update_post_meta( $id, '_gilda_seeded_title', 1 );
	}
}
// Conteúdo de exemplo do WordPress (página, post "Olá, mundo!" e comentário).
foreach ( array( get_page_by_path( 'sample-page' ), get_page_by_path( 'hello-world', OBJECT, 'post' ), get_page_by_path( 'ola-mundo', OBJECT, 'post' ) ) as $sample ) {
	if ( $sample ) {
		wp_delete_post( $sample->ID, true );
	}
}
update_option( 'default_comment_status', 'closed' );

// URLs: produtos em /product-page/<slug> (igual ao Wix, requisito 11.3: preserva SEO e links),
// categorias em /categoria/<slug> e endpoints de "Minha conta" em português.
update_option( 'woocommerce_permalinks', array_merge( (array) get_option( 'woocommerce_permalinks', array() ), array( 'product_base' => '/product-page', 'category_base' => 'categoria', 'tag_base' => 'tag-produto', 'attribute_base' => '', 'use_verbose_page_rules' => false ) ) );
$endpoints = array(
	'woocommerce_myaccount_orders_endpoint'          => 'pedidos',
	'woocommerce_myaccount_view_order_endpoint'      => 'ver-pedido',
	'woocommerce_myaccount_downloads_endpoint'       => 'downloads',
	'woocommerce_myaccount_edit_account_endpoint'    => 'editar-conta',
	'woocommerce_myaccount_edit_address_endpoint'    => 'enderecos',
	'woocommerce_myaccount_payment_methods_endpoint' => 'formas-de-pagamento',
	'woocommerce_myaccount_lost_password_endpoint'   => 'recuperar-senha',
	'woocommerce_logout_endpoint'                    => 'sair',
	'woocommerce_checkout_order_received_endpoint'   => 'pedido-recebido',
	'woocommerce_checkout_pay_endpoint'              => 'pagar-pedido',
);
foreach ( $endpoints as $key => $value ) {
	update_option( $key, $value );
}
update_option( 'show_on_front', 'page' );
$front = get_page_by_path( 'inicio' );
if ( ! $front ) {
	$front_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Início', 'post_name' => 'inicio' ) );
} else {
	$front_id = $front->ID;
}
update_option( 'page_on_front', $front_id );
$log( 'Páginas: Início, Loja, Carrinho, Finalizar compra, Minha conta' );

/* ---------------------------------------------------------------------------
 * Frete: zona Curitiba (entrega em mãos grátis + Correios) e zona Brasil (Correios)
 * ------------------------------------------------------------------------ */
/** Zona pelo nome; cria com a localização dada se ainda não existe. */
$shipping_zone = static function ( string $name, string $code, string $type, int $order ): WC_Shipping_Zone {
	foreach ( WC_Shipping_Zones::get_zones() as $z ) {
		if ( $name === $z['zone_name'] ) {
			$zone = new WC_Shipping_Zone( $z['id'] );
			$zone->set_zone_order( $order );
			$zone->save();
			return $zone;
		}
	}
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( $name );
	$zone->set_zone_order( $order );
	$zone->add_location( $code, $type );
	$zone->save();
	return $zone;
};
// Curitiba primeiro (o WooCommerce usa a primeira zona que casa com o CEP): CEPs 80000-000 a 82999-999.
$zone_curitiba = $shipping_zone( 'Curitiba', '80000000...82999999', 'postcode', 0 );
$zone          = $shipping_zone( 'Brasil', 'BR', 'country', 1 );
$correios_active = class_exists( '\Infixs\CorreiosAutomatico\Core\Support\Config' );

// Curitiba: as donas entregam em mãos, sem custo (resposta delas, 12/2026). Frete grátis comum, não
// "retirada": a retirada do WooCommerce mostra o endereço da loja no checkout, e o endereço é a casa delas.
$hand_delivery = null;
foreach ( $zone_curitiba->get_shipping_methods() as $instance_id => $method ) {
	if ( 'free_shipping' === $method->id ) {
		$hand_delivery = $instance_id;
	}
}
$hand_delivery = $hand_delivery ?? $zone_curitiba->add_shipping_method( 'free_shipping' );
update_option(
	"woocommerce_free_shipping_{$hand_delivery}_settings",
	array_merge(
		(array) get_option( "woocommerce_free_shipping_{$hand_delivery}_settings", array() ),
		array(
			'title'            => 'Entrega em mãos (Curitiba)',
			'requires'         => '',
			'ignore_discounts' => 'no',
		)
	)
);
global $wpdb;
$wpdb->update( "{$wpdb->prefix}woocommerce_shipping_zone_methods", array( 'method_order' => 0, 'is_enabled' => 1 ), array( 'instance_id' => $hand_delivery ) );

if ( $correios_active ) {
	// PAC e SEDEX pelo plugin "Correios Automático" (sem contrato: tabela pública via API da Infixs;
	// com contrato: basta ligar o "Contrato próprio" no painel, os métodos continuam os mesmos).
	// Nas duas zonas: em Curitiba ficam como opção além da entrega em mãos.
	$origin   = preg_replace( '/\D/', '', $env( 'STORE_CEP', '82015384' ) );
	$services = array(
		'pac'   => array( 'title' => 'PAC', 'order' => 1 ),
		'sedex' => array( 'title' => 'SEDEX', 'order' => 2 ),
	);

	foreach ( array( $zone, $zone_curitiba ) as $correios_zone ) {
		$existing = array();
		foreach ( $correios_zone->get_shipping_methods() as $instance_id => $method ) {
			if ( 'flat_rate' === $method->id ) {
				$correios_zone->delete_shipping_method( $instance_id ); // remove o frete fixo provisório
			} elseif ( 'infixs-correios-automatico' === $method->id ) {
				$existing[ $method->get_option( 'basic_service' ) ] = $instance_id;
			}
		}

		foreach ( $services as $code => $svc ) {
			$instance_id = $existing[ $code ] ?? $correios_zone->add_shipping_method( 'infixs-correios-automatico' );
			$key         = "woocommerce_infixs-correios-automatico_{$instance_id}_settings";
			update_option(
				$key,
				array_merge(
					(array) get_option( $key, array() ),
					array(
						'enabled'            => 'yes',
						'title'              => $svc['title'],
						'advanced_mode'      => 'no',
						'basic_service'      => $code,
						'origin_postcode'    => $origin,
						'estimated_delivery' => 'yes',
						'delivery_time_mode' => 'add',
						'additional_days'    => '3', // separação e postagem (3 dias úteis, resposta das donas), somados ao prazo dos Correios
						// Caixa de envio padrão das donas: 30 x 22 x 13 cm, 0,564 kg vazia. Medidas mínimas = a caixa
						// (o pacote nunca é cotado menor que ela) e o peso dela entra uma vez por pedido.
						'minimum_height'     => '13',
						'minimum_width'      => '22',
						'minimum_length'     => '30',
						'minimum_weight'     => '0.100',
						'extra_weight'       => '0.564',
						'extra_weight_type'  => 'order',
					)
				)
			);
			$wpdb->update( "{$wpdb->prefix}woocommerce_shipping_zone_methods", array( 'method_order' => $svc['order'], 'is_enabled' => 1 ), array( 'instance_id' => $instance_id ) );
		}
	}

	WC_Cache_Helper::get_transient_version( 'shipping', true ); // cotações guardadas com as medidas antigas deixam de valer

	// Configurações gerais do plugin.
	$cfg = '\Infixs\CorreiosAutomatico\Core\Support\Config';
	$cfg::update( 'general.autofill_address', 'no' ); // o plugin de campos BR já preenche pelo CEP
	$cfg::update( 'general.calculate_shipping_product_page', 'yes' ); // simulador na página do produto (5.10)
	$cfg::update( 'general.mask_postcode', 'yes' );
	$cfg::update( 'general.simple_cart_shipping_calculator', 'yes' );
	$cfg::update( 'general.show_order_tracking_form', 'yes' );
	// Sem nota fiscal (as donas não emitem): a pré-postagem sai com a declaração de conteúdo eletrônica.
	$cfg::update( 'general.emit_dce_auto_prepost', 'yes' );
	// Remetente. Conteúdo: só preenche o que estiver vazio, para não desfazer o que for ajustado no painel
	// do plugin. Rua, número, complemento e bairro são a casa das donas: NUNCA neste repositório. Vêm só
	// das variáveis de ambiente (STORE_SENDER_*) na hora do setup, ou são digitados no painel do plugin
	// (Correios Automático → Configurações → Remetente). Ficam só na etiqueta, não aparecem no site.
	$sender = array_filter(
		array(
			'sender.legal_name'           => 'GILDA ALFAIATARIA LTDA',
			'sender.name'                 => 'GILDA;',
			'sender.document'             => '45822683000109',
			'sender.person_type'          => 'company',
			'sender.address_postalcode'   => $origin,
			'sender.address_city'         => $env( 'STORE_CITY', 'Curitiba' ),
			'sender.address_state'        => $state,
			'sender.address_street'       => $env( 'STORE_SENDER_STREET', '' ),
			'sender.address_number'       => $env( 'STORE_SENDER_NUMBER', '' ),
			'sender.address_complement'   => $env( 'STORE_SENDER_COMPLEMENT', '' ),
			'sender.address_neighborhood' => $env( 'STORE_SENDER_NEIGHBORHOOD', '' ),
		),
		static fn( $value ) => '' !== (string) $value
	);
	foreach ( $sender as $sender_key => $sender_value ) {
		$current = null;
		try {
			$current = $cfg::get( $sender_key );
		} catch ( \Throwable $e ) {
			$current = null;
		}
		if ( null === $current || '' === $current ) {
			$cfg::update( $sender_key, $sender_value );
		}
	}

	$log( "Frete: Curitiba com entrega em mãos grátis; PAC e SEDEX (Correios Automático, sem contrato) saindo do CEP $origin + 3 dias de postagem" );
} else {
	$has_flat = false;
	foreach ( $zone->get_shipping_methods() as $method ) {
		if ( 'flat_rate' === $method->id ) {
			$has_flat = true;
		}
	}
	if ( ! $has_flat ) {
		$instance_id = $zone->add_shipping_method( 'flat_rate' );
		update_option( "woocommerce_flat_rate_{$instance_id}_settings", array( 'title' => 'Frete fixo (provisório)', 'tax_status' => 'none', 'cost' => '25,00' ) );
	}
	$log( 'Frete: plugin dos Correios inativo — usando frete fixo provisório de R$ 25' );
}

/* ---------------------------------------------------------------------------
 * Pagamento: só o de teste no ambiente local (o gateway real entra depois)
 * ------------------------------------------------------------------------ */
if ( 'production' !== wp_get_environment_type() ) {
	update_option(
		'woocommerce_cheque_settings',
		array(
			'enabled'      => 'yes',
			'title'        => 'Pagamento de teste (ambiente local)',
			'description'  => 'Simula um pagamento. Não existe no site de produção.',
			'instructions' => '',
		)
	);
	$log( 'Pagamento: gateway de teste ativo (só no ambiente local)' );
}
// SumUp (plugin oficial): o meio de pagamento que as donas já usam. Um método só no checkout, com cartão
// (parcelado) e Pix no widget da SumUp. Sem a conta conectada o plugin esconde
// o método. A conexão é feita pela dona no painel do plugin ("Concluir configuração", login na SumUp e "Conectar"); não há chave
// para colar. Estorno: no painel da SumUp (o plugin não estorna pelo pedido do WooCommerce).
// Semente: só na primeira vez (se já houver configuração, quem manda é o painel).
if ( class_exists( 'WC_Payment_Gateway' ) && is_dir( WP_PLUGIN_DIR . '/sumup-payment-gateway-for-woocommerce' ) ) {
	$cur = (array) get_option( 'woocommerce_sumup_settings', array() );
	// O plugin liga o método sozinho quando a conta é conectada (e desliga enquanto não estiver).
	if ( ! isset( $cur['title'] ) ) {
		update_option(
			'woocommerce_sumup_settings',
			array_merge(
				array(
					'title'                  => 'Cartão ou Pix',
					'description'            => '', // sem texto: a escolha Cartão (4x) / Pix (5% off) vem do mu-plugin gilda-pix-desconto
					'enable_installments'    => 'yes',
					'number_of_installments' => '4', // até 4x sem juros (decisão das donas, 12/2026)
					'enable_pix'             => 'yes',
				),
				$cur
			)
		);
	}
	$order = (array) get_option( 'woocommerce_gateway_order', array() );
	if ( ! isset( $order['sumup'] ) ) {
		update_option( 'woocommerce_gateway_order', array_merge( $order, array( 'sumup' => 0, 'cheque' => 9 ) ) );
	}
	$log( 'Pagamento: SumUp com cartão e Pix (aparece quando a conta for conectada no painel do plugin)' );
}
// Mercado Pago (plugin oficial): só o checkout transparente, sem conta no Mercado Pago para a cliente.
// Cartão e Pix ligados; o Checkout Pro (leva a cliente para a página do Mercado Pago, onde pede login) e o
// botão "Pagar com Mercado Pago" dentro do cartão ficam desligados. Sem credenciais nada disso aparece no
// checkout (o plugin esconde os métodos); as credenciais são coladas pelas donas no painel do plugin.
// Semente: só na primeira vez (se já houver configuração, quem manda é o painel).
if ( class_exists( 'WC_Payment_Gateway' ) && is_dir( WP_PLUGIN_DIR . '/woocommerce-mercadopago' ) ) {
	$mp_seed = array(
		'woo-mercado-pago-custom' => array( 'enabled' => 'yes', 'wallet_button' => 'no' ),
		'woo-mercado-pago-pix'    => array( 'enabled' => 'yes' ),
		'woo-mercado-pago-basic'  => array( 'enabled' => 'no' ),
	);
	foreach ( $mp_seed as $gw => $values ) {
		$key = "woocommerce_{$gw}_settings";
		$cur = (array) get_option( $key, array() );
		if ( ! isset( $cur['enabled'] ) ) {
			update_option( $key, array_merge( $cur, $values ) );
		}
	}
	// Ordem no checkout: SumUp, depois cartão e Pix do Mercado Pago (o de teste, só no local, por último).
	$order = (array) get_option( 'woocommerce_gateway_order', array() );
	if ( ! isset( $order['woo-mercado-pago-custom'] ) ) {
		update_option( 'woocommerce_gateway_order', array_merge( $order, array( 'woo-mercado-pago-custom' => 1, 'woo-mercado-pago-pix' => 2, 'cheque' => 9 ) ) );
	}
	$log( 'Pagamento: Mercado Pago com cartão e Pix dentro do site (aparece quando as credenciais forem coladas no painel do plugin)' );
}
// Transferência e pagamento na entrega: desligados na primeira vez (as donas podem ligar depois).
foreach ( array( 'bacs', 'cod' ) as $gw ) {
	$s = get_option( "woocommerce_{$gw}_settings", array() );
	if ( ! isset( $s['enabled'] ) ) {
		$s['enabled'] = 'no';
		update_option( "woocommerce_{$gw}_settings", $s );
	}
}

/* ---------------------------------------------------------------------------
 * Cupom de primeira compra (regra "só 1ª compra" no mu-plugin gilda-first-purchase)
 * ------------------------------------------------------------------------ */
// Semente: cria o cupom uma vez. Se já existe (ou foi criado e as donas apagaram), não mexe:
// percentual, descrição e regras passam a ser do painel.
$code = 'primeiracompra';
if ( wc_get_coupon_id_by_code( $code ) || get_option( 'gilda_seeded_coupon' ) ) {
	$log( 'Cupom: primeiracompra já existe, mantido como está no painel' );
} else {
	$coupon = new WC_Coupon();
	$coupon->set_code( $code );
	$coupon->set_description( '10% off na primeira compra pelo site' );
	$coupon->set_discount_type( 'percent' );
	$coupon->set_amount( 10 );
	$coupon->set_individual_use( true );
	$coupon->set_usage_limit_per_user( 1 );
	$coupon->update_meta_data( '_gilda_first_purchase_only', 'yes' );
	$coupon->save();
	$log( 'Cupom: primeiracompra criado (10%, 1 uso por cliente, só na primeira compra)' );
}
update_option( 'gilda_seeded_coupon', 1, false );

/* ---------------------------------------------------------------------------
 * Atributos globais de produto: Cor e Tamanho
 * ------------------------------------------------------------------------ */
foreach ( array( 'cor' => 'Cor', 'tamanho' => 'Tamanho' ) as $slug => $label ) {
	if ( ! wc_attribute_taxonomy_id_by_name( $slug ) ) {
		wc_create_attribute( array( 'name' => $label, 'slug' => $slug, 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
	}
}
delete_transient( 'wc_attribute_taxonomies' );
$log( 'Atributos: Cor e Tamanho' );

flush_rewrite_rules();
WP_CLI::success( 'Loja configurada.' );
