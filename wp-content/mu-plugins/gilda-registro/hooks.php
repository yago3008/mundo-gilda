<?php
/**
 * Registro da loja: o que é gravado.
 *
 * Tudo por ganchos genéricos do WooCommerce/WordPress, para um meio de pagamento novo (Mercado Pago,
 * PagBank…) aparecer sem código novo: troca de status, pagamento aprovado, notas que o meio de
 * pagamento escreve no pedido, avisos (?wc-api=…) e os registros de erro dele no WooCommerce.
 *
 *   Pedidos    criado · cada troca de status (de → para, quem fez) · cancelado por falta de pagamento
 *              (reserva de estoque do WooCommerce) · reembolso
 *   Pagamento  aprovado (meio, valor, ID da transação) · recusado/malsucedido · avisos do meio de pagamento
 *   Checkout   o que a cliente viu quando não deu certo (com carrinho e pedido da sessão)
 *   Estoque    cada mudança, de → para (venda, cancelamento/devolução, edição no painel)
 *   E-mails    enviado ou não (pedido, avise-me…)
 *   Painel     preço, estoque, publicar/tirar do ar peça ou capítulo, cupom, promoção, Dados da loja
 *   Erros      erro grave do PHP (o mesmo que o WooCommerce põe em fatal-errors-*), erros de plugins
 *   Frete      nenhuma opção de entrega para um CEP, erros do plugin dos Correios
 *
 * @package gilda-registro
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Ajudantes de texto ---------- */

/** "R$ 1.234,56". */
function gilda_registro_money( $value ): string {
	return 'R$ ' . number_format( (float) $value, 2, ',', '.' );
}

/** Nome do status em português ("Processando"). */
function gilda_registro_status_name( string $status ): string {
	$status = str_starts_with( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
	if ( 'checkout-draft' === $status ) {
		return 'Rascunho do checkout';
	}
	return function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $status ) : $status;
}

/** "Camisa Grão · Marrom · P" (variação) ou o nome da peça. */
function gilda_registro_product_label( $product ): string {
	if ( ! $product instanceof WC_Product ) {
		return 'peça';
	}
	if ( ! $product->is_type( 'variation' ) ) {
		return $product->get_name();
	}
	$parent = wc_get_product( $product->get_parent_id() );
	$parts  = array( $parent ? $parent->get_name() : $product->get_name() );
	$attrs  = $product->get_attributes();
	ksort( $attrs ); // cor antes do tamanho
	foreach ( $attrs as $taxonomy => $slug ) {
		$term    = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $slug, $taxonomy ) : false;
		$parts[] = $term ? $term->name : $slug;
	}
	return implode( ' · ', array_filter( $parts ) );
}

/** Itens do pedido, curto ("Camisa Grão · Marrom · P, 2× Saia Lua · M"). */
function gilda_registro_order_items( WC_Order $order ): string {
	$lines = array();
	foreach ( $order->get_items() as $item ) {
		$product = $item->get_product();
		$name    = $product ? gilda_registro_product_label( $product ) : $item->get_name();
		$lines[] = $item->get_quantity() > 1 ? $item->get_quantity() . '× ' . $name : $name;
	}
	return implode( ', ', $lines );
}

/** Itens do carrinho da sessão (para as falhas do checkout). */
function gilda_registro_cart_items(): array {
	$items = array();
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $items;
	}
	foreach ( WC()->cart->get_cart() as $line ) {
		$product = $line['data'] ?? null;
		$items[] = ( (int) $line['quantity'] > 1 ? (int) $line['quantity'] . '× ' : '' ) . gilda_registro_product_label( $product );
	}
	return $items;
}

/** Status do pedido que "conta" como pago. */
function gilda_registro_paid_statuses(): array {
	return array( 'processing', 'completed' );
}

/** Dados básicos do pedido para os detalhes. */
function gilda_registro_order_data( WC_Order $order ): array {
	return array_filter(
		array(
			'valor'          => gilda_registro_money( $order->get_total() ),
			'pagamento'      => $order->get_payment_method_title(),
			'meio'           => $order->get_payment_method(),
			'transacao'      => $order->get_transaction_id(),
			'itens'          => gilda_registro_order_items( $order ),
			'frete'          => $order->get_shipping_method(),
			'origem'         => $order->get_created_via(),
		)
	);
}

/* ---------- Pedidos ---------- */

/** Frase e detalhes do "pedido criado". */
function gilda_registro_order_created_entry( WC_Order $order ): array {
	$via     = array(
		'checkout'  => 'pelo site',
		'store-api' => 'pelo site',
		'admin'     => 'pelo painel',
		'rest-api'  => 'pela API',
	)[ $order->get_created_via() ] ?? '';
	$payment = $order->get_payment_method_title();
	$items   = gilda_registro_order_items( $order );
	return array(
		sprintf(
			'Pedido nº %1$s criado%2$s: %3$s%4$s%5$s.',
			$order->get_order_number(),
			$via ? ' ' . $via : '',
			gilda_registro_money( $order->get_total() ),
			$payment ? ' em ' . $payment : '',
			$items ? ' · ' . $items : ''
		),
		gilda_registro_order_data( $order ) + array( 'status' => gilda_registro_status_name( $order->get_status() ) ),
	);
}

