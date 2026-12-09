/**
 * Checkout: seletor de endereços salvos (gilda-enderecos/checkout.php).
 *
 * Põe o seletor no começo da etapa "Entrega" do tema (gilda.js, initCheckoutStepper) e a caixa
 * "Salvar este endereço" depois dos campos de endereço. Escolher um endereço salvo preenche os campos
 * billing_* (o endereço de entrega deste checkout), esconde-os e recalcula o frete; "Outro endereço"
 * limpa e mostra os campos.
 */
( function ( $ ) {
	'use strict';

	var CAMPOS = [ 'postcode', 'address_1', 'number', 'address_2', 'neighborhood', 'city', 'state' ];
	var tentativas = 0;

	function init() {
		var box = document.getElementById( 'gilda-enderecos-checkout' );
		var form = box && box.closest( 'form.checkout' );
		if ( ! form || box.dataset.pronto ) {
			return;
		}
		// Espera o tema montar as etapas (ele refaz o #customer_details).
		if ( ! form.dataset.gildaStepper && tentativas++ < 30 ) {
			window.setTimeout( init, 100 );
			return;
		}
		var postcodeRow = form.querySelector( '#billing_postcode_field' );
		if ( ! postcodeRow ) {
			return;
		}
		box.dataset.pronto = '1';

		var picker = box.querySelector( '.gilda-enderecos-picker' );
		var salvar = box.querySelector( '.gilda-enderecos-salvar' );
		var panel = postcodeRow.closest( '.gilda-checkout-step-panel' );
		var titulo = panel && panel.querySelector( ':scope > h2' );
		if ( picker ) {
			if ( titulo ) {
				titulo.after( picker );
			} else {
				postcodeRow.before( picker );
			}
		}
		var stateRow = form.querySelector( '#billing_state_field' ) || postcodeRow;
		stateRow.after( salvar );
		box.remove();
		form.classList.add( 'gilda-enderecos-ativo' );

		var campo = function ( nome ) {
			return form.querySelector( '[name="billing_' + nome + '"]' );
		};
		var radios = Array.prototype.slice.call( form.querySelectorAll( 'input[name="gilda_endereco"][type="radio"]' ) );
		var caixaSalvar = form.querySelector( '#gilda_endereco_salvar' );
		var apelidoRow = form.querySelector( '.gilda-enderecos-salvar__apelido' );

		function atualizarFrete() {
			if ( $ ) {
				$( document.body ).trigger( 'update_checkout' );
			}
		}

		function marcarRows( dados ) {
			CAMPOS.forEach( function ( nome ) {
				var el = campo( nome );
				if ( ! el ) {
					return;
				}
				el.value = dados ? dados[ nome ] || '' : '';
				// Com "1", a busca de CEP do tema não troca rua/bairro/cidade de um endereço salvo.
				if ( dados ) {
					el.dataset.userEditedAddress = '1';
				} else {
					delete el.dataset.userEditedAddress;
				}
				var row = el.closest( '.form-row' );
				if ( row ) {
					row.classList.remove( 'woocommerce-invalid', 'woocommerce-invalid-required-field' );
				}
			} );
			var country = campo( 'country' );
			if ( country && ! country.value ) {
				country.value = 'BR';
			}
			var state = campo( 'state' );
			if ( state && $ ) {
				$( state ).trigger( 'change' ); // selectWoo, se houver, e o update do WooCommerce
			}
		}

		function modo( novo ) {
			form.classList.toggle( 'gilda-enderecos--salvo', ! novo );
			salvar.hidden = ! novo;
		}

		function escolher( radio, doUsuario ) {
			if ( 'novo' === radio.value ) {
				modo( true );
				if ( doUsuario ) {
					marcarRows( null );
					atualizarFrete();
					var cep = campo( 'postcode' );
					if ( cep ) {
						cep.focus();
					}
				}
				return;
			}
			modo( false );
			marcarRows( JSON.parse( radio.dataset.endereco || '{}' ) );
			atualizarFrete();
		}

		radios.forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				if ( radio.checked ) {
					escolher( radio, true );
				}
			} );
		} );

		if ( caixaSalvar && apelidoRow ) {
			caixaSalvar.addEventListener( 'change', function () {
				apelidoRow.hidden = ! caixaSalvar.checked;
				if ( caixaSalvar.checked ) {
					form.querySelector( '#gilda_endereco_apelido' ).focus();
				}
			} );
		}

		var marcado = radios.filter( function ( r ) {
			return r.checked;
		} )[ 0 ];
		if ( marcado ) {
			escolher( marcado, false );
		} else {
			modo( true ); // sem endereço salvo: só o apelido do primeiro endereço
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )( window.jQuery );
