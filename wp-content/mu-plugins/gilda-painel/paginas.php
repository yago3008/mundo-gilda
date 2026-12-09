<?php
/**
 * Páginas de texto no painel, sem o editor de blocos do WordPress.
 *
 * Páginas só de texto (Dúvidas frequentes, Cuidados com as peças, Política de privacidade, Termos, Trocas)
 * abrem numa tela simples:
 * - "Perguntas e respostas" (Dúvidas frequentes): uma caixa por pergunta, com a resposta embaixo;
 * - "Texto" (as outras): uma caixa por seção, com título (opcional) e texto.
 * Em cada caixa: editar, apagar (com "desfazer"), subir, descer, arrastar; e "+ Adicionar" no fim.
 *
 * O texto aceita um formato simples: linha em branco separa parágrafos, "- " começa lista, "1. " lista
 * numerada, "> " destaque (citação), **negrito**, *itálico* e [texto do link](endereço). Códigos como
 * [gilda_loja campo=email] continuam funcionando. Ao salvar, a página vira blocos normais do WordPress
 * (títulos, parágrafos, listas e citações): o site mostra igual e o WordPress guarda a versão anterior.
 *
 * Telas da loja (carrinho, finalizar compra, minha conta, início, loja…) e páginas com outros blocos
 * (fotos, colunas, tabelas) continuam no editor do WordPress: esta tela só aparece quando dá para editar
 * sem perder nada.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

const GILDA_PAGINA_SCREEN = 'gilda-pagina';
const GILDA_PAGINA_KIND   = '_gilda_page_kind'; // 'faq' | 'text'

/** Blocos que a tela simples sabe ler e escrever. */
function gilda_pagina_simple_blocks(): array {
	return array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/separator' );
}

/**
 * A página cabe na tela simples? Só texto (os blocos acima), sem modelo próprio, sem ser página da loja.
 *
 * @param WP_Post $post Página.
 */
function gilda_pagina_is_simple( WP_Post $post ): bool {
	if ( 'page' !== $post->post_type || get_page_template_slug( $post ) ) {
		return false;
	}
	$shop = array_filter( array_map( 'intval', array( get_option( 'page_on_front' ), get_option( 'woocommerce_shop_page_id' ), get_option( 'woocommerce_cart_page_id' ), get_option( 'woocommerce_checkout_page_id' ), get_option( 'woocommerce_myaccount_page_id' ) ) ) );
	if ( in_array( (int) $post->ID, $shop, true ) ) {
		return false;
	}
	$content = trim( (string) $post->post_content );
	if ( '' === $content ) {
		// Página vazia: só as que nasceram aqui (as vazias do tema, como Início e Quem Cria, são feitas pelo modelo).
		return '' !== (string) get_post_meta( $post->ID, GILDA_PAGINA_KIND, true );
	}
	$check = static function ( array $blocks ) use ( &$check ): bool {
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				if ( '' !== trim( $block['innerHTML'] ) ) {
					return false; // HTML solto ou código fora de bloco (ex.: a página do rastreio)
				}
				continue;
			}
			if ( ! in_array( $block['blockName'], gilda_pagina_simple_blocks(), true ) || ! $check( $block['innerBlocks'] ) ) {
				return false;
			}
		}
		return true;
	};
	return $check( parse_blocks( $content ) );
}

/** Tipo da página: "faq" (perguntas e respostas) ou "text". */
function gilda_pagina_kind( WP_Post $post ): string {
	$kind = (string) get_post_meta( $post->ID, GILDA_PAGINA_KIND, true );
	if ( in_array( $kind, array( 'faq', 'text' ), true ) ) {
		return $kind;
	}
	return 'duvidas-frequentes' === $post->post_name ? 'faq' : 'text';
}