/** Pedidos criados nesta requisição: id do pedido => id da linha. */
function gilda_registro_created_rows( ?int $order_id = null, int $row_id = 0 ): array {
	static $rows = array();
	if ( null !== $order_id ) {
		$rows[ $order_id ] = $row_id;
	}
	return $rows;
}

/**
 * Pedido criado (uma vez por pedido). A linha entra na hora (para ficar antes das trocas de status) e é
 * completada no fim da requisição: quem cria pelo painel ou pela API salva o pedido antes dos itens.
 */
function gilda_registro_order_created( WC_Order $order ): void {
	if ( array_key_exists( $order->get_id(), gilda_registro_created_rows() ) ) {
		return;
	}
	[ $message, $data ] = gilda_registro_order_created_entry( $order );
	$row                = gilda_log(
		'pedido',
		$message,
		array(
			'order_id' => $order->get_id(),
			'email'    => $order->get_billing_email(),
			'data'     => $data,
		)
	);
	gilda_registro_created_rows( $order->get_id(), $row );
}

add_action(
	'shutdown',
	static function () {
		global $wpdb;
		foreach ( gilda_registro_created_rows() as $order_id => $row_id ) {
			$order = $row_id ? wc_get_order( $order_id ) : null;
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			[ $message, $data ] = gilda_registro_order_created_entry( $order );
			$email              = $order->get_billing_email();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				gilda_registro_table(),
				array(
					'message'      => gilda_registro_scrub( $message ),
					'data'         => wp_json_encode( gilda_registro_scrub_data( $data ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					'email_masked' => gilda_mask_email( $email ),
					'email_hash'   => gilda_registro_email_hash( $email ),
				),
				array( 'id' => $row_id )
			);
		}
	},
	4
);

add_action(
	'woocommerce_new_order',
	static function ( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		// O checkout de blocos cria um rascunho antes de a cliente finalizar: só conta quando sai dele.
		if ( $order instanceof WC_Order && ! $order->has_status( 'checkout-draft' ) ) {
			gilda_registro_order_created( $order );
		}
	},
	20,
	2
);

add_action(
	'woocommerce_order_status_changed',
	static function ( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			return;
		}
		if ( 'checkout-draft' === $from ) {
			gilda_registro_order_created( $order );
			return;
		}
		[ $actor, $name ] = gilda_registro_actor();
		if ( 'gateway' === $actor && ! $name ) {
			$name = $order->get_payment_method_title();
		}
		$number = $order->get_order_number();
		$args   = array(
			'order_id'   => $order->get_id(),
			'email'      => $order->get_billing_email(),
			'actor'      => $actor,
			'actor_name' => $name,
			'data'       => array(
				'de'   => gilda_registro_status_name( $from ),
				'para' => gilda_registro_status_name( $to ),
			) + gilda_registro_order_data( $order ),
		);

		if ( 'cancelled' === $to && doing_action( 'woocommerce_cancel_unpaid_orders' ) ) {
			$minutes = (int) get_option( 'woocommerce_hold_stock_minutes', 60 );
			gilda_log(
				'pedido',
				sprintf( 'Pedido nº %1$s cancelado por falta de pagamento: o pagamento não chegou em %2$d min, a reserva acabou e as peças ficaram livres para venda de novo.', $number, $minutes ),
				array( 'level' => 'aviso' ) + $args
			);
			return;
		}
		if ( 'failed' === $to ) {
			$payment = $order->get_payment_method_title();
			gilda_log(
				'pagamento',
				sprintf( 'Pedido nº %1$s: pagamento não aprovado%2$s (%3$s).', $number, $payment ? ' (' . $payment . ')' : '', gilda_registro_money( $order->get_total() ) ),
				array( 'level' => 'aviso' ) + $args
			);
			return;
		}
		gilda_log(
			'pedido',
			sprintf( 'Pedido nº %1$s: de “%2$s” para “%3$s”.', $number, gilda_registro_status_name( $from ), gilda_registro_status_name( $to ) ),
			$args
		);
	},
	20,
	4
);

add_action(
	'woocommerce_trash_order',
	static function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && ! $order instanceof WC_Order_Refund ) {
			gilda_log( 'pedido', sprintf( 'Pedido nº %s foi para a lixeira.', $order->get_order_number() ), array( 'order_id' => $order->get_id(), 'email' => $order->get_billing_email() ) );
		}
	}
);
add_action(
	'woocommerce_before_delete_order',
	static function ( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $order instanceof WC_Order && ! $order instanceof WC_Order_Refund && ! $order->has_status( 'checkout-draft' ) ) {
			gilda_log( 'pedido', sprintf( 'Pedido nº %s apagado de vez.', $order->get_order_number() ), array( 'order_id' => $order->get_id(), 'email' => $order->get_billing_email(), 'level' => 'aviso' ) );
		}
	},
	10,
	2
);

/* ---------- Pagamentos ---------- */

// Pagamento aprovado: o que acontece dentro dele (troca de status, nota) é do meio de pagamento.
add_action(
	'woocommerce_pre_payment_complete',
	static function ( $order_id ) {
		$order = wc_get_order( $order_id );
		gilda_registro_context( array( 'gateway', $order ? $order->get_payment_method_title() : '' ) );
	}
);

