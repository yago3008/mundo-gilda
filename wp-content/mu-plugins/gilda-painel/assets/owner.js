/**
 * Painel GILDA; — avisos e confirmações próprios (só para a Dona da loja; carregado por admin-skin.php).
 *
 * window.gildaDialog.alert( mensagem, opções )            → Promise<void>
 * window.gildaDialog.confirm( mensagem, opções )          → Promise<boolean>
 * window.gildaDialog.prompt( mensagem, padrão, opções )   → Promise<string|null>
 *   opções: { title, ok, cancel, tone: 'info'|'error'|'danger' }
 *
 * O WordPress e o WooCommerce chamam window.alert/confirm/prompt (ex.: "Reembolsar?", "Excluir esta
 * observação?"). Esses popups do navegador viram a janela da GILDA;:
 * - alert: mostra o aviso (não trava a tela);
 * - confirm/prompt: a chamada original recebe "não" na hora; se a dona confirmar na janela da GILDA;,
 *   o clique (ou envio do formulário) que pediu a confirmação é refeito, e dessa vez a pergunta responde
 *   "sim" sozinha. Sem um clique/envio para refazer (caso raro), fica o popup do navegador.
 *
 * Links e botões do painel podem trazer o texto dos botões: data-gilda-ok="Apagar",
 * data-gilda-title="Apagar o aviso?", data-gilda-tone="danger".
 *
 * Feito com <dialog> (showModal): foco preso na janela, Esc cancela, o resto da tela fica inerte, e o
 * foco volta para onde estava ao fechar. A resposta sai no clique/tecla (não no evento "close", que o
 * navegador pode atrasar).
 */
