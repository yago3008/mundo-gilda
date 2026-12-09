<?php
/**
 * Avise-me: tela WooCommerce → Avise-me.
 *
 * - Resumo: quantas pessoas esperam cada produto/cor/tamanho, com o estoque atual.
 * - Detalhe (?product_id=): os e-mails, com "apagar" e "enviar agora".
 */

defined( 'ABSPATH' ) || exit;

const GILDA_STOCK_ALERTS_PAGE = 'gilda-stock-alerts';

add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'woocommerce',
			__( 'Avise-me', 'gilda' ),
			__( 'Avise-me', 'gilda' ),
			'manage_woocommerce',
			GILDA_STOCK_ALERTS_PAGE,
			'gilda_stock_alerts_admin_page'
		);
	},
	60
);

function gilda_stock_alerts_admin_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => GILDA_STOCK_ALERTS_PAGE ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Estoque atual para exibição: "3 em estoque" / "Esgotado".
 */
function gilda_stock_alerts_admin_stock( ?WC_Product $product ): string {
	if ( ! $product ) {
		return '<em>' . esc_html__( 'removido', 'gilda' ) . '</em>';
	}
	if ( ! $product->is_in_stock() ) {
		return '<mark class="outofstock">' . esc_html__( 'Esgotado', 'gilda' ) . '</mark>';
	}
	$qty = $product->managing_stock() ? (int) $product->get_stock_quantity() : null;
	/* translators: %d: quantidade */
	return '<mark class="instock">' . esc_html( null === $qty ? __( 'Em estoque', 'gilda' ) : sprintf( __( '%d em estoque', 'gilda' ), $qty ) ) . '</mark>';
}

function gilda_stock_alerts_admin_variation_label( int $variation_id ): string {
	if ( ! $variation_id ) {
		return '—';
	}
	$variation = wc_get_product( $variation_id );
	return $variation instanceof WC_Product_Variation ? wc_get_formatted_variation( $variation, true, false, false ) : '#' . $variation_id;
}

// Ações (apagar / enviar agora).
add_action(
	'admin_post_gilda_stock_alert_admin',
	static function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'gilda' ), 403 );
		}
		check_admin_referer( 'gilda_stock_alert_admin' );
		$do   = sanitize_key( wp_unslash( $_REQUEST['do'] ?? '' ) );
		$id   = absint( $_REQUEST['id'] ?? 0 );
		$back = gilda_stock_alerts_admin_url( array_filter( array( 'product_id' => absint( $_REQUEST['product_id'] ?? 0 ) ) ) );
		$msg  = '';

		if ( 'delete' === $do && $id ) {
			gilda_stock_alerts_delete( $id );
			$msg = 'deleted';
		} elseif ( 'send' === $do && $id ) {
			// $id = produto simples ou variação.
			$msg = 'sent-' . gilda_stock_alerts_send( $id );
		}
		wp_safe_redirect( add_query_arg( 'msg', $msg, $back ) );
		exit;
	}
);

function gilda_stock_alerts_admin_action_url( string $do, int $id, int $product_id ): string {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action'     => 'gilda_stock_alert_admin',
				'do'         => $do,
				'id'         => $id,
				'product_id' => $product_id,
			),
			admin_url( 'admin-post.php' )
		),
		'gilda_stock_alert_admin'
	);
}