add_action(
	'woocommerce_payment_complete',
	static function ( $order_id, $transaction_id = '' ) {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$payment     = $order->get_payment_method_title();
			$transaction = $transaction_id ? $transaction_id : $order->get_transaction_id();
			gilda_log(
				'pagamento',
				sprintf(
					'Pedido nº %1$s: pagamento aprovado (%2$s%3$s%4$s).',
					$order->get_order_number(),
					$payment ? $payment . ', ' : '',
					gilda_registro_money( $order->get_total() ),
					$transaction ? ', transação ' . $transaction : ''
				),
				array(
					'order_id'   => $order->get_id(),
					'email'      => $order->get_billing_email(),
					'actor'      => 'gateway',
					'actor_name' => $payment,
					'data'       => gilda_registro_order_data( $order ),
				)
			);
		}
		gilda_registro_context( null );
	},
	20,
	2
);

add_action(
	'woocommerce_order_refunded',
	static function ( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( ! $order instanceof WC_Order || ! $refund instanceof WC_Order_Refund ) {
			return;
		}
		$reason = $refund->get_reason();
		gilda_log(
			'pagamento',
			sprintf(
				'Pedido nº %1$s: reembolso de %2$s%3$s%4$s.',
				$order->get_order_number(),
				gilda_registro_money( $refund->get_amount() ),
				$refund->get_refunded_payment() ? ' devolvido pelo ' . ( $order->get_payment_method_title() ? $order->get_payment_method_title() : 'meio de pagamento' ) : ' (registrado; devolução do dinheiro feita fora da loja)',
				$reason ? ' — motivo: ' . $reason : ''
			),
			array(
				'order_id' => $order->get_id(),
				'email'    => $order->get_billing_email(),
				'data'     => array(
					'reembolso'       => gilda_registro_money( $refund->get_amount() ),
					'total do pedido' => gilda_registro_money( $order->get_total() ),
					'motivo'          => $reason,
				),
			)
		);
	},
	20,
	2
);

/*
 * Notas que o sistema (meio de pagamento, plugins) escreve no pedido. As do próprio WooCommerce que já
 * viram linha aqui (troca de status, estoque, e-mails) ficam de fora pelo grupo da nota. Notas escritas
 * à mão pela dona também ficam de fora (podem ter dados da cliente).
 */
add_action(
	'woocommerce_order_note_added',
	static function ( $comment_id, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment || get_comment_meta( $comment_id, 'is_customer_note', true ) ) {
			return;
		}
		$by_system = in_array( $comment->comment_author, array( 'WooCommerce', __( 'WooCommerce', 'woocommerce' ), 'system' ), true );
		if ( ! $by_system ) {
			return;
		}
		$group = (string) get_comment_meta( $comment_id, 'note_group', true );
		if ( in_array( $group, array( 'order_update', 'product_stock', 'email_notification', 'fulfillment' ), true ) ) {
			return;
		}
		[ $actor, $name ] = gilda_registro_actor();
		if ( 'payment' === $group && 'gateway' === $actor && gilda_registro_context() ) {
			return; // "Pagamento via …": já é a linha do pagamento aprovado
		}
		$payment = $order->get_payment_method_title();
		$is_pay  = 'payment' === $group || 'gateway' === $actor || did_action( 'woocommerce_checkout_order_processed' ) || did_action( 'woocommerce_store_api_checkout_order_processed' );
		gilda_log(
			$is_pay ? 'pagamento' : 'pedido',
			sprintf(
				'Pedido nº %1$s — %2$s: %3$s',
				$order->get_order_number(),
				'error' === $group ? 'erro' : ( $is_pay ? 'aviso do pagamento' . ( $payment ? ' (' . $payment . ')' : '' ) : 'nota do sistema' ),
				$comment->comment_content
			),
			array(
				'level'      => 'error' === $group ? 'erro' : 'info',
				'order_id'   => $order->get_id(),
				'email'      => $order->get_billing_email(),
				'actor'      => $actor,
				'actor_name' => $name ? $name : ( 'gateway' === $actor ? $payment : '' ),
				'data'       => array_filter(
					array(
						'meio'      => $order->get_payment_method(),
						'transacao' => $order->get_transaction_id(),
					)
				),
			)
		);
	},
	20,
	2
);

/* ---------- Checkout: o que a cliente viu quando não deu certo ---------- */

/** Mensagens de erro mostradas à cliente nesta requisição (checkout clássico e carrinho). */
function gilda_registro_notices( ?string $add = null ): array {
	static $messages = array();
	if ( null !== $add && '' !== trim( $add ) && count( $messages ) < 10 ) {
		$messages[] = $add;
	}
	return array_values( array_unique( $messages ) );
}

/** Esta requisição é a cliente finalizando o pedido ou pondo no carrinho? */
function gilda_registro_shop_context(): string {
	// phpcs:disable WordPress.Security.NonceVerification
	$ajax = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) : '';
	if ( 'checkout' === $ajax || isset( $_POST['woocommerce-process-checkout-nonce'] ) || did_action( 'woocommerce_before_checkout_process' ) ) {
		return 'checkout';
	}
	if ( 'add_to_cart' === $ajax || isset( $_REQUEST['add-to-cart'] ) ) {
		return 'carrinho';
	}
	// phpcs:enable
	return '';
}

add_filter(
	'woocommerce_add_error',
	static function ( $message ) {
		if ( ! is_admin() || wp_doing_ajax() ) {
			if ( gilda_registro_shop_context() ) {
				gilda_registro_notices( (string) $message );
			}
		}
		return $message;
	},
	999
);

