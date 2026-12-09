<?php
/**
 * Plugin Name: GILDA; SMTP
 * Description: Envia os e-mails do WordPress pelo SMTP configurado. Cada valor vem de uma constante no wp-config.php (GILDA_SMTP_HOST, GILDA_SMTP_PORT, GILDA_SMTP_USER, GILDA_SMTP_PASS, GILDA_SMTP_SECURE, GILDA_MAIL_FROM) ou, se ela não existir, da variável de ambiente (SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_SECURE, MAIL_FROM). Localmente aponta para o Mailpit.
 *
 * A senha nunca vai para o repositório: fica no wp-config.php do servidor (ou no ambiente).
 * Com usuário definido e sem senha, o SMTP não é ligado (o WordPress continua com o envio padrão),
 * para uma configuração pela metade não derrubar os e-mails da loja.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Valor de configuração: constante GILDA_<NOME> no wp-config.php, senão variável de ambiente <NOME>.
 *
 * @param string $name Nome sem prefixo (ex.: SMTP_HOST).
 */
function gilda_smtp_config( string $name ): string {
	$constant = 'GILDA_' . $name;
	if ( defined( $constant ) ) {
		return (string) constant( $constant );
	}
	return (string) getenv( $name );
}

// Remetente: o endereço configurado substitui o "wordpress@" padrão (rejeitado como inválido) e,
// quando o SMTP autentica numa caixa, também qualquer outro remetente — o servidor de envio só
// aceita mandar em nome da própria caixa (e o SPF/DKIM do domínio só valem para ela).
add_filter(
	'wp_mail_from',
	static function ( $from ) {
		$configured = gilda_smtp_config( 'MAIL_FROM' );
		if ( ! $configured || ! is_email( $configured ) ) {
			return $from;
		}
		if ( str_starts_with( (string) $from, 'wordpress@' ) || gilda_smtp_config( 'SMTP_PASS' ) ) {
			return $configured;
		}
		return $from;
	},
	99
);

add_action(
	'phpmailer_init',
	static function ( $phpmailer ) {
		$host = gilda_smtp_config( 'SMTP_HOST' );
		$user = gilda_smtp_config( 'SMTP_USER' );
		$pass = gilda_smtp_config( 'SMTP_PASS' );
		if ( ! $host || ( $user && ! $pass ) ) {
			return;
		}

		$secure = gilda_smtp_config( 'SMTP_SECURE' );

		$phpmailer->isSMTP();
		$phpmailer->Host        = $host;
		$phpmailer->Port        = (int) ( gilda_smtp_config( 'SMTP_PORT' ) ?: 587 );
		$phpmailer->SMTPSecure  = $secure;
		$phpmailer->SMTPAutoTLS = (bool) $secure;

		if ( $user ) {
			$phpmailer->SMTPAuth = true;
			$phpmailer->Username = $user;
			$phpmailer->Password = $pass;
		}

		// Envelope (Return-Path) igual ao remetente, para o SPF alinhar com o domínio.
		if ( is_email( $phpmailer->From ) ) {
			$phpmailer->Sender = $phpmailer->From;
		}
	}
);
