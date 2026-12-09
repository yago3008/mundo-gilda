<?php
/**
 * Visual GILDA; do painel.
 *
 * - Para todos: as telas do painel (Início, Dados da loja, Capítulos, Nova peça) usam assets/painel.css.
 * - Só para a Dona da loja (gilda_dona): o wp-admin inteiro ganha a cara do protótipo
 *   (painel-proto/*.dc.html): menu terracota com "GILDA;" e "Ver o site ↗ / nome · Sair", fundo creme,
 *   cartões brancos com borda areia, sem a barra de cima no computador, sem rodapé do WordPress,
 *   ajuda, opções de tela e avisos de atualização/plugins. O administrador continua com o WordPress padrão.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

/** CSS das telas do painel (e as fontes do tema). */
function gilda_painel_enqueue_ui(): void {
	wp_enqueue_style( 'gilda-painel-ui', GILDA_PAINEL_URL . 'assets/painel.css', array(), gilda_painel_ver( 'assets/painel.css' ) );
	wp_add_inline_style( 'gilda-painel-ui', gilda_painel_fonts_css() );
}

add_filter(
	'admin_body_class',
	static fn( $classes ) => gilda_is_owner() ? $classes . ' gilda-owner' : $classes
);

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		gilda_painel_enqueue_ui();
		wp_enqueue_style( 'gilda-owner', GILDA_PAINEL_URL . 'assets/owner.css', array( 'gilda-painel-ui' ), gilda_painel_ver( 'assets/owner.css' ) );
		wp_enqueue_style( 'gilda-media-modal', GILDA_PAINEL_URL . 'assets/media-modal.css', array( 'gilda-owner', 'media-views' ), gilda_painel_ver( 'assets/media-modal.css' ) ); // janela de fotos
		// Avisos em toast (verde/vermelho/tinta), no canto de baixo.
		wp_enqueue_style( 'gilda-avisos', GILDA_PAINEL_URL . 'assets/avisos.css', array( 'gilda-owner' ), gilda_painel_ver( 'assets/avisos.css' ) );
		wp_enqueue_script( 'gilda-avisos', GILDA_PAINEL_URL . 'assets/avisos.js', array( 'common' ), gilda_painel_ver( 'assets/avisos.js' ), true );
		// Seletor de cor da GILDA; (HEX/RGB, copiar e colar) no lugar do seletor do navegador.
		wp_enqueue_style( 'gilda-cor', GILDA_PAINEL_URL . 'assets/cor.css', array( 'gilda-owner' ), gilda_painel_ver( 'assets/cor.css' ) );
		wp_enqueue_script( 'gilda-cor', GILDA_PAINEL_URL . 'assets/cor.js', array(), gilda_painel_ver( 'assets/cor.js' ), true );
		// Busca da janela de fotos com texto de exemplo (no celular o rótulo "Pesquisar mídia" some).
		wp_add_inline_script( 'media-views', "if(window.wp&&wp.media&&wp.media.view&&wp.media.view.Search){var a=wp.media.view.Search.prototype.attributes;wp.media.view.Search.prototype.attributes=Object.assign({},typeof a==='function'?a():a,{placeholder:'Buscar foto pelo nome'});}" );
		// Avisos e confirmações da GILDA; no lugar de alert/confirm/prompt do navegador. No <head>, antes
		// dos scripts do WordPress e do WooCommerce.
		wp_enqueue_script( 'gilda-owner', GILDA_PAINEL_URL . 'assets/owner.js', array(), gilda_painel_ver( 'assets/owner.js' ), false );
	}
);

