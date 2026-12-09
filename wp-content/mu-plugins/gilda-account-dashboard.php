<?php
/**
 * Plugin Name: GILDA; — Painel do cliente (Minha conta)
 * Description: Dá a identidade GILDA; à área logada de "Minha conta" do WooCommerce
 *              (navegação, painel, pedidos, downloads, endereços, detalhes da conta).
 *              Estilo impresso só no front-end, na página da conta e com usuário logado,
 *              em arquivo próprio para sobreviver às reescritas do theme.css.
 *
 * Author: GILDA;
 * Version: 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Imprime o CSS da área logada de Minha conta.
 * Só na página da conta, só logado — a tela de login/registro tem estilo próprio.
 */
function gilda_account_dashboard_styles() {
	if ( is_admin() ) {
		return;
	}
	if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! is_user_logged_in() ) {
		return;
	}
	?>
<style id="gilda-account-dashboard">
/* ===== GILDA; — Minha conta (área logada) ===== */
body.woocommerce-account .woocommerce-MyAccount-content,
body.woocommerce-account .gilda-account-side,
body.woocommerce-account .woocommerce-MyAccount-navigation {
	--gilda-acc-terracotta: var(--gilda-terracotta, var(--wp--preset--color--terracotta, #77270c));
	--gilda-acc-terracotta-900: var(--gilda-terracotta-900, var(--wp--preset--color--terracotta-900, #4e1a08));
	--gilda-acc-cream: var(--gilda-cream, var(--wp--preset--color--cream, #f7f5e9));
	--gilda-acc-linen: var(--gilda-linen, var(--wp--preset--color--linen, #e3dfd4));
	--gilda-acc-ink: var(--gilda-ink, var(--wp--preset--color--ink, #241a16));
	--gilda-acc-ink-soft: var(--gilda-ink-soft, var(--wp--preset--color--ink-soft, #6b5d54));
	--gilda-acc-white: var(--gilda-white, #fffdf7);
	--gilda-acc-sans: var(--gilda-sans, var(--wp--preset--font-family--sans, sans-serif));
	--gilda-acc-serif: var(--wp--preset--font-family--serif, Georgia, serif);
	--gilda-acc-display: var(--wp--preset--font-family--display, Georgia, serif);
}

/* Duas colunas: menu à esquerda, conteúdo à direita */
body.woocommerce-account .woocommerce {
	align-items: start;
	direction: ltr;
	display: grid;
	gap: clamp(28px, 4vw, 60px);
	grid-template-columns: 250px minmax(0, 1fr);
}
body.woocommerce-account .woocommerce-notices-wrapper { grid-column: 1 / -1; }

/* ----- Navegação: saudação + menu com ícones (coluna da esquerda; abas roláveis no celular) ----- */
body.woocommerce-account .gilda-account-side { grid-column: 1; position: sticky; top: calc(var(--gilda-header-h, 72px) + 24px); }
body.woocommerce-account .gilda-account-side__hello { border-bottom: 1px solid var(--gilda-acc-linen); margin: 0 0 14px; padding: 0 0 18px; }
body.woocommerce-account .gilda-account-side__name { color: var(--gilda-acc-ink); font: italic 300 32px/1.05 var(--gilda-acc-display); letter-spacing: -.01em; margin: 0; }
body.woocommerce-account .gilda-account-side__name span { color: var(--gilda-acc-terracotta); font-style: normal; font-weight: 400; margin-left: .03em; }
body.woocommerce-account .gilda-account-side__email { color: var(--gilda-acc-ink-soft); font: 400 13px/1.4 var(--gilda-acc-sans); margin: 8px 0 0; overflow-wrap: anywhere; }
body.woocommerce-account .woocommerce-MyAccount-navigation {
	background: none;
	border: 0;
	float: none !important;
	margin: 0;
	padding: 0;
	width: auto !important;
}
body.woocommerce-account .woocommerce-MyAccount-navigation ul { display: flex; flex-direction: column; gap: 2px; list-style: none; margin: 0; padding: 0; }
body.woocommerce-account .woocommerce-MyAccount-navigation li { margin: 0; padding: 0; }
body.woocommerce-account .woocommerce-MyAccount-navigation li a {
	align-items: center;
	border: 0;
	color: var(--gilda-acc-ink);
	display: flex;
	font: 500 14px/1.2 var(--gilda-acc-sans);
	gap: 14px;
	letter-spacing: .02em;
	min-height: 48px;
	padding: 0 16px;
	text-decoration: none !important;
	text-transform: none;
	transition: background-color .18s ease, color .18s ease;
}
body.woocommerce-account .woocommerce-MyAccount-navigation li a::before {
	background: currentColor;
	content: "";
	flex: 0 0 20px;
	height: 20px;
	-webkit-mask-position: center;
	mask-position: center;
	-webkit-mask-repeat: no-repeat;
	mask-repeat: no-repeat;
	-webkit-mask-size: contain;
	mask-size: contain;
	opacity: .75;
	transition: transform .18s ease, opacity .18s ease;
	width: 20px;
}
body.woocommerce-account .woocommerce-MyAccount-navigation-link--edit-account a::before { -webkit-mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='8' r='4'/%3E%3Cpath d='M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8'/%3E%3C/svg%3E"); mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='8' r='4'/%3E%3Cpath d='M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8'/%3E%3C/svg%3E"); }
body.woocommerce-account .woocommerce-MyAccount-navigation-link--orders a::before { -webkit-mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 8h14l-1 13H6z'/%3E%3Cpath d='M9 8V6a3 3 0 0 1 6 0v2'/%3E%3C/svg%3E"); mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 8h14l-1 13H6z'/%3E%3Cpath d='M9 8V6a3 3 0 0 1 6 0v2'/%3E%3C/svg%3E"); }
body.woocommerce-account .woocommerce-MyAccount-navigation-link--edit-address a::before { -webkit-mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z'/%3E%3Ccircle cx='12' cy='9' r='2.5'/%3E%3C/svg%3E"); mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z'/%3E%3Ccircle cx='12' cy='9' r='2.5'/%3E%3C/svg%3E"); }
body.woocommerce-account .woocommerce-MyAccount-navigation-link--senha a::before { -webkit-mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='5' y='11' width='14' height='10'/%3E%3Cpath d='M8 11V7a4 4 0 0 1 8 0v4'/%3E%3C/svg%3E"); mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='5' y='11' width='14' height='10'/%3E%3Cpath d='M8 11V7a4 4 0 0 1 8 0v4'/%3E%3C/svg%3E"); }
body.woocommerce-account .woocommerce-MyAccount-navigation-link--customer-logout a::before { -webkit-mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M9 4H5v16h4'/%3E%3Cpath d='M14 8l4 4-4 4'/%3E%3Cpath d='M18 12H9'/%3E%3C/svg%3E"); mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M9 4H5v16h4'/%3E%3Cpath d='M14 8l4 4-4 4'/%3E%3Cpath d='M18 12H9'/%3E%3C/svg%3E"); }
body.woocommerce-account .woocommerce-MyAccount-navigation li:not(.is-active) a:hover { background: var(--gilda-acc-white); color: var(--gilda-acc-terracotta); }
body.woocommerce-account .woocommerce-MyAccount-navigation li:not(.is-active) a:hover::before { opacity: 1; transform: translateX(2px); }
body.woocommerce-account .woocommerce-MyAccount-navigation li.is-active a { background: var(--gilda-acc-terracotta); color: var(--gilda-acc-cream); }
body.woocommerce-account .woocommerce-MyAccount-navigation li.is-active a::before { opacity: 1; }
body.woocommerce-account .woocommerce-MyAccount-navigation li a:focus-visible { outline: 2px solid var(--gilda-acc-terracotta); outline-offset: 2px; }
/* "Sair" separado, mais discreto. */
body.woocommerce-account .woocommerce-MyAccount-navigation li.woocommerce-MyAccount-navigation-link--customer-logout { border-top: 1px solid var(--gilda-acc-linen); margin-top: 12px; padding-top: 12px; }
body.woocommerce-account .woocommerce-MyAccount-navigation li.woocommerce-MyAccount-navigation-link--customer-logout a { color: var(--gilda-acc-ink-soft); }
body.woocommerce-account .woocommerce-MyAccount-navigation li.woocommerce-MyAccount-navigation-link--customer-logout a:hover { background: none; color: var(--gilda-acc-terracotta); }
@media (max-width: 782px) {
	body.woocommerce-account .gilda-account-side { min-width: 0; position: static; }
	body.woocommerce-account .gilda-account-side__hello { align-items: baseline; border: 0; display: flex; flex-wrap: wrap; gap: 4px 12px; margin: 0 0 12px; padding: 0; }
	body.woocommerce-account .gilda-account-side__name { font-size: 26px; }
	body.woocommerce-account .gilda-account-side__email { display: none; }
	/* Abas numa linha só, roláveis de lado; a borda de baixo marca a linha. */
	body.woocommerce-account .woocommerce-MyAccount-navigation { border-bottom: 1px solid var(--gilda-acc-linen); margin: 0 -16px; overflow-x: auto; padding: 0 16px; scrollbar-width: none; }
	body.woocommerce-account .woocommerce-MyAccount-navigation::-webkit-scrollbar { display: none; }
	/* Degradê na borda direita: sinal de que há mais abas para o lado. */
	body.woocommerce-account .woocommerce-MyAccount-navigation { -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 40px), transparent); mask-image: linear-gradient(to right, #000 calc(100% - 40px), transparent); }
	body.woocommerce-account .woocommerce-MyAccount-navigation.is-scrolled-end { -webkit-mask-image: none; mask-image: none; }
	body.woocommerce-account .woocommerce-MyAccount-navigation ul { flex-direction: row; gap: 4px; width: max-content; }
	body.woocommerce-account .woocommerce-MyAccount-navigation li a { font-size: 13px; gap: 8px; min-height: 44px; padding: 0 14px; white-space: nowrap; }
	body.woocommerce-account .woocommerce-MyAccount-navigation li a::before { flex-basis: 17px; height: 17px; width: 17px; }
	body.woocommerce-account .woocommerce-MyAccount-navigation li.is-active a { background: none; box-shadow: inset 0 -2px 0 var(--gilda-acc-terracotta); color: var(--gilda-acc-terracotta); }
	body.woocommerce-account .woocommerce-MyAccount-navigation li.woocommerce-MyAccount-navigation-link--customer-logout { border: 0; margin: 0; padding: 0; }
}

/* ----- Conteúdo ----- */
body.woocommerce-account .woocommerce-MyAccount-content {
	color: var(--gilda-acc-ink);
	float: none !important;
	grid-column: 2;
	margin: 0;
	width: auto !important;
}
body.woocommerce-account .woocommerce-MyAccount-content p {
	color: var(--gilda-acc-ink);
	font: 400 17px/1.75 var(--gilda-acc-serif);
	margin: 0 0 18px;
}
body.woocommerce-account .woocommerce-MyAccount-content a:not(.button) {
	color: var(--gilda-acc-terracotta);
	text-decoration: underline;
	text-underline-offset: 3px;
}
body.woocommerce-account .woocommerce-MyAccount-content a:not(.button):hover {
	color: var(--gilda-acc-terracotta-900);
}
body.woocommerce-account .woocommerce-MyAccount-content h2,
body.woocommerce-account .woocommerce-MyAccount-content h3 {
	color: var(--gilda-acc-ink);
	font-family: var(--gilda-acc-display);
	font-weight: 400;
	letter-spacing: .2px;
	margin: 0 0 18px;
}
body.woocommerce-account .woocommerce-MyAccount-content h2 { font-size: clamp(22px, 3vw, 28px); }
body.woocommerce-account .woocommerce-MyAccount-content h3 { font-size: 19px; }

/* Tabelas (pedidos, downloads) */
body.woocommerce-account .woocommerce-MyAccount-content table.shop_table,
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table,
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-MyAccount-downloads {
	border: 1px solid var(--gilda-acc-linen);
	border-collapse: collapse;
	width: 100%;
}
body.woocommerce-account .woocommerce-MyAccount-content table th {
	background: var(--gilda-acc-cream);
	border-bottom: 1px solid var(--gilda-acc-linen);
	color: var(--gilda-acc-ink);
	font: 500 11px/1.3 var(--gilda-acc-sans);
	letter-spacing: 1.2px;
	padding: 14px 16px;
	text-align: left;
	text-transform: uppercase;
}
body.woocommerce-account .woocommerce-MyAccount-content table td {
	border-bottom: 1px solid color-mix(in srgb, var(--gilda-acc-linen) 70%, transparent);
	color: var(--gilda-acc-ink);
	font: 400 15px/1.5 var(--gilda-acc-serif);
	padding: 16px;
	vertical-align: middle;
}
body.woocommerce-account .woocommerce-MyAccount-content table tr:last-child td { border-bottom: 0; }

/* Lista de pedidos: fotos das peças de cada pedido (coluna "Peças", em leque) e botões compactos */
body.woocommerce-account table.woocommerce-orders-table th,
body.woocommerce-account table.woocommerce-orders-table td { padding-left: 10px; padding-right: 10px; }
body.woocommerce-account table.woocommerce-orders-table .woocommerce-orders-table__header-gilda-items,
body.woocommerce-account table.woocommerce-orders-table .woocommerce-orders-table__cell-gilda-items { white-space: nowrap; width: 1%; }
body.woocommerce-account .gilda-order-thumbs { align-items: center; display: flex; padding-left: 14px; }
body.woocommerce-account .gilda-order-thumbs > a { box-shadow: 0 0 0 2px var(--gilda-acc-cream), 0 2px 6px rgba(36, 26, 22, .12); flex: 0 0 auto; height: 60px; margin-left: -14px; position: relative; text-decoration: none; transition: transform .2s ease; width: 48px; }
body.woocommerce-account .gilda-order-thumbs > a:hover { transform: translateY(-3px); z-index: 5; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-order-thumbs > a,
body.woocommerce-account .woocommerce-MyAccount-content .gilda-order-thumbs > a:hover { border-bottom: 0; color: var(--gilda-acc-ink); text-decoration: none !important; }
/* Celular (a tabela vira lista com rótulo à esquerda): fotos à direita, como os outros valores */
@media (max-width: 768px) {
	body.woocommerce-account table.woocommerce-orders-table .woocommerce-orders-table__cell-gilda-items { width: auto; }
	body.woocommerce-account .woocommerce-orders-table__cell-gilda-items .gilda-order-thumbs { justify-content: flex-end; }
}
body.woocommerce-account .gilda-order-thumbs .gilda-order-thumb { background: var(--gilda-acc-cream); display: block; overflow: hidden; }
body.woocommerce-account .gilda-order-thumbs .gilda-order-thumb img { display: block; height: 100%; object-fit: cover; width: 100%; }
body.woocommerce-account .gilda-order-thumbs .gilda-order-thumbs__more { align-items: center; background: var(--gilda-acc-linen); color: var(--gilda-acc-ink); display: flex; font: 500 13px/1 var(--gilda-acc-sans); justify-content: center; }
body.woocommerce-account .woocommerce-orders-table__cell-order-actions { min-width: 120px; }
body.woocommerce-account .woocommerce-orders-table__cell-order-actions .button {
	align-items: center;
	box-sizing: border-box;
	display: flex;
	font-size: 11.5px;
	justify-content: center;
	letter-spacing: 1.2px;
	line-height: 1.2;
	margin: 0 0 6px;
	min-height: 38px;
	padding: 8px 12px;
	white-space: nowrap;
	width: 100%;
}
body.woocommerce-account .woocommerce-orders-table__cell-order-actions .button:last-child { margin-bottom: 0; }

/* Painel vazio / mensagens informativas */
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-Message,
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-info {
	background: var(--gilda-acc-cream);
	border-top: 2px solid var(--gilda-acc-terracotta);
	color: var(--gilda-acc-ink);
	font-family: var(--gilda-acc-serif);
}

/* Formulários (endereços, detalhes da conta) */
body.woocommerce-account .woocommerce-MyAccount-content form label {
	color: var(--gilda-acc-ink);
	display: block;
	font: 500 12px/1.3 var(--gilda-acc-sans);
	letter-spacing: .6px;
	margin-bottom: 8px;
}
body.woocommerce-account .woocommerce-MyAccount-content form .woocommerce-input-wrapper input.input-text,
body.woocommerce-account .woocommerce-MyAccount-content form input.input-text,
body.woocommerce-account .woocommerce-MyAccount-content form textarea,
body.woocommerce-account .woocommerce-MyAccount-content form select,
body.woocommerce-account .woocommerce-MyAccount-content form .select2-selection {
	background: var(--gilda-acc-cream);
	border: 1px solid var(--gilda-acc-linen);
	box-sizing: border-box;
	color: var(--gilda-acc-ink);
	font: 400 15px/1.4 var(--gilda-acc-sans);
	min-height: 48px;
	padding: 0 14px;
	width: 100%;
}
body.woocommerce-account .woocommerce-MyAccount-content form textarea { padding: 12px 14px; }
body.woocommerce-account .woocommerce-MyAccount-content form input.input-text:focus,
body.woocommerce-account .woocommerce-MyAccount-content form textarea:focus,
body.woocommerce-account .woocommerce-MyAccount-content form select:focus {
	border-color: var(--gilda-acc-terracotta);
	outline: 2px solid color-mix(in srgb, var(--gilda-acc-terracotta) 30%, transparent);
	outline-offset: 1px;
}
body.woocommerce-account .woocommerce-MyAccount-content fieldset {
	border: 1px solid var(--gilda-acc-linen);
	margin: 28px 0 0;
	padding: 20px 22px 4px;
}
body.woocommerce-account .woocommerce-MyAccount-content fieldset legend {
	color: var(--gilda-acc-ink);
	font-family: var(--gilda-acc-display);
	font-size: 18px;
	padding: 0 8px;
}
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-form-row,
body.woocommerce-account .woocommerce-MyAccount-content .form-row { margin: 0 0 18px; }

/* Botão "Salvar alterações": animação no hover */
body.woocommerce-account .woocommerce-MyAccount-content button[type="submit"],
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-Button,
body.woocommerce-account .woocommerce-MyAccount-content button.button {
	transition: background-color .28s ease, transform .22s ease, box-shadow .28s ease, letter-spacing .28s ease;
	will-change: transform;
}
body.woocommerce-account .woocommerce-MyAccount-content button[type="submit"]:hover,
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-Button:hover,
body.woocommerce-account .woocommerce-MyAccount-content button.button:hover {
	box-shadow: 0 10px 22px -10px color-mix(in srgb, var(--gilda-acc-terracotta) 75%, transparent);
	letter-spacing: 1.8px;
	transform: translateY(-2px);
}
body.woocommerce-account .woocommerce-MyAccount-content button[type="submit"]:active,
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-Button:active,
body.woocommerce-account .woocommerce-MyAccount-content button.button:active {
	transform: translateY(0);
}

/* ----- Página de Endereços ----- */
body.woocommerce-account .woocommerce-Addresses {
	align-items: start;
	direction: ltr;
	display: grid;
	gap: clamp(20px, 2.5vw, 28px);
	grid-template-columns: repeat(2, minmax(0, 1fr));
	margin-top: 24px;
}
body.woocommerce-account .woocommerce-Addresses .col-1 { grid-column: 1; }
body.woocommerce-account .woocommerce-Addresses .col-2 { grid-column: 2; }
body.woocommerce-account .woocommerce-Address {
	background: var(--gilda-acc-cream) !important;
	border: 1px solid var(--gilda-acc-linen);
	float: none !important;
	margin: 0 !important;
	padding: 26px 28px !important;
	width: auto !important;
}
body.woocommerce-account .woocommerce-Address-title {
	align-items: center;
	display: flex;
	flex-wrap: wrap;
	gap: 10px 16px;
	justify-content: space-between;
	margin: 0 0 16px;
}
body.woocommerce-account .woocommerce-Address-title h2 {
	font-family: var(--gilda-acc-display);
	font-size: 22px;
	font-weight: 400;
	margin: 0;
}
body.woocommerce-account .woocommerce-Address-title .edit {
	border: 1px solid var(--gilda-acc-terracotta);
	color: var(--gilda-acc-terracotta);
	font: 500 10px/1 var(--gilda-acc-sans);
	letter-spacing: 1.2px;
	padding: 9px 14px;
	text-decoration: none;
	text-transform: uppercase;
	transition: background-color .2s ease, color .2s ease;
	white-space: nowrap;
}
body.woocommerce-account .woocommerce-Address-title .edit:hover {
	background: var(--gilda-acc-terracotta);
	color: var(--gilda-acc-cream);
}
body.woocommerce-account .woocommerce-Address address {
	color: var(--gilda-acc-ink);
	font: 400 16px/1.7 var(--gilda-acc-serif);
	font-style: normal;
}
/* Esconde o País (Brasil é padrão) e o checkbox de CEP nos formulários de endereço. */
body.woocommerce-account #billing_country_field,
body.woocommerce-account #shipping_country_field,
body.woocommerce-account #wc_better_calc_checkbox_billing_field,
body.woocommerce-account #wc_better_calc_checkbox_shipping_field {
	display: none !important;
}
@media (max-width: 782px) {
	body.woocommerce-account .woocommerce-Addresses { grid-template-columns: minmax(0, 1fr); }
	body.woocommerce-account .woocommerce-Addresses .col-1,
	body.woocommerce-account .woocommerce-Addresses .col-2 { grid-column: 1; }
}

/* ----- Mobile: empilha menu acima do conteúdo ----- */
@media (max-width: 782px) {
	body.woocommerce-account .woocommerce { grid-template-columns: minmax(0, 1fr); gap: 24px; }
	body.woocommerce-account .gilda-account-side,
	body.woocommerce-account .woocommerce-MyAccount-navigation,
	body.woocommerce-account .woocommerce-MyAccount-content { grid-column: 1; }
}

/* ----- Escala maior (12/2026: "parece que está tudo pequeno") -----
 * O CSS de blocos do WooCommerce trava conta e carrinho em 1000px; a conta usa a largura do tema (1170px). */
body.woocommerce-account main .woocommerce,
body.woocommerce-account .wp-block-post-title { max-width: var(--wp--style--global--content-size, 1170px); }

/* Título da aba dentro da coluna, alinhado ao cartão (gilda_account_head_parts). */
body.woocommerce-account .gilda-account-head { margin: 0 0 clamp(18px, 2.4vw, 28px); }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-head__trail { color: var(--gilda-acc-terracotta); font: 500 13px/1.2 var(--gilda-acc-sans); letter-spacing: .18em; margin: 0 0 10px; text-transform: uppercase; }
body.woocommerce-account .gilda-account-head__trail span { margin: 0 .35em; opacity: .6; }
body.woocommerce-account .gilda-account-head__title { color: var(--gilda-acc-ink); font: italic 300 clamp(34px, 3.6vw, 48px)/1.05 var(--gilda-acc-display); letter-spacing: -.01em; margin: 0; }
/* O "clearfix" do WooCommerce (::before/::after) virava uma linha vazia no grid e empurrava tudo ~60px para baixo. */
body.woocommerce-account main .woocommerce::before,
body.woocommerce-account main .woocommerce::after { content: none; display: none; }
@media (min-width: 783px) {
	body.woocommerce-account .woocommerce { gap: clamp(36px, 5vw, 80px); grid-template-columns: 290px minmax(0, 1fr); }
	body.woocommerce-account .gilda-account-side__name { font-size: 40px; }
	body.woocommerce-account .gilda-account-side__email { font-size: 15px; }
	body.woocommerce-account .woocommerce-MyAccount-navigation li a { font-size: 16.5px; gap: 16px; min-height: 56px; padding: 0 18px; }
	body.woocommerce-account .woocommerce-MyAccount-navigation li a::before { flex-basis: 22px; height: 22px; width: 22px; }
}
body.woocommerce-account .woocommerce-MyAccount-content p { font-size: 18px; }
body.woocommerce-account .woocommerce-MyAccount-content form label { font-size: 14px; letter-spacing: .4px; margin-bottom: 10px; }
body.woocommerce-account .woocommerce-MyAccount-content form .woocommerce-input-wrapper input.input-text,
body.woocommerce-account .woocommerce-MyAccount-content form input.input-text,
body.woocommerce-account .woocommerce-MyAccount-content form select,
body.woocommerce-account .woocommerce-MyAccount-content form .select2-selection { font-size: 17px; min-height: 56px; padding: 0 16px; }
body.woocommerce-account .woocommerce-MyAccount-content form textarea { font-size: 17px; }
body.woocommerce-account .woocommerce-MyAccount-content form .description,
body.woocommerce-account .woocommerce-MyAccount-content form em { font-size: 15px; }
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-form-row,
body.woocommerce-account .woocommerce-MyAccount-content .form-row { margin-bottom: 22px; }
body.woocommerce-account .woocommerce-MyAccount-content button[type="submit"],
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-Button { font-size: 15px; min-height: 58px; padding: 0 32px; }
body.woocommerce-account .woocommerce-MyAccount-content table th { font-size: 12.5px; padding-bottom: 16px; padding-top: 16px; }
body.woocommerce-account .woocommerce-MyAccount-content table td { font-size: 17px; }
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-Message,
body.woocommerce-account .woocommerce-MyAccount-content .woocommerce-info,
body.woocommerce-account .woocommerce-notices-wrapper .woocommerce-message,
body.woocommerce-account .woocommerce-notices-wrapper .woocommerce-info { font-size: 16px; }

/* ----- Cartões (12/2026: "muito chapada, só uma cor ao fundo e as informações jogadas") -----
 * Detalhes da conta e Senha num cartão claro sobre o creme: título curto, campos em grupos com título e o
 * botão num rodapé. A coluna da esquerda vira um painel em tom linho (só no computador; no celular ela é
 * a fileira de abas). Modelos em mu-plugins/gilda-account-details/. */
body.woocommerce-account .gilda-account-card {
	background: var(--gilda-acc-white);
	border: 1px solid var(--gilda-sand, #d9d3c2);
	border-radius: 2px;
	box-shadow: 0 1px 0 rgba(36, 26, 22, .03), 0 18px 40px -28px rgba(36, 26, 22, .22);
	box-sizing: border-box;
	margin: 0 !important;
	padding: clamp(24px, 3.4vw, 44px) clamp(20px, 3.4vw, 48px) 0;
}
body.woocommerce-account .gilda-account-card__head { border-bottom: 1px solid var(--gilda-acc-linen); margin: 0 0 30px; padding: 0 0 22px; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card__eyebrow { color: var(--gilda-acc-terracotta); font: 500 13px/1.2 var(--gilda-acc-sans); letter-spacing: .18em; margin: 0 0 10px; text-transform: uppercase; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card__lead { color: var(--gilda-acc-ink-soft); font: italic 400 19px/1.45 var(--gilda-acc-serif); margin: 0; max-width: 56ch; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card fieldset.gilda-account-card__group { background: none; border: 0 !important; border-radius: 0; box-shadow: none; margin: 0 0 12px !important; min-width: 0; padding: 0 !important; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card fieldset.gilda-account-card__group + fieldset.gilda-account-card__group { border-top: 1px solid var(--gilda-acc-linen) !important; padding-top: 28px !important; }
body.woocommerce-account .gilda-account-card__group > legend:not(.screen-reader-text) {
	align-items: center;
	color: var(--gilda-acc-ink);
	display: flex;
	float: left; /* legenda dentro do fluxo: o primeiro campo vem logo abaixo */
	font: 400 22px/1.2 var(--gilda-acc-display);
	gap: 12px;
	margin: 0 0 20px;
	padding: 0;
	width: 100%;
}
body.woocommerce-account .gilda-account-card__group > legend:not(.screen-reader-text)::before { background: var(--gilda-acc-terracotta); border-radius: 50%; content: ""; flex: none; height: 7px; width: 7px; }
body.woocommerce-account .gilda-account-card__group > legend + * { clear: both; }
/* Campos em duas colunas (grade, sem os floats do WooCommerce) */
body.woocommerce-account .gilda-account-card__group { column-gap: 24px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
body.woocommerce-account .gilda-account-card__group > legend,
body.woocommerce-account .gilda-account-card__group > .clear,
body.woocommerce-account .gilda-account-card__group > .form-row-wide,
body.woocommerce-account .gilda-account-card__group > :not(.form-row) { grid-column: 1 / -1; }
body.woocommerce-account .gilda-account-card__group > .clear { display: none; }
body.woocommerce-account .gilda-account-card .form-row { float: none !important; margin-bottom: 22px; width: auto !important; }
body.woocommerce-account .gilda-account-card .form-row label { color: var(--gilda-acc-ink); font-weight: 500; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card input.input-text { background: #FFFFFF; border: 1px solid var(--gilda-sand, #d9d3c2); border-radius: 2px; transition: border-color .15s, box-shadow .15s; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card input.input-text:hover { border-color: #b9ae97; }
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card input.input-text:focus { border-color: var(--gilda-acc-terracotta); box-shadow: 0 0 0 3px rgba(119, 39, 12, .12); outline: none; }
body.woocommerce-account .gilda-account-card .form-row em { color: var(--gilda-acc-ink-soft); display: block; margin-top: 8px; }
/* Rodapé do cartão: botão à direita, fundo levemente diferente */
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card__foot {
	align-items: center;
	background: var(--gilda-acc-cream);
	border-top: 1px solid var(--gilda-acc-linen);
	display: flex;
	justify-content: flex-end;
	margin: 18px calc(-1 * clamp(20px, 3.4vw, 48px)) 0;
	padding: 20px clamp(20px, 3.4vw, 48px);
}
body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card__foot .woocommerce-Button { margin: 0 !important; min-width: 260px; width: auto; }
/* Coluna da esquerda: painel em tom linho */
@media (min-width: 783px) {
	body.woocommerce-account .gilda-account-side {
		background: color-mix(in srgb, var(--gilda-acc-linen) 55%, var(--gilda-acc-cream));
		border: 1px solid var(--gilda-acc-linen);
		border-radius: 2px;
		box-sizing: border-box;
		padding: 30px 18px 18px;
	}
	body.woocommerce-account .gilda-account-side__hello { border-bottom-color: rgba(36, 26, 22, .12); margin-left: 8px; margin-right: 8px; }
}
@media (max-width: 782px) {
	body.woocommerce-account .gilda-account-card__group { grid-template-columns: minmax(0, 1fr); }
	body.woocommerce-account .woocommerce-MyAccount-content .gilda-account-card__foot .woocommerce-Button { min-width: 0; width: 100%; }
	body.woocommerce-account .gilda-account-card__group > legend:not(.screen-reader-text) { font-size: 20px; }
}

/* ----- Endereços e Pedidos no mesmo padrão de cartão (12/2026: "ainda chapadas, sem contraste") ----- */
/* Endereços: o formulário de entrega/cobrança vira cartão; título em cima, campos em pares, botão no rodapé */
body.woocommerce-edit-address .woocommerce-MyAccount-content > form {
	background: var(--gilda-acc-white);
	border: 1px solid var(--gilda-sand, #d9d3c2);
	border-radius: 2px;
	box-shadow: 0 1px 0 rgba(36, 26, 22, .03), 0 18px 40px -28px rgba(36, 26, 22, .22);
	box-sizing: border-box;
	padding: clamp(24px, 3.4vw, 44px) clamp(20px, 3.4vw, 48px) 0;
}
body.woocommerce-edit-address .woocommerce-MyAccount-content > form > h2,
body.woocommerce-edit-address .woocommerce-MyAccount-content > form > h3 {
	border-bottom: 1px solid var(--gilda-acc-linen);
	font-size: clamp(24px, 2.4vw, 30px) !important;
	margin: 0 0 28px !important;
	padding: 0 0 20px;
}
body.woocommerce-edit-address .woocommerce-address-fields__field-wrapper { column-gap: 24px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
body.woocommerce-edit-address .woocommerce-address-fields__field-wrapper > * { float: none !important; grid-column: 1 / -1; margin-bottom: 22px; width: auto !important; }
body.woocommerce-edit-address .woocommerce-address-fields__field-wrapper > :is([id$="_first_name_field"], [id$="_last_name_field"], [id$="_number_field"], [id$="_address_2_field"], [id$="_neighborhood_field"], [id$="_city_field"]) { grid-column: auto; }
body.woocommerce-edit-address .woocommerce-address-fields__field-wrapper > [id$="_address_2_field"] { align-self: end; } /* sem rótulo: alinha pela base com o Número */
body.woocommerce-edit-address .woocommerce-MyAccount-content > form .input-text,
body.woocommerce-edit-address .woocommerce-MyAccount-content > form select,
body.woocommerce-edit-address .woocommerce-MyAccount-content > form .select2-selection { background: #FFFFFF !important; border: 1px solid var(--gilda-sand, #d9d3c2) !important; border-radius: 2px; }
body.woocommerce-edit-address .woocommerce-MyAccount-content > form .input-text:focus { border-color: var(--gilda-acc-terracotta) !important; box-shadow: 0 0 0 3px rgba(119, 39, 12, .12); outline: none; }
body.woocommerce-edit-address .woocommerce-MyAccount-content > form label { color: var(--gilda-acc-ink); font-weight: 500; }
body.woocommerce-edit-address .woocommerce-MyAccount-content > form > p:has(> button[name="save_address"]),
body.woocommerce-edit-address .woocommerce-MyAccount-content > form .woocommerce-address-fields > p:has(> button[name="save_address"]) {
	align-items: center;
	background: var(--gilda-acc-cream);
	border-top: 1px solid var(--gilda-acc-linen);
	display: flex;
	justify-content: flex-end;
	margin: 8px calc(-1 * clamp(20px, 3.4vw, 48px)) 0;
	padding: 20px clamp(20px, 3.4vw, 48px);
}
body.woocommerce-edit-address .woocommerce-MyAccount-content button[name="save_address"] { background: var(--gilda-acc-terracotta) !important; border-color: var(--gilda-acc-terracotta) !important; color: var(--gilda-acc-cream) !important; margin: 0 !important; min-width: 260px; width: auto; }
body.woocommerce-edit-address .woocommerce-MyAccount-content button[name="save_address"]:hover { background: var(--gilda-acc-terracotta-900) !important; border-color: var(--gilda-acc-terracotta-900) !important; }
@media (max-width: 782px) {
	body.woocommerce-edit-address .woocommerce-address-fields__field-wrapper { grid-template-columns: minmax(0, 1fr); }
	body.woocommerce-edit-address .woocommerce-MyAccount-content button[name="save_address"] { min-width: 0; width: 100%; }
}

/* Pedidos: tabela num cartão claro; cabeçalho em tom creme; linha realçada ao passar o mouse */
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table {
	background: var(--gilda-acc-white);
	border: 1px solid var(--gilda-sand, #d9d3c2);
	border-collapse: separate;
	border-radius: 2px;
	border-spacing: 0;
	box-shadow: 0 1px 0 rgba(36, 26, 22, .03), 0 18px 40px -28px rgba(36, 26, 22, .22);
	overflow: hidden;
}
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table thead th { background: color-mix(in srgb, var(--gilda-acc-linen) 45%, var(--gilda-acc-cream)); color: var(--gilda-acc-ink-soft); font-size: 12.5px; padding-bottom: 16px; padding-top: 16px; }
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table tbody tr { transition: background .15s; }
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table tbody tr:hover { background: color-mix(in srgb, var(--gilda-acc-cream) 70%, #fff); }
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table .woocommerce-orders-table__cell-order-number a { font: 500 17px/1.2 var(--gilda-acc-sans); }
body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table .woocommerce-orders-table__cell-order-status { color: var(--gilda-acc-ink); font-family: var(--gilda-acc-sans); font-weight: 500; }
@media (max-width: 768px) {
	/* No celular a tabela vira lista: cada pedido é um cartão */
	body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table { background: transparent; border: 0; box-shadow: none; overflow: visible; }
	body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table tbody tr { background: var(--gilda-acc-white); border: 1px solid var(--gilda-sand, #d9d3c2); border-radius: 2px; box-shadow: 0 12px 30px -24px rgba(36, 26, 22, .3); display: block; margin: 0 0 14px; padding: 6px 14px; }
	body.woocommerce-account .woocommerce-MyAccount-content table.woocommerce-orders-table tbody tr:hover { background: var(--gilda-acc-white); }
}

/* Avisos da conta (ex.: "Nenhum pedido foi feito ainda", "Confirme seu e-mail") como cartões */
body.woocommerce-account .woocommerce-MyAccount-content > .wc-block-components-notice-banner,
body.woocommerce-account .woocommerce-MyAccount-content > .woocommerce-info,
body.woocommerce-account .woocommerce-MyAccount-content > .woocommerce-message {
	align-items: center;
	background: var(--gilda-acc-white) !important;
	border: 1px solid var(--gilda-sand, #d9d3c2) !important;
	border-left: 4px solid var(--gilda-acc-terracotta) !important;
	border-radius: 2px;
	box-shadow: 0 12px 30px -24px rgba(36, 26, 22, .28);
	box-sizing: border-box;
	color: var(--gilda-acc-ink);
	display: flex;
	flex-wrap: wrap;
	gap: 14px 20px;
	margin: 0 0 16px !important;
	padding: 22px 24px !important;
}
body.woocommerce-account .woocommerce-MyAccount-content > .wc-block-components-notice-banner > svg { display: none; }
body.woocommerce-account .woocommerce-MyAccount-content > .wc-block-components-notice-banner .wc-block-components-notice-banner__content { align-items: center; display: flex; flex: 1; flex-wrap: wrap; font: 400 18px/1.5 var(--gilda-acc-serif); gap: 14px 20px; justify-content: space-between; }
body.woocommerce-account .woocommerce-MyAccount-content > .wc-block-components-notice-banner .button { margin: 0 !important; order: 2; }
</style>
	<?php
}
add_action( 'wp_head', 'gilda_account_dashboard_styles', 99 );

/*
 * Título de cada aba dentro da coluna do conteúdo, alinhado ao cartão: a trilha "Minha conta / Aba" e o
 * título em serifa (12/2026: o título da página ficava solto em cima de tudo). O título da página do tema
 * (bloco post-title) some na conta logada; sem login (tela de entrar) ele continua.
 */
function gilda_account_head_parts(): array {
	$endpoint = function_exists( 'WC' ) && WC()->query ? (string) WC()->query->get_current_endpoint() : '';
	$endpoint = '' === $endpoint ? 'edit-account' : $endpoint;
	$tab      = 'view-order' === $endpoint ? 'orders' : $endpoint;
	$items    = function_exists( 'wc_get_account_menu_items' ) ? wc_get_account_menu_items() : array();
	// A trilha só ganha a aba dentro de um pedido ("Minha conta / Pedidos"): nas abas, repetiria o título.
	$trail = $tab !== $endpoint ? ( $items[ $tab ] ?? '' ) : '';
	if ( 'view-order' === $endpoint ) {
		/* translators: %s: número do pedido */
		$title = sprintf( __( 'pedido #%s', 'gilda' ), absint( get_query_var( 'view-order' ) ) );
	} else {
		$title = (string) WC()->query->get_endpoint_title( $endpoint );
		$title = '' !== $title ? $title : ( $items[ $tab ] ?? '' );
	}
	return array( $trail, mb_strtolower( $title ) );
}

add_action(
	'woocommerce_account_content',
	static function () {
		list( $trail, $title ) = gilda_account_head_parts();
		if ( '' === $title ) {
			return;
		}
		echo '<header class="gilda-account-head">';
		echo '<p class="gilda-account-head__trail">' . esc_html__( 'Minha conta', 'gilda' ) . ( $trail ? ' <span aria-hidden="true">/</span> ' . esc_html( $trail ) : '' ) . '</p>';
		echo '<h1 class="gilda-account-head__title">' . esc_html( $title ) . '</h1>';
		echo '</header>';
	},
	1 // antes dos avisos (prioridade 5) e do conteúdo da aba (10)
);

add_filter(
	'render_block_core/post-title',
	static function ( $html ) {
		return function_exists( 'is_account_page' ) && is_account_page() && is_user_logged_in() && ! is_admin() ? '' : $html;
	}
);

/*
 * Coluna da esquerda: "olá, {nome};" e o e-mail em cima do menu. O template de navegação do WooCommerce
 * continua o mesmo; os ganchos antes/depois dele abrem e fecham o <aside> que vira a coluna do grid.
 */
add_action(
	'woocommerce_before_account_navigation',
	static function () {
		$user = wp_get_current_user();
		$name = $user->first_name ? $user->first_name : $user->display_name;
		echo '<aside class="gilda-account-side">';
		if ( $user->exists() ) {
			echo '<div class="gilda-account-side__hello">';
			/* translators: %s: primeiro nome da cliente */
			echo '<p class="gilda-account-side__name">' . esc_html( sprintf( __( 'olá, %s', 'gilda' ), $name ) ) . '<span>;</span></p>';
			echo '<p class="gilda-account-side__email">' . esc_html( $user->user_email ) . '</p>';
			echo '</div>';
		}
	},
	1
);
add_action(
	'woocommerce_after_account_navigation',
	static function () {
		echo '</aside>';
		// No celular as abas rolam de lado: a ativa entra na tela, e o degradê some quando chega ao fim.
		?>
<script>
( function () {
	var nav = document.querySelector( '.woocommerce-MyAccount-navigation' );
	if ( ! nav ) { return; }
	var sync = function () { nav.classList.toggle( 'is-scrolled-end', nav.scrollLeft + nav.clientWidth >= nav.scrollWidth - 4 ); };
	var active = nav.querySelector( 'li.is-active' );
	if ( active && nav.scrollWidth > nav.clientWidth ) {
		nav.scrollLeft = active.offsetLeft - ( nav.clientWidth - active.offsetWidth ) / 2;
	}
	sync();
	nav.addEventListener( 'scroll', sync, { passive: true } );
	window.addEventListener( 'resize', sync );
} )();
</script>
		<?php
	},
	99
);

/**
 * Menu da conta: remove "Painel" e "Downloads".
 *
 * @param array $items Itens do menu de Minha conta.
 * @return array
 */
function gilda_account_menu_items( $items ) {
	unset( $items['dashboard'], $items['downloads'] );

	// "Detalhes da conta" em primeiro; depois pedidos, endereços e sair.
	$order   = array( 'edit-account', 'orders', 'edit-address', 'customer-logout' );
	$ordered = array();
	foreach ( $order as $key ) {
		if ( isset( $items[ $key ] ) ) {
			$ordered[ $key ] = $items[ $key ];
		}
	}
	// Preserva quaisquer outros itens (de plugins) no fim.
	foreach ( $items as $key => $label ) {
		if ( ! isset( $ordered[ $key ] ) ) {
			$ordered[ $key ] = $label;
		}
	}
	return $ordered;
}
add_filter( 'woocommerce_account_menu_items', 'gilda_account_menu_items' );

/**
 * Lista de pedidos da cliente: coluna "Peças" com as fotos do que foi comprado (até 3; com mais, 2 e "+N").
 * Cada foto leva ao pedido. Peça apagada da loja: imagem padrão do WooCommerce.
 */
// "Cancelar" (lista de pedidos e página do pedido) volta para a lista de pedidos. O WooCommerce mandava para a
// página inicial da conta, que aqui redireciona para "Detalhes da conta".
add_filter(
	'woocommerce_my_account_my_orders_actions',
	static function ( $actions, $order ) {
		if ( isset( $actions['cancel'] ) && $order instanceof WC_Order ) {
			$actions['cancel']['url'] = $order->get_cancel_order_url( wc_get_account_endpoint_url( 'orders' ) );
		}
		return $actions;
	},
	10,
	2
);

add_filter(
	'woocommerce_account_orders_columns',
	static function ( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order-number' === $key ) {
				$out['gilda-items'] = __( 'Peças', 'gilda' );
			}
		}
		return isset( $out['gilda-items'] ) ? $out : array( 'gilda-items' => __( 'Peças', 'gilda' ) ) + $columns;
	}
);

add_action(
	'woocommerce_my_account_my_orders_column_gilda-items',
	static function ( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$items = array_values( $order->get_items() );
		// Até 3 espaços: com até 3 peças, todas; com mais, 2 fotos e o "+N" (a tabela cabe na área da conta).
		$shown = array_slice( $items, 0, count( $items ) > 3 ? 2 : 3 );
		$url   = $order->get_view_order_url();
		echo '<div class="gilda-order-thumbs">';
		foreach ( $shown as $item ) {
			$product = $item->get_product();
			$name    = $item->get_name();
			$image   = $product ? $product->get_image( 'woocommerce_thumbnail', array( 'alt' => $name, 'loading' => 'lazy' ) ) : wc_placeholder_img( 'woocommerce_thumbnail', array( 'alt' => $name ) );
			printf(
				'<a class="gilda-order-thumb" href="%1$s" title="%2$s">%3$s</a>',
				esc_url( $url ),
				esc_attr( sprintf( '%s × %d', $name, $item->get_quantity() ) ),
				wp_kses_post( $image )
			);
		}
		$more = count( $items ) - count( $shown );
		if ( $more > 0 ) {
			printf(
				'<a class="gilda-order-thumbs__more" href="%1$s" title="%2$s">+%3$d</a>',
				esc_url( $url ),
				esc_attr( sprintf( /* translators: %d: number of other pieces */ _n( 'Mais %d peça', 'Mais %d peças', $more, 'gilda' ), $more ) ),
				(int) $more
			);
		}
		echo '</div>';
	}
);

/**
 * Página inicial da conta: abre em "Detalhes da conta" no lugar do painel.
 * A raiz /minha-conta/ (sem endpoint) redireciona para o endpoint edit-account.
 */
function gilda_account_default_endpoint() {
	if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
		return;
	}
	if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! is_user_logged_in() ) {
		return;
	}

	// Raiz da conta -> Detalhes da conta.
	if ( function_exists( 'is_wc_endpoint_url' ) && ! is_wc_endpoint_url() && function_exists( 'wc_get_account_endpoint_url' ) ) {
		// O link "Confirmar e-mail" do WooCommerce (?wc_verify_email_key=…&wc_verify_email_user=…) abre na raiz
		// e mostra ali o formulário de senha que confirma o e-mail. Redirecionar perdia a chave e nada era confirmado.
		if ( isset( $_GET['wc_verify_email_key'] ) || isset( $_GET['wc_verify_email_user'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		// Leva junto os avisos de resultado (ex.: ?wc_verify_notice=confirmed depois de confirmar o e-mail).
		$args = array_map( 'rawurlencode', array_map( 'sanitize_text_field', wp_unslash( $_GET ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		wp_safe_redirect( add_query_arg( $args, wc_get_account_endpoint_url( 'edit-account' ) ) );
		exit;
	}

	// Enderecos (visao geral) -> formulario de Endereco de entrega.
	if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' ) && function_exists( 'wc_get_endpoint_url' ) ) {
		global $wp;
		$sub = isset( $wp->query_vars['edit-address'] ) ? $wp->query_vars['edit-address'] : '';
		if ( '' === $sub ) {
			wp_safe_redirect( wc_get_endpoint_url( 'edit-address', 'shipping', wc_get_page_permalink( 'myaccount' ) ) );
			exit;
		}
	}
}
add_action( 'template_redirect', 'gilda_account_default_endpoint' );

/**
 * Remove Nome e Sobrenome dos formularios de endereco (apenas em Minha conta;
 * o checkout nao e afetado). Sem nome/sobrenome o endereco continua salvando.
 */
function gilda_account_address_remove_name( $fields ) {
    if ( is_admin() ) {
        return $fields;
    }
    if ( function_exists( 'is_account_page' ) && is_account_page()
        && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' ) ) {
        unset(
            $fields['first_name'], $fields['last_name'],
            $fields['shipping_first_name'], $fields['shipping_last_name'],
            $fields['billing_first_name'], $fields['billing_last_name']
        );
    }
    return $fields;
}
add_filter( 'woocommerce_shipping_fields', 'gilda_account_address_remove_name' );
add_filter( 'woocommerce_billing_fields', 'gilda_account_address_remove_name' );
add_filter( 'woocommerce_default_address_fields', 'gilda_account_address_remove_name' );

/**
 * Consulta o CEP (ViaCEP) e preenche rua, bairro, cidade e estado nos
 * formularios de endereco de Minha conta. A consulta roda no navegador.
 */
function gilda_account_cep_autofill() {
    if ( is_admin() ) {
        return;
    }
    if ( ! function_exists( 'is_account_page' ) || ! is_account_page()
        || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'edit-address' ) ) {
        return;
    }
    ?>
<script>
(function () {
    function digits(s) { return (s || '').replace(/[^0-9]/g, ''); }
    // force: o CEP mudou, então rua/bairro/cidade antigos são de outro endereço e são trocados.
    function fill(id, val, force) {
        var el = document.getElementById(id);
        if (el && val && (force || !el.value)) {
            el.value = val;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    function setState(prefix, uf) {
        var el = document.getElementById(prefix + 'state');
        if (!el || !uf) { return; }
        uf = uf.toUpperCase();
        if (window.jQuery) { window.jQuery(el).val(uf).trigger('change'); }
        else { el.value = uf; el.dispatchEvent(new Event('change', { bubbles: true })); }
    }
    function lookup(prefix) {
        var pc = document.getElementById(prefix + 'postcode');
        if (!pc) { return; }
        var cep = digits(pc.value);
        if (cep.length !== 8 || cep === pc.dataset.gildaCepDone) { return; }
        pc.dataset.gildaCepDone = cep;
        var force = cep !== pc.dataset.gildaCepFields;
        fetch('https://viacep.com.br/ws/' + cep + '/json/')
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || d.erro) { return; }
                if (digits(pc.value) !== cep) { return; } // digitou outro CEP enquanto a resposta vinha
                fill(prefix + 'address_1', d.logradouro, force);
                fill(prefix + 'neighborhood', d.bairro, force);
                fill(prefix + 'city', d.localidade, force);
                setState(prefix, d.uf);
                pc.dataset.gildaCepFields = cep;
                var num = document.getElementById(prefix + 'number');
                if (num && (force || !num.value)) { num.focus(); num.select(); }
            })
            .catch(function () {});
    }
    function bind() {
        ['shipping_', 'billing_'].forEach(function (prefix) {
            var pc = document.getElementById(prefix + 'postcode');
            if (pc && !pc.dataset.gildaCep) {
                pc.dataset.gildaCep = '1';
                pc.dataset.gildaCepFields = digits(pc.value); // CEP a que rua/bairro/cidade pertencem (o salvo, no início)
                pc.addEventListener('blur', function () { lookup(prefix); });
                pc.addEventListener('input', function () { if (digits(pc.value).length === 8) { lookup(prefix); } });
            }
        });
    }
    if (document.readyState !== 'loading') { bind(); }
    else { document.addEventListener('DOMContentLoaded', bind); }
})();
</script>
    <?php
}
add_action( 'wp_footer', 'gilda_account_cep_autofill', 99 );
