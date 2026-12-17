<?php
/**
 * Site em manutenção: tela da GILDA; na frente da loja.
 *
 * - Liga/desliga em Dados da loja → "Site em manutenção" (opção gilda_maintenance; desligado por padrão).
 *   Mensagem para as clientes (opcional, ex.: férias coletivas) no lugar do texto padrão, e previsão de volta.
 * - Ligado: visitantes veem só a tela de manutenção (HTTP 503 + Retry-After, sem cache, sem indexar).
 *   As donas e o administrador logados (permissão gilda_painel) continuam vendo o site, com um selo
 *   "Modo manutenção ligado". O painel, o login, a REST, o wc-api (pagamentos/avisos da SumUp), o AJAX e
 *   o cron não passam por template_redirect e seguem funcionando.
 * - Prévia a qualquer hora (logado, com gilda_painel): /?gilda-manutencao=ver
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

const GILDA_MAINTENANCE_OPTION = 'gilda_maintenance';

/**
 * Configuração da manutenção.
 *
 * @return array{on:bool,back:string,msg:string}
 */
function gilda_maintenance(): array {
	$value = (array) get_option( GILDA_MAINTENANCE_OPTION, array() );
	return array(
		'on'   => ! empty( $value['on'] ),
		'back' => (string) ( $value['back'] ?? '' ),
		'msg'  => (string) ( $value['msg'] ?? '' ),
	);
}

/** Limite da mensagem para as clientes (cabe na tela sem empurrar os botões para longe). */
const GILDA_MAINTENANCE_MSG_CHARS = 400;

/** Texto da tela quando as donas não escrevem uma mensagem. */
function gilda_maintenance_default_msg(): string {
	return 'O site da GILDA; está passando por um ajuste e volta em breve. Enquanto isso, a gente segue atendendo pelo WhatsApp e pelo Instagram.';
}

/* ---------- Na frente do site ---------- */

add_action(
	'template_redirect',
	static function () {
		$preview = isset( $_GET['gilda-manutencao'] ) && current_user_can( 'gilda_painel' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $preview ) {
			gilda_maintenance_render( false );
		}
		if ( ! gilda_maintenance()['on'] || current_user_can( 'gilda_painel' ) ) {
			return;
		}
		gilda_maintenance_render( true );
	},
	0
);

/** Selo para quem está logado e vê o site com a manutenção ligada. */
add_action(
	'wp_footer',
	static function () {
		if ( ! gilda_maintenance()['on'] || ! current_user_can( 'gilda_painel' ) ) {
			return;
		}
		$settings = admin_url( 'admin.php?page=gilda-dados-da-loja#gilda-maintenance' );
		printf(
			'<a class="gilda-maintenance-badge" href="%1$s" style="position:fixed;left:16px;bottom:16px;z-index:99999;background:#241A16;color:#F7F5E9;font:500 14px/1.3 Jost,Arial,sans-serif;padding:12px 16px;border-radius:2px;text-decoration:none;box-shadow:0 10px 30px rgba(0,0,0,.25)">● Modo manutenção ligado: só vocês veem o site. <u>Desligar</u></a>',
			esc_url( $settings )
		);
	}
);

/**
 * Imprime a tela e encerra.
 *
 * @param bool $live true = visitante (503); false = prévia das donas (200).
 */
