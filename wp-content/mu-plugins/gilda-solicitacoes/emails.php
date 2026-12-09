<?php
/**
 * E-mails do cancelamento e da devolução: registro no WooCommerce, na tela "E-mails" do painel e envio.
 *
 *  gilda_sol_loja          para as donas: a cliente pediu cancelamento/devolução (botão para a fila)
 *  gilda_sol_cancelamento  para a cliente: recebemos seu pedido de cancelamento
 *  gilda_sol_devolucao     para a cliente: peças e instruções de devolução (de novo quando sai o código)
 *  gilda_sol_recusada      para a cliente: recusado, com a justificativa
 *
 * Aprovado/reembolsado: sai o e-mail "Reembolso" do próprio WooCommerce (customer_refunded_order).
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'woocommerce_email_classes',
	static function ( $emails ) {
		require_once GILDA_SOL_DIR . 'class-gilda-email-solicitacao.php';
		$emails['Gilda_Email_Sol_Loja']         = new Gilda_Email_Sol_Loja();
		$emails['Gilda_Email_Sol_Cancelamento'] = new Gilda_Email_Sol_Cancelamento();
		$emails['Gilda_Email_Sol_Devolucao']    = new Gilda_Email_Sol_Devolucao();
		$emails['Gilda_Email_Sol_Recusada']     = new Gilda_Email_Sol_Recusada();
		return $emails;
	}
);

// Na tela "E-mails" do painel (gilda-emails.php), junto dos outros.
add_filter(
	'gilda_emails_catalog',
	static function ( array $catalog ): array {
		$add = array(
			'gilda_sol_cancelamento' => array( 'cliente', 'Cancelamento recebido', 'Quando a cliente pede o cancelamento de um pedido (antes do envio).' ),
			'gilda_sol_devolucao'    => array( 'cliente', 'Devolução: como enviar', 'Quando a cliente pede a devolução, com as instruções de envio. Sai de novo quando vocês mandam o código de postagem.' ),
			'gilda_sol_recusada'     => array( 'cliente', 'Cancelamento ou devolução recusada', 'Quando vocês recusam, com a justificativa que escreveram.' ),
			'gilda_sol_loja'         => array( 'loja', 'Cancelamento ou devolução pedida', 'Para vocês, quando uma cliente pede o cancelamento ou a devolução, com o botão para responder no painel.' ),
		);
		// Os da cliente logo depois de "Pedido cancelado"; o das donas no fim.
		$out = array();
		foreach ( $catalog as $id => $row ) {
			$out[ $id ] = $row;
			if ( 'customer_cancelled_order' === $id ) {
				foreach ( $add as $aid => $arow ) {
					if ( 'cliente' === $arow[0] ) {
						$out[ $aid ] = $arow;
					}
				}
			}
		}
		foreach ( $add as $aid => $arow ) {
			$out[ $aid ] = $out[ $aid ] ?? $arow;
		}
		return $out;
	}
);

/** Manda um dos e-mails pelo id. */
function gilda_sol_send( string $id, WC_Order $order, array $sol ): bool {
	if ( ! function_exists( 'WC' ) ) {
		return false;
	}
	foreach ( WC()->mailer()->get_emails() as $email ) {
		if ( $email->id === $id && $email instanceof Gilda_Email_Solicitacao ) {
			return $email->trigger( $order, $sol );
		}
	}
	return false;
}

add_action(
	'gilda_solicitacao_criada',
	static function ( WC_Order $order, array $sol ) {
		gilda_sol_send( 'devolucao' === $sol['tipo'] ? 'gilda_sol_devolucao' : 'gilda_sol_cancelamento', $order, $sol );
		gilda_sol_send( 'gilda_sol_loja', $order, $sol );
	},
	10,
	2
);
add_action( 'gilda_solicitacao_recusada', static fn( WC_Order $order, array $sol ) => gilda_sol_send( 'gilda_sol_recusada', $order, $sol ), 10, 2 );
add_action( 'gilda_solicitacao_codigo', static fn( WC_Order $order, array $sol ) => gilda_sol_send( 'gilda_sol_devolucao', $order, $sol ), 10, 2 );
