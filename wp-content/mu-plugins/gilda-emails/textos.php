<?php
/**
 * Textos dos e-mails no jeito da GILDA;: diretos, sem frase de efeito ("Obrigado por ler.", "Estamos ansiosos...").
 *
 * - Padrões de assunto, título e texto de cada e-mail (gilda_emails_text_defaults). Só valem enquanto o campo
 *   estiver com o padrão do WooCommerce/Correios: o que as donas escreverem na tela "E-mails" continua valendo.
 * - Frases fixas dos modelos do WooCommerce e dos Correios (gilda_emails_template_strings), trocadas pelo gettext.
 *
 * Carregado por gilda-emails.php.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Padrões da loja: id => [assunto, título, texto]. null = fica o do WooCommerce/plugin; '' = sem texto.
 *
 * @return array<string,array{0:?string,1:?string,2:?string}>
 */
function gilda_emails_text_defaults(): array {
	return array(
		'customer_processing_order'                   => array(
			'Pedido #{order_number} confirmado',
			'pedido confirmado;',
			'Cada peça é conferida e embalada à mão aqui no ateliê. Quando o pacote for postado, você recebe o código de rastreio por e-mail.',
		),
		'customer_on_hold_order'                      => array(
			'Recebemos seu pedido #{order_number}',
			'pedido recebido;',
			'Já pagou e o pedido continua aguardando? Responda este e-mail com o comprovante que a gente confere.',
		),
		'customer_completed_order'                    => array(
			'Pedido #{order_number} concluído',
			'pedido concluído;',
			'Se alguma coisa não chegou como você esperava, responda este e-mail que a gente resolve.',
		),
		'customer_refunded_order'                     => array(
			'Reembolso do pedido #{order_number}',
			'reembolso feito;',
			'O valor volta pela mesma forma de pagamento. No cartão, o prazo para aparecer na fatura depende do banco.',
		),
		'customer_failed_order'                       => array( 'Pagamento do pedido #{order_number} não aprovado', 'pagamento não aprovado;', '' ),
		'customer_cancelled_order'                    => array(
			'Pedido #{order_number} cancelado',
			'pedido cancelado;',
			'Não pediu o cancelamento? Responda este e-mail que a gente verifica.',
		),
		'customer_note'                               => array( 'Recado sobre o pedido #{order_number}', 'recado sobre seu pedido;', '' ),
		'customer_invoice'                            => array( 'Pedido #{order_number} na {site_title}', 'pedido #{order_number}', '' ),
		'customer_new_account'                        => array( 'Sua conta na {site_title} está pronta', 'sua conta está pronta;', '' ),
		'customer_reset_password'                     => array( 'Trocar a senha da sua conta na {site_title}', 'trocar a senha;', '' ),
		'customer_verify_email'                       => array( 'Confirme seu e-mail na {site_title}', 'confirme seu e-mail;', '' ),
		'new_order'                                   => array( null, null, '' ),
		'cancelled_order'                             => array( 'pedido cancelado; #{order_number}', 'pedido cancelado;', '' ),
		'failed_order'                                => array( 'pagamento recusado; #{order_number}', 'pagamento recusado;', '' ),
		'correios_automatico_preparing_to_ship_email' => array(
			'Pedido #{order_number}: separando para envio',
			'separando seu pedido;',
			"Seu pedido já está sendo separado e embalado aqui no ateliê.\n\nQuando o pacote for postado nos Correios, você recebe o código de rastreio por e-mail.",
		),
		'correios_automatico_tracking_code_email'     => array(
			'Pedido #{order_number} postado nos Correios',
			'a caminho;',
			"Seu pedido foi postado nos Correios.\n\nPara acompanhar a entrega, use o código de rastreio: {tracking_code}",
		),
		'correios_automatico_out_for_delivery_email'  => array(
			'Pedido #{order_number} saiu para entrega',
			'saiu para entrega;',
			"Seu pedido saiu para entrega e vai para o endereço informado na compra.\n\nCódigo de rastreio: {tracking_code}\n\nSe puder, deixe alguém avisado para receber o pacote.",
		),
		'correios_automatico_waiting_pickup_email'    => array(
			'Pedido #{order_number} esperando na agência',
			'esperando na agência;',
			"Seu pedido está esperando por você na agência dos Correios.\n\nEndereço para retirar o objeto {tracking_code}:\n\n{pickup_address}\n\nLeve um documento com foto. Os Correios guardam o pacote por poucos dias antes de devolver.",
		),
		'correios_automatico_delivered_email'         => array(
			'Pedido #{order_number} entregue',
			'entregue;',
			"Os Correios confirmaram a entrega do seu pedido.\n\nSe alguma coisa não chegou como você esperava, responda este e-mail que a gente resolve.",
		),
		'correios_automatico_returning_email'         => array(
			'Pedido #{order_number} voltando para a loja',
			'pedido voltando;',
			"Seu pedido está voltando para o ateliê pelos Correios.\n\nResponda este e-mail ou chame a gente no WhatsApp para combinar um novo envio.",
		),
	);
}

