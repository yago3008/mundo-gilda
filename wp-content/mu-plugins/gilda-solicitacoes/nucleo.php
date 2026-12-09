<?php
/**
 * Regras do cancelamento e da devolução: quando a cliente pode pedir, o prazo do arrependimento e os estados
 * da solicitação. Ver gilda-solicitacoes.php.
 *
 * Solicitação (meta _gilda_solicitacao):
 *   tipo        'cancelamento' | 'devolucao'
 *   estado      'pendente'  esperando as donas (cancelamento) / esperando a peça chegar (devolução)
 *               'recebida'  devolução: a peça chegou, falta o reembolso
 *               'aprovada'  cancelamento aprovado e estornado
 *               'concluida' reembolso feito (ou pedido cancelado/reembolsado pelas donas)
 *               'recusada'  as donas recusaram, com justificativa
 *   motivo, itens (item_id => quantidade), criada, prazo (devolução), codigo (postagem reversa),
 *   resposta, respondida, por (id de quem respondeu)
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Opções (tela da fila)
 * ---------------------------------------------------------------------- */

/** Texto padrão das instruções de devolução (as donas trocam na fila). */
function gilda_sol_instrucoes_padrao(): string {
	return "O frete da devolução é por nossa conta. Em até 2 dias úteis você recebe por e-mail o código de postagem dos Correios: com ele, é só levar o pacote a uma agência, sem pagar nada.\n\nEmbale a peça com cuidado, de preferência na embalagem original, e coloque dentro um bilhete com seu nome e o número do pedido.\n\nAssim que a peça chegar e for conferida, fazemos o reembolso pela mesma forma de pagamento da compra.";
}

/**
 * Opções: dias (prazo do arrependimento, mínimo 7) e instrucoes (texto que a cliente recebe).
 *
 * @return array{dias:int,instrucoes:string}
 */
function gilda_sol_opcoes(): array {
	$saved = (array) get_option( 'gilda_solicitacoes_opcoes', array() );
	$dias  = max( 7, (int) ( $saved['dias'] ?? 7 ) );
	$texto = trim( (string) ( $saved['instrucoes'] ?? '' ) );
	return array(
		'dias'       => $dias,
		'instrucoes' => '' !== $texto ? $texto : gilda_sol_instrucoes_padrao(),
	);
}

/* -------------------------------------------------------------------------
 * Solicitação guardada no pedido
 * ---------------------------------------------------------------------- */

/** Solicitação do pedido, ou null. */
function gilda_sol_get( WC_Order $order ): ?array {
	$sol = $order->get_meta( GILDA_SOL_META );
	return is_array( $sol ) && ! empty( $sol['tipo'] ) ? $sol : null;
}

/** A solicitação espera alguma coisa das donas? */
function gilda_sol_is_open( ?array $sol ): bool {
	return $sol && in_array( $sol['estado'] ?? '', array( 'pendente', 'recebida' ), true );
}

/** Grava a solicitação (e a marca de "aberta", que a fila lê) e salva o pedido. */
function gilda_sol_save( WC_Order $order, array $sol ): void {
	$order->update_meta_data( GILDA_SOL_META, $sol );
	if ( gilda_sol_is_open( $sol ) ) {
		$order->update_meta_data( GILDA_SOL_OPEN, $sol['tipo'] );
	} else {
		$order->delete_meta_data( GILDA_SOL_OPEN );
	}
	$order->save();
	delete_transient( 'gilda_sol_count' );
}

/** Nome do tipo para as telas. */
function gilda_sol_tipo_label( string $tipo ): string {
	return 'devolucao' === $tipo ? __( 'Devolução', 'gilda' ) : __( 'Cancelamento', 'gilda' );
}

/** Nome do estado para as telas (o da dona é mais curto). */
function gilda_sol_estado_label( array $sol ): string {
	$dev = 'devolucao' === $sol['tipo'];
	switch ( $sol['estado'] ?? '' ) {
		case 'pendente':
			return $dev ? __( 'Devolução solicitada', 'gilda' ) : __( 'Cancelamento solicitado', 'gilda' );
		case 'recebida':
			return __( 'Peça devolvida recebida', 'gilda' );
		case 'aprovada':
			return __( 'Cancelamento aprovado', 'gilda' );
		case 'concluida':
			return $dev ? __( 'Devolução concluída', 'gilda' ) : __( 'Cancelamento concluído', 'gilda' );
		case 'recusada':
			return $dev ? __( 'Devolução recusada', 'gilda' ) : __( 'Cancelamento recusado', 'gilda' );
	}
	return '';
}