/** Nº do registro técnico do WooCommerce (place-order-debug-…) desta tentativa, se houver. */
function gilda_registro_step_log( ?string $source = null ): string {
	static $current = '';
	if ( null !== $source ) {
		$current = $source;
	}
	return $current;
}

/** Grava a falha do checkout/carrinho. */
function gilda_registro_checkout_failure( string $context, array $messages, string $email = '', string $payment = '' ): void {
	if ( ! $messages || ! gilda_registro_rate_ok( 'checkout' ) ) {
		return;
	}
	$order_id = 0;
	if ( function_exists( 'WC' ) && WC()->session ) {
		$order_id = absint( WC()->session->get( 'order_awaiting_payment' ) );
		$order_id = $order_id ? $order_id : absint( WC()->session->get( 'store_api_draft_order' ) );
	}
	$cart   = gilda_registro_cart_items();
	$joined = implode( ' / ', array_map( 'gilda_registro_scrub', $messages ) );
	$text   = 'carrinho' === $context
		? sprintf( 'Não deu para pôr no carrinho. A cliente viu: “%s”', $joined )
		: sprintf( 'Checkout não concluído. A cliente viu: “%s”', $joined );
	if ( $cart ) {
		$text .= ' Carrinho: ' . implode( ', ', $cart ) . '.';
	}
	if ( $order_id ) {
		$text .= sprintf( ' Pedido da sessão: nº %d.', $order_id );
	}
	gilda_log(
		'checkout',
		$text,
		array(
			'level'    => 'aviso',
			'order_id' => $order_id,
			'email'    => $email,
			'data'     => array_filter(
				array(
					'mensagens'         => $messages,
					'carrinho'          => $cart,
					'total do carrinho' => function_exists( 'WC' ) && WC()->cart ? gilda_registro_money( WC()->cart->get_total( 'edit' ) ) : '',
					'pagamento'         => $payment,
					'registro técnico'  => gilda_registro_step_log(),
				)
			),
		)
	);
}

