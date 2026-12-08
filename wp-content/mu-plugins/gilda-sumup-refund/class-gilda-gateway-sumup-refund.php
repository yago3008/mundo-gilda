<?php
/**
 * Método "sumup" do plugin oficial + estorno pela API da SumUp. Ver gilda-sumup-refund.php.
 */

defined( 'ABSPATH' ) || exit;

class Gilda_Gateway_SumUp_Refund extends WC_Gateway_SumUp {

	const REFUND_TIMEOUT = 20;

	public function __construct() {
		parent::__construct();
		if ( ! in_array( 'refunds', $this->supports, true ) ) {
			$this->supports[] = 'refunds';
		}
	}

	/** Pedido pago com Pix (escolha do checkout ou título do pagamento). */
	public static function gilda_is_pix_order( $order ): bool {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		$choice = (string) $order->get_meta( '_gilda_sumup_metodo' );
		return 'pix' === $choice || ( '' === $choice && false !== stripos( (string) $order->get_payment_method_title(), 'pix' ) );
	}

	/**
	 * Pix não tem estorno pela API da SumUp (recusado com HTTP 409 no teste de 08/12/2026, com a venda paga):
	 * para pedido de Pix o botão "via SumUp" não aparece; fica só o "Reembolsar manualmente" e um aviso.
	 */
	public function can_refund_order( $order ) {
		return parent::can_refund_order( $order ) && ! self::gilda_is_pix_order( $order );
	}

