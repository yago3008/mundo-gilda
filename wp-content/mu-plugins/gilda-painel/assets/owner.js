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
			return 'Mover para a lixeira';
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