// Checkout clássico (o do tema) e carrinho: no fim da requisição, se a cliente viu erro.
add_action(
	'shutdown',
	static function () {
		$messages = gilda_registro_notices();
		$context  = gilda_registro_shop_context();
		if ( ! $messages || ! $context ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$email   = isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '';
		$payment = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		// phpcs:enable
		gilda_registro_checkout_failure( $context, $messages, $email, $payment );
	},
	1
);

// Checkout de blocos / Store API (carrinho e finalizar): resposta de erro.
add_filter(
	'rest_post_dispatch',
	static function ( $response, $server, $request ) {
		if ( ! $response instanceof WP_REST_Response || $response->get_status() < 400 || 'GET' === $request->get_method() ) {
			return $response;
		}
		$route = (string) $request->get_route();
		if ( ! preg_match( '#^/wc/store(/v\d+)?/(checkout|cart/add-item|cart/update-item|cart/apply-coupon)#', $route, $m ) ) {
			return $response;
		}
		$data    = (array) $response->get_data();
		$message = (string) ( $data['message'] ?? '' );
		if ( '' === $message ) {
			return $response;
		}
		$billing = (array) $request->get_param( 'billing_address' );
		gilda_registro_checkout_failure(
			'checkout' === $m[2] ? 'checkout' : 'carrinho',
			array( $message ),
			(string) ( $billing['email'] ?? '' ),
			sanitize_key( (string) $request->get_param( 'payment_method' ) )
		);
		return $response;
	},
	999,
	3
);

/* ---------- Estoque ---------- */

/** Estado das mudanças de estoque desta requisição. */
function gilda_registro_stock_state(): object {
	static $state = null;
	if ( null === $state ) {
		$state = (object) array(
			'before'  => array(), // id => estoque antes (wc_update_product_stock)
			'busy'    => 0,       // dentro de wc_update_product_stock
			'pending' => array(), // id => [from, to] ainda sem motivo
			'saved'   => array(), // id => true: estoque gravado pelo save() da peça (já está em edits)
			'edits'   => array(), // pai => ['stock' => [...], 'price' => [...]] (edição pelo painel)
		);
	}
	return $state;
}

/** Estoque gravado no banco agora (sem cache de objeto). */
function gilda_registro_db_stock( int $id ): ?int {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock' LIMIT 1", $id ) );
	return null === $value || '' === $value ? null : (int) $value;
}

foreach ( array( 'woocommerce_product_before_set_stock', 'woocommerce_variation_before_set_stock' ) as $gilda_hook ) {
	add_action(
		$gilda_hook,
		static function ( $product ) {
			if ( ! $product instanceof WC_Product ) {
				return;
			}
			$state                                = gilda_registro_stock_state();
			$state->before[ $product->get_id() ] = gilda_registro_db_stock( $product->get_id() );
			++$state->busy;
		}
	);
}
foreach ( array( 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ) as $gilda_hook ) {
	add_action(
		$gilda_hook,
		static function ( $product ) {
			if ( ! $product instanceof WC_Product ) {
				return;
			}
			$state = gilda_registro_stock_state();
			$id    = $product->get_id();
			if ( ! array_key_exists( $id, $state->before ) ) {
				return;
			}
			$state->busy = max( 0, $state->busy - 1 );
			$from        = $state->before[ $id ];
			$to          = $product->get_stock_quantity();
			unset( $state->before[ $id ] );
			// O save() da peça também passa por aqui: essa mudança já está nas edições (woocommerce_before_*_object_save).
			// Sem "antes" (combinação nova da peça): a linha "Peça … criada" já conta.
			if ( null !== $from && null !== $to && (int) $from !== (int) $to && empty( $state->saved[ $id ] ) ) {
				$state->pending[ $id ] = array( $from, (int) $to );
			}
			unset( $state->saved[ $id ] );
		}
	);
}
unset( $gilda_hook );

/** Grava uma mudança de estoque ligada a um pedido. */
function gilda_registro_stock_order_line( WC_Product $product, $from, $to, WC_Order $order, string $why ): void {
	$state = gilda_registro_stock_state();
	unset( $state->pending[ $product->get_id() ] );
	gilda_log(
		'estoque',
		sprintf( 'Estoque de %1$s: %2$s → %3$s (%4$s).', gilda_registro_product_label( $product ), null === $from ? '?' : (int) $from, (int) $to, $why ),
		array(
			'order_id'  => $order->get_id(),
			'object_id' => $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(),
			'data'      => array(
				'de'      => null === $from ? null : (int) $from,
				'para'    => (int) $to,
				'peça_id' => $product->get_id(),
			),
		)
	);
}

add_action(
	'woocommerce_reduce_order_item_stock',
	static function ( $item, $change, $order ) {
		if ( $order instanceof WC_Order && isset( $change['product'] ) && $change['product'] instanceof WC_Product ) {
			gilda_registro_stock_order_line( $change['product'], $change['from'] ?? null, $change['to'] ?? 0, $order, sprintf( 'venda, pedido nº %s', $order->get_order_number() ) );
		}
	},
	20,
	3
);

add_action(
	'woocommerce_restore_order_item_stock',
	static function ( $item, $new_stock, $old_stock, $order ) {
		if ( ! $order instanceof WC_Order || ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$product = $item->get_product();
		if ( ! $product ) {
			return;
		}
		$managed = $product->get_stock_managed_by_id() !== $product->get_id() ? wc_get_product( $product->get_stock_managed_by_id() ) : $product;
		gilda_registro_stock_order_line(
			$managed ? $managed : $product,
			$old_stock,
			$new_stock,
			$order,
			sprintf( 'pedido nº %1$s %2$s, a peça voltou ao estoque', $order->get_order_number(), mb_strtolower( gilda_registro_status_name( $order->get_status() ) ) )
		);
	},
	20,
	4
);

// Edição da peça (painel "Nova peça", tela do WooCommerce, API): estoque e preço, antes → depois.
foreach ( array( 'woocommerce_before_product_object_save', 'woocommerce_before_product_variation_object_save' ) as $gilda_hook ) {
	add_action(
		$gilda_hook,
		static function ( $product ) {
			if ( ! $product instanceof WC_Product || ! $product->get_id() ) {
				return; // peça nova: entra no registro como "publicada"
			}
			$state = gilda_registro_stock_state();
			if ( $state->busy ) {
				return; // dentro de wc_update_product_stock (venda, cancelamento): já registrado
			}
			$changes = $product->get_changes();
			$data    = $product->get_data();
			$parent  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
			$suffix  = '';
			if ( $product->is_type( 'variation' ) ) {
				$label  = gilda_registro_product_label( $product );
				$suffix = str_contains( $label, ' · ' ) ? substr( $label, strpos( $label, ' · ' ) + strlen( ' · ' ) ) : $label;
			}
			if ( array_key_exists( 'stock_quantity', $changes ) && $product->get_manage_stock() ) {
				$from = $data['stock_quantity'];
				$to   = $changes['stock_quantity'];
				if ( null !== $to && ( null === $from || (int) $from !== (int) $to ) ) {
					// Salva duas vezes na mesma requisição: vale o "antes" da primeira.
					$first                                                  = $state->edits[ $parent ]['stock'][ $product->get_id() ][1] ?? $from;
					$state->edits[ $parent ]['stock'][ $product->get_id() ] = array( $suffix, null === $first ? null : (int) $first, (int) $to );
					$state->saved[ $product->get_id() ]                     = true;
				}
			}
			foreach ( array( 'regular_price' => 'preço', 'sale_price' => 'preço promocional' ) as $key => $label ) {
				if ( array_key_exists( $key, $changes ) && (string) $data[ $key ] !== (string) $changes[ $key ] ) {
					$state->edits[ $parent ]['price'][ $key ][ $product->get_id() ] = array( $suffix, (string) $data[ $key ], (string) $changes[ $key ] );
				}
			}
		}
	);
}
unset( $gilda_hook );

/** Preço para a frase ("R$ 199,90" ou "sem preço"). */
function gilda_registro_price_text( string $value ): string {
	return '' === $value ? 'sem preço' : gilda_registro_money( $value );
}

// No fim da requisição: estoque sem pedido ligado e edições do painel, uma linha por peça.
add_action(
	'shutdown',
	static function () {
		$state = gilda_registro_stock_state();
		[ $actor, $name ] = gilda_registro_actor();
		$who              = gilda_registro_actor_label( $actor, $name );

		foreach ( $state->pending as $id => [ $from, $to ] ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$parent = $product->get_parent_id() ? $product->get_parent_id() : $id;
			gilda_log(
				'estoque',
				sprintf( 'Estoque de %1$s: %2$s → %3$d (por %4$s).', gilda_registro_product_label( $product ), null === $from ? '?' : (int) $from, $to, $who ),
				array( 'object_id' => $parent, 'data' => array( 'de' => $from, 'para' => $to, 'peça_id' => $id ) )
			);
		}

		foreach ( $state->edits as $parent_id => $edit ) {
			$parent = wc_get_product( $parent_id );
			$pname  = $parent ? $parent->get_name() : 'peça';
			$parts  = array();
			if ( ! empty( $edit['stock'] ) ) {
				foreach ( $edit['stock'] as [ $suffix, $from, $to ] ) {
					if ( $from === $to ) {
						continue;
					}
					$parts[] = ( $suffix ? $suffix . ' ' : '' ) . ( null === $from ? '?' : $from ) . ' → ' . $to;
				}
			}
			if ( $parts ) {
				gilda_log(
					'estoque',
					sprintf( 'Estoque de %1$s editado por %2$s: %3$s.', $pname, $who, implode( '; ', $parts ) ),
					array( 'object_id' => $parent_id, 'data' => array( 'mudanças' => $parts ) )
				);
			}
			foreach ( (array) ( $edit['price'] ?? array() ) as $key => $lines ) {
				$label = 'sale_price' === $key ? 'Preço promocional' : 'Preço';
				$pairs = array_unique( array_map( static fn( $l ) => gilda_registro_price_text( $l[1] ) . ' → ' . gilda_registro_price_text( $l[2] ), $lines ) );
				if ( 1 === count( $pairs ) ) {
					$count = count( $lines );
					$text  = sprintf( '%1$s de %2$s%3$s: %4$s (por %5$s).', $label, $pname, $count > 1 ? sprintf( ' (%d combinações)', $count ) : '', reset( $pairs ), $who );
				} else {
					$text = sprintf( '%1$s de %2$s mudou (por %3$s): %4$s.', $label, $pname, $who, implode( '; ', array_map( static fn( $l ) => ( $l[0] ? $l[0] . ' ' : '' ) . gilda_registro_price_text( $l[1] ) . ' → ' . gilda_registro_price_text( $l[2] ), $lines ) ) );
				}
				gilda_log( 'painel', $text, array( 'object_id' => $parent_id, 'data' => array( 'campo' => $label ) ) );
			}
		}
		$state->pending = array();
		$state->edits   = array();
	},
	5
);

/* ---------- Ações no painel: publicar/tirar do ar, cupons, promoção, Dados da loja ---------- */

/** Ações de painel feitas pelo WP-CLI (importação do setup) não entram: não são das donas. */
function gilda_registro_skip_panel(): bool {
	return defined( 'WP_CLI' ) && WP_CLI;
}

add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( $new === $old || gilda_registro_skip_panel() || ! $post instanceof WP_Post ) {
			return;
		}
		$kinds = array(
			'product'        => array( 'Peça', 'a' ),
			'gilda_capitulo' => array( 'Capítulo', 'o' ),
			'shop_coupon'    => array( 'Cupom', 'o' ),
			'page'           => array( 'Página', 'a' ),
		);
		if ( ! isset( $kinds[ $post->post_type ] ) ) {
			return;
		}
		[ $kind, $g ] = $kinds[ $post->post_type ];
		$title        = 'shop_coupon' === $post->post_type ? strtolower( $post->post_title ) : $post->post_title;
		$title        = '' !== trim( $title ) ? $title : '(sem nome)';
		if ( 'publish' === $new ) {
			$what = 'shop_coupon' === $post->post_type
				? ( in_array( $old, array( 'new', 'auto-draft', 'draft' ), true ) ? 'criado' : 'ativado de novo' )
				: ( in_array( $old, array( 'new', 'auto-draft' ), true ) ? 'criad' . $g . ' e publicad' . $g . ' no site' : 'publicad' . $g . ' no site' );
		} elseif ( 'publish' === $old ) {
			$what = 'trash' === $new
				? ( 'shop_coupon' === $post->post_type ? 'apagado (foi para a lixeira)' : 'tirad' . $g . ' do site (foi para a lixeira)' )
				: 'tirad' . $g . ' do site (' . ( 'private' === $new ? 'privad' . $g : 'rascunho' ) . ')';
		} elseif ( 'trash' === $old && 'trash' !== $new ) {
			$what = 'recuperad' . $g . ' da lixeira';
		} else {
			return;
		}
		gilda_log( 'painel', sprintf( '%1$s “%2$s” %3$s.', $kind, $title, $what ), array( 'object_id' => $post->ID ) );
	},
	20,
	3
);