function gilda_pagina_url( int $page_id = 0, string $kind = '' ): string {
	$args = array( 'page' => GILDA_PAGINA_SCREEN );
	if ( $page_id ) {
		$args['pagina'] = $page_id;
	}
	if ( $kind ) {
		$args['tipo'] = $kind;
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/* ---------- HTML dos blocos <-> texto simples ---------- */

/** Trecho de HTML (dentro de um parágrafo, item de lista, título) → texto simples. */
function gilda_pagina_inline_to_text( string $html ): string {
	$html = preg_replace( '~<br\s*/?>~i', "\n", $html );
	$html = preg_replace_callback(
		'~<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>~is',
		static fn( $m ) => '[' . trim( wp_strip_all_tags( $m[3] ) ) . '](' . html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) . ')',
		$html
	);
	$html = preg_replace( '~</?(strong|b)\b[^>]*>~i', '**', $html );
	$html = preg_replace( '~</?(em|i)\b[^>]*>~i', '*', $html );
	return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
}

/** Texto simples (uma linha ou parágrafo) → HTML seguro. */
function gilda_pagina_text_to_inline( string $text ): string {
	$links = array();
	// Links primeiro (o endereço não passa pelo esc_html do resto).
	$text = preg_replace_callback(
		'~\[([^\]\n]+)\]\(([^)\s]+)\)~',
		static function ( $m ) use ( &$links ) {
			$key           = "\x01" . count( $links ) . "\x01";
			$links[ $key ] = '<a href="' . esc_url( $m[2] ) . '">' . esc_html( $m[1] ) . '</a>';
			return $key;
		},
		$text
	);
	$html = esc_html( $text );
	$html = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html );
	$html = preg_replace( '/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/s', '<em>$1</em>', $html );
	$html = strtr( $html, $links );
	return str_replace( "\n", '<br>', $html );
}

/** Blocos de uma seção (sem o título) → texto simples. */
function gilda_pagina_blocks_to_text( array $blocks ): string {
	$parts = array();
	foreach ( $blocks as $block ) {
		switch ( $block['blockName'] ) {
			case 'core/paragraph':
				$text = gilda_pagina_inline_to_text( preg_replace( '~^\s*<p\b[^>]*>|</p>\s*$~i', '', $block['innerHTML'] ) );
				if ( '' !== $text ) {
					$parts[] = $text;
				}
				break;
			case 'core/list':
				$ordered = ! empty( $block['attrs']['ordered'] ) || str_contains( $block['innerHTML'], '<ol' );
				$items   = array();
				$n       = 0;
				$html    = $block['innerBlocks'] ? implode( '', array_map( static fn( $b ) => $b['innerHTML'], $block['innerBlocks'] ) ) : $block['innerHTML'];
				if ( preg_match_all( '~<li\b[^>]*>(.*?)</li>~is', $html, $m ) ) {
					foreach ( $m[1] as $li ) {
						$items[] = ( $ordered ? ( ++$n ) . '. ' : '- ' ) . str_replace( "\n", ' ', gilda_pagina_inline_to_text( $li ) );
					}
				}
				if ( $items ) {
					$parts[] = implode( "\n", $items );
				}
				break;
			case 'core/quote':
				$inner = gilda_pagina_blocks_to_text( $block['innerBlocks'] );
				if ( '' === $inner ) {
					$inner = gilda_pagina_inline_to_text( $block['innerHTML'] );
				}
				if ( '' !== $inner ) {
					$parts[] = implode( "\n", array_map( static fn( $l ) => '' === trim( $l ) ? '>' : '> ' . $l, explode( "\n", $inner ) ) );
				}
				break;
			case 'core/separator':
				$parts[] = '---';
				break;
		}
	}
	return implode( "\n\n", $parts );
}

/**
 * Página → itens da tela: [ [ 'title' => …, 'body' => … ], … ] e o nível dos títulos (2 ou 3).
 *
 * @param WP_Post $post Página.
 * @return array{items: array<int, array{title: string, body: string}>, level: int}
 */
