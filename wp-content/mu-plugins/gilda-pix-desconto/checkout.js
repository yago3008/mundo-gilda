/**
 * GILDA; Pix com desconto (SumUp): escolha "Cartão" / "Pix" dentro do quadro da SumUp no checkout, janela
 * da SumUp só com o método escolhido e sem o "feito por SumUp", e a tela que segue sozinha para "pedido
 * recebido" quando o pagamento entra. Ver gilda-pix-desconto.php.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.gildaPix || {};
	var gateway = cfg.gateway || 'sumup';

	function choice() {
		var el = document.querySelector( 'input[name="gilda_sumup_metodo"]:checked' );
		if ( el ) {
			return el.value;
		}
		return cfg.orderChoice || 'cartao';
	}

	function isPix( id ) {
		return /pix/i.test( String( id ) );
	}

	function isBoleto( id ) {
		return /boleto/i.test( String( id ) );
	}

	/* Janela da SumUp: embrulha SumUpCard.mount para filtrar os métodos pela escolha. */
	function patchSumUp() {
		var S = window.SumUpCard;
		if ( ! S || typeof S.mount !== 'function' ) {
			return false;
		}
		if ( S.__gildaPix ) {
			return true;
		}
		var original = S.mount;
		S.mount = function ( conf ) {
			conf = conf || {};
			conf.showFooter = false; // sem o "feito por SumUp"
			conf.showAmount = false; // botão só "Pagar" (o total fica na faixa do topo da janela)
			// Parcelas: o plugin manda showInstallments como "1" (o WordPress converte true em "1") e o script dele só
			// aceita true/"true", então o seletor de parcelas nunca aparecia. Corrige aqui (só no cartão).
			var params = window.sumup_gateway_params || {};
			var wantsInstallments = [ true, 1, '1', 'true', 'yes' ].indexOf( params.showInstallments ) !== -1;
			if ( wantsInstallments && choice() !== 'pix' ) {
				conf.showInstallments = true;
				conf.maxInstallments = parseInt( params.maxInstallments, 10 ) || 1;
			}
			var previous = conf.onPaymentMethodsLoad;
			conf.onPaymentMethodsLoad = function ( e ) {
				var ids = typeof previous === 'function' ? previous( e ) : undefined;
				if ( ! Array.isArray( ids ) ) {
					ids = ( ( e && e.eligible ) || [] ).map( function ( m ) {
						return m.id;
					} );
				}
				var want = choice();
				// Pix com desconto: só Pix. Cartão: cartão (e carteiras de cartão), sem Pix nem boleto.
				// Nunca cartão com o preço do Pix: se a conta não tiver Pix, a lista fica vazia.
				return ids.filter( function ( id ) {
					return want === 'pix' ? isPix( id ) : ! isPix( id ) && ! isBoleto( id );
				} );
			};
			watchPayment();
			return original.apply( this, [ conf ].concat( Array.prototype.slice.call( arguments, 1 ) ) );
		};
		S.__gildaPix = true;
		return true;
	}

	/* Pedido em pagamento: vem da resposta do checkout (o plugin devolve orderId/orderKey) ou, na página
	 * "pagar pedido", do PHP. */
	var order = { id: cfg.orderId || 0, key: cfg.orderKey || '', amount: parseFloat( cfg.orderAmount ) || 0 };
	$( 'form.checkout' ).on( 'checkout_place_order_success', function ( e, result ) {
		if ( result && result.orderId && result.orderKey ) {
			order.id = result.orderId;
			order.key = result.orderKey;
			order.amount = parseFloat( result.amount ) || 0;
			paidAttempt = false;
		}
	} );
	// A cliente clicou em "Pagar" neste pedido (o pagamento pode entrar mesmo se ela fechar a janela depois).
	var paidAttempt = false;
	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest && e.target.closest( '#sumup-card [data-sumup-id="submit_button"]' ) ) {
			paidAttempt = true;
		}
	}, true );

	/* Parcelas com valor: o script atual da SumUp não calcula mais o valor (as opções mostram só "2 parcelas").
	 * Como a loja paga a taxa do parcelamento ("Repassar as taxas…" desligado na SumUp), cada parcela é o total
	 * dividido. Se um dia ligarem o repasse na SumUp, este texto ("sem juros") precisa mudar. */
	var brl = window.Intl ? new Intl.NumberFormat( 'pt-BR', { style: 'currency', currency: 'BRL' } ) : null;
	function money( v ) {
		return brl ? brl.format( v ) : 'R$ ' + v.toFixed( 2 ).replace( '.', ',' );
	}
	function labelInstallments() {
		if ( ! order.amount ) {
			return;
		}
		var selects = document.querySelectorAll( '#sumup-card select' );
		Array.prototype.forEach.call( selects, function ( sel ) {
			Array.prototype.forEach.call( sel.options, function ( opt ) {
				var n = parseInt( opt.value, 10 ) || parseInt( opt.textContent, 10 );
				if ( ! n || n < 1 ) {
					return;
				}
				var text = 1 === n
					? '1x de ' + money( order.amount ) + ' (à vista)'
					: n + 'x de ' + money( Math.floor( ( order.amount / n ) * 100 ) / 100 ) + ' sem juros';
				if ( opt.textContent !== text ) {
					opt.textContent = text;
				}
			} );
		} );
	}

	function modal() {
		return document.getElementById( 'wc-sumup-payment-modal' );
	}

	function modalOpen() {
		var m = modal();
		return !! m && ! m.classList.contains( 'disabled' );
	}

	/* Com a janela aberta, pergunta ao site a cada 4 s se o pedido foi pago (o Pix não avisa a tela). */
	var polling = null;
	function watchPayment() {
		var m = modal();
		if ( m ) {
			m.setAttribute( 'data-gilda-metodo', choice() );
		}
		if ( polling || ! cfg.statusUrl ) {
			return;
		}
		var started = Date.now();
		var closedAt = 0;
		polling = setInterval( function () {
			if ( ! order.id || ! order.key ) {
				return;
			}
			// Janela fechada: se a cliente já tinha clicado em "Pagar", continua conferindo por 3 min (no teste de
			// 08/12/2026 o cartão foi aprovado e ela fechou a janela 5 s depois, achando que tinha cancelado).
			// Sem "Pagar", para na hora. Em qualquer caso, para depois de 30 min.
			if ( modalOpen() ) {
				closedAt = 0;
			} else if ( ! closedAt ) {
				closedAt = Date.now();
			}
			var stopClosed = closedAt && ( ! paidAttempt || Date.now() - closedAt > 3 * 60 * 1000 );
			if ( stopClosed || Date.now() - started > 30 * 60 * 1000 ) {
				clearInterval( polling );
				polling = null;
				return;
			}
			$.post( cfg.statusUrl, { order_id: order.id, order_key: order.key } ).done( function ( r ) {
				if ( r && r.success && r.data && r.data.paid && r.data.redirect ) {
					clearInterval( polling );
					polling = null;
					window.location.href = r.data.redirect;
				}
			} );
		}, 4000 );
	}

	/* Depois de "Pagar", a SumUp esvazia a janela enquanto processa o cartão (e prepara a verificação do banco):
	 * sobrava só a moldura. Enquanto o conteúdo dela estiver vazio, mostra "Processando o pagamento…". */
	var submitted = false;
	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest && e.target.closest( '#sumup-card [data-sumup-id="submit_button"]' ) ) {
			submitted = true;
		}
	}, true );

	function loader() {
		var card = document.getElementById( 'sumup-card' );
		if ( ! card ) {
			return null;
		}
		var el = card.querySelector( '.gilda-sumup-loading' );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.className = 'gilda-sumup-loading';
			el.setAttribute( 'role', 'status' );
			el.setAttribute( 'aria-live', 'polite' );
			el.hidden = true;
			el.innerHTML = '<span class="gilda-sumup-loading__spinner" aria-hidden="true"></span><span class="gilda-sumup-loading__text">Processando o pagamento… não feche esta janela.</span>';
			card.appendChild( el );
		}
		return el;
	}

	/* Faixa do topo da janela: marca e total a pagar (o widget da SumUp não mostra o valor no Pix). */
	function head() {
		var card = document.getElementById( 'sumup-card' );
		if ( ! card ) {
			return;
		}
		var el = card.querySelector( '.gilda-sumup-head' );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.className = 'gilda-sumup-head';
			el.innerHTML = '<span class="gilda-sumup-head__brand">GILDA;</span><span class="gilda-sumup-head__total"></span>';
			card.insertBefore( el, card.firstChild );
		}
		var total = el.querySelector( '.gilda-sumup-head__total' );
		var text = order.amount ? ( choice() === 'pix' ? 'Total no Pix' : 'Total' ) + '|' + money( order.amount ) : '';
		if ( total.getAttribute( 'data-v' ) !== text ) {
			total.setAttribute( 'data-v', text );
			total.innerHTML = '';
			if ( text ) {
				total.appendChild( document.createTextNode( text.split( '|' )[ 0 ] ) );
				var strong = document.createElement( 'strong' );
				strong.textContent = text.split( '|' )[ 1 ];
				total.appendChild( strong );
			}
		}
	}

	setInterval( function () {
		if ( modalOpen() ) {
			head();
		}
		var el = loader();
		if ( ! el ) {
			return;
		}
		if ( ! modalOpen() ) {
			submitted = false;
			el.hidden = true;
			return;
		}
		labelInstallments();
		var widget = document.querySelector( '#sumup-card [data-sumup-id="widget__container"]' );
		var empty = ! widget || ! widget.offsetParent || widget.getBoundingClientRect().height < 60;
		el.hidden = ! ( submitted && empty );
	}, 300 );

	if ( ! patchSumUp() ) {
		var tries = 0;
		var timer = setInterval( function () {
			if ( patchSumUp() || ++tries > 200 ) {
				clearInterval( timer );
			}
		}, 100 );
	}

	/* Escolha dentro do quadro da SumUp (o #payment é redesenhado a cada recálculo). */
	function placeChoice() {
		var $fieldset = $( '[data-gilda-paymode]' );
		var $box = $( '.payment_box.payment_method_' + gateway );
		if ( ! $fieldset.length ) {
			return;
		}
		if ( $box.length ) {
			$box.prepend( $fieldset );
			$fieldset.prop( 'hidden', false );
		}
	}

	$( document.body ).on( 'updated_checkout', placeChoice );
	$( placeChoice );

	$( document.body ).on( 'change', 'input[name="gilda_sumup_metodo"]', function () {
		$( document.body ).trigger( 'update_checkout' );
	} );
} )( jQuery );
