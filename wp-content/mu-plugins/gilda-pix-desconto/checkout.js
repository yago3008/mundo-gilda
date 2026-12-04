/**
 * GILDA; Pix com desconto (SumUp): escolha "Cartão" / "Pix" dentro do quadro da SumUp no checkout e janela
 * da SumUp só com o método escolhido. Ver gilda-pix-desconto.php.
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
			return original.apply( this, [ conf ].concat( Array.prototype.slice.call( arguments, 1 ) ) );
		};
		S.__gildaPix = true;
		return true;
	}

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