function gilda_pagina_items( WP_Post $post ): array {
	$items   = array();
	$current = array( 'title' => '', 'blocks' => array() );
	$levels  = array();
	foreach ( parse_blocks( (string) $post->post_content ) as $block ) {
		if ( null === $block['blockName'] ) {
			continue;
		}
		if ( 'core/heading' === $block['blockName'] ) {
			if ( '' !== $current['title'] || $current['blocks'] ) {
				$items[] = $current;
			}
			$levels[] = (int) ( $block['attrs']['level'] ?? 2 );
			$current  = array( 'title' => str_replace( "\n", ' ', gilda_pagina_inline_to_text( $block['innerHTML'] ) ), 'blocks' => array() );
			continue;
		}
		$current['blocks'][] = $block;
	}
	if ( '' !== $current['title'] || $current['blocks'] ) {
		$items[] = $current;
	}
	$out = array_map( static fn( $i ) => array( 'title' => $i['title'], 'body' => gilda_pagina_blocks_to_text( $i['blocks'] ) ), $items );
	$level = $levels ? (int) array_search( max( array_count_values( $levels ) ), array_count_values( $levels ), true ) : ( 'faq' === gilda_pagina_kind( $post ) ? 3 : 2 );
	return array( 'items' => $out, 'level' => in_array( $level, array( 2, 3, 4 ), true ) ? $level : 2 );
}