function gilda_maintenance_render( bool $live ): void {
	$config  = gilda_maintenance();
	$logo_id = function_exists( 'gilda_store_logo_id' ) ? gilda_store_logo_id() : 0;
	$logo    = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium_large' ) : '';
	$images  = (array) get_option( 'gilda_site_images', array() );
	$photo   = ! empty( $images['hero'] ) ? wp_get_attachment_image_url( (int) $images['hero'], 'large' ) : '';
	$wa      = function_exists( 'gilda_store_whatsapp_url' ) ? gilda_store_whatsapp_url() : '';
	$ig      = function_exists( 'gilda_store_instagram_url' ) ? gilda_store_instagram_url() : '';
	$city    = function_exists( 'gilda_store' ) ? trim( (string) gilda_store( 'cidade' ) . '/' . (string) gilda_store( 'uf' ), '/' ) : '';
	$icon    = get_site_icon_url( 64 );

	nocache_headers();
	if ( $live ) {
		status_header( 503 );
		header( 'Retry-After: 3600' );
	}
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Content-Type: text/html; charset=utf-8' );
	?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#77270C">
<title>GILDA; · voltamos já</title>
<?php if ( $icon ) : ?>
<link rel="icon" href="<?php echo esc_url( $icon ); ?>">
<?php endif; ?>
<style>
<?php echo function_exists( 'gilda_painel_fonts_css' ) ? gilda_painel_fonts_css() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS montado com esc_url_raw. ?>
:root { --terra: #77270C; --terra-900: #4E1A08; --cream: #F7F5E9; --ink: #241A16; --linen: #E3DFD4; --sand: #D9D3C2; --soft: #6B5D54; }
* { box-sizing: border-box; }
html, body { height: 100%; margin: 0; }
body {
	background: var(--cream);
	color: var(--ink);
	font: 400 17px/1.6 Jost, "Helvetica Neue", Arial, sans-serif;
	-webkit-font-smoothing: antialiased;
}
/* textura de papel bem leve */
body::before {
	background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='.5'/%3E%3C/svg%3E");
	content: "";
	inset: 0;
	mix-blend-mode: multiply;
	opacity: .07;
	pointer-events: none;
	position: fixed;
	z-index: 0;
}
.m { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, .95fr); min-height: 100vh; position: relative; z-index: 1; }
.m__text { display: flex; flex-direction: column; justify-content: center; padding: clamp(28px, 6vh, 72px) clamp(24px, 6vw, 96px); }
.m__logo { display: inline-block; margin-bottom: clamp(26px, 5vh, 52px); }
.m__logo img { display: block; height: auto; width: clamp(150px, 16vw, 210px); }
.m__logo span { color: var(--terra); font: 400 40px/1 Fraunces, Georgia, serif; letter-spacing: .02em; }
.m__eyebrow { align-items: center; color: var(--terra); display: inline-flex; font: 500 13px/1 Jost, Arial, sans-serif; gap: 12px; letter-spacing: .22em; margin: 0 0 22px; text-transform: uppercase; }
.m__eyebrow::before { animation: pulse 2.4s ease-in-out infinite; background: var(--terra); border-radius: 50%; content: ""; height: 8px; width: 8px; }
h1 { color: var(--ink); font: italic 300 clamp(44px, min(5.6vw, 9vh), 92px)/.98 Fraunces, Georgia, serif; letter-spacing: -.015em; margin: 0 0 28px; }
h1 span { color: var(--terra); font-style: normal; font-weight: 400; }
.m__lead { color: var(--soft); font: 400 clamp(19px, 1.6vw, 22px)/1.55 "EB Garamond", Georgia, serif; margin: 0 0 12px; max-width: 34em; }
.m__back { color: var(--ink); font: 500 16px/1.4 Jost, Arial, sans-serif; margin: 14px 0 0; }
.m__back strong { color: var(--terra); font-weight: 600; }
/* pesponto: linha tracejada que "costura" sozinha, com a agulha na frente */
.m__stitch { height: 34px; margin: clamp(26px, 4vh, 40px) 0; max-width: 460px; position: relative; width: 100%; }
.m__stitch svg { display: block; height: 100%; overflow: visible; width: 100%; }
.m__stitch .thread { animation: sew 3.2s cubic-bezier(.6, .1, .3, 1) infinite; fill: none; stroke: var(--terra); stroke-dasharray: 9 7; stroke-linecap: round; stroke-width: 2; }
.m__stitch .mask { animation: reveal 3.2s cubic-bezier(.6, .1, .3, 1) infinite; fill: none; stroke: #fff; stroke-dasharray: 520; stroke-dashoffset: 520; stroke-width: 6; }
.m__stitch .needle { animation: needle 3.2s cubic-bezier(.6, .1, .3, 1) infinite; offset-path: path("M2 20 C 80 2, 150 34, 230 18 S 380 4, 458 18"); offset-rotate: auto; }
.m__actions { display: flex; flex-wrap: wrap; gap: 12px; }
.btn { align-items: center; border: 1px solid var(--terra); border-radius: 2px; display: inline-flex; font: 500 14px/1 Jost, Arial, sans-serif; gap: 10px; letter-spacing: .14em; min-height: 54px; padding: 0 26px; text-decoration: none; text-transform: uppercase; transition: background .2s, color .2s, transform .2s; }
.btn svg { flex: none; height: 18px; width: 18px; }
.btn--solid { background: var(--terra); color: var(--cream); }
.btn--solid:hover { background: var(--terra-900); border-color: var(--terra-900); transform: translateY(-1px); }
.btn--ghost { background: transparent; color: var(--terra); }
.btn--ghost:hover { background: var(--terra); color: var(--cream); transform: translateY(-1px); }
.btn:focus-visible { outline: 2px solid var(--ink); outline-offset: 3px; }
.m__foot { border-top: 1px solid var(--sand); color: var(--soft); font: 400 14px/1.5 Jost, Arial, sans-serif; letter-spacing: .04em; margin: clamp(28px, 5vh, 56px) 0 0; max-width: 460px; padding-top: 18px; }
/* foto com zoom bem lento e o ponto-e-vírgula da marca por cima */
.m__photo { background: var(--terra); height: 100vh; overflow: hidden; position: sticky; top: 0; }
.m__photo img { animation: drift 24s ease-in-out infinite alternate; display: block; height: 100%; inset: 0; object-fit: cover; position: absolute; width: 100%; }
.m__photo::after { background: linear-gradient(180deg, rgba(36, 26, 22, 0) 45%, rgba(36, 26, 22, .55)); content: ""; inset: 0; position: absolute; }
.m__mark { bottom: clamp(18px, 4vw, 48px); color: var(--cream); font: 400 clamp(120px, 16vw, 240px)/.8 Fraunces, Georgia, serif; opacity: .92; position: absolute; right: clamp(22px, 4vw, 56px); z-index: 1; }
.m__caption { bottom: clamp(26px, 4vw, 52px); color: var(--cream); font: italic 400 clamp(18px, 1.6vw, 22px)/1.35 "EB Garamond", Georgia, serif; left: clamp(22px, 4vw, 52px); max-width: 16em; position: absolute; z-index: 1; }
@keyframes sew { from { stroke-dashoffset: 0; } to { stroke-dashoffset: -32; } }
@keyframes reveal { 0% { stroke-dashoffset: 520; } 70%, 100% { stroke-dashoffset: 0; } }
@keyframes needle { 0% { offset-distance: 0%; opacity: 1; } 70% { offset-distance: 100%; opacity: 1; } 85%, 100% { offset-distance: 100%; opacity: 0; } }
@keyframes pulse { 50% { opacity: .25; transform: scale(.7); } }
@keyframes drift { from { transform: scale(1.04) translate3d(0, 0, 0); } to { transform: scale(1.14) translate3d(-2%, -2%, 0); } }
@keyframes rise { from { opacity: 0; transform: translateY(14px); } }
.m__text > * { animation: rise .9s cubic-bezier(.2, .8, .2, 1) both; }
.m__text > :nth-child(2) { animation-delay: .08s; } .m__text > :nth-child(3) { animation-delay: .16s; } .m__text > :nth-child(4) { animation-delay: .24s; }
.m__text > :nth-child(5) { animation-delay: .32s; } .m__text > :nth-child(6) { animation-delay: .4s; } .m__text > :nth-child(7) { animation-delay: .48s; }
@media (max-width: 860px) {
	.m { grid-template-columns: minmax(0, 1fr); grid-template-rows: auto 1fr; }
	.m__photo { grid-row: 1; height: 38vh; min-height: 260px; position: relative; }
	.m__text { grid-row: 2; justify-content: flex-start; padding: 36px 22px 44px; }
	.m__logo { margin-bottom: 30px; }
	.m__mark { font-size: 120px; }
	.btn { flex: 1 1 100%; justify-content: center; }
}
@media (prefers-reduced-motion: reduce) {
	*, *::before, *::after { animation: none !important; transition: none !important; }
	.m__stitch .mask { stroke-dashoffset: 0; }
	.m__stitch .needle { offset-distance: 100%; }
}
</style>
</head>
<body>
<main class="m">
	<section class="m__text" aria-labelledby="m-title">
		<span class="m__logo">
			<?php if ( $logo ) : ?>
				<img src="<?php echo esc_url( $logo ); ?>" alt="GILDA;" width="210" height="53">
			<?php else : ?>
				<span>GILDA;</span>
			<?php endif; ?>
		</span>
		<p class="m__eyebrow">Site em manutenção</p>
		<h1 id="m-title">estamos ajustando a costura<span>;</span></h1>
		<p class="m__lead"><?php echo nl2br( esc_html( '' !== trim( $config['msg'] ) ? $config['msg'] : gilda_maintenance_default_msg() ) ); ?></p>
		<?php if ( $config['back'] ) : ?>
			<p class="m__back">Previsão de volta: <strong><?php echo esc_html( $config['back'] ); ?></strong></p>
		<?php endif; ?>
		<div class="m__stitch" aria-hidden="true">
			<svg viewBox="0 0 460 36" preserveAspectRatio="none">
				<defs><mask id="sewn"><path class="mask" d="M2 20 C 80 2, 150 34, 230 18 S 380 4, 458 18"/></mask></defs>
				<path class="thread" mask="url(#sewn)" d="M2 20 C 80 2, 150 34, 230 18 S 380 4, 458 18"/>
				<g class="needle"><path d="M-14 0 H10 M10 0 l-5 -2.4 M10 0 l-5 2.4" fill="none" stroke="#241A16" stroke-width="1.6" stroke-linecap="round"/><ellipse cx="-10" cy="0" rx="2.4" ry="1.2" fill="none" stroke="#241A16" stroke-width="1"/></g>
			</svg>
		</div>
		<div class="m__actions">
			<?php if ( $wa ) : ?>
				<a class="btn btn--solid" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M20 11.6a8.4 8.4 0 0 1-12.4 7.3L4 20l1.2-3.5A8.4 8.4 0 1 1 20 11.6z"/><path d="M9 8.8c.3 2.6 2.4 4.9 5.2 5.4l1-1.3-1.7-.8-.8.8c-1-.4-1.9-1.3-2.3-2.3l.8-.8-.8-1.7z"/></svg>
					Falar no WhatsApp
				</a>
			<?php endif; ?>
			<?php if ( $ig ) : ?>
				<a class="btn btn--ghost" href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r=".9" fill="currentColor" stroke="none"/></svg>
					Ver o Instagram
				</a>
			<?php endif; ?>
		</div>
		<p class="m__foot">GILDA; · alfaiataria criativa feita à mão<?php echo $city ? ' em ' . esc_html( $city ) : ''; ?></p>
	</section>
	<aside class="m__photo" aria-hidden="true">
		<?php if ( $photo ) : ?>
			<img src="<?php echo esc_url( $photo ); ?>" alt="">
		<?php endif; ?>
		<p class="m__caption">cada peça, um capítulo. o próximo já está na mesa de corte.</p>
		<span class="m__mark">;</span>
	</aside>
</main>
</body>
</html>
	<?php
	exit;
}

/* ---------- Painel: chave em Dados da loja ---------- */

add_action(
	'admin_post_gilda_maintenance_save',
	static function () {
		check_admin_referer( 'gilda_maintenance_save' );
		if ( ! current_user_can( 'gilda_painel' ) ) {
			wp_die( 'Sem permissão.' );
		}
		update_option(
			GILDA_MAINTENANCE_OPTION,
			array(
				'on'   => ! empty( $_POST['gilda_maintenance_on'] ),
				'back' => sanitize_text_field( wp_unslash( $_POST['gilda_maintenance_back'] ?? '' ) ),
				'msg'  => trim( mb_substr( sanitize_textarea_field( wp_unslash( $_POST['gilda_maintenance_msg'] ?? '' ) ), 0, GILDA_MAINTENANCE_MSG_CHARS ) ),
			),
			true
		);
		wp_safe_redirect( add_query_arg( 'maintenance', ! empty( $_POST['gilda_maintenance_on'] ) ? 'on' : 'off', admin_url( 'admin.php?page=gilda-dados-da-loja' ) ) . '#gilda-maintenance' );
		exit;
	}
);

/** Cartão "Site em manutenção" na lateral de Dados da loja (o formulário dele fica fora do principal). */
add_action(
	'gilda_store_side',
	static function () {
		$config = gilda_maintenance();
		$state  = isset( $_GET['maintenance'] ) ? sanitize_key( wp_unslash( $_GET['maintenance'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<section class="gilda-card gilda-maintenance<?php echo $config['on'] ? ' is-on' : ''; ?>" id="gilda-maintenance" aria-labelledby="gilda-maintenance-t">
			<h2 id="gilda-maintenance-t" class="gilda-h2">Site em manutenção</h2>
			<?php if ( $config['on'] ) : // desligada, o interruptor já diz tudo ?>
				<p class="gilda-maintenance__status" role="status">
					<span class="gilda-tag gilda-tag--err">Ligado</span> As clientes veem a tela de manutenção. Vocês, logadas, continuam vendo o site.
				</p>
			<?php endif; ?>
			<?php if ( 'on' === $state || 'off' === $state ) : ?>
				<p class="gilda-notice gilda-notice--ok"><?php echo 'on' === $state ? 'Manutenção ligada.' : 'Manutenção desligada: o site voltou para as clientes.'; ?></p>
			<?php endif; ?>
			<label class="gilda-switch">
				<input type="checkbox" role="switch" name="gilda_maintenance_on" value="1" form="gilda-maintenance-form" <?php checked( $config['on'] ); ?>>
				<span class="gilda-switch__track" aria-hidden="true"></span>
				<span>Mostrar a tela de manutenção para as clientes</span>
			</label>
			<label class="gilda-label">Mensagem para as clientes (opcional)
				<textarea class="gilda-input" name="gilda_maintenance_msg" form="gilda-maintenance-form" rows="4" maxlength="<?php echo (int) GILDA_MAINTENANCE_MSG_CHARS; ?>" placeholder="Ex.: Estamos em férias coletivas até 10/01. Os pedidos feitos até 20/12 seguem saindo normalmente."><?php echo esc_textarea( $config['msg'] ); ?></textarea>
			</label>
			<p class="gilda-help">Aparece no lugar do texto padrão: “<?php echo esc_html( gilda_maintenance_default_msg() ); ?>” Em branco, fica o texto padrão.</p>
			<label class="gilda-label">Previsão de volta (opcional)
				<input type="text" class="gilda-input" name="gilda_maintenance_back" form="gilda-maintenance-form" value="<?php echo esc_attr( $config['back'] ); ?>" placeholder="Ex.: segunda, às 10h">
			</label>
			<p class="gilda-help">Use quando estiverem trocando muita coisa no site (fotos, preços, um capítulo novo) e não quiserem que as clientes vejam pela metade. A loja fica fechada para compras enquanto estiver ligado.</p>
			<button type="submit" class="gilda-btn gilda-btn--ghost gilda-btn--block" form="gilda-maintenance-form" data-gilda-title="Ligar a manutenção?" data-gilda-ok="Sim, ligar" data-gilda-tone="danger">Salvar manutenção</button>
			<p class="gilda-publish__note"><a href="<?php echo esc_url( add_query_arg( 'gilda-manutencao', 'ver', home_url( '/' ) ) ); ?>" target="_blank" rel="noopener">Ver como fica a tela ↗</a></p>
		</section>
		<?php
	}
);

add_action(
	'gilda_store_after_form',
	static function () {
		?>
		<form id="gilda-maintenance-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return ! this.elements.gilda_maintenance_on.checked || <?php echo gilda_maintenance()['on'] ? 'true' : 'false'; ?> || confirm( 'Ligar a manutenção? As clientes vão ver só a tela de aviso e não vão conseguir comprar até vocês desligarem.' );" data-gilda-title="Ligar a manutenção?" data-gilda-ok="Sim, ligar" data-gilda-tone="danger">
			<input type="hidden" name="action" value="gilda_maintenance_save">
			<?php wp_nonce_field( 'gilda_maintenance_save' ); ?>
		</form>
		<?php
	}
);

/* Aviso em todas as telas do painel enquanto estiver ligado (para não esquecer). */
add_action(
	'all_admin_notices',
	static function () {
		if ( ! gilda_maintenance()['on'] || ! current_user_can( 'gilda_painel' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning gilda-maintenance-notice"><p><strong>O site está em manutenção:</strong> as clientes veem só a tela de aviso. <a href="%s">Desligar em Dados da loja</a></p></div>',
			esc_url( admin_url( 'admin.php?page=gilda-dados-da-loja#gilda-maintenance' ) )
		);
	}
);