/** Data curta (dd/mm/aaaa) no fuso da loja. */
function gilda_sol_data( int $ts ): string {
	return $ts ? wp_date( 'd/m/Y', $ts ) : '';
}

/* -------------------------------------------------------------------------
 * Envio e entrega (Correios: plugin infixs)
 * ---------------------------------------------------------------------- */

/** Tabela do infixs, se existir. */
function gilda_sol_infixs_table( string $name ): string {
	static $found = array();
	if ( ! isset( $found[ $name ] ) ) {
		global $wpdb;
		$table           = $wpdb->prefix . 'infixs_correios_automatico_' . $name;
		$found[ $name ]  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? $table : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $found[ $name ];
}

/**
 * Códigos de rastreio do pedido (mais antigo primeiro).
 *
 * @return array<int,object{code:string,created_at:string}>
 */
function gilda_sol_tracking_codes( int $order_id ): array {
	$table = gilda_sol_infixs_table( 'tracking_codes' );
	if ( '' === $table || ! $order_id ) {
		return array();
	}
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, code, created_at FROM {$table} WHERE order_id = %d ORDER BY created_at ASC", $order_id ) ); // phpcs:ignore WordPress.DB
}

/**
 * O pedido já foi enviado? Código de rastreio, pré-postagem/etiqueta dos Correios, ou pedido Concluído
 * (as donas marcam Concluído depois de postar ou de entregar em mãos).
 */
function gilda_sol_foi_enviado( WC_Order $order ): bool {
	$sent = $order->has_status( 'completed' )
		|| 'yes' === $order->get_meta( '_infixs_correios_automatico_prepost_created' )
		|| '' !== (string) $order->get_meta( '_infixs_correios_automatico_printed' )
		|| (bool) gilda_sol_tracking_codes( $order->get_id() );
	return (bool) apply_filters( 'gilda_sol_foi_enviado', $sent, $order );
}

/** Quando os Correios confirmaram a entrega (timestamp), ou 0. */
function gilda_sol_entregue_em( WC_Order $order ): int {
	$events = gilda_sol_infixs_table( 'tracking_code_events' );
	$codes  = gilda_sol_infixs_table( 'tracking_codes' );
	if ( '' !== $events && '' !== $codes ) {
		global $wpdb;
		$date = $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT MAX(e.event_date) FROM {$events} e INNER JOIN {$codes} c ON c.id = e.tracking_code_id WHERE c.order_id = %d AND e.description LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$order->get_id(),
				'%entregue ao destinat%'
			)
		);
		if ( $date ) {
			return (int) ( new DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp();
		}
	}
	$sent = (string) $order->get_meta( '_infixs_correios_automatico_email_delivered_sent' ); // current_time('mysql')
	return '' !== $sent ? (int) ( new DateTimeImmutable( $sent, wp_timezone() ) )->getTimestamp() : 0;
}

/**
 * Início do prazo do arrependimento: entrega confirmada; senão, pedido marcado Concluído; senão, postagem.
 * 0 = ainda não foi enviado.
 */
function gilda_sol_inicio_prazo( WC_Order $order ): int {
	$ts = gilda_sol_entregue_em( $order );
	if ( ! $ts && $order->get_date_completed() ) {
		$ts = $order->get_date_completed()->getTimestamp();
	}
	if ( ! $ts ) {
		$codes = gilda_sol_tracking_codes( $order->get_id() );
		if ( $codes ) {
			$ts = (int) ( new DateTimeImmutable( $codes[0]->created_at, wp_timezone() ) )->getTimestamp();
		}
	}
	return (int) apply_filters( 'gilda_sol_inicio_prazo', $ts, $order );
}