/** Campo onde fica o texto do e-mail: os dos Correios usam 'message'/'tracking_message'; os outros, 'additional_content'. */
function gilda_emails_content_key( WC_Email $email ): string {
	$fields = (array) $email->get_form_fields();
	foreach ( array( 'tracking_message', 'message' ) as $key ) {
		if ( isset( $fields[ $key ] ) ) {
			return $key;
		}
	}
	return 'additional_content';
}

/** Padrão original (WooCommerce/plugin) de um campo. */
function gilda_emails_wc_default( WC_Email $email, string $key ): string {
	$methods = array(
		'subject'            => 'get_default_subject',
		'heading'            => 'get_default_heading',
		'additional_content' => 'get_default_additional_content',
		'message'            => 'get_default_message',
		'tracking_message'   => 'get_default_tracking_message',
	);
	$method = $methods[ $key ] ?? '';
	return $method && method_exists( $email, $method ) ? (string) $email->$method() : '';
}

/** Padrão da loja para um campo, ou null quando fica o original. */
function gilda_emails_gilda_default( WC_Email $email, string $key ): ?string {
	$row = gilda_emails_text_defaults()[ $email->id ] ?? null;
	if ( ! $row ) {
		return null;
	}
	$index = array( 'subject' => 0, 'heading' => 1 )[ $key ] ?? ( gilda_emails_content_key( $email ) === $key ? 2 : null );
	return null === $index ? null : $row[ $index ];
}

/** Padrão que vale hoje (o da loja, se houver; senão o original). */
function gilda_emails_default( WC_Email $email, string $key ): string {
	$own = gilda_emails_gilda_default( $email, $key );
	return null !== $own ? $own : gilda_emails_wc_default( $email, $key );
}

// Campo ainda com o padrão do WooCommerce/plugin (não salvo, ou salvo sem mudar) → padrão da loja.
add_filter(
	'woocommerce_email_get_option',
	static function ( $value, $email, $raw = null, $key = '' ) {
		if ( ! $email instanceof WC_Email || ! is_string( $value ) || '' === trim( $value ) ) {
			return $value;
		}
		$own = gilda_emails_gilda_default( $email, (string) $key );
		if ( null === $own ) {
			return $value;
		}
		$original = gilda_emails_wc_default( $email, (string) $key );
		$norm     = static fn( $s ) => preg_replace( '/\s+/u', ' ', trim( (string) $s ) );
		return '' !== $original && $norm( $value ) === $norm( $original ) ? $own : $value;
	},
	10,
	4
);

/**
 * Frases fixas dos modelos, pelo texto original em inglês (como está no código do plugin).
 *
 * @return array<string,array<string,string>> domínio => [original => texto da loja]
 */