/** Resumo do cupom ("10% · só na primeira compra · até 31/12/2026 · limite 100 usos"). */
function gilda_registro_coupon_summary( WC_Coupon $coupon ): string {
	$amount = (float) $coupon->get_amount();
	$number = rtrim( rtrim( number_format( $amount, 2, ',', '.' ), '0' ), ',' );
	$parts  = array( 'percent' === $coupon->get_discount_type() ? $number . '%' : 'R$ ' . $number . ' de desconto' );
	if ( 'yes' === $coupon->get_meta( '_gilda_first_purchase_only' ) ) {
		$parts[] = 'só na primeira compra';
	}
	if ( $coupon->get_free_shipping() ) {
		$parts[] = 'frete grátis';
	}
	if ( $coupon->get_date_expires() ) {
		$parts[] = 'até ' . $coupon->get_date_expires()->date_i18n( 'd/m/Y' );
	}
	if ( $coupon->get_usage_limit() ) {
		$parts[] = 'limite de ' . $coupon->get_usage_limit() . ' usos';
	}
	if ( (float) $coupon->get_minimum_amount() > 0 ) {
		$parts[] = 'compra mínima ' . gilda_registro_money( $coupon->get_minimum_amount() );
	}
	return implode( ' · ', $parts );
}

add_action(
	'woocommerce_coupon_options_save',
	static function ( $post_id ) {
		static $done = array();
		if ( isset( $done[ $post_id ] ) || gilda_registro_skip_panel() || ! class_exists( 'WC_Coupon' ) ) {
			return;
		}
		$done[ $post_id ] = true;
		$coupon           = new WC_Coupon( $post_id );
		gilda_log( 'painel', sprintf( 'Cupom “%1$s” salvo: %2$s.', $coupon->get_code(), gilda_registro_coupon_summary( $coupon ) ), array( 'object_id' => $post_id ) );
	},
	99
);