/** Último instante para pedir a devolução (fim do dia, no fuso da loja), ou 0. */
function gilda_sol_prazo_fim( WC_Order $order ): int {
	$start = gilda_sol_inicio_prazo( $order );
	if ( ! $start ) {
		return 0;
	}
	$day = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( wp_timezone() )->setTime( 23, 59, 59 );
	return $day->modify( '+' . gilda_sol_opcoes()['dias'] . ' days' )->getTimestamp();
}

/** Dias que faltam (0 = último dia). */
function gilda_sol_dias_restantes( int $fim ): int {
	$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->setTime( 0, 0 );
	$last  = ( new DateTimeImmutable( '@' . $fim ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
	return max( 0, (int) $today->diff( $last )->format( '%r%a' ) );
}

/* -------------------------------------------------------------------------
 * Quem pode pedir o quê
 * ---------------------------------------------------------------------- */

/** A cliente pode pedir o cancelamento? Pago, Processando, sem envio e sem solicitação de cancelamento. */
function gilda_sol_pode_cancelar( WC_Order $order ): bool {
	$sol = gilda_sol_get( $order );
	$ok  = $order->has_status( 'processing' )
		&& $order->is_paid()
		&& ! $sol
		&& (float) $order->get_total_refunded() <= 0
		&& ! gilda_sol_foi_enviado( $order );
	return (bool) apply_filters( 'gilda_sol_pode_cancelar', $ok, $order );
}

/**
 * Peças que ainda podem ser devolvidas: item_id => quantidade (comprada menos a já reembolsada).
 *
 * @return array<int,int>
 */
function gilda_sol_itens_devolviveis( WC_Order $order ): array {
	$out = array();
	foreach ( $order->get_items() as $item_id => $item ) {
		$left = (int) $item->get_quantity() - abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
		if ( $left > 0 ) {
			$out[ (int) $item_id ] = $left;
		}
	}
	return $out;
}

/** A cliente pode pedir a devolução? Enviado, dentro do prazo, com peça a devolver e sem devolução pedida. */
function gilda_sol_pode_devolver( WC_Order $order ): bool {
	$sol = gilda_sol_get( $order );
	$fim = gilda_sol_prazo_fim( $order );
	$ok  = $order->has_status( array( 'completed', 'processing' ) )
		&& gilda_sol_foi_enviado( $order )
		&& ( ! $sol || ( 'cancelamento' === $sol['tipo'] && 'recusada' === $sol['estado'] ) ) // recusado porque já tinha saído
		&& $fim && time() <= $fim
		&& gilda_sol_itens_devolviveis( $order );
	return (bool) apply_filters( 'gilda_sol_pode_devolver', $ok, $order );
}

/* -------------------------------------------------------------------------
 * Ações
 * ---------------------------------------------------------------------- */

/**
 * Abre uma solicitação (a cliente pediu). Avisa as donas e a cliente.
 *
 * @param array<int,int> $itens item_id => quantidade (devolução).
 * @return true|WP_Error
 */
function gilda_sol_abrir( WC_Order $order, string $tipo, string $motivo, array $itens = array() ) {
	if ( 'cancelamento' === $tipo && ! gilda_sol_pode_cancelar( $order ) ) {
		return new WP_Error( 'gilda_sol', __( 'Este pedido já foi enviado ou já tem um pedido de cancelamento. Fale com a gente pelo WhatsApp ou por e-mail.', 'gilda' ) );
	}
	if ( 'devolucao' === $tipo ) {
		if ( ! gilda_sol_pode_devolver( $order ) ) {
			return new WP_Error( 'gilda_sol', __( 'O prazo para desistir deste pedido acabou, ou a devolução já foi pedida. Fale com a gente pelo WhatsApp ou por e-mail.', 'gilda' ) );
		}
		$allowed = gilda_sol_itens_devolviveis( $order );
		$clean   = array();
		foreach ( $itens as $id => $qty ) {
			$id  = (int) $id;
			$qty = (int) $qty;
			if ( isset( $allowed[ $id ] ) && $qty > 0 ) {
				$clean[ $id ] = min( $qty, $allowed[ $id ] );
			}
		}
		if ( ! $clean ) {
			return new WP_Error( 'gilda_sol', __( 'Escolha pelo menos uma peça para devolver.', 'gilda' ) );
		}
		$itens = $clean;
	}
	if ( ! in_array( $tipo, array( 'cancelamento', 'devolucao' ), true ) ) {
		return new WP_Error( 'gilda_sol', 'Tipo inválido.' );
	}

	$motivo = trim( mb_substr( $motivo, 0, 1000 ) );
	$sol    = array(
		'tipo'   => $tipo,
		'estado' => 'pendente',
		'motivo' => $motivo,
		'itens'  => 'devolucao' === $tipo ? $itens : array(),
		'criada' => time(),
		'prazo'  => 'devolucao' === $tipo ? gilda_sol_prazo_fim( $order ) : 0,
		'codigo' => 'devolucao' === $tipo ? (string) $order->get_meta( '_infixs_correios_automatico_reverse_prepost_code' ) : '',
	);
	$order->add_order_note(
		'devolucao' === $tipo
			? sprintf( 'A cliente pediu a devolução (direito de arrependimento) de: %1$s.%2$s', gilda_sol_itens_texto( $order, $itens ), '' !== $motivo ? ' Motivo: ' . $motivo : '' )
			: sprintf( 'A cliente pediu o cancelamento do pedido.%s', '' !== $motivo ? ' Motivo: ' . $motivo : '' )
	);
	gilda_sol_save( $order, $sol );
	do_action( 'gilda_solicitacao_criada', $order, $sol );
	return true;
}

/** "Camisa Grão (M) × 1, Calça X × 2" das peças escolhidas. */
function gilda_sol_itens_texto( WC_Order $order, array $itens ): string {
	$out = array();
	foreach ( $itens as $id => $qty ) {
		$item = $order->get_item( (int) $id );
		if ( $item ) {
			$out[] = sprintf( '%s × %d', $item->get_name(), (int) $qty );
		}
	}
	return implode( ', ', $out );
}

/**
 * Como o dinheiro volta neste pedido:
 *  'api'    cartão na SumUp: o estorno é feito pela API ao aprovar;
 *  'pix'    Pix da SumUp: as donas estornam no app/site da SumUp e confirmam aqui (só registra);
 *  'manual' outro meio sem estorno automático (ex.: o pagamento de teste do ambiente local): só registra.
 */
function gilda_sol_modo_estorno( WC_Order $order ): string {
	$method = $order->get_payment_method();
	if ( 'sumup' === $method && class_exists( 'Gilda_Gateway_SumUp_Refund' ) && Gilda_Gateway_SumUp_Refund::gilda_is_pix_order( $order ) ) {
		return 'pix';
	}
	$gateways = function_exists( 'WC' ) ? WC()->payment_gateways()->payment_gateways() : array();
	$gateway  = $gateways[ $method ] ?? null;
	$api      = $gateway && $gateway->supports( 'refunds' ) && $gateway->can_refund_order( $order );
	return (bool) apply_filters( 'gilda_sol_estorno_pela_api', $api, $order ) ? 'api' : ( 'sumup' === $method ? 'pix' : 'manual' );
}

/**
 * Aprova o cancelamento: reembolsa tudo o que falta (peças, frete e taxas) pelo fluxo do WooCommerce, com as
 * peças de volta ao estoque. Cartão: estorno pela API da SumUp (se ela recusar, nada é registrado). Pix e
 * outros meios: só registra, depois que as donas confirmam que devolveram o dinheiro ($ja_devolvido).
 * O WooCommerce marca o pedido como Reembolsado e manda o e-mail "Reembolso" para a cliente.
 *
 * @return true|WP_Error
 */
function gilda_sol_aprovar_cancelamento( WC_Order $order, bool $ja_devolvido = false ) {
	$sol = gilda_sol_get( $order );
	if ( ! $sol || 'cancelamento' !== $sol['tipo'] || 'pendente' !== $sol['estado'] ) {
		return new WP_Error( 'gilda_sol', 'Este pedido não tem um pedido de cancelamento esperando resposta.' );
	}
	$mode = gilda_sol_modo_estorno( $order );
	if ( 'api' !== $mode && ! $ja_devolvido ) {
		return new WP_Error( 'gilda_sol', 'pix' === $mode ? 'Estorne o Pix no app ou no site da SumUp e marque "Já estornei na SumUp" antes de aprovar.' : 'Este pagamento não tem estorno automático. Devolva o dinheiro à cliente e marque "Já devolvi o dinheiro" antes de aprovar.' );
	}

	$amount = round( (float) $order->get_total() - (float) $order->get_total_refunded(), wc_get_price_decimals() );
	if ( $amount > 0 ) {
		$lines = array();
		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item_id => $item ) {
			$type   = $item->get_type();
			$total  = (float) $item->get_total() - abs( (float) $order->get_total_refunded_for_item( $item_id, $type ) );
			$line   = array( 'refund_total' => wc_format_decimal( $total ) );
			if ( 'line_item' === $type ) {
				$line['qty'] = max( 0, (int) $item->get_quantity() - abs( (int) $order->get_qty_refunded_for_item( $item_id ) ) );
			}
			$taxes = $item->get_taxes();
			foreach ( (array) ( $taxes['total'] ?? array() ) as $tax_id => $tax ) {
				$line['refund_tax'][ $tax_id ] = wc_format_decimal( (float) $tax - abs( (float) $order->get_tax_refunded_for_item( $item_id, $tax_id, $type ) ) );
			}
			$lines[ $item_id ] = $line;
		}
		$refund = wc_create_refund(
			array(
				'order_id'       => $order->get_id(),
				'amount'         => $amount,
				'reason'         => 'Cancelamento pedido pela cliente' . ( '' !== $sol['motivo'] ? ': ' . $sol['motivo'] : '' ),
				'line_items'     => $lines,
				'refund_payment' => 'api' === $mode,
				'restock_items'  => true,
			)
		);
		if ( is_wp_error( $refund ) ) {
			return $refund; // a SumUp recusou: nada foi registrado, a solicitação continua pendente
		}
	}

	$order = wc_get_order( $order->get_id() ); // o reembolso mudou o status
	$sol   = gilda_sol_get( $order ) ?? $sol;
	$sol['estado']     = 'aprovada';
	$sol['respondida'] = time();
	$sol['por']        = get_current_user_id();
	$order->add_order_note(
		'api' === $mode
			? 'Cancelamento aprovado: estorno feito na SumUp e peças de volta ao estoque.'
			: ( 'pix' === $mode ? 'Cancelamento aprovado: estorno do Pix feito na SumUp (confirmado pela loja) e peças de volta ao estoque.' : 'Cancelamento aprovado: reembolso registrado (o dinheiro foi devolvido por fora) e peças de volta ao estoque.' )
	);
	gilda_sol_save( $order, $sol );
	if ( ! $order->has_status( array( 'refunded', 'cancelled' ) ) ) {
		$order->update_status( 'cancelled', 'Pedido cancelado a pedido da cliente.' );
	}
	do_action( 'gilda_solicitacao_respondida', $order, $sol );
	return true;
}

/**
 * Recusa a solicitação, com a justificativa que a cliente vai ler.
 *
 * @return true|WP_Error
 */
function gilda_sol_recusar( WC_Order $order, string $justificativa ) {
	$sol           = gilda_sol_get( $order );
	$justificativa = trim( mb_substr( $justificativa, 0, 1000 ) );
	if ( ! gilda_sol_is_open( $sol ) ) {
		return new WP_Error( 'gilda_sol', 'Esta solicitação já foi respondida.' );
	}
	if ( '' === $justificativa ) {
		return new WP_Error( 'gilda_sol', 'Escreva o motivo da recusa: a cliente recebe esse texto por e-mail.' );
	}
	$sol['estado']     = 'recusada';
	$sol['resposta']   = $justificativa;
	$sol['respondida'] = time();
	$sol['por']        = get_current_user_id();
	$order->add_order_note( sprintf( '%s recusado. Justificativa enviada à cliente: %s', gilda_sol_tipo_label( $sol['tipo'] ), $justificativa ) );
	gilda_sol_save( $order, $sol );
	do_action( 'gilda_solicitacao_recusada', $order, $sol );
	return true;
}

/** Devolução: a peça chegou (falta o reembolso). */
function gilda_sol_marcar_recebida( WC_Order $order ) {
	$sol = gilda_sol_get( $order );
	if ( ! $sol || 'devolucao' !== $sol['tipo'] || 'pendente' !== $sol['estado'] ) {
		return new WP_Error( 'gilda_sol', 'Esta devolução não está esperando a peça.' );
	}
	$sol['estado']   = 'recebida';
	$sol['recebida'] = time();
	$order->add_order_note( 'Peça devolvida recebida pela loja. Falta o reembolso (botão "Reembolso" do pedido).' );
	gilda_sol_save( $order, $sol );
	return true;
}

/** Devolução: guarda o código de postagem reversa e reenvia as instruções para a cliente. */
function gilda_sol_definir_codigo( WC_Order $order, string $codigo ) {
	$sol = gilda_sol_get( $order );
	if ( ! $sol || 'devolucao' !== $sol['tipo'] || ! gilda_sol_is_open( $sol ) ) {
		return new WP_Error( 'gilda_sol', 'Esta devolução não está aberta.' );
	}
	$sol['codigo'] = strtoupper( preg_replace( '/[^A-Za-z0-9 -]/', '', $codigo ) );
	$order->add_order_note( '' !== $sol['codigo'] ? sprintf( 'Código de postagem da devolução enviado à cliente: %s', $sol['codigo'] ) : 'Instruções de devolução reenviadas à cliente.' );
	gilda_sol_save( $order, $sol );
	do_action( 'gilda_solicitacao_codigo', $order, $sol );
	return true;
}

/* -------------------------------------------------------------------------
 * Reembolso pelo botão do pedido, ou pedido cancelado/reembolsado: fecha a solicitação
 * ---------------------------------------------------------------------- */

function gilda_sol_fechar_por_reembolso( $order_id ): void {
	$order = wc_get_order( $order_id );
	$sol   = $order ? gilda_sol_get( $order ) : null;
	if ( ! gilda_sol_is_open( $sol ) ) {
		return;
	}
	$sol['estado']     = 'cancelamento' === $sol['tipo'] && 'pendente' === $sol['estado'] ? 'aprovada' : 'concluida';
	$sol['respondida'] = time();
	$sol['por']        = get_current_user_id();
	gilda_sol_save( $order, $sol );
}
add_action( 'woocommerce_order_refunded', 'gilda_sol_fechar_por_reembolso', 20 );
add_action( 'woocommerce_order_status_cancelled', 'gilda_sol_fechar_por_reembolso', 20 );
add_action( 'woocommerce_order_status_refunded', 'gilda_sol_fechar_por_reembolso', 20 );

/* -------------------------------------------------------------------------
 * Fila
 * ---------------------------------------------------------------------- */

/**
 * Pedidos com solicitação esperando resposta (mais antigos primeiro).
 *
 * @return WC_Order[]
 */
function gilda_sol_abertas(): array {
	return wc_get_orders(
		array(
			'limit'      => 200,
			'status'     => array_keys( wc_get_order_statuses() ),
			'meta_query' => array( array( 'key' => GILDA_SOL_OPEN, 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'    => 'date',
			'order'      => 'ASC',
		)
	);
}

/**
 * Últimas solicitações respondidas (histórico da fila).
 *
 * @return WC_Order[]
 */
function gilda_sol_respondidas( int $limit = 20 ): array {
	return wc_get_orders(
		array(
			'limit'      => $limit,
			'status'     => array_keys( wc_get_order_statuses() ),
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => GILDA_SOL_META, 'compare' => 'EXISTS' ),
				array( 'key' => GILDA_SOL_OPEN, 'compare' => 'NOT EXISTS' ),
			),
			'orderby'    => 'modified',
			'order'      => 'DESC',
		)
	);
}

/** Quantas solicitações esperam resposta (contador do menu). */
function gilda_sol_contar_abertas(): int {
	$count = get_transient( 'gilda_sol_count' );
	if ( false === $count ) {
		$count = count(
			wc_get_orders(
				array(
					'limit'      => -1,
					'return'     => 'ids',
					'status'     => array_keys( wc_get_order_statuses() ),
					'meta_query' => array( array( 'key' => GILDA_SOL_OPEN, 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			)
		);
		set_transient( 'gilda_sol_count', $count, HOUR_IN_SECONDS );
	}
	return (int) $count;
}
