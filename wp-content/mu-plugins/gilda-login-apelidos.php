<?php
/**
 * Plugin Name: GILDA; E-mail extra para entrar
 * Description: Uma conta pode ter outros e-mails que também servem para entrar e para "Esqueci minha senha" (ex.: o e-mail da loja de cada dona, além do pessoal). O link de senha nova continua indo para o e-mail principal da conta.
 *
 * A lista fica no banco (opção gilda_login_apelidos = { "email": user_id }), não no código: o repositório é
 * público e os e-mails das donas não vão para ele.
 * Cadastrar:  wp option update gilda_login_apelidos '{"fulana@exemplo.com.br":2}' --format=json
 */

defined( 'ABSPATH' ) || exit;

/** Usuário dono do e-mail extra, ou null. */
function gilda_login_apelido_usuario( string $login ): ?WP_User {
	$login = strtolower( trim( $login ) );
	if ( ! is_email( $login ) ) {
		return null;
	}
	$mapa = get_option( 'gilda_login_apelidos', array() );
	if ( ! is_array( $mapa ) ) {
		return null;
	}
	$mapa = array_change_key_case( $mapa, CASE_LOWER );
	if ( empty( $mapa[ $login ] ) ) {
		return null;
	}
	$user = get_userdata( absint( $mapa[ $login ] ) );
	return $user instanceof WP_User ? $user : null;
}

// Entrar (painel, wp-login e Minha conta): o e-mail extra vira o usuário da conta e segue o caminho normal
// da senha. Roda depois do login por e-mail do WordPress (20), que não conhece o e-mail extra e responde
// "e-mail desconhecido" (antes, com a senha errada, era essa a mensagem que ficava), e antes da trava de
// tentativas (30, gilda-hardening). Com a senha errada a mensagem agora é a de senha incorreta.
add_filter(
	'authenticate',
	static function ( $user, $username, $password ) {
		if ( $user instanceof WP_User || empty( $username ) || empty( $password ) ) {
			return $user;
		}
		$dono = gilda_login_apelido_usuario( (string) $username );
		if ( ! $dono ) {
			return $user;
		}
		return wp_authenticate_username_password( null, $dono->user_login, $password );
	},
	21,
	3
);

// "Esqueci minha senha" em wp-login.php: acha a conta pelo e-mail extra (o link vai para o e-mail principal).
add_filter(
	'lostpassword_user_data',
	static function ( $user_data, $errors = null ) {
		if ( $user_data instanceof WP_User ) {
			return $user_data;
		}
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- o WordPress verifica o formulário
		$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
		$dono  = gilda_login_apelido_usuario( $login );
		if ( ! $dono ) {
			return $user_data;
		}
		// O WordPress já marcou "e-mail não encontrado" antes deste filtro; com a conta achada, o erro sai.
		if ( $errors instanceof WP_Error ) {
			$errors->remove( 'invalid_email' );
			$errors->remove( 'invalidcombo' );
		}
		return $dono;
	},
	10,
	2
);

// "Esqueci minha senha" da Minha conta (WooCommerce): troca o e-mail extra pelo usuário antes de o
// WooCommerce (e a proteção do gilda-hardening, prioridade 19) procurarem a conta.
add_action(
	'wp_loaded',
	static function () {
		if ( empty( $_POST['wc_reset_password'] ) || empty( $_POST['user_login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$dono = gilda_login_apelido_usuario( sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $dono ) {
			$_POST['user_login'] = $dono->user_login;
		}
	},
	18
);