( function () {
	'use strict';

	if ( window.gildaDialog ) {
		return;
	}

	// Os textos de explicação ficam escondidos desde o primeiro desenho da página (owner.css,
	// html.gilda-help-pending) até virarem o botão "?": sem isso eles apareciam e sumiam ao carregar.
	document.documentElement.classList.add( 'gilda-help-pending' );
	function helpReady() {
		document.documentElement.classList.remove( 'gilda-help-pending' );
	}
	window.addEventListener( 'load', function () { setTimeout( helpReady, 0 ); } ); // segurança: nunca some de vez

	var native = { alert: window.alert, confirm: window.confirm, prompt: window.prompt };
	var queue = Promise.resolve();
	var answer = null; // resposta pronta para a próxima confirm/prompt (o clique refeito)
	var uid = 0;

	var DANGER = /exclu|apag|remov|lixeira|permanente|reembols|estorn|cancelar o pedido|desfaz/i;
	var ERROR = /erro|falh|não foi possível|nao foi possivel|inválid|invalid|não deu|nao deu|problema/i;

	function guessTone( message, type ) {
		if ( 'alert' === type ) {
			return ERROR.test( message ) ? 'error' : 'info';
		}
		return DANGER.test( message ) ? 'danger' : 'info';
	}

	function guessOk( message, tone ) {
		if ( /reembols|estorn/i.test( message ) ) {
			return 'Sim, reembolsar';
		}
		if ( /lixeira/i.test( message ) ) {
			return 'Sim, apagar';
		}
		if ( 'danger' === tone ) {
			return 'Sim, apagar';
		}
		return 'Confirmar';
	}

	function defaultTitle( type, tone ) {
		if ( 'alert' === type ) {
			return 'error' === tone ? 'Algo deu errado' : 'Aviso';
		}
		if ( 'prompt' === type ) {
			return 'Preencha para continuar';
		}
		return 'danger' === tone ? 'Tem certeza?' : 'Confirma?';
	}

	/** Monta e abre a janela. Resolve com { ok, value }. */
	function open( type, message, opts ) {
		opts = opts || {};
		message = null == message ? '' : String( message );
		var tone = opts.tone || guessTone( message, type );
		var id = 'gilda-dialog-' + ++uid;

		var dialog = document.createElement( 'dialog' );
		dialog.className = 'gilda-dialog gilda-dialog--' + tone;
		dialog.setAttribute( 'role', 'prompt' === type ? 'dialog' : 'alertdialog' );
		dialog.setAttribute( 'aria-labelledby', id + '-t' );
		dialog.setAttribute( 'aria-describedby', id + '-m' );

		var form = document.createElement( 'div' );
		form.className = 'gilda-dialog__box';

		var icon = document.createElement( 'span' );
		icon.className = 'gilda-dialog__icon';
		icon.setAttribute( 'aria-hidden', 'true' );
		icon.textContent = 'info' === tone ? 'i' : '!';

		var title = document.createElement( 'h2' );
		title.className = 'gilda-dialog__title';
		title.id = id + '-t';
		title.textContent = opts.title || defaultTitle( type, tone );

		var text = document.createElement( 'div' );
		text.className = 'gilda-dialog__text';
		text.id = id + '-m';
		message.split( /\n+/ ).forEach( function ( line ) {
			if ( line.trim() ) {
				var p = document.createElement( 'p' );
				p.textContent = line.trim();
				text.appendChild( p );
			}
		} );

		var input = null;
		if ( 'prompt' === type ) {
			input = document.createElement( 'input' );
			input.type = 'text';
			input.className = 'gilda-dialog__input';
			input.value = null == opts.value ? '' : String( opts.value );
			input.setAttribute( 'aria-labelledby', id + '-m' );
			// Enter no campo = confirmar.
			input.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					finish( true );
				}
			} );
		}

		var actions = document.createElement( 'div' );
		actions.className = 'gilda-dialog__actions';
		var ok = document.createElement( 'button' );
		ok.type = 'button';
		ok.className = 'gilda-dialog__btn gilda-dialog__btn--ok';
		ok.textContent = opts.ok || ( 'alert' === type ? 'Entendi' : guessOk( message, tone ) );
		var cancel = null;
		if ( 'alert' !== type ) {
			cancel = document.createElement( 'button' );
			cancel.type = 'button';
			cancel.className = 'gilda-dialog__btn gilda-dialog__btn--cancel';
			cancel.textContent = opts.cancel || 'Cancelar';
			actions.appendChild( cancel );
		}
		actions.appendChild( ok );

		form.appendChild( icon );
		form.appendChild( title );
		form.appendChild( text );
		if ( input ) {
			form.appendChild( input );
		}
		form.appendChild( actions );
		dialog.appendChild( form );

		var previous = document.activeElement;
		var settle = null;

		// Responde na hora do clique/tecla (sem esperar o evento "close" do navegador).
		function finish( accepted ) {
			if ( ! settle ) {
				return;
			}
			var done = settle;
			settle = null;
			var value = input ? input.value : undefined;
			if ( dialog.open && 'function' === typeof dialog.close ) {
				dialog.close();
			}
			dialog.remove();
			if ( previous && document.contains( previous ) && 'function' === typeof previous.focus ) {
				previous.focus( { preventScroll: true } );
			}
			done( { ok: accepted, value: value } );
		}

		ok.addEventListener( 'click', function () { finish( true ); } );
		if ( cancel ) {
			cancel.addEventListener( 'click', function () { finish( false ); } );
		}

		return new Promise( function ( resolve ) {
			settle = resolve;
			// Esc: cancela (no aviso, fecha).
			dialog.addEventListener( 'cancel', function ( event ) {
				event.preventDefault();
				finish( false );
			} );
			dialog.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' === event.key ) {
					event.preventDefault();
					finish( false );
				}
			} );
			// Clique fora da caixa = cancelar (só em confirmação; aviso precisa do "Entendi").
			dialog.addEventListener( 'click', function ( event ) {
				if ( event.target === dialog && cancel ) {
					finish( false );
				}
			} );
			document.body.appendChild( dialog );
			if ( 'function' === typeof dialog.showModal ) {
				dialog.showModal();
			} else {
				dialog.setAttribute( 'open', '' );
			}
			// Perigo: o foco começa no "Cancelar" (Enter sem querer não apaga nada).
			var first = input || ( 'danger' === tone && cancel ) || ok;
			first.focus();
			if ( input ) {
				input.select();
			}
		} );
	}

	/** Uma janela por vez. */
	function enqueue( type, message, opts ) {
		var run = queue.then( function () {
			return open( type, message, opts );
		} );
		queue = run.then( null, function () {} );
		return run;
	}

	/** Opções vindas do elemento que pediu a confirmação (data-gilda-ok, data-gilda-title, data-gilda-tone). */
	function optionsFrom( el ) {
		var host = el && el.closest ? el.closest( '[data-gilda-ok], [data-gilda-title], [data-gilda-tone]' ) : null;
		if ( ! host ) {
			return {};
		}
		return {
			ok: host.getAttribute( 'data-gilda-ok' ) || undefined,
			title: host.getAttribute( 'data-gilda-title' ) || undefined,
			tone: host.getAttribute( 'data-gilda-tone' ) || undefined,
		};
	}

	/** Como refazer o evento que pediu a confirmação (null = não dá). */
	function replayFor( event ) {
		if ( ! event || ! event.type ) {
			return null;
		}
		var target = event.target;
		if ( 'click' === event.type && target && target.closest ) {
			var el = target.closest( 'a, button, input, label, [role="button"], [onclick]' ) || target;
			return { el: el, run: function () { el.click(); } };
		}
		if ( 'submit' === event.type && target && 'FORM' === target.tagName ) {
			var submitter = event.submitter || null;
			return {
				el: submitter || target,
				run: function () {
					if ( 'function' === typeof target.requestSubmit ) {
						target.requestSubmit( submitter && submitter.form === target ? submitter : undefined );
					} else {
						target.submit();
					}
				},
			};
		}
		if ( target && 'function' === typeof target.dispatchEvent ) {
			return {
				el: target,
				run: function () {
					var copy;
					try {
						copy = new event.constructor( event.type, event );
					} catch ( e ) {
						copy = new Event( event.type, { bubbles: event.bubbles, cancelable: event.cancelable } );
					}
					target.dispatchEvent( copy );
				},
			};
		}
		return null;
	}

	function ask( type, message, extra ) {
		if ( answer && answer.type === type ) {
			var ready = answer.value;
			answer = null;
			return ready;
		}
		var replay = replayFor( window.event );
		if ( ! replay ) {
			return 'prompt' === type ? native.prompt.call( window, message, extra ) : native.confirm.call( window, message );
		}
		var opts = optionsFrom( replay.el );
		if ( 'prompt' === type ) {
			opts.value = extra;
		}
		enqueue( type, message, opts ).then( function ( result ) {
			if ( ! result.ok ) {
				return;
			}
			answer = { type: type, value: 'prompt' === type ? result.value : true };
			try {
				replay.run();
			} finally {
				answer = null;
			}
		} );
		return 'prompt' === type ? null : false;
	}

	window.gildaDialog = {
		alert: function ( message, opts ) {
			return enqueue( 'alert', message, opts ).then( function () {} );
		},
		confirm: function ( message, opts ) {
			return enqueue( 'confirm', message, opts ).then( function ( r ) { return r.ok; } );
		},
		prompt: function ( message, value, opts ) {
			opts = opts || {};
			opts.value = value;
			return enqueue( 'prompt', message, opts ).then( function ( r ) { return r.ok ? r.value : null; } );
		},
	};

	window.alert = function ( message ) {
		window.gildaDialog.alert( message );
	};
	window.confirm = function ( message ) {
		return ask( 'confirm', message );
	};
	window.prompt = function ( message, value ) {
		return ask( 'prompt', message, value );
	};

	/* ------------------------------------------------------------------------------------------
	 * Caixa de seleção da GILDA; (a mesma ideia do filtro de capítulo do site, gilda.js
	 * initCustomSelect): botão + lista no visual da marca. O <select> continua no formulário,
	 * escondido: é ele que vai no envio, que os scripts leem e que recebe o "change".
	 * Teclado: setas, Home/End, PageUp/PageDown, Enter/Espaço escolhem, Esc fecha, letras pulam
	 * para a opção. Leitores de tela: listbox/option com aria-activedescendant.
	 * Fica de fora: seleção múltipla, campos com busca do WooCommerce (select2), a edição rápida, a
	 * biblioteca de mídia e o endereço do pedido (o WooCommerce mexe neles por script).
	 * ------------------------------------------------------------------------------------------ */
	var SKIP_SELECT = [
		'[multiple]', '[data-gilda-native]', '.select2-hidden-accessible', '.wc-enhanced-select',
		'.wc-customer-search', '.enhanced', '.gilda-select-native',
		'#inlineedit select', '.inline-edit-row select', '.media-modal select', '.media-frame select',
		'#order_data select', '.woocommerce_order_items select', '.wc-backbone-modal select', '.gilda-dialog select',
	].join( ',' );
	var FULL_WIDTH = '.gilda-input, .gilda-field select, .gilda-label select, .form-field select, .form-table select, .gilda-panel select, #woocommerce-order-actions select, #woocommerce-order-notes select, .postbox select';
	// (nas listas a caixa tem pelo menos a largura do select original e cresce com o texto)
	var selectUid = 0;

	function plain( text ) {
		return String( text || '' ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();
	}

	function enhanceSelect( select ) {
		if ( select.dataset.gildaSelect || select.matches( SKIP_SELECT ) || ( select.size && select.size > 1 ) || 'none' === getComputedStyle( select ).display ) {
			return; // escondido de propósito (ex.: filtros técnicos em owner.css): continua escondido
		}
		select.dataset.gildaSelect = '1';
		var uid = 'gilda-select-' + ++selectUid;
		var full = select.matches( FULL_WIDTH );
		var width = select.getBoundingClientRect().width;

		var wrap = document.createElement( 'span' );
		wrap.className = 'gilda-select' + ( full ? ' gilda-select--full' : '' );
		if ( ! full && width ) {
			wrap.style.minWidth = Math.max( 120, Math.ceil( width ) ) + 'px';
		}
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'gilda-select__button';
		button.id = uid + '-button';
		button.setAttribute( 'aria-haspopup', 'listbox' );
		button.setAttribute( 'aria-expanded', 'false' );
		button.setAttribute( 'aria-controls', uid + '-list' );
		var list = document.createElement( 'ul' );
		list.className = 'gilda-select__list';
		list.id = uid + '-list';
		list.setAttribute( 'role', 'listbox' );
		list.tabIndex = -1;
		list.hidden = true;

		// Nome: o <label> do campo (for="id" ou em volta), senão o aria-label/title do select.
		var label = ( select.id && document.querySelector( 'label[for="' + CSS.escape( select.id ) + '"]' ) ) || select.closest( 'label' );
		var name = '';
		if ( label ) {
			var copy = label.cloneNode( true );
			copy.querySelectorAll( 'select, .gilda-select, .description, small' ).forEach( function ( n ) { n.remove(); } );
			name = copy.textContent.replace( /\s+/g, ' ' ).trim();
			if ( label.htmlFor === select.id && select.id ) {
				label.htmlFor = button.id; // clicar no rótulo abre a caixa
			}
		}
		name = name || select.getAttribute( 'aria-label' ) || select.title || '';
		var nameEl = null;
		if ( name ) {
			nameEl = document.createElement( 'span' );
			nameEl.className = 'screen-reader-text';
			nameEl.id = uid + '-name';
			nameEl.textContent = name;
			button.setAttribute( 'aria-labelledby', nameEl.id + ' ' + button.id );
			list.setAttribute( 'aria-labelledby', nameEl.id );
		}

		// "Capítulo 2 — Nome": a primeira parte vira um rótulo pequeno (como no site).
		function parts( text ) {
			var i = text.indexOf( ' — ' );
			return i > 0 ? [ text.slice( 0, i ), text.slice( i + 3 ) ] : [ '', text ];
		}
		function fill( el, text ) {
			var p = parts( text );
			el.textContent = '';
			if ( p[ 0 ] ) {
				var k = document.createElement( 'span' );
				k.className = 'gilda-select__kicker';
				k.textContent = p[ 0 ];
				el.appendChild( k );
			}
			var n = document.createElement( 'span' );
			n.className = 'gilda-select__name';
			n.textContent = p[ 1 ];
			el.appendChild( n );
		}

		var items = []; // { li, index }
		var active = -1;
		function build() {
			list.textContent = '';
			items = [];
			Array.prototype.forEach.call( select.children, function ( child ) {
				if ( 'OPTGROUP' === child.tagName ) {
					var head = document.createElement( 'li' );
					head.className = 'gilda-select__group';
					head.setAttribute( 'role', 'presentation' );
					head.textContent = child.label;
					list.appendChild( head );
					Array.prototype.forEach.call( child.children, addOption );
				} else if ( 'OPTION' === child.tagName ) {
					addOption( child );
				}
			} );
		}
		function addOption( opt ) {
			if ( opt.hidden ) {
				return;
			}
			var li = document.createElement( 'li' );
			li.className = 'gilda-select__option';
			li.id = uid + '-opt-' + opt.index;
			li.setAttribute( 'role', 'option' );
			if ( opt.disabled ) {
				li.setAttribute( 'aria-disabled', 'true' );
			}
			fill( li, opt.textContent.replace( /\s+/g, ' ' ).trim() );
			list.appendChild( li );
			items.push( { li: li, index: opt.index } );
		}
		function render() {
			var opt = select.options[ select.selectedIndex ];
			var value = document.createElement( 'span' );
			value.className = 'gilda-select__value';
			fill( value, opt ? opt.textContent.replace( /\s+/g, ' ' ).trim() : '' );
			button.textContent = '';
			button.appendChild( value );
			button.insertAdjacentHTML( 'beforeend', '<svg class="gilda-select__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>' );
			button.classList.toggle( 'is-placeholder', ! select.value || '-1' === select.value );
			button.disabled = select.disabled;
			items.forEach( function ( item ) {
				item.li.setAttribute( 'aria-selected', item.index === select.selectedIndex ? 'true' : 'false' );
			} );
		}
		function enabledFrom( pos, step ) {
			for ( var i = pos; i >= 0 && i < items.length; i += step ) {
				if ( 'true' !== items[ i ].li.getAttribute( 'aria-disabled' ) ) {
					return i;
				}
			}
			return -1;
		}
		function setActive( pos, step ) {
			pos = Math.max( 0, Math.min( items.length - 1, pos ) );
			var found = enabledFrom( pos, step || 1 );
			if ( found < 0 ) {
				found = enabledFrom( pos, -( step || 1 ) );
			}
			if ( found < 0 ) {
				return;
			}
			active = found;
			items.forEach( function ( item, k ) { item.li.classList.toggle( 'is-active', k === active ); } );
			list.setAttribute( 'aria-activedescendant', items[ active ].li.id );
			// Rola só a lista (scrollIntoView rolaria também as caixas do WordPress em volta).
			var li = items[ active ].li;
			if ( li.offsetTop < list.scrollTop ) {
				list.scrollTop = li.offsetTop - 6;
			} else if ( li.offsetTop + li.offsetHeight > list.scrollTop + list.clientHeight ) {
				list.scrollTop = li.offsetTop + li.offsetHeight - list.clientHeight + 6;
			}
		}
		// A lista aberta fica presa à tela (position: fixed), por cima de tudo: as caixas do WordPress e
		// do WooCommerce cortavam o que passava da borda delas.
		function positionList() {
			var box = button.getBoundingClientRect();
			var below = window.innerHeight - box.bottom;
			var height = Math.min( list.scrollHeight, 340 );
			var up = below < height + 16 && box.top > below;
			wrap.classList.toggle( 'is-up', up );
			list.style.minWidth = box.width + 'px';
			list.style.left = Math.max( 8, Math.min( box.left, window.innerWidth - list.offsetWidth - 8 ) ) + 'px';
			list.style.top = up ? 'auto' : ( box.bottom + 6 ) + 'px';
			list.style.bottom = up ? ( window.innerHeight - box.top + 6 ) + 'px' : 'auto';
		}
		function follow() {
			if ( list.hidden ) {
				return;
			}
			var box = button.getBoundingClientRect();
			if ( box.bottom < 0 || box.top > window.innerHeight ) {
				close( false );
			} else {
				positionList();
			}
		}
		window.addEventListener( 'scroll', follow, true );
		window.addEventListener( 'resize', follow );
		function open() {
			if ( ! list.hidden || select.disabled ) {
				return;
			}
			closeOthers( wrap );
			render();
			list.hidden = false;
			wrap.classList.add( 'is-open' );
			button.setAttribute( 'aria-expanded', 'true' );
			positionList();
			var current = -1;
			items.forEach( function ( item, k ) { if ( item.index === select.selectedIndex ) { current = k; } } );
			setActive( Math.max( 0, current ) );
			list.focus( { preventScroll: true } );
		}
		function close( focusButton ) {
			if ( list.hidden ) {
				return;
			}
			list.hidden = true;
			wrap.classList.remove( 'is-open', 'is-up' );
			button.setAttribute( 'aria-expanded', 'false' );
			if ( false !== focusButton ) {
				button.focus( { preventScroll: true } );
			}
		}
		wrap.gildaClose = close;
		function choose( pos ) {
			var item = items[ pos ];
			if ( ! item || 'true' === item.li.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			if ( select.selectedIndex !== item.index ) {
				select.selectedIndex = item.index;
				select.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
			render();
			close();
		}

		var typed = '';
		var typedAt = 0;
		function typeahead( key ) {
			var now = Date.now();
			typed = ( now - typedAt > 700 ? '' : typed ) + plain( key );
			typedAt = now;
			var start = typed.length > 1 ? active : active + 1;
			for ( var n = 0; n < items.length; n++ ) {
				var k = ( start + n ) % items.length;
				if ( plain( items[ k ].li.textContent ).indexOf( typed ) === 0 && 'true' !== items[ k ].li.getAttribute( 'aria-disabled' ) ) {
					setActive( k );
					return;
				}
			}
		}

		button.addEventListener( 'click', function () {
			if ( list.hidden ) { open(); } else { close(); }
		} );
		button.addEventListener( 'keydown', function ( e ) {
			if ( [ 'ArrowDown', 'ArrowUp', 'Enter', ' ' ].indexOf( e.key ) > -1 ) {
				e.preventDefault();
				open();
			}
		} );
		list.addEventListener( 'keydown', function ( e ) {
			var keys = { ArrowDown: [ active + 1, 1 ], ArrowUp: [ active - 1, -1 ], Home: [ 0, 1 ], End: [ items.length - 1, -1 ], PageDown: [ active + 6, 1 ], PageUp: [ active - 6, -1 ] };
			if ( e.key in keys ) {
				e.preventDefault();
				setActive( keys[ e.key ][ 0 ], keys[ e.key ][ 1 ] );
			} else if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				choose( active );
			} else if ( 'Escape' === e.key ) {
				e.preventDefault();
				e.stopPropagation();
				close();
			} else if ( 'Tab' === e.key ) {
				close( false );
			} else if ( 1 === e.key.length && ! e.ctrlKey && ! e.metaKey && ! e.altKey ) {
				typeahead( e.key );
			}
		} );
		list.addEventListener( 'mousemove', function ( e ) {
			var li = e.target.closest( '.gilda-select__option' );
			var pos = li ? items.findIndex( function ( item ) { return item.li === li; } ) : -1;
			if ( pos > -1 && pos !== active && 'true' !== li.getAttribute( 'aria-disabled' ) ) {
				setActive( pos );
			}
		} );
		list.addEventListener( 'click', function ( e ) {
			// A caixa pode estar dentro de um <label>: sem isto, o clique na opção "clicava" o rótulo, que
			// abria a lista de novo.
			e.preventDefault();
			var li = e.target.closest( '.gilda-select__option' );
			if ( li ) {
				choose( items.findIndex( function ( item ) { return item.li === li; } ) );
			}
		} );
		select.addEventListener( 'change', render );
		if ( select.form ) {
			select.form.addEventListener( 'reset', function () { setTimeout( render, 0 ); } );
		}
		// Opções trocadas por script (ex.: categorias novas) ou campo desligado: refaz a lista.
		new MutationObserver( function () { build(); render(); } ).observe( select, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'disabled', 'label' ] } );

		select.classList.add( 'gilda-select__native' );
		select.tabIndex = -1;
		select.setAttribute( 'aria-hidden', 'true' );
		select.before( wrap );
		if ( nameEl ) {
			wrap.appendChild( nameEl );
		}
		wrap.append( button, list, select );
		build();
		render();
	}

	function closeOthers( except ) {
		document.querySelectorAll( '.gilda-select.is-open' ).forEach( function ( other ) {
			if ( other !== except && other.gildaClose ) {
				other.gildaClose( false );
			}
		} );
	}
	document.addEventListener( 'pointerdown', function ( e ) {
		if ( ! e.target.closest || ! e.target.closest( '.gilda-select' ) ) {
			closeOthers( null );
		}
	} );

	function enhanceSelects( root ) {
		( root || document ).querySelectorAll( '#wpbody-content select' ).forEach( function ( select ) {
			try {
				enhanceSelect( select );
			} catch ( err ) {
				// Se algo der errado, o <select> do navegador continua funcionando.
			}
		} );
	}
	window.gildaSelect = { enhance: enhanceSelects };
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () { enhanceSelects(); } );
	} else {
		enhanceSelects();
	}

	/* ------------------------------------------------------------------------------------------
	 * Explicações num botão "?" ao lado do título ou do rótulo, em vez de texto solto na tela.
	 * O texto original fica na página, escondido: o campo continua apontando para ele
	 * (aria-describedby) e o "?" mostra o conteúdo atual dele (textos que mudam sozinhos, como o do
	 * Envio da peça, aparecem atualizados). Ficam visíveis os textos de situação (role="status",
	 * data-gilda-keep, número do capítulo) e notas com links.
	 * ------------------------------------------------------------------------------------------ */
	var HELP = [
		'.gilda-page-head > .gilda-lead:not(.gilda-chapter-number)',
		'.gilda-card__intro > span',
		'.gilda-card__head > .gilda-muted',
		'.gilda-help:not([role="status"]):not([data-gilda-keep])',
		'.gilda-publish__note',
		'.gilda-field .description',
		'.gilda-field > .gilda-muted',
		'.gilda-card > p.gilda-muted',
		'.form-field p.description',
		'.form-wrap .form-field > p',
		'.form-field td > p.description',
		'.form-table td > p.description',
		'#col-left > .col-wrap > p',
		'.form-wrap.edit-term-notes',
		'.notice.gilda-tip',
	].join( ',' );
	var helpUid = 0;
	var openTip = null;

	function pageTitle() {
		var all = document.querySelectorAll( '.wrap h1.gilda-display, .wrap h1.wp-heading-inline, .wrap > h1, .woocommerce-layout__header-heading' );
		for ( var i = 0; i < all.length; i++ ) {
			if ( all[ i ].offsetParent ) {
				return all[ i ];
			}
		}
		return all[ 0 ] || null;
	}

	/** Onde o "?" fica: título da página, rótulo do campo ou título do card. */
	function helpAnchor( el ) {
		if ( el.matches( '.gilda-tip, .gilda-page-head > .gilda-lead, #col-left > .col-wrap > p, .edit-term-notes' ) ) {
			return pageTitle();
		}
		var label = el.closest( '.gilda-label' );
		if ( label && label !== el ) {
			return label;
		}
		var field = el.closest( '.gilda-field, .form-field, .form-table tr' );
		if ( field ) {
			return field.querySelector( ':scope > label, :scope > .gilda-label, :scope > th' ) || field.querySelector( 'label, th, legend' );
		}
		var box = el.closest( '.gilda-card__intro, .gilda-card__head' );
		if ( box ) {
			return box.querySelector( 'h2, h3' );
		}
		var set = el.closest( 'fieldset, .gilda-fieldset' );
		if ( set ) {
			var legend = set.querySelector( 'legend, .gilda-label' );
			if ( legend ) {
				return legend;
			}
		}
		var card = el.closest( '.postbox, .gilda-card' );
		if ( card ) {
			return card.querySelector( '.hndle, .gilda-h2, h2' );
		}
		return null;
	}

	function anchorName( anchor ) {
		var copy = anchor.cloneNode( true );
		copy.querySelectorAll( 'input, select, textarea, .gilda-select, .gilda-qm, .screen-reader-text, .gilda-guide__unit, .gilda-help, .gilda-help-source, .description, .gilda-chips, .gilda-sizes, .gilda-stock' ).forEach( function ( n ) { n.remove(); } );
		return copy.textContent.replace( /\s+/g, ' ' ).trim().replace( /;$/, '' );
	}

	function closeTip( focusButton ) {
		if ( ! openTip ) {
			return;
		}
		var tip = openTip;
		openTip = null;
		tip.pop.hidden = true;
		tip.button.setAttribute( 'aria-expanded', 'false' );
		if ( focusButton ) {
			tip.button.focus( { preventScroll: true } );
		}
	}

	function placeTip( tip ) {
		var box = tip.button.getBoundingClientRect();
		var pop = tip.pop;
		var width = Math.min( 400, window.innerWidth - 24 );
		pop.style.width = width + 'px';
		var left = Math.max( 12, Math.min( box.left + box.width / 2 - 28, window.innerWidth - width - 12 ) );
		pop.style.left = left + 'px';
		pop.style.setProperty( '--gilda-qm-arrow', Math.max( 14, box.left + box.width / 2 - left - 7 ) + 'px' );
		var below = window.innerHeight - box.bottom;
		var up = below < pop.offsetHeight + 16 && box.top > below;
		pop.classList.toggle( 'is-up', up );
		pop.style.top = up ? 'auto' : ( box.bottom + 10 ) + 'px';
		pop.style.bottom = up ? ( window.innerHeight - box.top + 10 ) + 'px' : 'auto';
	}

	function makeTip( anchor ) {
		if ( anchor.gildaTip ) {
			return anchor.gildaTip;
		}
		var id = 'gilda-qm-' + ++helpUid;
		var name = anchorName( anchor );
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'gilda-qm';
		button.setAttribute( 'aria-expanded', 'false' );
		button.setAttribute( 'aria-controls', id );
		button.setAttribute( 'aria-label', name ? 'Ajuda: ' + name : 'Ajuda' );
		button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10.25"/><path d="M9.2 9.1a2.9 2.9 0 0 1 5.6 1c0 1.9-2.8 2.5-2.8 4.2"/><circle class="gilda-qm__dot" cx="12" cy="17.6" r="1.15"/></svg>';
		var pop = document.createElement( 'div' );
		pop.className = 'gilda-qm__pop';
		pop.id = id;
		pop.setAttribute( 'role', 'note' );
		pop.hidden = true;
		var tip = { anchor: anchor, button: button, pop: pop, sources: [], name: name };

		// Botão logo depois do texto do rótulo/título (antes do campo, quando o rótulo envolve o campo).
		var control = anchor.querySelector( 'input, select, textarea, .gilda-select, .gilda-chips, .gilda-sizes' );
		if ( control && anchor.contains( control ) && 'LABEL' === anchor.tagName ) {
			var first = control.closest( '.gilda-select' ) || control;
			while ( first.parentNode !== anchor ) {
				first = first.parentNode;
			}
			anchor.insertBefore( button, first );
		} else {
			anchor.appendChild( button );
		}
		anchor.classList.add( 'gilda-has-qm' );
		// A caixa vai logo depois do título/rótulo: com Tab, quem usa teclado chega nos links dela.
		anchor.after( pop );

		function show( pinned ) {
			clearTimeout( tip.timer );
			if ( openTip === tip ) {
				tip.pinned = tip.pinned || pinned;
				return;
			}
			closeTip( false );
			pop.innerHTML = '';
			if ( name ) {
				var head = document.createElement( 'p' );
				head.className = 'gilda-qm__title';
				head.textContent = name;
				pop.appendChild( head );
			}
			tip.sources.forEach( function ( src ) {
				var part = document.createElement( 'div' );
				part.className = 'gilda-qm__text';
				part.innerHTML = src.innerHTML;
				part.querySelectorAll( '[id]' ).forEach( function ( n ) { n.removeAttribute( 'id' ); } );
				part.querySelectorAll( '.gilda-tip__title, .notice-dismiss' ).forEach( function ( n ) { n.remove(); } );
				pop.appendChild( part );
			} );
			pop.hidden = false;
			button.setAttribute( 'aria-expanded', 'true' );
			tip.pinned = pinned;
			openTip = tip;
			placeTip( tip );
		}
		tip.show = show;

		button.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation(); // não abre/fecha a caixa do WordPress (postbox) nem foca o campo do rótulo
			if ( openTip === tip && tip.pinned ) {
				closeTip( false );
				return;
			}
			show( true ); // clique "fixa" a caixa aberta (para clicar nos links dela)
		} );
		// Passar o mouse: abre; sair do "?" e da caixa: fecha (se não foi fixada com clique).
		function hoverIn( e ) {
			if ( 'mouse' !== e.pointerType ) {
				return;
			}
			clearTimeout( tip.timer );
			if ( openTip !== tip ) {
				tip.timer = setTimeout( function () { show( false ); }, 120 );
			}
		}
		function hoverOut( e ) {
			if ( 'mouse' !== e.pointerType ) {
				return;
			}
			clearTimeout( tip.timer );
			tip.timer = setTimeout( function () {
				if ( openTip === tip && ! tip.pinned ) {
					closeTip( false );
				}
			}, 220 );
		}
		button.addEventListener( 'pointerenter', hoverIn );
		button.addEventListener( 'pointerleave', hoverOut );
		pop.addEventListener( 'pointerenter', hoverIn );
		pop.addEventListener( 'pointerleave', hoverOut );
		button.addEventListener( 'mousedown', function ( e ) { e.stopPropagation(); } );
		anchor.gildaTip = tip;
		return tip;
	}

	function helpTips() {
		document.querySelectorAll( '#wpbody-content' ).forEach( function ( root ) {
			root.querySelectorAll( HELP ).forEach( function ( el ) {
				if ( el.dataset.gildaHelp || el.closest( '.gilda-qm__pop, #inlineedit, .inline-edit-row, .media-modal' ) || ! el.textContent.trim() ) {
					return;
				}
				// Notas com links (ex.: "Ver na loja") e a promoção de hoje continuam na tela.
				if ( el.matches( '.gilda-publish__note' ) && el.querySelector( 'a' ) ) {
					return;
				}
				var anchor = helpAnchor( el );
				if ( ! anchor ) {
					return;
				}
				el.dataset.gildaHelp = '1';
				// Botão de ação que estava dentro da dica (ex.: "Escolher a promoção em destaque") fica à mostra.
				el.querySelectorAll( '.gilda-tip__go' ).forEach( function ( go ) {
					var action = go.cloneNode( true );
					action.className = 'page-title-action gilda-title-action';
					( pageTitle() || el ).insertAdjacentElement( 'afterend', action );
				} );
				var tip = makeTip( anchor );
				el.id = el.id || 'gilda-help-' + ++helpUid;
				tip.sources.push( el );
				el.classList.add( 'gilda-help-source' );
				el.hidden = true;
				// O campo continua com a explicação para leitores de tela.
				var field = el.closest( '.gilda-label, .gilda-field, .form-field, .form-table tr' );
				var control = field && ( field.querySelector( '.gilda-select__button' ) || field.querySelector( 'input:not([type="hidden"]), select:not(.gilda-select__native), textarea' ) );
				if ( control ) {
					var ids = ( control.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( Boolean );
					if ( ids.indexOf( el.id ) < 0 ) {
						ids.push( el.id );
					}
					control.setAttribute( 'aria-describedby', ids.join( ' ' ) );
				}
			} );
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		if ( openTip && ! openTip.pop.contains( e.target ) && ! openTip.button.contains( e.target ) ) {
			closeTip( false );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && openTip ) {
			var inside = openTip.pop.contains( document.activeElement ) || openTip.button === document.activeElement;
			closeTip( inside );
		}
	} );
	window.addEventListener( 'scroll', function () {
		if ( openTip ) {
			var box = openTip.button.getBoundingClientRect();
			if ( box.bottom < 0 || box.top > window.innerHeight ) {
				closeTip( false );
			} else {
				placeTip( openTip );
			}
		}
	}, true );
	window.addEventListener( 'resize', function () { closeTip( false ); } );
	window.gildaHelp = { refresh: helpTips };
	function helpTipsReady() {
		try {
			helpTips();
		} finally {
			helpReady();
		}
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', helpTipsReady );
	} else {
		helpTipsReady();
	}

	/* Listas: "Aplicar" das ações em massa só fica clicável depois de escolher uma ação (sem isso o
	   WordPress mostrava "Please select a bulk action to perform."). */
	function syncBulk( select ) {
		var box = select.closest( '.bulkactions' ) || select.parentNode;
		var button = box && box.querySelector( 'input.action, button.action' );
		if ( ! button ) {
			return;
		}
		var none = ! select.value || '-1' === select.value;
		button.disabled = none;
		button.title = none ? 'Escolha uma ação em "Ações em massa" primeiro' : '';
	}
	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches && event.target.matches( '.bulkactions select' ) ) {
			syncBulk( event.target );
		}
	} );
	function syncAllBulk() {
		document.querySelectorAll( '.bulkactions select' ).forEach( syncBulk );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', syncAllBulk );
	} else {
		syncAllBulk();
	}

	/* Links das dicas: "Reembolso" leva até o botão e o destaca (data-gilda-scroll=".refund-items"). */
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest && event.target.closest( '[data-gilda-scroll]' );
		if ( ! link ) {
			return;
		}
		var target = document.querySelector( link.getAttribute( 'data-gilda-scroll' ) );
		if ( ! target ) {
			return;
		}
		event.preventDefault();
		target.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		target.focus( { preventScroll: true } );
		target.classList.add( 'gilda-flash' );
		setTimeout( function () { target.classList.remove( 'gilda-flash' ); }, 2400 );
	} );
}() );

/*
 * Menu lateral no celular: o WordPress (common.js, modo "responsivo" até 782px) usa o primeiro toque em
 * um item com submenu (Pedidos, Peças, Categorias e cores) para abrir o submenu, e cancela a navegação.
 * No painel da GILDA; os submenus dos outros itens ficam escondidos de propósito (owner.css), então o
 * toque parecia não fazer nada. Aqui o toque vai direto para a página, como no computador; lá, o
 * submenu do item atual aparece aberto embaixo dele.
 */
( function () {
	'use strict';

	document.addEventListener(
		'click',
		function ( e ) {
			if ( window.innerWidth > 782 || ! e.target.closest ) {
				return;
			}
			var link = e.target.closest( '#adminmenu li.wp-has-submenu > a.menu-top' );
			if ( link && link.getAttribute( 'href' ) ) {
				// Para antes de chegar ao #adminmenu (onde o WordPress cancela o clique); o link segue normal.
				e.stopPropagation();
			}
		},
		true
	);
}() );
