<?php
/**
 * Plugin Name: GILDA; Cancelamento e devolução
 * Description: A cliente pede, em Minha conta, o cancelamento de um pedido pago que ainda não foi enviado, ou a devolução (direito de arrependimento, CDC art. 49: 7 dias corridos a partir do recebimento). As donas respondem na fila "Cancelamentos e devoluções" do painel: aprovar o cancelamento estorna pelo fluxo de reembolso que já existe (cartão pela API da SumUp, Pix pelo app da SumUp e registro aqui), devolve as peças ao estoque e avisa a cliente; recusar pede uma justificativa e avisa a cliente. Na devolução, as donas marcam a peça como recebida e fazem o reembolso pelo botão "Reembolso" do pedido.
 *
 * Como funciona:
 * - O pedido guarda a solicitação na meta `_gilda_solicitacao` (tipo, estado, motivo, peças, datas, resposta) e,
 *   enquanto ela espera resposta, a meta `_gilda_solicitacao_aberta` (é o que a fila e o contador do menu leem).
 *   Não há status de pedido novo: o pedido continua Processando/Concluído até as donas decidirem, então nada
 *   muda no estoque, nos relatórios, nos Correios ou na SumUp só porque a cliente pediu.
 * - "Enviado" = tem código de rastreio ou pré-postagem/etiqueta dos Correios (plugin infixs), ou o pedido já
 *   está Concluído (as donas marcam Concluído depois de postar ou entregar em mãos).
 * - Prazo do arrependimento: conta da entrega confirmada pelos Correios; sem ela, de quando o pedido foi
 *   marcado Concluído; sem isso, da postagem. O número de dias é configurável na fila (mínimo 7, o da lei).
 * - Um reembolso feito pelo botão "Reembolso" do pedido, ou o pedido marcado Cancelado/Reembolsado, fecha a
 *   solicitação aberta.
 * - A cliente não cancela nada direto (o "Cancelar" do WooCommerce foi tirado): pedido da SumUp pendente é
 *   conferido na SumUp antes de Minha conta abrir e antes do cancelamento automático por falta de pagamento.
 *
 * Arquivos: gilda-solicitacoes/nucleo.php (regras), conta.php (Minha conta), pagamento-pendente.php (sem cancelamento direto), painel.php (fila e tela do pedido),
 * emails.php + class-gilda-email-solicitacao.php + templates/ (e-mails, editáveis na tela "E-mails").
 */

defined( 'ABSPATH' ) || exit;

define( 'GILDA_SOL_DIR', __DIR__ . '/gilda-solicitacoes/' );
define( 'GILDA_SOL_URL', plugins_url( 'gilda-solicitacoes/', __FILE__ ) );
const GILDA_SOL_PAGE = 'gilda-solicitacoes';
const GILDA_SOL_META = '_gilda_solicitacao';
const GILDA_SOL_OPEN = '_gilda_solicitacao_aberta';

require GILDA_SOL_DIR . 'nucleo.php';
require GILDA_SOL_DIR . 'emails.php';
require GILDA_SOL_DIR . 'conta.php';
require GILDA_SOL_DIR . 'pagamento-pendente.php';

if ( is_admin() ) {
	require GILDA_SOL_DIR . 'painel.php';
}