function gilda_stock_alerts_admin_page(): void {
	global $wpdb;
	$table      = gilda_stock_alerts_table();
	$product_id = absint( $_GET['product_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$msg        = sanitize_key( wp_unslash( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification

	echo '<style>.gilda-stock-alerts-admin mark{background:none;font-weight:600}.gilda-stock-alerts-admin mark.instock{color:#008a20}.gilda-stock-alerts-admin mark.outofstock{color:#b32d2e}'
		// Texto de abertura curto, estado vazio em cartão e a nota da LGPD pequena, sempre com largura de leitura.
		. '.gilda-stock-alerts-admin .gilda-sa-lead{font-size:17px;line-height:1.5;margin:6px 0 24px;max-width:62ch}'
		. '.gilda-sa-empty{align-items:center;background:#fff;border:1px solid #D9D3C2;border-radius:2px;box-sizing:border-box;display:flex;flex-direction:column;gap:14px;margin:8px 0 18px;max-width:640px;padding:44px 40px 40px;text-align:center}'
		. '.gilda-sa-empty__icon{align-items:center;background:#F7F5E9;border-radius:50%;color:#77270C;display:flex;height:72px;justify-content:center;width:72px}'
		. '.gilda-sa-empty__icon svg{height:34px;width:34px}'
		. '.gilda-stock-alerts-admin .gilda-sa-empty__title{color:#241A16;font:italic 300 30px/1.15 Fraunces,Georgia,serif;margin:4px 0 0}'
		. '.gilda-stock-alerts-admin .gilda-sa-empty__text{color:#4A403B;font-size:16px;line-height:1.55;margin:0;max-width:46ch}'
		. '.gilda-stock-alerts-admin .gilda-sa-empty__action{align-items:center;background:#77270C;border-radius:2px;color:#F7F5E9;display:inline-flex;font:500 14px Jost,sans-serif;letter-spacing:.1em;margin-top:6px;min-height:48px;padding:0 22px;text-decoration:none;text-transform:uppercase}'
		. '.gilda-stock-alerts-admin .gilda-sa-empty__action:hover,.gilda-stock-alerts-admin .gilda-sa-empty__action:focus{background:#4E1A08;color:#F7F5E9}'
		. '.gilda-stock-alerts-admin .gilda-sa-note{color:#676767;font-size:13.5px;line-height:1.5;margin:14px 0 0;max-width:72ch}'
		. '.gilda-stock-alerts-admin .gilda-sa-empty .gilda-sa-note{margin:6px 0 0;max-width:52ch}'
		. '.gilda-stock-alerts-admin .gilda-sa-note a{color:#77270C}'
		// No celular a tabela rola dentro da própria caixa (antes alargava a página inteira).
		. '.gilda-sa-scroll{max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}.gilda-sa-scroll>table{min-width:640px}'
		. '</style>';
	echo '<div class="wrap gilda-stock-alerts-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Avise-me', 'gilda' ) . '</h1>';
	if ( $product_id ) {
		echo ' <a class="page-title-action" href="' . esc_url( gilda_stock_alerts_admin_url() ) . '">' . esc_html__( '← Todos os produtos', 'gilda' ) . '</a>';
	}
	echo '<hr class="wp-header-end">';

	if ( 'deleted' === $msg ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Pedido de aviso apagado.', 'gilda' ) . '</p></div>';
	} elseif ( str_starts_with( $msg, 'sent-' ) ) {
		$n = (int) substr( $msg, 5 );
		/* translators: %d: quantidade */
		$text = $n ? sprintf( _n( '%d aviso enviado.', '%d avisos enviados.', $n, 'gilda' ), $n ) : __( 'Nenhum aviso enviado (o item está esgotado, o e-mail está desativado ou não há ninguém esperando).', 'gilda' );
		echo '<div class="notice notice-' . ( $n ? 'success' : 'warning' ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	$email_settings = admin_url( 'admin.php?page=wc-settings&tab=email&section=gilda_email_back_in_stock' );
	$email_label    = __( 'Configurações → E-mails → Avise-me', 'gilda' );
	// A Dona da loja não abre as configurações do WooCommerce: o texto do e-mail fica na tela E-mails do painel.
	if ( function_exists( 'gilda_is_owner' ) && gilda_is_owner() && defined( 'GILDA_EMAILS_PAGE' ) ) {
		$email_settings = admin_url( 'admin.php?page=' . GILDA_EMAILS_PAGE . '&email=gilda_back_in_stock' );
		$email_label    = __( 'E-mails → Avise-me', 'gilda' );
	}
	echo '<p class="gilda-sa-lead">' . esc_html__( 'Quem pede aviso de uma peça esgotada recebe um e-mail automático assim que ela volta ao estoque.', 'gilda' ) . '</p>';
	$note = '<p class="gilda-sa-note">' . wp_kses_post(
		sprintf(
			/* translators: 1: link das configurações do e-mail, 2: nome da tela */
			__( 'Texto e ativação do e-mail em <a href="%1$s">%2$s</a>. Avisos enviados são apagados depois de 30 dias; pedidos não atendidos, depois de 180 (LGPD).', 'gilda' ),
			esc_url( $email_settings ),
			esc_html( $email_label )
		)
	) . '</p>';

	if ( $product_id ) {
		gilda_stock_alerts_admin_detail( $product_id );
		echo $note . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado acima.
		return;
	}

	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT product_id, variation_id,
			SUM(status = 'pending') AS pending,
			SUM(status = 'sent') AS sent,
			MIN(CASE WHEN status = 'pending' THEN created_at END) AS oldest
		FROM {$table}
		GROUP BY product_id, variation_id
		ORDER BY product_id, variation_id"
	);

	if ( ! $rows ) {
		// Estado vazio: sino, a frase principal, como funciona, o e-mail como ação e a LGPD em nota.
		echo '<section class="gilda-sa-empty" aria-labelledby="gilda-sa-empty-title">';
		echo '<span class="gilda-sa-empty__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/></svg></span>';
		echo '<h2 class="gilda-sa-empty__title" id="gilda-sa-empty-title">' . esc_html__( 'Ninguém pediu aviso ainda', 'gilda' ) . '</h2>';
		echo '<p class="gilda-sa-empty__text">' . esc_html__( 'Quando uma combinação de cor e tamanho esgota, a página da peça mostra o botão “Avise-me”. Os pedidos aparecem aqui, e o e-mail sai sozinho quando você repõe o estoque.', 'gilda' ) . '</p>';
		echo '<a class="gilda-sa-empty__action" href="' . esc_url( $email_settings ) . '">' . esc_html__( 'Ver o e-mail do Avise-me', 'gilda' ) . '</a>';
		echo '<p class="gilda-sa-note">' . esc_html__( 'Avisos enviados são apagados depois de 30 dias; pedidos não atendidos, depois de 180 (LGPD).', 'gilda' ) . '</p>';
		echo '</section></div>';
		return;
	}

	// Agrupa por produto, com o produto mais esperado primeiro.
	$products = array();
	foreach ( $rows as $row ) {
		$pid = (int) $row->product_id;
		$products[ $pid ]['rows'][]  = $row;
		$products[ $pid ]['pending'] = ( $products[ $pid ]['pending'] ?? 0 ) + (int) $row->pending;
	}
	uasort( $products, static fn( $a, $b ) => $b['pending'] <=> $a['pending'] );

	// Foto da peça ao lado do nome (estilo só desta tabela).
	echo '<style>.gilda-stock-alerts-summary .gilda-sa-product{display:flex;gap:14px;align-items:flex-start}'
		. '.gilda-stock-alerts-summary .gilda-sa-thumb{flex:none;width:64px;height:84px;object-fit:cover;border-radius:2px;background:#E3DFD4;display:block}'
		. '.gilda-stock-alerts-summary .gilda-sa-links{display:flex;flex-wrap:wrap;gap:4px 14px;margin-top:6px}'
		. '.gilda-stock-alerts-summary tr.is-gone td{color:#676767}</style>';
	echo '<div class="gilda-sa-scroll"><table class="widefat striped gilda-stock-alerts-summary"><thead><tr>';
	echo '<th>' . esc_html__( 'Produto', 'gilda' ) . '</th>';
	echo '<th>' . esc_html__( 'Cor / tamanho', 'gilda' ) . '</th>';
	echo '<th>' . esc_html__( 'Estoque agora', 'gilda' ) . '</th>';
	echo '<th style="text-align:right">' . esc_html__( 'Esperando', 'gilda' ) . '</th>';
	echo '<th style="text-align:right">' . esc_html__( 'Já avisados', 'gilda' ) . '</th>';
	echo '<th>' . esc_html__( 'Pedido mais antigo', 'gilda' ) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody>';

	foreach ( $products as $pid => $group ) {
		$product = wc_get_product( $pid );
		/* translators: %d: ID da peça apagada */
		$name    = $product ? $product->get_name() : sprintf( __( 'Peça apagada (#%d)', 'gilda' ), $pid );
		$image   = $product && $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : '';
		$first   = true;
		foreach ( $group['rows'] as $row ) {
			$vid    = (int) $row->variation_id;
			$target = wc_get_product( $vid ?: $pid );
			echo '<tr' . ( $product ? '' : ' class="is-gone"' ) . '>';
			if ( $first ) {
				$links = '<a href="' . esc_url( gilda_stock_alerts_admin_url( array( 'product_id' => $pid ) ) ) . '">' . esc_html__( 'Ver quem pediu', 'gilda' ) . '</a>';
				if ( $product ) {
					$links .= '<a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html__( 'Repor estoque', 'gilda' ) . '</a>';
				}
				printf(
					'<td rowspan="%1$d"><div class="gilda-sa-product">%2$s<div><strong>%3$s</strong><br><span class="description">%4$s</span><div class="gilda-sa-links">%5$s</div></div></div></td>',
					count( $group['rows'] ),
					$image ? '<img class="gilda-sa-thumb" src="' . esc_url( $image ) . '" alt="" loading="lazy">' : '<span class="gilda-sa-thumb" aria-hidden="true"></span>',
					esc_html( $name ),
					/* translators: %d: pessoas */
					esc_html( sprintf( _n( '%d pessoa esperando', '%d pessoas esperando', $group['pending'], 'gilda' ), $group['pending'] ) ),
					$links // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado acima com esc_url/esc_html.
				);
				$first = false;
			}
			echo '<td>' . esc_html( $vid && ! $target ? __( 'combinação apagada', 'gilda' ) : gilda_stock_alerts_admin_variation_label( $vid ) ) . '</td>';
			echo '<td>' . wp_kses_post( gilda_stock_alerts_admin_stock( $target ?: null ) ) . '</td>';
			echo '<td style="text-align:right"><strong>' . (int) $row->pending . '</strong></td>';
			echo '<td style="text-align:right">' . (int) $row->sent . '</td>';
			echo '<td>' . esc_html( gilda_stock_alerts_format_date( $row->oldest ) ) . '</td>';
			echo '<td>';
			if ( (int) $row->pending > 0 && $target && $target->is_in_stock() ) {
				echo '<a class="button button-small" href="' . esc_url( gilda_stock_alerts_admin_action_url( 'send', $vid ?: $pid, 0 ) ) . '">' . esc_html__( 'Enviar avisos agora', 'gilda' ) . '</a>';
			}
			echo '</td></tr>';
		}
	}
	echo '</tbody></table></div>';
	echo $note . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado acima.
}

function gilda_stock_alerts_admin_detail( int $product_id ): void {
	global $wpdb;
	$table   = gilda_stock_alerts_table();
	$product = wc_get_product( $product_id );
	$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d ORDER BY variation_id, status, created_at", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	echo '<h2>' . esc_html( $product ? $product->get_name() : '#' . $product_id );
	if ( $product ) {
		echo ' <a class="button button-small" href="' . esc_url( get_edit_post_link( $product_id ) ) . '">' . esc_html__( 'Editar produto / estoque', 'gilda' ) . '</a>';
	}
	echo '</h2>';

	if ( ! $rows ) {
		echo '<p><em>' . esc_html__( 'Nenhum pedido de aviso para este produto.', 'gilda' ) . '</em></p>';
		return;
	}

	echo '<div class="gilda-sa-scroll"><table class="widefat striped"><thead><tr>';
	foreach ( array( __( 'E-mail', 'gilda' ), __( 'Cor / tamanho', 'gilda' ), __( 'Estoque agora', 'gilda' ), __( 'Situação', 'gilda' ), __( 'Pedido em', 'gilda' ), __( 'Avisado em', 'gilda' ), '' ) as $th ) {
		echo '<th>' . esc_html( $th ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$target = wc_get_product( (int) $row->variation_id ?: $product_id );
		echo '<tr>';
		echo '<td>' . esc_html( $row->email ) . '</td>';
		echo '<td>' . esc_html( gilda_stock_alerts_admin_variation_label( (int) $row->variation_id ) ) . '</td>';
		echo '<td>' . wp_kses_post( gilda_stock_alerts_admin_stock( $target ?: null ) ) . '</td>';
		echo '<td>' . esc_html( 'sent' === $row->status ? __( 'Avisado', 'gilda' ) : __( 'Esperando', 'gilda' ) ) . '</td>';
		echo '<td>' . esc_html( gilda_stock_alerts_format_date( $row->created_at, 'd/m/Y H:i' ) ) . '</td>';
		echo '<td>' . esc_html( gilda_stock_alerts_format_date( $row->sent_at, 'd/m/Y H:i' ) ) . '</td>';
		printf(
			'<td><a href="%s" class="submitdelete" onclick="return confirm(%s)" data-gilda-title="Apagar o pedido de aviso?" data-gilda-ok="Apagar" data-gilda-tone="danger">%s</a></td>',

			esc_url( gilda_stock_alerts_admin_action_url( 'delete', (int) $row->id, $product_id ) ),
			esc_attr( wp_json_encode( __( 'Apagar este pedido de aviso?', 'gilda' ) ) ),
			esc_html__( 'Apagar', 'gilda' )
		);
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}