/** Texto simples de uma seção → blocos do WordPress. */
function gilda_pagina_text_to_blocks( string $text ): string {
	$text   = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$chunks = preg_split( "/\n\s*\n/", trim( $text ) );
	$out    = array();
	foreach ( $chunks as $chunk ) {
		$lines = array_values( array_filter( array_map( 'rtrim', explode( "\n", $chunk ) ), static fn( $l ) => '' !== trim( $l ) ) );
		if ( ! $lines ) {
			continue;
		}
		if ( 1 === count( $lines ) && preg_match( '/^-{3,}$/', trim( $lines[0] ) ) ) {
			$out[] = "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";
			continue;
		}
		$all = static fn( string $re ) => count( array_filter( $lines, static fn( $l ) => preg_match( $re, ltrim( $l ) ) ) ) === count( $lines );
		if ( $all( '/^[-•*]\s+/' ) || $all( '/^\d+[.)]\s+/' ) ) {
			$ordered = $all( '/^\d+[.)]\s+/' );
			$lis     = array_map( static fn( $l ) => "<!-- wp:list-item -->\n<li>" . gilda_pagina_text_to_inline( preg_replace( '/^([-•*]|\d+[.)])\s+/', '', ltrim( $l ) ) ) . "</li>\n<!-- /wp:list-item -->", $lines );
			$tag     = $ordered ? 'ol' : 'ul';
			$out[]   = '<!-- wp:list' . ( $ordered ? ' {"ordered":true}' : '' ) . " -->\n<{$tag} class=\"wp-block-list\">" . implode( "\n", $lis ) . "</{$tag}>\n<!-- /wp:list -->";
			continue;
		}
		if ( $all( '/^>/' ) ) {
			$inner = implode( "\n", array_map( static fn( $l ) => preg_replace( '/^>\s?/', '', ltrim( $l ) ), $lines ) );
			$out[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . gilda_pagina_text_to_blocks( $inner ) . "</blockquote>\n<!-- /wp:quote -->";
			continue;
		}
		$out[] = "<!-- wp:paragraph -->\n<p>" . gilda_pagina_text_to_inline( implode( "\n", $lines ) ) . "</p>\n<!-- /wp:paragraph -->";
	}
	return implode( "\n\n", $out );
}

/** Itens da tela → conteúdo da página (blocos). */
function gilda_pagina_build( array $items, int $level ): string {
	$out = array();
	foreach ( $items as $item ) {
		$title = trim( (string) ( $item['title'] ?? '' ) );
		$body  = (string) ( $item['body'] ?? '' );
		if ( '' === $title && '' === trim( $body ) ) {
			continue;
		}
		if ( '' !== $title ) {
			$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
			$out[] = "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">" . gilda_pagina_text_to_inline( str_replace( "\n", ' ', $title ) ) . "</h{$level}>\n<!-- /wp:heading -->";
		}
		$blocks = gilda_pagina_text_to_blocks( $body );
		if ( '' !== $blocks ) {
			$out[] = $blocks;
		}
	}
	return implode( "\n\n", $out );
}

/* ---------- Registro, redirecionamentos e links ---------- */

add_action(
	'admin_menu',
	static function () {
		$hook = add_submenu_page( '', 'Editar página', 'Editar página', 'edit_pages', GILDA_PAGINA_SCREEN, 'gilda_pagina_screen' );
		add_action( 'load-' . $hook, 'gilda_pagina_load' );
	}
);

// Menu "Páginas" aceso nesta tela.
add_filter(
	'parent_file',
	static function ( $parent_file ) {
		global $plugin_page, $submenu_file;
		if ( GILDA_PAGINA_SCREEN === $plugin_page ) {
			$submenu_file = 'edit.php?post_type=page'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			return 'edit.php?post_type=page';
		}
		return $parent_file;
	},
	100
);

/** A dona edita as páginas de texto aqui ("Editar", o título na lista e "Adicionar página"). */
add_filter(
	'get_edit_post_link',
	static function ( $link, $post_id ) {
		if ( ! is_admin() || ! gilda_is_owner() || 'page' !== get_post_type( $post_id ) ) {
			return $link;
		}
		$post = get_post( $post_id );
		return $post && gilda_pagina_is_simple( $post ) ? gilda_pagina_url( (int) $post_id ) : $link;
	},
	10,
	2
);
add_action(
	'load-post.php',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! gilda_is_owner() || ! $id || isset( $_GET['classic'] ) || 'edit' !== ( $_GET['action'] ?? '' ) ) {
			return;
		}
		// phpcs:enable
		$post = get_post( $id );
		if ( $post && gilda_pagina_is_simple( $post ) ) {
			wp_safe_redirect( gilda_pagina_url( $id ) );
			exit;
		}
	}
);
add_action(
	'load-post-new.php',
	static function () {
		if ( gilda_is_owner() && 'page' === ( $_GET['post_type'] ?? '' ) && ! isset( $_GET['classic'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( gilda_pagina_url() );
			exit;
		}
	}
);

// Lista de páginas: coluna "Como edita".
add_filter(
	'manage_page_posts_columns',
	static function ( $columns ) {
		if ( ! gilda_is_owner() ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['gilda_kind'] = 'Como edita';
			}
		}
		return $out;
	}
);
add_action(
	'manage_page_posts_custom_column',
	static function ( $column, $post_id ) {
		if ( 'gilda_kind' !== $column ) {
			return;
		}
		$post = get_post( $post_id );
		if ( $post && gilda_pagina_is_simple( $post ) ) {
			echo '<span class="gilda-tag gilda-tag--ok">' . esc_html( 'faq' === gilda_pagina_kind( $post ) ? 'Perguntas e respostas' : 'Texto' ) . '</span>';
		} else {
			echo '<span class="gilda-tag">Tela da loja</span>';
		}
	},
	10,
	2
);

/* ---------- Tela ---------- */

function gilda_pagina_load(): void {
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		gilda_pagina_save();
		exit;
	}
	gilda_painel_enqueue_ui();
	wp_enqueue_style( 'gilda-paginas', GILDA_PAINEL_URL . 'assets/paginas.css', array( 'gilda-painel-ui' ), gilda_painel_ver( 'assets/paginas.css' ) );
	wp_enqueue_script( 'gilda-paginas', GILDA_PAINEL_URL . 'assets/paginas.js', array( 'jquery', 'jquery-ui-sortable' ), gilda_painel_ver( 'assets/paginas.js' ), true );
}

