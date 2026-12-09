/**
 * Painel GILDA;: seletor de cor da GILDA no lugar do seletor do navegador (Cor da bolinha das cores,
 * "+ Nova cor" da peça). Só HEX e RGB, com abas para trocar, botão de copiar e colar que aceita os dois
 * formatos ("#B4522D", "b4522d", "rgb(180, 82, 45)", "180, 82, 45").
 *
 * O <input type="color"> original continua no formulário (escondido): é ele que vai no envio e que os
 * outros scripts leem. Toda mudança aqui escreve nele e dispara "input"/"change"; mudança nele (por script)
 * atualiza a tela.
 *
 * Paleta: quadro de saturação/brilho (arrastar ou setas do teclado), faixa de matiz e tons da marca.
 * O formato escolhido (HEX ou RGB) fica lembrado neste navegador.
 */
( function () {
	'use strict';

	var BRAND = [
		[ 'Terracota', '#77270C' ], [ 'Telha', '#B4522D' ], [ 'Tinta', '#241A16' ], [ 'Creme', '#F7F5E9' ],
		[ 'Linho', '#E3DFD4' ], [ 'Areia', '#D9D3C2' ], [ 'Off white', '#EDE8DA' ], [ 'Preto', '#000000' ], [ 'Branco', '#FFFFFF' ],
	];
	var KEY = 'gilda-color-format';

	function clamp( n, min, max ) { return Math.min( max, Math.max( min, n ) ); }
	function toHex( rgb ) {
		return '#' + rgb.map( function ( n ) { return ( '0' + Math.round( n ).toString( 16 ) ).slice( -2 ); } ).join( '' ).toUpperCase();
	}
	function fromHex( hex ) {
		var m = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec( String( hex ).trim() );
		if ( ! m ) {
			return null;
		}
		var h = m[ 1 ].length === 3 ? m[ 1 ].replace( /./g, '$&$&' ) : m[ 1 ];
		return [ 0, 2, 4 ].map( function ( i ) { return parseInt( h.substr( i, 2 ), 16 ); } );
	}
	/** Texto colado ou digitado → [r, g, b] (ou null). */
	function parse( text ) {
		text = String( text || '' ).trim();
		var hex = fromHex( text );
		if ( hex ) {
			return hex;
		}
		var nums = text.replace( /rgba?|\(|\)/gi, ' ' ).split( /[\s,;]+/ ).filter( Boolean );
		if ( nums.length >= 3 && nums.slice( 0, 3 ).every( function ( n ) { return /^\d{1,3}$/.test( n ) && +n <= 255; } ) ) {
			return nums.slice( 0, 3 ).map( Number );
		}
		return null;
	}
	function rgbToHsv( rgb ) {
		var r = rgb[ 0 ] / 255, g = rgb[ 1 ] / 255, b = rgb[ 2 ] / 255;
		var max = Math.max( r, g, b ), min = Math.min( r, g, b ), d = max - min, h = 0;
		if ( d ) {
			h = max === r ? ( ( g - b ) / d ) % 6 : max === g ? ( b - r ) / d + 2 : ( r - g ) / d + 4;
			h = ( h * 60 + 360 ) % 360;
		}
		return [ h, max ? d / max : 0, max ];
	}
	function hsvToRgb( hsv ) {
		var h = hsv[ 0 ], s = hsv[ 1 ], v = hsv[ 2 ];
		var c = v * s, x = c * ( 1 - Math.abs( ( h / 60 ) % 2 - 1 ) ), m = v - c, rgb;
		if ( h < 60 ) { rgb = [ c, x, 0 ]; } else if ( h < 120 ) { rgb = [ x, c, 0 ]; } else if ( h < 180 ) { rgb = [ 0, c, x ]; } else if ( h < 240 ) { rgb = [ 0, x, c ]; } else if ( h < 300 ) { rgb = [ x, 0, c ]; } else { rgb = [ c, 0, x ]; }
		return rgb.map( function ( n ) { return Math.round( ( n + m ) * 255 ); } );
	}
	function readFormat() {
		try { return 'rgb' === localStorage.getItem( KEY ) ? 'rgb' : 'hex'; } catch ( e ) { return 'hex'; }
	}
	function saveFormat( f ) {
		try { localStorage.setItem( KEY, f ); } catch ( e ) { /* sem armazenamento: só não lembra */ }
	}
	function el( tag, cls, attrs ) {
		var n = document.createElement( tag );
		if ( cls ) { n.className = cls; }
		Object.keys( attrs || {} ).forEach( function ( k ) { n.setAttribute( k, attrs[ k ] ); } );
		return n;
	}

	var uid = 0;
	function enhance( native ) {
		if ( native.dataset.gildaColor ) {
			return;
		}
		native.dataset.gildaColor = '1';
		var id = 'gilda-color-' + ++uid;
		var rgb = fromHex( native.value ) || [ 180, 82, 45 ];
		var hsv = rgbToHsv( rgb );
		var format = readFormat();

		var box = el( 'div', 'gilda-color' );
		native.classList.add( 'gilda-color__native' );
		native.tabIndex = -1;
		native.setAttribute( 'aria-hidden', 'true' );
		native.parentNode.insertBefore( box, native.nextSibling );

		// Linha: amostra (abre a paleta) · HEX | RGB · campos · copiar
		var swatch = el( 'button', 'gilda-color__swatch', { type: 'button', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', 'aria-controls': id + '-pop', 'aria-label': 'Abrir a paleta de cores' } );
		var tabs = el( 'div', 'gilda-color__tabs', { role: 'group', 'aria-label': 'Formato do código' } );
		var tabHex = el( 'button', 'gilda-color__tab', { type: 'button', 'data-format': 'hex' } );
		tabHex.textContent = 'HEX';
		var tabRgb = el( 'button', 'gilda-color__tab', { type: 'button', 'data-format': 'rgb' } );
		tabRgb.textContent = 'RGB';
		tabs.append( tabHex, tabRgb );

		var hexWrap = el( 'label', 'gilda-color__hex' );
		var hexPrefix = el( 'span', 'gilda-color__prefix', { 'aria-hidden': 'true' } );
		hexPrefix.textContent = '#';
		var hexInput = el( 'input', 'gilda-color__input', { type: 'text', maxlength: '7', spellcheck: 'false', autocomplete: 'off', 'aria-label': 'Código HEX da cor', inputmode: 'text' } );
		hexWrap.append( hexPrefix, hexInput );

		var rgbWrap = el( 'div', 'gilda-color__rgb', { role: 'group', 'aria-label': 'Código RGB da cor' } );
		var rgbInputs = [ 'R', 'G', 'B' ].map( function ( name, i ) {
			var lab = el( 'label', 'gilda-color__chan' );
			var span = el( 'span', '', { 'aria-hidden': 'true' } );
			span.textContent = name;
			var input = el( 'input', 'gilda-color__input', { type: 'text', inputmode: 'numeric', maxlength: '3', autocomplete: 'off', 'aria-label': [ 'Vermelho', 'Verde', 'Azul' ][ i ] + ' (0 a 255)' } );
			lab.append( span, input );
			rgbWrap.appendChild( lab );
			return input;
		} );

		var copy = el( 'button', 'gilda-color__copy', { type: 'button' } );
		copy.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="1.5"/><path d="M16 8V5.5A1.5 1.5 0 0 0 14.5 4h-9A1.5 1.5 0 0 0 4 5.5v9A1.5 1.5 0 0 0 5.5 16H8"/></svg><span>Copiar</span>';
		var status = el( 'span', 'gilda-color__status', { role: 'status', 'aria-live': 'polite' } );

		box.append( swatch, tabs, hexWrap, rgbWrap, copy, status );

		// Paleta
		var pop = el( 'div', 'gilda-color__pop', { id: id + '-pop', role: 'dialog', 'aria-label': 'Paleta de cores' } );
		pop.hidden = true;
		var area = el( 'div', 'gilda-color__area', { role: 'slider', tabindex: '0', 'aria-label': 'Saturação e brilho (setas do teclado)', 'aria-valuemin': '0', 'aria-valuemax': '100' } );
		var dot = el( 'span', 'gilda-color__dot' );
		area.appendChild( dot );
		var hue = el( 'input', 'gilda-color__hue', { type: 'range', min: '0', max: '359', step: '1', 'aria-label': 'Matiz' } );
		var presets = el( 'div', 'gilda-color__presets', { role: 'group', 'aria-label': 'Tons da GILDA;' } );
		BRAND.forEach( function ( b ) {
			var p = el( 'button', 'gilda-color__preset', { type: 'button', title: b[ 0 ] + ' · ' + b[ 1 ], 'aria-label': b[ 0 ] + ' ' + b[ 1 ], 'data-hex': b[ 1 ] } );
			p.style.background = b[ 1 ];
			presets.appendChild( p );
		} );
		var done = el( 'button', 'gilda-color__done', { type: 'button' } );
		done.textContent = 'Pronto';
		pop.append( area, hue, presets, done );
		box.appendChild( pop );

		function text( f ) {
			return 'rgb' === ( f || format ) ? 'rgb(' + rgb.join( ', ' ) + ')' : toHex( rgb );
		}
		function render( from ) {
			var hex = toHex( rgb );
			swatch.style.setProperty( '--c', hex );
			box.style.setProperty( '--c', hex );
			if ( 'hex' !== from ) { hexInput.value = hex.slice( 1 ); }
			if ( 'rgb' !== from ) { rgbInputs.forEach( function ( input, i ) { input.value = rgb[ i ]; } ); }
			hexInput.classList.remove( 'is-invalid' );
			area.style.setProperty( '--h', hsv[ 0 ] );
			dot.style.left = ( hsv[ 1 ] * 100 ) + '%';
			dot.style.top = ( ( 1 - hsv[ 2 ] ) * 100 ) + '%';
			area.setAttribute( 'aria-valuetext', 'saturação ' + Math.round( hsv[ 1 ] * 100 ) + '%, brilho ' + Math.round( hsv[ 2 ] * 100 ) + '%' );
			if ( 'hue' !== from ) { hue.value = Math.round( hsv[ 0 ] ); }
			presets.querySelectorAll( '.gilda-color__preset' ).forEach( function ( p ) { p.setAttribute( 'aria-pressed', p.dataset.hex === hex ? 'true' : 'false' ); } );
		}
		function commit() {
			var hex = toHex( rgb ).toLowerCase();
			if ( native.value.toLowerCase() !== hex ) {
				native.value = hex;
				native.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				native.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}
		function setRgb( next, from, keepHue ) {
			rgb = next.map( function ( n ) { return clamp( Math.round( n ), 0, 255 ); } );
			var h = rgbToHsv( rgb );
			hsv = keepHue && h[ 1 ] === 0 ? [ hsv[ 0 ], h[ 1 ], h[ 2 ] ] : h;
			render( from );
			commit();
		}
		function setHsv( next, from ) {
			hsv = next;
			rgb = hsvToRgb( hsv );
			render( from );
			commit();
		}
		function setFormat( f ) {
			format = f;
			saveFormat( f );
			tabHex.setAttribute( 'aria-pressed', 'hex' === f ? 'true' : 'false' );
			tabRgb.setAttribute( 'aria-pressed', 'rgb' === f ? 'true' : 'false' );
			hexWrap.hidden = 'hex' !== f;
			rgbWrap.hidden = 'rgb' !== f;
		}
		function flash( msg ) {
			status.textContent = msg;
			box.classList.add( 'is-flash' );
			clearTimeout( status._t );
			status._t = setTimeout( function () { status.textContent = ''; box.classList.remove( 'is-flash' ); }, 1800 );
		}

		tabs.addEventListener( 'click', function ( e ) {
			var t = e.target.closest( '[data-format]' );
			if ( t ) { setFormat( t.dataset.format ); ( 'hex' === format ? hexInput : rgbInputs[ 0 ] ).focus(); }
		} );

		hexInput.addEventListener( 'input', function () {
			var v = hexInput.value.replace( /[^0-9a-f]/gi, '' ).slice( 0, 6 );
			if ( v !== hexInput.value ) { hexInput.value = v; } // sem "#" no campo (ele já aparece ao lado)
			if ( 6 === v.length ) { setRgb( fromHex( v ), 'hex' ); } // 3 dígitos ("fff") valem ao sair do campo
		} );
		hexInput.addEventListener( 'blur', function () {
			var next = fromHex( hexInput.value );
			if ( next ) { setRgb( next ); } else { render(); }
		} );
		rgbInputs.forEach( function ( input, i ) {
			input.addEventListener( 'input', function () {
				input.value = input.value.replace( /\D/g, '' );
				if ( '' === input.value ) { return; }
				var next = rgb.slice();
				next[ i ] = clamp( +input.value, 0, 255 );
				setRgb( next, 'rgb' );
			} );
			input.addEventListener( 'keydown', function ( e ) {
				if ( 'ArrowUp' === e.key || 'ArrowDown' === e.key ) {
					e.preventDefault();
					var next = rgb.slice();
					next[ i ] = clamp( next[ i ] + ( 'ArrowUp' === e.key ? 1 : -1 ) * ( e.shiftKey ? 10 : 1 ), 0, 255 );
					setRgb( next );
				}
			} );
			input.addEventListener( 'blur', function () { render(); } );
		} );
		// Colar em qualquer campo: aceita HEX ou RGB inteiro e mostra no formato escolhido
		box.addEventListener( 'paste', function ( e ) {
			if ( ! e.target.matches( '.gilda-color__input' ) ) { return; }
			var next = parse( ( e.clipboardData || window.clipboardData ).getData( 'text' ) );
			if ( next ) {
				e.preventDefault();
				setRgb( next );
				flash( 'Cor colada: ' + text() );
			}
		} );
		copy.addEventListener( 'click', function () {
			var value = text();
			var ok = function () { flash( 'Copiado: ' + value ); };
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( value ).then( ok, fallback );
			} else {
				fallback();
			}
			function fallback() {
				var t = el( 'textarea', 'screen-reader-text' );
				t.value = value;
				document.body.appendChild( t );
				t.select();
				try { document.execCommand( 'copy' ); ok(); } catch ( err ) { flash( value ); }
				t.remove();
			}
		} );

		// Paleta: abrir/fechar
		function open( state ) {
			pop.hidden = ! state;
			swatch.setAttribute( 'aria-expanded', state ? 'true' : 'false' );
			box.classList.toggle( 'is-open', state );
			if ( state ) { area.focus( { preventScroll: true } ); }
		}
		swatch.addEventListener( 'click', function () { open( pop.hidden ); } );
		done.addEventListener( 'click', function () { open( false ); swatch.focus(); } );
		document.addEventListener( 'pointerdown', function ( e ) { if ( ! pop.hidden && ! box.contains( e.target ) ) { open( false ); } } );
		box.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! pop.hidden ) { e.preventDefault(); e.stopPropagation(); open( false ); swatch.focus(); }
		} );

		function pick( e ) {
			var r = area.getBoundingClientRect();
			setHsv( [ hsv[ 0 ], clamp( ( e.clientX - r.left ) / r.width, 0, 1 ), 1 - clamp( ( e.clientY - r.top ) / r.height, 0, 1 ) ] );
		}
		area.addEventListener( 'pointerdown', function ( e ) {
			e.preventDefault();
			area.focus( { preventScroll: true } );
			area.setPointerCapture( e.pointerId );
			pick( e );
			var move = function ( ev ) { pick( ev ); };
			var up = function () { area.removeEventListener( 'pointermove', move ); area.removeEventListener( 'pointerup', up ); };
			area.addEventListener( 'pointermove', move );
			area.addEventListener( 'pointerup', up );
		} );
		area.addEventListener( 'keydown', function ( e ) {
			var step = e.shiftKey ? 0.1 : 0.01, s = hsv[ 1 ], v = hsv[ 2 ];
			if ( 'ArrowLeft' === e.key ) { s -= step; } else if ( 'ArrowRight' === e.key ) { s += step; } else if ( 'ArrowUp' === e.key ) { v += step; } else if ( 'ArrowDown' === e.key ) { v -= step; } else { return; }
			e.preventDefault();
			setHsv( [ hsv[ 0 ], clamp( s, 0, 1 ), clamp( v, 0, 1 ) ] );
		} );
		hue.addEventListener( 'input', function () { setHsv( [ +hue.value, hsv[ 1 ] || 0.6, hsv[ 2 ] || 0.6 ], 'hue' ); } );
		presets.addEventListener( 'click', function ( e ) {
			var p = e.target.closest( '[data-hex]' );
			if ( p ) { setRgb( fromHex( p.dataset.hex ) ); }
		} );

		// O valor mudou por fora (ex.: formulário limpo pelo WordPress depois de criar a cor)
		native.addEventListener( 'input', function () {
			var next = fromHex( native.value );
			if ( next && toHex( next ) !== toHex( rgb ) ) { rgb = next; hsv = rgbToHsv( rgb ); render(); }
		} );
		var label = native.id && document.querySelector( 'label[for="' + CSS.escape( native.id ) + '"]' );
		if ( label ) { label.htmlFor = ''; label.addEventListener( 'click', function () { ( 'hex' === format ? hexInput : rgbInputs[ 0 ] ).focus(); } ); }

		setFormat( format );
		render();
	}

	function scan( root ) {
		( root || document ).querySelectorAll( 'input[type="color"]:not(.gilda-color__native)' ).forEach( enhance );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () { scan(); } );
	} else {
		scan();
	}
	window.gildaColorScan = scan;
} )();
