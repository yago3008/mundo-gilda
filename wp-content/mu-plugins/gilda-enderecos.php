<?php
/**
 * Plugin Name: GILDA; Endereços de entrega
 * Description: A cliente guarda vários endereços de entrega com apelido ("Minha casa", "Casa da minha mãe") em Minha conta → Endereços, marca um como padrão e escolhe qual usar no checkout. Também pode salvar um endereço novo direto no checkout.
 *
 * Os endereços ficam no user meta "gilda_enderecos" (lista) e "gilda_endereco_padrao" (id). O padrão é
 * copiado para os endereços do cliente no WooCommerce (shipping_* e o endereço de billing_*, que o checkout
 * do tema usa como endereço de entrega). O pedido guarda o endereço escolhido, como sempre.
 *
 * Código em wp-content/mu-plugins/gilda-enderecos/.
 */

defined( 'ABSPATH' ) || exit;

define( 'GILDA_ENDERECOS_DIR', __DIR__ . '/gilda-enderecos/' );
define( 'GILDA_ENDERECOS_URL', plugins_url( 'gilda-enderecos/', __FILE__ ) );
const GILDA_ENDERECOS_VERSION = '1.0.0';

require GILDA_ENDERECOS_DIR . 'store.php';
require GILDA_ENDERECOS_DIR . 'conta.php';
require GILDA_ENDERECOS_DIR . 'checkout.php';
require GILDA_ENDERECOS_DIR . 'privacy.php';
