<?php
/**
 * "Faixa de avisos" (a faixa que rola no topo do site), editada em Dados da loja.
 *
 * A faixa mostra SÓ o que está cadastrado aqui: as frases, na ordem escolhida, e (se marcado) a frase
 * do cupom da "Promoção em destaque" no começo. Nada entra sozinho (nem o Instagram).
 *
 * Enquanto as donas não salvarem, vale a semente com as frases que o site já mostrava.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

const GILDA_FAIXA_OPTION = 'gilda_faixa';
const GILDA_FAIXA_MAX    = 12;
const GILDA_FAIXA_CHARS  = 90;

/**
 * Configuração da faixa.
 *
 * @return array{frases:string[],cupom:bool}
 */
function gilda_faixa(): array {
	$saved = get_option( GILDA_FAIXA_OPTION, null );
	if ( ! is_array( $saved ) ) {
		$instagram = function_exists( 'gilda_store_instagram_handle' ) ? gilda_store_instagram_handle( (string) gilda_store( 'instagram' ) ) : '';
		$saved     = array(
			'frases' => array_values( array_filter( array( 'Alfaiataria criativa — feito à mão em Curitiba/PR', 'Novas peças a cada capítulo', $instagram ? '@' . $instagram : '' ) ) ),
			'cupom'  => true,
		);
	}
	return array(
		'frases' => array_values( array_filter( array_map( 'strval', (array) ( $saved['frases'] ?? array() ) ), 'strlen' ) ),
		'cupom'  => ! empty( $saved['cupom'] ),
	);
}

/** Frases que a faixa mostra agora, na ordem. */
function gilda_faixa_messages(): array {
	$faixa    = gilda_faixa();
	$messages = $faixa['frases'];
	if ( $faixa['cupom'] && function_exists( 'gilda_promo_message' ) ) {
		$promo = gilda_promo_message();
		if ( '' !== $promo ) {
			array_unshift( $messages, $promo );
		}
	}
	return $messages;
}

/** Valida o que veio da tela. */
function gilda_faixa_sanitize( array $input ): array {
	$frases = array();
	foreach ( (array) ( $input['frases'] ?? array() ) as $frase ) {
		$frase = trim( sanitize_text_field( wp_unslash( (string) $frase ) ) );
		if ( '' !== $frase ) {
			$frases[] = mb_substr( $frase, 0, GILDA_FAIXA_CHARS );
		}
	}
	return array(
		'frases' => array_slice( $frases, 0, GILDA_FAIXA_MAX ),
		'cupom'  => ! empty( $input['cupom'] ),
	);
}

// A faixa entra no HTML guardado do catálogo: mudou, limpa.
add_action( 'update_option_' . GILDA_FAIXA_OPTION, static fn() => function_exists( 'gilda_catalog_cache_flush' ) && gilda_catalog_cache_flush() );
add_action( 'add_option_' . GILDA_FAIXA_OPTION, static fn() => function_exists( 'gilda_catalog_cache_flush' ) && gilda_catalog_cache_flush() );

/* Salva junto com o formulário de Dados da loja. */
add_action(
	'gilda_store_save',
	static function ( array $post ) {
		if ( isset( $post['gilda_faixa_present'] ) ) {
			update_option( GILDA_FAIXA_OPTION, gilda_faixa_sanitize( (array) ( $post['gilda_faixa'] ?? array() ) ), false );
		}
	}
);

/** Uma linha da lista (também usada como modelo para "+ Adicionar frase"). */
function gilda_faixa_row( string $value ): string {
	return '<li class="gilda-faixa__row">'
		. '<button type="button" class="gilda-faixa__handle" aria-label="Arrastar frase (ou setas para cima e para baixo)">⠿</button>'
		. '<input type="text" class="gilda-input" name="gilda_faixa[frases][]" value="' . esc_attr( $value ) . '" maxlength="' . GILDA_FAIXA_CHARS . '" placeholder="Ex.: Frete grátis para Curitiba" aria-label="Frase da faixa" />'
		. '<button type="button" class="gilda-faixa__remove" aria-label="Tirar esta frase">×</button>'
		. '</li>';
}

