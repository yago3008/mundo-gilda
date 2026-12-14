<?php
/**
 * Plugin Name: GILDA; Túnel de demonstração (só local)
 * Description: Deixa o ambiente local abrir por um túnel (ngrok ou Cloudflare) para mostrar o site às donas, protegido por uma chave no link. Nunca roda em produção.
 *
 * - Só age quando o endereço é de túnel (*.ngrok-free.app, *.ngrok-free.dev, *.ngrok.app, *.ngrok.io,
 *   *.trycloudflare.com) e o ambiente não é produção. Abrindo por localhost:8080, nada muda.
 * - Chave: opção gilda_tunnel_key (gerar com `wp option update gilda_tunnel_key <chave>`) ou a variável
 *   GILDA_TUNNEL_KEY. O link para as donas é https://<túnel>/?acesso=<chave>; a primeira visita guarda um
 *   cookie por 7 dias e tira a chave do endereço. Sem chave, a página só diz que o link é privado.
 * - O WordPress passa a usar o endereço do túnel (home/siteurl, redirecionamentos e os links já salvos com
 *   localhost:8080 nas páginas), em https.
 */

defined( 'ABSPATH' ) || exit;

( static function () {
	if ( 'production' === wp_get_environment_type() ) {
		return;
	}
	$host = strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)*\.(ngrok-free\.app|ngrok-free\.dev|ngrok\.app|ngrok\.io|trycloudflare\.com)$/', $host ) ) {
		return;
	}

	// O túnel entrega https; o WordPress precisa saber (cookies seguros, links https).
	if ( 'https' === strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$_SERVER['HTTPS'] = 'on';
	}
	$scheme = ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ? 'https' : 'http';
	$base   = $scheme . '://' . $host;
	$orig   = untrailingslashit( (string) get_option( 'home' ) ); // ex.: http://localhost:8080

	/* ---------- Chave de acesso ---------- */
	$key = (string) ( getenv( 'GILDA_TUNNEL_KEY' ) ?: get_option( 'gilda_tunnel_key', '' ) );
	if ( strlen( $key ) < 12 ) {
		status_header( 503 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		echo 'Túnel sem chave configurada (wp option update gilda_tunnel_key <chave com 12+ caracteres>).';
		exit;
	}
	$token   = hash( 'sha256', $key . '|' . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' ) );
	$cookie  = 'gilda_tunnel';
	$given   = isset( $_GET['acesso'] ) ? (string) wp_unslash( $_GET['acesso'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	$granted = isset( $_COOKIE[ $cookie ] ) && hash_equals( $token, (string) $_COOKIE[ $cookie ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

	// Chamadas que a SumUp faz direto ao site, sem o cookie: o aviso de pagamento (webhook) e, na conexão da
	// conta, a entrega e a conferência das chaves. O plugin da SumUp valida as duas sozinho (o aviso é sempre
	// conferido na API da SumUp; a conexão só é aceita com um ID pendente criado por um administrador).
	// Só esses caminhos passam sem a chave.
	$path  = strtolower( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$wcapi = isset( $_GET['wc-api'] ) ? strtolower( (string) wp_unslash( $_GET['wc-api'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	$route = isset( $_GET['rest_route'] ) ? strtolower( (string) wp_unslash( $_GET['rest_route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	// /wp-cron.php: o próprio WordPress chama pelo endereço do túnel para rodar as filas (entre elas a do aviso
	// da SumUp); é público em qualquer site WordPress.
	if ( 'wc_gateway_sumup' === $wcapi
		|| '/wp-cron.php' === $path
		|| preg_match( '#^/wc-api/wc_gateway_sumup/?$#', $path )
		|| preg_match( '#^/wp-json/sumup_connection/v1/(connect|validate)/?$#', $path )
		|| preg_match( '#^/sumup_connection/v1/(connect|validate)/?$#', $route ) ) {
		$granted = true;
	}
	if ( '' !== $given && hash_equals( $key, $given ) ) {
		setcookie( $cookie, $token, array( 'expires' => time() + 7 * DAY_IN_SECONDS, 'path' => '/', 'secure' => 'https' === $scheme, 'httponly' => true, 'samesite' => 'Lax' ) );
		$uri = remove_query_arg( 'acesso', (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		header( 'Location: ' . $base . $uri, true, 302 );
		exit;
	}
	if ( ! $granted ) {
		status_header( 403 );
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>GILDA;</title><body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#77270C;color:#F7F5E9;font-family:Georgia,serif;text-align:center"><div><p style="font-size:44px;font-style:italic;margin:0">GILDA;</p><p style="font-family:Helvetica,Arial,sans-serif;font-size:15px;opacity:.85">Este é um link privado de demonstração.</p></div></body></html>';
		exit;
	}

	/* ---------- O WordPress no endereço do túnel ---------- */
	header( 'X-Robots-Tag: noindex, nofollow' );
	// localhost:8080 em http e em https (o WordPress passa os links para https quando o acesso é https),
	// normal, com as barras escapadas do JSON e codificado em URL.
	$hostport = (string) preg_replace( '#^https?://#', '', $orig );
	$from     = array();
	$to       = array();
	foreach ( array( 'http', 'https' ) as $s ) {
		$from[] = $s . '://' . $hostport;
		$to[]   = $base;
		$from[] = $s . ':\/\/' . str_replace( '/', '\/', $hostport );
		$to[]   = str_replace( '/', '\/', $base );
		$from[] = rawurlencode( $s . '://' . $hostport );
		$to[]   = rawurlencode( $base );
	}
	$swap = static fn( $url ) => is_string( $url ) ? str_replace( $from, $to, $url ) : $url;
	add_filter( 'option_home', static fn() => $base );
	add_filter( 'option_siteurl', static fn() => $base );
	add_filter( 'wp_redirect', $swap, 99 );
	// Links já salvos com localhost:8080 (páginas, fotos dos capítulos, respostas da loja em JSON).
	ob_start( static fn( $html ) => str_replace( $from, $to, (string) $html ) );
} )();
