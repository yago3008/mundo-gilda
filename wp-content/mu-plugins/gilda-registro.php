<?php
/**
 * Plugin Name: GILDA; Registro da loja
 * Description: "O que aconteceu": registro, em português simples, de pedidos (criação, cada troca de status e quem fez, cancelamento por falta de pagamento, reembolsos), pagamentos, falhas no checkout, estoque, e-mails, ações das donas no painel, erros graves e falhas de frete. Tabela própria, dados pessoais mínimos (nº do pedido e e-mail mascarado) e limpeza diária (180 dias). A tela fica no Painel GILDA; (gilda-painel/registro.php).
 *
 * Código em wp-content/mu-plugins/gilda-registro/:
 *   store.php  tabela, gilda_log(), máscaras (e-mail, CEP, CPF, cartão), consulta e limpeza diária
 *   hooks.php  o que é registrado (ganchos genéricos do WooCommerce: um meio de pagamento novo,
 *              com aviso/webhook próprio, aparece aqui sem código novo)
 *
 * Para gravar algo de outro mu-plugin:
 *   function_exists( 'gilda_log' ) && gilda_log( 'painel', 'Texto em português', array( 'order_id' => 123 ) );
 */

defined( 'ABSPATH' ) || exit;

define( 'GILDA_REGISTRO_DIR', __DIR__ . '/gilda-registro/' );

require GILDA_REGISTRO_DIR . 'store.php';
require GILDA_REGISTRO_DIR . 'hooks.php';
