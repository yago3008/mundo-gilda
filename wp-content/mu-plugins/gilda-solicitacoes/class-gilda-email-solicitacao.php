<?php
/**
 * E-mails do cancelamento e da devolução (mesmo visual dos outros: gilda-emails.php). Uma classe por e-mail,
 * todas com o mesmo modelo (templates/emails/gilda-solicitacao.php), que escolhe o texto pelo id.
 *
 * @package gilda-solicitacoes
 */

defined( 'ABSPATH' ) || exit;

abstract class Gilda_Email_Solicitacao extends WC_Email {

	/** @var array Solicitação (meta _gilda_solicitacao) sendo enviada. */
	public $sol = array();

	protected function setup( string $id, string $title, string $description, bool $customer ): void {
		$this->id             = $id;
		$this->title          = $title;
		$this->description    = $description;
		$this->customer_email = $customer;
		$this->template_html  = 'emails/gilda-solicitacao.php';
		$this->template_plain = 'emails/plain/gilda-solicitacao.php';
		$this->template_base  = GILDA_SOL_DIR . 'templates/';
		$this->placeholders   = array(
			'{order_number}' => '',
			'{order_date}'   => '',
			'{tipo}'         => '',
		);
		parent::__construct();
		if ( ! $customer ) {
			// Vazio = quem recebe a "Nova venda" (onde as donas já leem os pedidos); sem isso, o e-mail de administrador.
			$saved = trim( (string) $this->get_option( 'recipient', '' ) );
			if ( '' === $saved ) {
				$sale  = (array) get_option( 'woocommerce_new_order_settings', array() );
				$saved = trim( (string) ( $sale['recipient'] ?? '' ) );
			}
			$this->recipient = '' !== $saved ? $saved : get_option( 'admin_email' );
		}
	}