function gilda_emails_template_strings(): array {
	return array(
		'woocommerce'                => array(
			'Hi %s,'                                                                                                  => 'Oi, %s!',
			'Hi,'                                                                                                     => 'Oi!',
			// Pedido confirmado.
			'Just to let you know &mdash; we’ve received your order, and it is now being processed.'                 => 'Seu pagamento foi aprovado e o pedido já entrou na fila do ateliê.',
			"Just to let you know &mdash; we've received your order #%s, and it is now being processed:"              => 'Seu pagamento foi aprovado e o pedido #%s já entrou na fila do ateliê:',
			'Here’s a reminder of what you’ve ordered:'                                                              => 'O que você pediu:',
			// Aguardando pagamento.
			'We’ve received your order and it’s currently on hold until we can confirm your payment has been processed.' => 'Recebemos seu pedido. Assim que o pagamento for confirmado, ele entra na fila do ateliê e você recebe outro e-mail.',
			'Thanks for your order. It’s on-hold until we confirm that payment has been received.'                   => 'Recebemos seu pedido. Assim que o pagamento for confirmado, ele entra na fila do ateliê e você recebe outro e-mail.',
			// Concluído.
			'We have finished processing your order.'                                                                 => 'Seu pedido está concluído.',
			// Reembolso.
			'Your order from %s has been refunded.'                                                                   => 'O valor do seu pedido na %s foi reembolsado.',
			'Your order from %s has been partially refunded.'                                                         => 'Parte do valor do seu pedido na %s foi reembolsada.',
			'Your order on %s has been refunded. There are more details below for your reference:'                    => 'O valor do seu pedido na %s foi reembolsado. Os detalhes estão abaixo:',
			'Your order on %s has been partially refunded. There are more details below for your reference:'          => 'Parte do valor do seu pedido na %s foi reembolsada. Os detalhes estão abaixo:',
			// Pagamento não aprovado.
			"Unfortunately, we couldn't complete your order due to an issue with your payment method."                => 'O pagamento não foi aprovado, então o pedido não foi concluído.',
			"If you'd like to continue with your purchase, please return to %s and try a different method of payment." => 'Para seguir com a compra, volte à %s e tente outra forma de pagamento.',
			'Your order details are as follows:'                                                                      => 'O pedido:',
			// Cancelado.
			'We’re getting in touch to let you know that your order #%1$s has been cancelled.'                       => 'Seu pedido #%1$s foi cancelado.',
			'We’re sorry to let you know that your order #%1$s has been cancelled.'                                  => 'Seu pedido #%1$s foi cancelado.',
			// Recado no pedido.
			'The following note has been added to your order:'                                                        => 'A gente deixou um recado no seu pedido:',
			'As a reminder, here are your order details:'                                                             => 'O pedido:',
			// Detalhes do pedido / cobrança.
			'Here are the details of your order placed on %s:'                                                        => 'Seu pedido feito em %s:',
			'An order has been created for you on %1$s. Your order details are below, with a link to make payment when you’re ready: %2$s' => 'Criamos um pedido para você na %1$s. Para pagar, use este link: %2$s',
			'Sorry, your order on %1$s was unsuccessful. Your order details are below, with a link to try your payment again: %2$s' => 'O pagamento do seu pedido na %1$s não foi aprovado. Para tentar de novo, use este link: %2$s',
			'Pay for this order'                                                                                      => 'Pagar este pedido',
			// Conta criada.
			'Thanks for creating an account on %s. Here’s a copy of your user details.'                              => 'Sua conta na %s foi criada.',
			'You can access your account area to view orders, change your password, and more via the link below:'     => 'Em Minha conta você acompanha seus pedidos, guarda endereços e troca a senha:',
			'Thanks for creating an account on %1$s. Your username is %2$s. You can access your account area to view orders, change your password, and more at: %3$s' => 'Sua conta na %1$s foi criada. Seu usuário é %2$s. Em Minha conta você acompanha seus pedidos, guarda endereços e troca a senha: %3$s',
			'Set your new password.'                                                                                  => 'Criar sua senha',
			'Click here to set your new password.'                                                                    => 'Criar sua senha',
			// Trocar a senha.
			'Someone has requested a new password for the following account on %s:'                                   => 'Recebemos um pedido para trocar a senha da sua conta.',
			'If you didn’t make this request, just ignore this email. If you’d like to proceed, reset your password via the link below:' => 'Se não foi você, pode ignorar este e-mail: a senha continua a mesma. Para criar uma nova, use o botão abaixo:',
			"If you didn't make this request, just ignore this email. If you'd like to proceed:"                      => 'Se não foi você, pode ignorar este e-mail: a senha continua a mesma. Para criar uma nova:',
			'Reset your password'                                                                                     => 'Criar nova senha',
			'Click here to reset your password'                                                                       => 'Criar nova senha',
			// Confirmar e-mail.
			"Once you've confirmed that %s is your email address, we'll link any past orders to your account."        => 'Confirme que %s é o seu e-mail para juntar seus pedidos anteriores à sua conta.',
			"If you didn't request this email, there's nothing to worry about, and you can safely ignore it."         => 'Se não foi você que pediu, é só ignorar este e-mail.',
			'Confirm email address'                                                                                   => 'Confirmar e-mail',
			// Para as donas.
			'We’re getting in touch to let you know that order #%1$s from %2$s has been cancelled.'                  => 'O pedido #%1$s de %2$s foi cancelado.',
			'Notification to let you know &mdash; order #%1$s belonging to %2$s has been cancelled:'                  => 'O pedido #%1$s de %2$s foi cancelado:',
			'Unfortunately, the payment for order #%1$s from %2$s has failed. The order was as follows:'              => 'O pagamento do pedido #%1$s de %2$s foi recusado. O pedido:',
			'Payment for order #%1$s from %2$s has failed. The order was as follows:'                                 => 'O pagamento do pedido #%1$s de %2$s foi recusado. O pedido:',
		),
		'infixs-correios-automatico' => array(
			'Para sua informação, os detalhes do pedido estão abaixo.' => '', // o bloco já tem o título "Resumo do pedido"
		),
	);
}

foreach ( array_keys( gilda_emails_template_strings() ) as $gilda_em_domain ) {
	add_filter(
		'gettext_' . $gilda_em_domain,
		static function ( $translation, $text ) use ( $gilda_em_domain ) {
			static $map = null;
			$map = $map ?? gilda_emails_template_strings();
			return $map[ $gilda_em_domain ][ $text ] ?? $translation;
		},
		20,
		2
	);
}
unset( $gilda_em_domain );