function gilda_pagina_save(): void {
	check_admin_referer( 'gilda_pagina_save' );
	$id   = absint( $_POST['page_id'] ?? 0 );
	$post = $id ? get_post( $id ) : null;
	if ( $id && ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $id ) || ! gilda_pagina_is_simple( $post ) ) ) {
		wp_die( 'Esta página não pode ser editada aqui.', 403 );
	}
	if ( ! $id && ! current_user_can( 'edit_pages' ) ) {
		wp_die( 'Sem permissão.', 403 );
	}
	$kind  = 'faq' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ) ? 'faq' : 'text';
	$level = min( 4, max( 2, absint( $_POST['level'] ?? ( 'faq' === $kind ? 3 : 2 ) ) ) );
	$items = array();
	foreach ( (array) wp_unslash( $_POST['items'] ?? array() ) as $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cada campo é tratado abaixo.
		$items[] = array(
			'title' => sanitize_text_field( (string) ( $raw['title'] ?? '' ) ),
			'body'  => sanitize_textarea_field( (string) ( $raw['body'] ?? '' ) ),
		);
	}
	$title  = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
	$action = sanitize_key( wp_unslash( $_POST['gilda_action'] ?? 'publish' ) );
	$status = 'draft' === $action || ! current_user_can( 'publish_pages' ) ? 'draft' : 'publish';
	$data   = array(
		'post_type'    => 'page',
		'post_title'   => '' !== $title ? $title : 'Página sem título',
		'post_content' => gilda_pagina_build( $items, $level ),
		'post_status'  => $status,
	);
	if ( $id ) {
		$data['ID'] = $id;
	}
	$saved = $id ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $saved ) ) {
		wp_die( esc_html( $saved->get_error_message() ) );
	}
	update_post_meta( (int) $saved, GILDA_PAGINA_KIND, $kind );
	wp_safe_redirect( add_query_arg( 'salvo', $status, gilda_pagina_url( (int) $saved ) ) );
	exit;
}

/** Uma caixa (pergunta/seção). Também serve de modelo para o "+ Adicionar". */
function gilda_pagina_item_html( string $kind, $index, string $title, string $body ): string {
	$faq = 'faq' === $kind;
	ob_start();
	?>
	<li class="gilda-pg-item" data-gilda-pg-item>
		<div class="gilda-pg-item__bar">
			<span class="gilda-pg-item__handle" aria-hidden="true" title="Arraste para mudar a ordem"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg></span>
			<span class="gilda-pg-item__num" data-gilda-pg-num></span>
			<span class="gilda-pg-item__tools">
				<button type="button" class="gilda-pg-tool" data-gilda-pg-move="up" aria-label="Subir"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg></button>
				<button type="button" class="gilda-pg-tool" data-gilda-pg-move="down" aria-label="Descer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
				<button type="button" class="gilda-pg-tool gilda-pg-tool--del" data-gilda-pg-remove><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14M10 11v6M14 11v6M7 7l1 12a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1l1-12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>Apagar</button>
			</span>
		</div>
		<label class="gilda-label"><?php echo $faq ? 'Pergunta' : 'Título da seção <span class="gilda-pg-opt">(opcional)</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- texto fixo ?>
			<input type="text" class="gilda-input gilda-pg-item__title" name="items[<?php echo esc_attr( (string) $index ); ?>][title]" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $faq ? 'Ex.: Qual é o prazo de entrega?' : 'Ex.: Como lavar' ); ?>" <?php echo $faq ? 'required' : ''; ?> />
		</label>
		<label class="gilda-label"><?php echo $faq ? 'Resposta' : 'Texto'; ?>
			<textarea class="gilda-input gilda-pg-item__body" name="items[<?php echo esc_attr( (string) $index ); ?>][body]" rows="<?php echo esc_attr( (string) max( 3, min( 14, substr_count( $body, "\n" ) + 2 ) ) ); ?>"><?php echo esc_textarea( $body ); ?></textarea>
		</label>
	</li>
	<?php
	return (string) ob_get_clean();
}