	/**
	 * Estorna na SumUp. Devolve true ou WP_Error (aí o WooCommerce não registra o reembolso).
	 *
	 * @param int        $order_id Pedido.
	 * @param float|null $amount   Valor (o WooCommerce sempre manda).
	 * @param string     $reason   Motivo.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $this->id !== $order->get_payment_method() ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'Este pedido não foi pago pela SumUp.', 'gilda' ) );
		}
		$amount = null === $amount ? (float) $order->get_total() : (float) $amount;
		if ( $amount <= 0 ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'Informe um valor maior que zero.', 'gilda' ) );
		}
		if ( self::gilda_is_pix_order( $order ) ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'Pagamento por Pix: a SumUp só estorna Pix pelo app ou site dela. Estorne lá e depois use "Reembolsar manualmente".', 'gilda' ) );
		}

		$token = $this->gilda_access_token();
		if ( '' === $token ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'Não foi possível falar com a SumUp (conta desconectada?). Estorne pelo painel da SumUp e use "Reembolsar manualmente".', 'gilda' ) );
		}
		$transaction = $this->gilda_paid_transaction( $order, $token );
		if ( is_wp_error( $transaction ) ) {
			return $transaction;
		}

		$merchant = (string) $this->get_option( 'merchant_id' );
		if ( '' === $merchant ) {
			$merchant = (string) ( $transaction['merchant_code'] ?? '' );
		}
		$cents   = (int) round( $amount * 100 );
		$full    = abs( $amount - (float) ( $transaction['amount'] ?? 0 ) ) < 0.005;
		$args    = array(
			'method'      => 'POST',
			'timeout'     => self::REFUND_TIMEOUT,
			'redirection' => 0,
			'headers'     => sumup_get_api_request_headers( array(), $token ),
		);
		// Sem corpo = estorno total; com amount (centavos) = parcial.
		if ( ! $full ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( array( 'amount' => $cents ) );
		}
		$url  = sprintf(
			'https://api.sumup.com/v1.0/merchants/%s/payments/%s/refunds',
			rawurlencode( $merchant ),
			rawurlencode( (string) $transaction['id'] )
		);
		$http = wp_remote_request( $url, $args );
		if ( is_wp_error( $http ) ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'A SumUp não respondeu. Nada foi estornado; tente de novo em instantes.', 'gilda' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $http );
		if ( 200 === $code || 201 === $code || 204 === $code ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: amount, 2: SumUp transaction code, 3: reason */
					__( 'Estorno feito na SumUp: %1$s (transação %2$s).%3$s O dinheiro volta para a cliente pelo mesmo meio de pagamento.', 'gilda' ),
					html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ),
					sanitize_text_field( (string) ( $transaction['transaction_code'] ?? '' ) ),
					'' !== $reason ? ' ' . sprintf( /* translators: %s: reason */ __( 'Motivo: %s.', 'gilda' ), sanitize_text_field( $reason ) ) : ''
				)
			);
			return true;
		}

		$body    = json_decode( (string) wp_remote_retrieve_body( $http ), true );
		$detail  = is_array( $body ) ? sanitize_text_field( (string) ( $body['detail'] ?? $body['message'] ?? $body['title'] ?? '' ) ) : '';
		$message = $this->gilda_refund_error_message( $code );
		$order->add_order_note(
			sprintf(
				/* translators: 1: HTTP status, 2: SumUp message */
				__( 'A SumUp recusou o estorno (HTTP %1$d%2$s). Nada foi estornado.', 'gilda' ),
				$code,
				'' !== $detail ? ': ' . $detail : ''
			)
		);
		return new WP_Error( 'gilda_sumup_refund', $message . ( '' !== $detail ? ' (' . $detail . ')' : '' ) );
	}

	/** Mensagem para a tela, pelo código de resposta da SumUp. */
	private function gilda_refund_error_message( int $code ): string {
		switch ( $code ) {
			case 401:
			case 403:
				return __( 'A SumUp não permitiu estornar por aqui. Estorne pelo painel da SumUp e depois use "Reembolsar manualmente".', 'gilda' );
			case 404:
				return __( 'A SumUp não encontrou esta venda.', 'gilda' );
			case 409:
				return __( 'A SumUp não permite estornar esta venda por aqui (ela pode já ter sido estornada, ou este meio de pagamento só é estornado pelo app ou site da SumUp). Estorne lá e depois use "Reembolsar manualmente".', 'gilda' );
			case 422:
				return __( 'O valor é maior que o disponível para estorno nesta venda.', 'gilda' );
			default:
				return __( 'A SumUp recusou o estorno. Nada foi estornado; tente pelo painel da SumUp.', 'gilda' );
		}
	}

	/** Token de acesso com a chave da conta conectada (mesmo caminho do plugin). */
	private function gilda_access_token(): string {
		if ( ! class_exists( 'Wc_Sumup_Access_Token' ) ) {
			return '';
		}
		$token = Wc_Sumup_Access_Token::get( (string) $this->get_option( 'client_id' ), (string) $this->get_option( 'client_secret' ), (string) $this->get_option( 'api_key' ), false );
		return is_array( $token ) ? (string) ( $token['access_token'] ?? '' ) : '';
	}

	/**
	 * A transação paga da cobrança do pedido (consulta a cobrança na SumUp).
	 *
	 * @return array|WP_Error
	 */
	private function gilda_paid_transaction( WC_Order $order, string $token ) {
		$stored = $order->get_meta( '_sumup_checkout_data' );
		$id     = is_array( $stored ) ? (string) ( $stored['id'] ?? '' ) : '';
		if ( '' === $id || ! class_exists( 'Wc_Sumup_Checkout' ) ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'Este pedido não tem a cobrança da SumUp guardada. Estorne pelo painel da SumUp e use "Reembolsar manualmente".', 'gilda' ) );
		}
		$remote = Wc_Sumup_Checkout::get( $id, $token );
		$list   = is_array( $remote ) && is_array( $remote['transactions'] ?? null ) ? $remote['transactions'] : array();
		$seen   = '';
		foreach ( $list as $t ) {
			if ( ! is_array( $t ) || empty( $t['id'] ) ) {
				continue;
			}
			$seen = (string) ( $t['status'] ?? '' );
			if ( 'SUCCESSFUL' === $seen ) {
				return $t;
			}
		}
		if ( 'REFUNDED' === $seen ) {
			return new WP_Error( 'gilda_sumup_refund', __( 'Esta venda já foi estornada na SumUp. Use "Reembolsar manualmente" só para registrar na loja.', 'gilda' ) );
		}
		return new WP_Error( 'gilda_sumup_refund', __( 'A SumUp não tem um pagamento concluído para este pedido.', 'gilda' ) );
	}
}