	/** Envia para o pedido. */
	public function trigger( $order, array $sol = array() ): bool {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return false;
		}
		$this->setup_locale();
		$this->object = $order;
		$this->sol    = $sol ? $sol : (array) gilda_sol_get( $order );
		$this->fill_placeholders();
		if ( $this->is_customer_email() ) {
			$this->recipient = $order->get_billing_email();
		}
		$sent = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
		return $sent;
	}

	protected function fill_placeholders(): void {
		$order = $this->object instanceof WC_Order ? $this->object : null;
		if ( $order ) {
			$this->placeholders['{order_number}'] = $order->get_order_number();
			$this->placeholders['{order_date}']   = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
		}
		$this->placeholders['{tipo}'] = mb_strtolower( gilda_sol_tipo_label( $this->sample_sol()['tipo'] ) );
	}

	/** A solicitação, ou uma de exemplo (prévia da tela "E-mails", com o pedido de exemplo do WooCommerce). */
	protected function sample_sol(): array {
		if ( ! empty( $this->sol['tipo'] ) ) {
			return $this->sol;
		}
		$order = $this->object instanceof WC_Order ? $this->object : null;
		$saved = $order && $order->get_id() ? gilda_sol_get( $order ) : null;
		if ( $saved ) {
			return $saved;
		}
		$itens = array();
		if ( $order ) {
			foreach ( $order->get_items() as $item_id => $item ) {
				$itens[ $item_id ] = (int) $item->get_quantity();
				break;
			}
		}
		$tipo = in_array( $this->id, array( 'gilda_sol_devolucao' ), true ) ? 'devolucao' : 'cancelamento';
		return array(
			'tipo'     => $tipo,
			'estado'   => 'gilda_sol_recusada' === $this->id ? 'recusada' : 'pendente',
			'motivo'   => 'devolucao' === $tipo ? 'O tamanho não serviu.' : 'Comprei o tamanho errado.',
			'itens'    => $itens,
			'criada'   => time(),
			'prazo'    => time() + 5 * DAY_IN_SECONDS,
			'codigo'   => '',
			'resposta' => 'O pedido já tinha sido postado nos Correios quando o cancelamento chegou. Se quiser, pode pedir a devolução assim que receber.',
		);
	}

	protected function template_args( bool $plain ): array {
		$this->fill_placeholders();
		$order = $this->object instanceof WC_Order ? $this->object : null;
		$sol   = $this->sample_sol();
		return array(
			'order'              => $order,
			'sol'                => $sol,
			'itens'              => $order ? gilda_sol_email_itens( $order, (array) ( $sol['itens'] ?? array() ) ) : array(),
			'instrucoes'         => gilda_sol_opcoes()['instrucoes'],
			'painel_url'         => $order && $order->get_id() ? add_query_arg( 'pedido', $order->get_id(), admin_url( 'admin.php?page=' . GILDA_SOL_PAGE ) ) : admin_url( 'admin.php?page=' . GILDA_SOL_PAGE ),
			'pedido_url'         => $order && $order->get_id() ? $order->get_view_order_url() : wc_get_account_endpoint_url( 'orders' ),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => ! $this->is_customer_email(),
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/** Campo "Quem recebe" no e-mail das donas. */
	public function init_form_fields() {
		parent::init_form_fields();
		if ( ! $this->is_customer_email() ) {
			$this->form_fields = array_merge(
				array_slice( $this->form_fields, 0, 1, true ),
				array(
					'recipient' => array(
						'title'       => __( 'Recipient(s)', 'woocommerce' ),
						'type'        => 'text',
						'placeholder' => esc_attr( get_option( 'admin_email' ) ),
						'default'     => '',
					),
				),
				array_slice( $this->form_fields, 1, null, true )
			);
		}
	}
}

/**
 * Peças da solicitação para o e-mail: [nome, quantidade, variação].
 *
 * @return array<int,array{name:string,qty:int,meta:string}>
 */
function gilda_sol_email_itens( WC_Order $order, array $itens ): array {
	$out = array();
	foreach ( $itens as $id => $qty ) {
		$item = $order->get_item( (int) $id );
		if ( $item instanceof WC_Order_Item_Product ) {
			$out[] = array(
				'name' => $item->get_name(),
				'qty'  => (int) $qty,
				'meta' => wp_strip_all_tags( (string) wc_display_item_meta( $item, array( 'echo' => false, 'separator' => ', ', 'before' => '', 'after' => '' ) ) ),
			);
		}
	}
	return $out;
}

class Gilda_Email_Sol_Loja extends Gilda_Email_Solicitacao {
	public function __construct() {
		$this->setup( 'gilda_sol_loja', 'Cancelamento ou devolução pedida', 'Para vocês, quando uma cliente pede o cancelamento ou a devolução de um pedido.', false );
	}
	public function get_default_subject() {
		return '{tipo} pedido; #{order_number}';
	}
	public function get_default_heading() {
		return '{tipo} pedido;';
	}
	public function get_default_additional_content() {
		return '';
	}
}

class Gilda_Email_Sol_Cancelamento extends Gilda_Email_Solicitacao {
	public function __construct() {
		$this->setup( 'gilda_sol_cancelamento', 'Cancelamento recebido', 'Para a cliente, quando ela pede o cancelamento de um pedido.', true );
	}
	public function get_default_subject() {
		return 'Recebemos seu pedido de cancelamento #{order_number}';
	}
	public function get_default_heading() {
		return 'cancelamento solicitado;';
	}
	public function get_default_additional_content() {
		return 'Mudou de ideia de novo? Responda este e-mail que a gente segue com o pedido.';
	}
}

class Gilda_Email_Sol_Devolucao extends Gilda_Email_Solicitacao {
	public function __construct() {
		$this->setup( 'gilda_sol_devolucao', 'Devolução: como enviar', 'Para a cliente, quando ela pede a devolução, com as peças e as instruções de envio (o texto das instruções fica em Pedidos → Cancelamentos e devoluções). Sai de novo quando vocês mandam o código de postagem.', true );
	}
	public function get_default_subject() {
		return 'Devolução do pedido #{order_number}: como enviar';
	}
	public function get_default_heading() {
		return 'devolução;';
	}
	public function get_default_additional_content() {
		return 'Qualquer dúvida, responda este e-mail ou chame a gente no WhatsApp.';
	}
}

class Gilda_Email_Sol_Recusada extends Gilda_Email_Solicitacao {
	public function __construct() {
		$this->setup( 'gilda_sol_recusada', 'Cancelamento ou devolução recusada', 'Para a cliente, quando vocês recusam o cancelamento ou a devolução, com a justificativa que vocês escreveram.', true );
	}
	public function get_default_subject() {
		return 'Sobre o seu pedido #{order_number}';
	}
	public function get_default_heading() {
		return 'sobre o seu pedido;';
	}
	public function get_default_additional_content() {
		return 'Se quiser conversar, responda este e-mail ou chame a gente no WhatsApp.';
	}
}
