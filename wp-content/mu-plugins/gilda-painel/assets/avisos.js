/**
 * Painel GILDA;: avisos viram toasts (canto de baixo, à direita; no celular, embaixo, na largura toda).
 *
 * Pega os avisos das telas das donas (.gilda-notice do painel e os avisos do WordPress e do WooCommerce no
 * alto da tela) e põe cada um num toast com cor forte: verde para "deu certo", vermelho para erro, tinta
 * para informação e aviso. O aviso original vai inteiro para dentro do toast (com os links, como "Ver na
 * loja ↗", e as mesmas classes), só muda de lugar.
 * - Sucesso some sozinho depois de alguns segundos (pausa com o mouse em cima ou com o foco dentro).
 * - Erro, aviso e informação ficam até a dona fechar.
 * - Ficam onde estão: dicas do painel (.gilda-tip), o aviso de manutenção (fixo em todas as telas) e
 *   avisos que pertencem a um lugar da tela (.inline, dentro de caixas, janelas e formulários).
 * Leitores de tela: role="status" (ou "alert" no erro) num lugar que já existe quando o toast entra.
 */
( function () {
	'use strict';

	var KEEP = '.gilda-tip, .gilda-maintenance-notice, [data-gilda-keep], .inline, .hidden, [hidden], .update-message, .gilda-toast';
	var INSIDE = '.media-modal, .gilda-dialog, .postbox, #woocommerce-order-items, .gilda-newterm, .inline-edit-row, form .form-table, .gilda-toasts';
	var SUCCESS_MS = 7000;
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var ICONS = {
		ok: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		err: '<path d="M12 7v6M12 16.5v.5"/><circle cx="12" cy="12" r="9"/>',
		warn: '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.5"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
	};

	var stack = null;
	function container() {
		if ( ! stack ) {
			stack = document.createElement( 'div' );
			stack.className = 'gilda-toasts';
			stack.setAttribute( 'aria-label', 'Avisos' );
			document.body.appendChild( stack );
		}
		return stack;
	}

	function kindOf( el ) {
		var c = el.classList;
		if ( c.contains( 'gilda-notice--err' ) || c.contains( 'notice-error' ) || c.contains( 'error' ) ) {
			return 'err';
		}
		if ( c.contains( 'gilda-notice--ok' ) || c.contains( 'notice-success' ) || c.contains( 'updated' ) || c.contains( 'woocommerce-message' ) ) {
			return 'ok';
		}
		if ( c.contains( 'notice-warning' ) ) {
			return 'warn';
		}
		return 'info';
	}

	function close( toast ) {
		if ( ! toast || toast.classList.contains( 'is-leaving' ) ) {
			return;
		}
		clearTimeout( toast._timer );
		if ( reduceMotion ) {
			toast.remove();
			return;
		}
		toast.classList.add( 'is-leaving' );
		setTimeout( function () { toast.remove(); }, 260 );
	}

	function schedule( toast ) {
		clearTimeout( toast._timer );
		toast._timer = setTimeout( function () { close( toast ); }, SUCCESS_MS );
	}

	function toastify( el ) {
		if ( el.dataset.gildaToast || el.matches( KEEP ) || el.closest( INSIDE ) || ! el.textContent.trim() ) {
			return;
		}
		el.dataset.gildaToast = '1';
		var kind = kindOf( el );
		var toast = document.createElement( 'div' );
		toast.className = 'gilda-toast gilda-toast--' + kind;
		toast.setAttribute( 'role', 'err' === kind ? 'alert' : 'status' );
		toast.innerHTML = '<svg class="gilda-toast__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[ kind ] + '</svg><div class="gilda-toast__body"></div><button type="button" class="gilda-toast__close" aria-label="Fechar aviso"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>';
		el.removeAttribute( 'role' ); // o toast já anuncia
		el.querySelectorAll( '.notice-dismiss' ).forEach( function ( b ) { b.remove(); } );
		el.classList.remove( 'is-dismissible' );
		toast.querySelector( '.gilda-toast__body' ).appendChild( el ); // o próprio aviso (links e classes iguais)
		toast.querySelector( '.gilda-toast__close' ).addEventListener( 'click', function () { close( toast ); } );
		container().appendChild( toast );
		if ( 'ok' === kind ) {
			schedule( toast );
			toast.addEventListener( 'mouseenter', function () { clearTimeout( toast._timer ); } );
			toast.addEventListener( 'mouseleave', function () { if ( ! toast.contains( document.activeElement ) ) { schedule( toast ); } } );
			toast.addEventListener( 'focusin', function () { clearTimeout( toast._timer ); } );
			toast.addEventListener( 'focusout', function () { setTimeout( function () { if ( ! toast.contains( document.activeElement ) && ! toast.matches( ':hover' ) ) { schedule( toast ); } }, 0 ); } );
		}
	}

	var SELECTOR = '.gilda-notice, #wpbody-content .notice, #wpbody-content div.updated, #wpbody-content div.error';
	function scan( root ) {
		( root || document ).querySelectorAll( SELECTOR ).forEach( toastify );
	}

	// Esc fecha o toast mais novo que tem o foco dentro.
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && document.activeElement && document.activeElement.closest( '.gilda-toast' ) ) {
			close( document.activeElement.closest( '.gilda-toast' ) );
		}
	} );

	function start() {
		container(); // a região existe antes do primeiro toast: o leitor de tela anuncia
		// Um instante depois: o WordPress já pôs os avisos no lugar e os botões de fechar dele.
		setTimeout( function () {
			scan();
			var body = document.getElementById( 'wpbody-content' );
			if ( body && window.MutationObserver ) {
				new MutationObserver( function ( list ) {
					list.forEach( function ( m ) {
						m.addedNodes.forEach( function ( node ) {
							if ( 1 !== node.nodeType ) {
								return;
							}
							if ( node.matches( SELECTOR ) ) {
								toastify( node );
							} else {
								scan( node );
							}
						} );
					} );
				} ).observe( body, { childList: true, subtree: true } );
			}
		}, 60 );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