$gilda_promo_log = static function ( $old, $new = null ) {
	if ( gilda_registro_skip_panel() ) {
		return;
	}
	$value = null === $new ? $old : $new; // add_option passa (nome, valor)
	$id    = absint( is_string( $value ) || is_int( $value ) ? $value : 0 );
	$code  = $id && class_exists( 'WC_Coupon' ) ? ( new WC_Coupon( $id ) )->get_code() : '';
	gilda_log( 'painel', $code ? sprintf( 'Promoção em destaque: o site agora anuncia o cupom “%s”.', $code ) : 'Promoção em destaque: o site não anuncia mais nenhum cupom.', array( 'object_id' => $id ) );
};
add_action( 'update_option_gilda_promo_coupon', static fn( $old, $new ) => $gilda_promo_log( $old, $new ), 20, 2 );
add_action( 'add_option_gilda_promo_coupon', static fn( $name, $value ) => $gilda_promo_log( $value ), 20, 2 );
unset( $gilda_promo_log );

add_action(
	'update_option_gilda_store',
	static function ( $old, $new ) {
		if ( gilda_registro_skip_panel() ) {
			return;
		}
		$labels  = function_exists( 'gilda_store_fields' ) ? wp_list_pluck( gilda_store_fields(), 'label' ) : array();
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( (array) $old ), array_keys( (array) $new ) ) ) as $key ) {
			if ( (string) ( ( (array) $old )[ $key ] ?? '' ) !== (string) ( ( (array) $new )[ $key ] ?? '' ) ) {
				$changed[] = $labels[ $key ] ?? $key;
			}
		}
		if ( $changed ) {
			gilda_log( 'painel', sprintf( 'Dados da loja alterados: %s.', implode( ', ', $changed ) ), array( 'data' => array( 'campos' => $changed ) ) );
		}
	},
	20,
	2
);

/* ---------- E-mails ---------- */

/** Dentro do envio de um e-mail do WooCommerce (o wp_mail_failed dele vira a linha do próprio e-mail). */
function gilda_registro_in_wc_mail( ?bool $set = null ): bool {
	static $inside = false;
	if ( null !== $set ) {
		$inside = $set;
	}
	return $inside;
}

add_filter(
	'woocommerce_mail_callback_params',
	static function ( $params ) {
		gilda_registro_in_wc_mail( true );
		return $params;
	},
	999
);

add_action(
	'woocommerce_email_sent',
	static function ( $sent, $email_id, $email ) {
		gilda_registro_in_wc_mail( false );
		if ( ! $email instanceof WC_Email ) {
			return;
		}
		$object   = $email->object ?? null;
		$order    = $object instanceof WC_Order ? $object : null;
		$customer = $email->is_customer_email();
		$to       = (string) $email->get_recipient();
		$first    = trim( (string) strtok( $to, ',' ) );
		$whom     = $customer ? ( $first ? gilda_mask_email( $first ) : 'a cliente' ) : 'a loja';
		$extra    = '';
		$product  = $object instanceof WC_Product ? $object : null; // avise-me: o e-mail é sobre a peça
		if ( $order ) {
			$extra = sprintf( ' (pedido nº %s)', $order->get_order_number() );
		} elseif ( $product ) {
			$extra = sprintf( ' (%s)', gilda_registro_product_label( $product ) );
		}
		gilda_log(
			'email',
			$sent
				? sprintf( 'E-mail “%1$s” enviado para %2$s%3$s.', $email->get_title(), $whom, $extra )
				: sprintf( 'E-mail “%1$s” NÃO foi enviado para %2$s%3$s (falha no envio).', $email->get_title(), $whom, $extra ),
			array(
				'level'     => $sent ? 'info' : 'erro',
				'order_id'  => $order ? $order->get_id() : 0,
				'object_id' => $product ? ( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ) : 0,
				'email'     => $customer ? $first : '',
				'data'      => array( 'e-mail' => (string) $email_id ),
			)
		);
	},
	20,
	3
);

// E-mails que não são do WooCommerce (WordPress, formulários): só as falhas.
add_action(
	'wp_mail_failed',
	static function ( $error ) {
		if ( gilda_registro_in_wc_mail() || ! $error instanceof WP_Error ) {
			return;
		}
		$data    = (array) $error->get_error_data();
		$to      = array_map( 'gilda_mask_email', (array) ( $data['to'] ?? array() ) );
		$subject = (string) ( $data['subject'] ?? '' );
		gilda_log(
			'email',
			sprintf( 'E-mail “%1$s” NÃO foi enviado%2$s: %3$s', $subject, $to ? ' para ' . implode( ', ', $to ) : '', $error->get_error_message() ),
			array( 'level' => 'erro' )
		);
	}
);