/* Cartão na coluna principal de Dados da loja. */
add_action(
	'gilda_store_main',
	static function () {
		$faixa = gilda_faixa();
		$promo = function_exists( 'gilda_promo_message' ) ? gilda_promo_message() : '';
		$promo_url = admin_url( 'admin.php?page=' . ( defined( 'GILDA_PROMO_PAGE' ) ? GILDA_PROMO_PAGE : 'gilda-promocao' ) );
		?>
		<section class="gilda-card gilda-faixa" id="gilda-faixa" aria-labelledby="gilda-faixa-t">
			<h2 id="gilda-faixa-t" class="gilda-h2">Faixa de avisos</h2>
			<p class="gilda-help">A faixa que rola no topo de todas as páginas. Ela mostra só as frases daqui, nesta ordem. Arraste pela alça para mudar a ordem.</p>
			<input type="hidden" name="gilda_faixa_present" value="1" />
			<label class="gilda-switch">
				<input type="checkbox" role="switch" name="gilda_faixa[cupom]" value="1" <?php checked( $faixa['cupom'] ); ?>>
				<span class="gilda-switch__track" aria-hidden="true"></span>
				<span>Começar pelo cupom da Promoção em destaque</span>
			</label>
			<p class="gilda-help gilda-faixa__promo">
				<?php if ( $promo ) : ?>
					Hoje o cupom diz: <strong><?php echo esc_html( $promo ); ?></strong>.
				<?php else : ?>
					Nenhum cupom escolhido: mesmo ligado, a faixa fica sem frase de cupom.
				<?php endif; ?>
				<a href="<?php echo esc_url( $promo_url ); ?>">Trocar o cupom</a>
			</p>
			<ol class="gilda-faixa__list">
				<?php
				foreach ( $faixa['frases'] as $frase ) {
					echo gilda_faixa_row( $frase ); // phpcs:ignore WordPress.Security.EscapeOutput -- montado com esc_attr.
				}
				?>
			</ol>
			<p class="gilda-faixa__empty"<?php echo $faixa['frases'] ? ' hidden' : ''; ?>>Nenhuma frase. Sem frases (e sem cupom), a faixa some do site.</p>
			<button type="button" class="gilda-btn gilda-btn--ghost gilda-faixa__add">+ Adicionar frase</button>
			<template id="gilda-faixa-row"><?php echo gilda_faixa_row( '' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></template>
			<p class="description">Até <?php echo (int) GILDA_FAIXA_MAX; ?> frases, de até <?php echo (int) GILDA_FAIXA_CHARS; ?> letras cada. Salve em "Salvar dados da loja".</p>
		</section>
		<?php
	}
);

/* Estilo e comportamento do cartão (só em Dados da loja). */
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'toplevel_page_gilda-dados-da-loja' !== $hook ) {
			return;
		}
		$css = '.gilda-faixa__list{display:flex;flex-direction:column;gap:10px;list-style:none;margin:0;padding:0}'
			. '.gilda-faixa__row{align-items:center;background:#fff;display:flex;gap:8px;margin:0}'
			. '.gilda-faixa__row .gilda-input{flex:1;min-width:0}'
			. '.gilda-faixa__handle,.gilda-faixa__remove{align-items:center;background:none;border:1px solid var(--g-sand);border-radius:2px;color:var(--g-graphite);cursor:grab;display:inline-flex;flex:none;font-size:18px;height:44px;justify-content:center;width:40px}'
			. '.gilda-faixa__remove{color:var(--g-err);cursor:pointer;font-size:22px}'
			. '.gilda-faixa__handle:hover,.gilda-faixa__remove:hover{border-color:var(--g-terra)}'
			. '.gilda-faixa__row.ui-sortable-helper{box-shadow:0 8px 20px rgba(0,0,0,.15)}'
			. '.gilda-faixa__placeholder{border:2px dashed var(--g-sand);height:44px;list-style:none}'
			. '.gilda-faixa__empty{color:var(--g-graphite);font-style:italic;margin:0}'
			. '.gilda-faixa__add{align-self:flex-start}'
			. '.gilda-faixa__promo a{margin-left:6px}';
		wp_add_inline_style( 'gilda-painel-ui', $css );
		$js = 'jQuery(function($){var $c=$("#gilda-faixa");if(!$c.length)return;var $l=$c.find(".gilda-faixa__list"),max=' . (int) GILDA_FAIXA_MAX . ';'
			. 'function sync(){var n=$l.children().length;$c.find(".gilda-faixa__empty").prop("hidden",n>0);$c.find(".gilda-faixa__add").prop("disabled",n>=max);}'
			. 'if($.fn.sortable){$l.sortable({handle:".gilda-faixa__handle",axis:"y",cancel:"input",placeholder:"gilda-faixa__placeholder",forcePlaceholderSize:true,tolerance:"pointer"});}'
			. '$l.on("keydown",".gilda-faixa__handle",function(e){if(e.key!=="ArrowUp"&&e.key!=="ArrowDown")return;e.preventDefault();var $r=$(this).closest("li");if(e.key==="ArrowUp"){$r.prev().before($r);}else{$r.next().after($r);}this.focus();});'
			. '$l.on("click",".gilda-faixa__remove",function(){var $r=$(this).closest("li"),$n=$r.next().length?$r.next():$r.prev();$r.remove();sync();($n.length?$n.find("input"):$c.find(".gilda-faixa__add")).trigger("focus");});'
			. '$c.on("click",".gilda-faixa__add",function(){if($l.children().length>=max)return;var $r=$($("#gilda-faixa-row").html());$l.append($r);sync();$r.find("input").trigger("focus");});sync();});';
		wp_add_inline_script( 'gilda-painel-media', $js );
	},
	20
);