function gilda_pagina_screen(): void {
	$id   = isset( $_GET['pagina'] ) ? absint( $_GET['pagina'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$post = $id ? get_post( $id ) : null;
	if ( $id && ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) ) {
		wp_die( 'Página não encontrada.' );
	}
	if ( $post && ! gilda_pagina_is_simple( $post ) ) {
		echo '<div class="wrap gilda-panel"><p class="gilda-notice">Esta página tem partes da loja (ou fotos e colunas) e é editada no editor do WordPress. <a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit&classic=1' ) ) . '">Abrir no editor do WordPress</a></p></div>';
		return;
	}
	$asked = sanitize_key( wp_unslash( $_GET['tipo'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$kind  = $post ? gilda_pagina_kind( $post ) : ( 'faq' === $asked ? 'faq' : 'text' );
	$data  = $post ? gilda_pagina_items( $post ) : array( 'items' => array(), 'level' => 'faq' === $kind ? 3 : 2 );
	$items = $data['items'] ? $data['items'] : array( array( 'title' => '', 'body' => '' ) );
	$faq   = 'faq' === $kind;
	$live  = $post && 'publish' === $post->post_status;
	$saved = sanitize_key( wp_unslash( $_GET['salvo'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<div class="wrap gilda-panel gilda-pg">
		<header class="gilda-page-head">
			<a class="gilda-back" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>">← Páginas</a>
			<h1 class="gilda-display"><?php echo $post ? esc_html( mb_strtolower( get_the_title( $post ) ) ) . ';' : 'nova página;'; ?></h1>
			<p class="gilda-lead"><?php echo $faq ? 'Cada caixa é uma pergunta com a resposta embaixo. Arraste ou use as setas para mudar a ordem.' : 'Cada caixa é uma parte da página: um título (se quiser) e o texto. Arraste ou use as setas para mudar a ordem.'; ?></p>
		</header>

		<?php if ( 'publish' === $saved ) : ?>
			<div class="gilda-notice gilda-notice--ok" role="status"><p>Página salva: já está no site. <a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener">Ver no site ↗</a></p></div>
		<?php elseif ( 'draft' === $saved ) : ?>
			<div class="gilda-notice gilda-notice--ok" role="status"><p>Rascunho salvo. A página ainda não aparece no site.</p></div>
		<?php endif; ?>

		<?php if ( ! $post && ! $asked ) : ?>
			<section class="gilda-card gilda-pg-choose" aria-labelledby="gilda-pg-choose-t">
				<h2 id="gilda-pg-choose-t" class="gilda-h2">Que tipo de página?</h2>
				<div class="gilda-pg-choose__opts">
					<a class="gilda-pg-choose__opt" href="<?php echo esc_url( gilda_pagina_url( 0, 'text' ) ); ?>"><strong>Texto</strong><span>Partes com título e texto: cuidados, políticas, sobre a marca.</span></a>
					<a class="gilda-pg-choose__opt" href="<?php echo esc_url( gilda_pagina_url( 0, 'faq' ) ); ?>"><strong>Perguntas e respostas</strong><span>Uma pergunta por caixa, com a resposta embaixo.</span></a>
				</div>
			</section>
		</div>
			<?php
			return;
		endif;
		?>

		<form method="post" class="gilda-edit" id="gilda-pg-form">
			<?php wp_nonce_field( 'gilda_pagina_save' ); ?>
			<input type="hidden" name="page_id" value="<?php echo (int) $id; ?>" />
			<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>" />
			<input type="hidden" name="level" value="<?php echo (int) $data['level']; ?>" />
			<div class="gilda-edit__main">
				<section class="gilda-card" aria-labelledby="gilda-pg-name">
					<h2 id="gilda-pg-name" class="gilda-h2">A página</h2>
					<label class="gilda-label">Nome da página
						<input type="text" name="title" class="gilda-input gilda-input--serif" required value="<?php echo esc_attr( $post ? $post->post_title : '' ); ?>" placeholder="<?php echo esc_attr( $faq ? 'Ex.: Dúvidas frequentes' : 'Ex.: Cuidados com as peças' ); ?>" />
					</label>
				</section>

				<section class="gilda-card" aria-labelledby="gilda-pg-items-t">
					<div class="gilda-card__intro">
						<h2 id="gilda-pg-items-t" class="gilda-h2"><?php echo $faq ? 'Perguntas' : 'Conteúdo'; ?></h2>
						<span data-gilda-pg-count></span>
					</div>
					<ol class="gilda-pg-list" data-gilda-pg-list data-kind="<?php echo esc_attr( $kind ); ?>">
						<?php
						foreach ( $items as $i => $item ) {
							echo gilda_pagina_item_html( $kind, $i, $item['title'], $item['body'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado com esc_* acima.
						}
						?>
					</ol>
					<div class="gilda-pg-undo" data-gilda-pg-undo hidden role="status"><span data-gilda-pg-undo-text></span> <button type="button" class="gilda-link" data-gilda-pg-undo-btn>Desfazer</button></div>
					<button type="button" class="gilda-btn gilda-btn--dashed" data-gilda-pg-add><?php echo $faq ? '+ Adicionar pergunta' : '+ Adicionar seção'; ?></button>
					<template data-gilda-pg-template><?php echo gilda_pagina_item_html( $kind, '__i__', '', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></template>
				</section>
			</div>

			<aside class="gilda-edit__side">
				<section class="gilda-card gilda-publish" aria-labelledby="gilda-pg-pub">
					<h2 id="gilda-pg-pub" class="gilda-h2">Publicar</h2>
					<span class="gilda-publish__status">Situação: <strong><?php echo $live ? 'no site' : 'rascunho'; ?></strong></span>
					<button type="submit" name="gilda_action" value="publish" class="gilda-btn gilda-btn--big"><?php echo $live ? 'Salvar alterações;' : 'Publicar página;'; ?></button>
					<button type="submit" name="gilda_action" value="draft" class="gilda-btn gilda-btn--ghost gilda-btn--block" formnovalidate><?php echo $live ? 'Tirar do site (rascunho)' : 'Salvar rascunho'; ?></button>
					<?php if ( $post ) : ?>
						<p class="gilda-publish__note"><a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php echo $live ? 'Ver no site ↗' : 'Pré-visualizar ↗'; ?></a><?php echo current_user_can( 'manage_options' ) ? ' · <a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit&classic=1' ) ) . '">editor do WordPress</a>' : ''; ?></p>
					<?php endif; ?>
				</section>
				<section class="gilda-card gilda-pg-help" aria-labelledby="gilda-pg-help-t">
					<h2 id="gilda-pg-help-t" class="gilda-h2">Como escrever</h2>
					<div class="gilda-pg-help__head" aria-hidden="true"><span>Você escreve</span><span>Fica assim</span></div>
					<ul class="gilda-pg-help__rows">
						<li><span class="gilda-pg-help__in"><code>**negrito**</code><code>*itálico*</code></span><span class="gilda-pg-help__out"><span class="gilda-pg-help__ul gilda-pg-help__plain"><strong>negrito</strong><em>itálico</em></span></span></li>
						<li><span class="gilda-pg-help__in"><code>[loja](https://…)</code></span><span class="gilda-pg-help__out"><span class="gilda-pg-help__link">loja</span></span></li>
						<li><span class="gilda-pg-help__in"><code>- item</code><code>- item</code></span><span class="gilda-pg-help__out"><span class="gilda-pg-help__ul"><span>item</span><span>item</span></span></span></li>
						<li><span class="gilda-pg-help__in"><code>1. passo</code><code>2. passo</code></span><span class="gilda-pg-help__out"><span class="gilda-pg-help__ol"><span>passo</span><span>passo</span></span></span></li>
						<li><span class="gilda-pg-help__in"><code>&gt; recado</code></span><span class="gilda-pg-help__out"><span class="gilda-pg-help__quote">recado</span></span></li>
					</ul>
					<p class="gilda-pg-help__tip"><strong>Linha em branco</strong> entre dois trechos começa um parágrafo novo.</p>
				</section>
			</aside>
		</form>
	</div>
	<?php
}

/** Título da aba do navegador. */
add_filter(
	'admin_title',
	static function ( $title ) {
		global $plugin_page;
		if ( GILDA_PAGINA_SCREEN !== $plugin_page ) {
			return $title;
		}
		$id = isset( $_GET['pagina'] ) ? absint( $_GET['pagina'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		return ( $id ? get_the_title( $id ) : 'Nova página' ) . ' ‹ GILDA;';
	}
);