/* ---------- Erros graves, erros de plugins e o registro técnico do WooCommerce ---------- */

/** Caminho curto ("themes/gilda/inc/setup.php"). */
function gilda_registro_short_path( string $file ): string {
	$file = wp_normalize_path( $file );
	foreach ( array( wp_normalize_path( WP_CONTENT_DIR ) . '/', wp_normalize_path( ABSPATH ) ) as $base ) {
		if ( str_starts_with( $file, $base ) ) {
			return substr( $file, strlen( $base ) );
		}
	}
	return basename( $file );
}

add_filter(
	'woocommerce_logger_log_message',
	static function ( $message, $level, $context = array() ) {
		static $seen = array();
		$source = (string) ( $context['source'] ?? '' );
		$key    = md5( $source . '|' . $level . '|' . ( is_string( $message ) ? $message : '' ) );
		if ( isset( $seen[ $key ] ) || ! is_string( $message ) ) { // o filtro roda uma vez por destino do log
			return $message;
		}
		$seen[ $key ] = true;
		$severe       = in_array( $level, array( 'error', 'critical', 'alert', 'emergency' ), true );

		if ( str_starts_with( $source, 'place-order-debug-' ) ) {
			gilda_registro_step_log( $source );
		} elseif ( 'fatal-errors' === $source ) {
			$error = (array) ( $context['error'] ?? array() );
			$where = ! empty( $error['file'] ) ? sprintf( ' (%1$s, linha %2$d)', gilda_registro_short_path( (string) $error['file'] ), (int) ( $error['line'] ?? 0 ) ) : '';
			if ( gilda_registro_once( 'fatal|' . $message . $where ) ) {
				gilda_log(
					'erro',
					'Erro grave no site' . $where . ': ' . $message,
					array(
						'level' => 'erro',
						'data'  => array(
							'arquivo' => ! empty( $error['file'] ) ? gilda_registro_short_path( (string) $error['file'] ) : '',
							'linha'   => (int) ( $error['line'] ?? 0 ),
							'onde'    => isset( $_SERVER['REQUEST_URI'] ) ? strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ) : '',
						),
					)
				);
			}
		} elseif ( preg_match( '/correios|infixs/i', $source ) && ( $severe || 'warning' === $level ) ) {
			if ( gilda_registro_once( 'correios|' . $message ) ) {
				gilda_log( 'frete', 'Correios: ' . $message, array( 'level' => $severe ? 'erro' : 'aviso', 'data' => array( 'origem' => $source ) ) );
			}
		} elseif ( $severe && ! in_array( $source, array( 'transactional-emails', 'wc_logger' ), true ) ) {
			// Erro registrado por um plugin (ex.: o meio de pagamento não conseguiu falar com o banco).
			if ( gilda_registro_once( 'plugin|' . $source . '|' . $message ) ) {
				gilda_log( 'erro', sprintf( 'Erro registrado%1$s: %2$s', $source ? ' por ' . $source : '', $message ), array( 'level' => 'erro', 'data' => array( 'origem' => $source, 'nível' => $level ) ) );
			}
		}
		return $message;
	},
	999,
	3
);

/* ---------- Frete: nenhuma opção de entrega ---------- */

add_filter(
	'woocommerce_package_rates',
	static function ( $rates, $package ) {
		$postcode = (string) ( $package['destination']['postcode'] ?? '' );
		if ( $rates || strlen( preg_replace( '/\D/', '', $postcode ) ) < 8 ) {
			return $rates;
		}
		$cep    = gilda_mask_cep( $postcode );
		$rest   = defined( 'REST_REQUEST' ) && REST_REQUEST && str_contains( (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ), '/gilda/v1/shipping' );
		$where  = $rest ? 'simulação na página da peça' : ( is_checkout() || gilda_registro_shop_context() || ( isset( $_GET['wc-ajax'] ) && 'update_order_review' === $_GET['wc-ajax'] ) ? 'checkout' : 'carrinho' ); // phpcs:ignore WordPress.Security.NonceVerification
		$weight = 0.0;
		$items  = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			$product = $line['data'] ?? null;
			if ( $product instanceof WC_Product ) {
				$weight += (float) $product->get_weight() * (int) ( $line['quantity'] ?? 1 );
				$items[] = gilda_registro_product_label( $product );
			}
		}
		if ( gilda_registro_once( 'frete|' . $cep . '|' . $where, HOUR_IN_SECONDS ) && gilda_registro_rate_ok( 'frete' ) ) {
			gilda_log(
				'frete',
				sprintf( 'Frete: nenhuma opção de entrega para o CEP %1$s (%2$s). A cliente não consegue escolher a entrega.', $cep, $where ),
				array(
					'level' => 'aviso',
					'data'  => array(
						'cep'   => $cep,
						'uf'    => (string) ( $package['destination']['state'] ?? '' ),
						'peso'  => $weight ? str_replace( '.', ',', (string) $weight ) . ' kg' : '',
						'peças' => $items,
					),
				)
			);
		}
		return $rates;
	},
	999,
	2
);