/** Pé do menu: quem está no painel (inicial, nome e e-mail) e o botão "Sair". */
add_action(
	'adminmenu',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		$user = wp_get_current_user();
		$name = $user->first_name ? $user->first_name : $user->display_name;
		printf(
			'<li class="gilda-menu-foot"><span class="gilda-menu-foot__avatar" aria-hidden="true">%1$s</span><span class="gilda-menu-foot__who"><strong>%2$s</strong><small>%3$s</small></span><a class="gilda-menu-foot__out" href="%4$s"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>Sair</a></li>',
			esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ),
			esc_html( $name ),
			esc_html( $user->user_email ),
			esc_url( wp_logout_url( wp_login_url() ) )
		);
	}
);

add_filter( 'admin_footer_text', static fn( $text ) => gilda_is_owner() ? '' : $text, 99 );
add_filter( 'update_footer', static fn( $text ) => gilda_is_owner() ? '' : $text, 99 );
add_filter( 'screen_options_show_screen', static fn( $show ) => gilda_is_owner() ? false : $show, 99 );

add_action(
	'current_screen',
	static function ( $screen ) {
		if ( gilda_is_owner() && $screen ) {
			$screen->remove_help_tabs();
			$screen->set_help_sidebar( '' );
		}
	},
	99
);

/**
 * Avisos: para a dona, só os do próprio painel (arquivos de gilda-painel/). Some tudo o que é
 * atualização, propaganda de plugin e aviso técnico do WooCommerce. As mensagens de "salvo" das telas
 * do WordPress não passam por aqui e continuam aparecendo.
 */
add_action(
	'in_admin_header',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		global $wp_filter;
		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $id => $callback ) {
					if ( ! gilda_is_painel_callback( $callback['function'] ) ) {
						remove_action( $hook, $callback['function'], $priority );
					}
				}
			}
		}
	},
	PHP_INT_MAX
);

/**
 * A função foi escrita neste plugin?
 *
 * @param callable $fn Callback.
 * @return bool
 */
function gilda_is_painel_callback( $fn ): bool {
	try {
		if ( is_string( $fn ) && function_exists( $fn ) ) {
			$ref = new ReflectionFunction( $fn );
		} elseif ( $fn instanceof Closure ) {
			$ref = new ReflectionFunction( $fn );
		} elseif ( is_array( $fn ) && 2 === count( $fn ) ) {
			$ref = new ReflectionMethod( $fn[0], $fn[1] );
		} else {
			return false;
		}
		return str_starts_with( wp_normalize_path( (string) $ref->getFileName() ), wp_normalize_path( GILDA_PAINEL_DIR ) );
	} catch ( ReflectionException $e ) {
		return false;
	}
}

/** Lista de peças da dona: sem colunas técnicas (SKU, marcas, tags, data). */
add_filter(
	'hidden_columns',
	static function ( $hidden, $screen ) {
		if ( gilda_is_owner() && $screen && 'edit-product' === $screen->id ) {
			$hidden = array_unique( array_merge( (array) $hidden, array( 'sku', 'product_brand', 'taxonomy-product_brand', 'product_tag', 'date' ) ) );
		}
		return $hidden;
	},
	10,
	2
);

/* O painel da dona usa as cores da GILDA;, por cima do esquema "Padrão" do WordPress
   (os esquemas azul/roxo/etc. pintavam o submenu por baixo). */
add_filter( 'get_user_option_admin_color', static fn( $color ) => gilda_is_owner() ? 'fresh' : $color, 99 );

/*
 * O menu da dona nunca "recolhe" no computador: o WordPress encolhe o menu (auto-fold) entre 783 e
 * 960 px, o que espremia os nomes. No celular (até 782 px) o comportamento do WordPress continua.
 */
add_action(
	'in_admin_header',
	static function () {
		if ( ! gilda_is_owner() ) {
			return;
		}
		?>
		<script>
		( function () {
			var body = document.body, wide = window.matchMedia( '(min-width: 783px)' );
			function sync() { body.classList.toggle( 'auto-fold', ! wide.matches ); body.classList.remove( 'folded' ); }
			sync();
			if ( wide.addEventListener ) { wide.addEventListener( 'change', sync ); }
		} )();
		</script>
		<?php
	},
	0
);
