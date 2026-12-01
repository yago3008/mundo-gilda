/* Aviso de venda no painel (ver vendas.php): Heartbeat → aviso no canto, número do menu, título da aba e um toque. */
( function ( $ ) {
	if ( ! window.wp || ! wp.heartbeat || ! window.gildaVendas ) {
		return;
	}
	let since = Number( window.gildaVendas.since ) || 0;
	const seen = new Set();
	let unread = 0;
	const baseTitle = document.title;

	const stack = document.createElement( 'div' );
	stack.className = 'gilda-sale-toasts';
	stack.setAttribute( 'role', 'status' );
	stack.setAttribute( 'aria-live', 'polite' );
	document.body.appendChild( stack );

	// Toque curto e baixo (dois tons). O navegador só deixa tocar depois de um clique na página: sem isso, fica mudo.
	let audio = null;
	const chime = () => {
		try {
			audio = audio || new ( window.AudioContext || window.webkitAudioContext )();
			if ( audio.state === 'suspended' ) {
				audio.resume();
			}
			[ [ 880, 0 ], [ 1320, 0.16 ] ].forEach( ( [ freq, at ] ) => {
				const osc = audio.createOscillator();
				const gain = audio.createGain();
				osc.type = 'sine';
				osc.frequency.value = freq;
				const t = audio.currentTime + at;
				gain.gain.setValueAtTime( 0.0001, t );
				gain.gain.exponentialRampToValueAtTime( 0.08, t + 0.02 );
				gain.gain.exponentialRampToValueAtTime( 0.0001, t + 0.5 );
				osc.connect( gain ).connect( audio.destination );
				osc.start( t );
				osc.stop( t + 0.55 );
			} );
		} catch ( e ) { /* sem som */ }
	};

	const setTitle = () => {
		document.title = unread ? `(${ unread }) nova venda; · ${ baseTitle }` : baseTitle;
	};
	const markRead = () => {
		if ( document.visibilityState === 'visible' && unread ) {
			unread = 0;
			setTitle();
		}
	};
	document.addEventListener( 'visibilitychange', markRead );
	window.addEventListener( 'focus', markRead );

	// Número de "Pedidos" no menu (o das donas e o do WooCommerce para o administrador).
	const updateBadge = ( count ) => {
		document.querySelectorAll( '#adminmenu a[href*="shop_order"], #adminmenu a[href*="page=wc-orders"]' ).forEach( ( link ) => {
			if ( link.closest( '.wp-submenu' ) && ! link.querySelector( '.awaiting-mod' ) ) {
				return; // só onde já havia número (ou no item principal)
			}
			const name = link.querySelector( '.wp-menu-name' ) || link;
			let badge = name.querySelector( '.awaiting-mod' );
			if ( ! count ) {
				if ( badge ) {
					badge.remove();
				}
				return;
			}
			if ( ! badge ) {
				badge = document.createElement( 'span' );
				badge.innerHTML = '<span class="pending-count"></span>';
				name.appendChild( document.createTextNode( ' ' ) );
				name.appendChild( badge );
			}
			badge.className = `awaiting-mod count-${ count }`;
			badge.querySelector( '.pending-count' ).textContent = String( count );
		} );
	};

	const close = ( toast ) => {
		toast.classList.add( 'is-leaving' );
		setTimeout( () => toast.remove(), 250 );
	};

	const show = ( sale ) => {
		const toast = document.createElement( 'div' );
		toast.className = `gilda-sale-toast${ sale.paid ? ' is-paid' : '' }`;
		toast.dataset.order = String( sale.id );
		const title = document.createElement( 'p' );
		title.className = 'gilda-sale-toast__title';
		title.textContent = sale.title;
		const semi = document.createElement( 'span' );
		semi.textContent = ';';
		title.appendChild( semi );
		const line = document.createElement( 'p' );
		line.className = 'gilda-sale-toast__line';
		line.textContent = sale.line;
		const detail = document.createElement( 'p' );
		detail.className = 'gilda-sale-toast__detail';
		detail.textContent = sale.detail;
		const open = document.createElement( 'a' );
		open.className = 'gilda-sale-toast__open';
		open.href = sale.url;
		open.textContent = 'Abrir pedido';
		const x = document.createElement( 'button' );
		x.type = 'button';
		x.className = 'gilda-sale-toast__close';
		x.setAttribute( 'aria-label', 'Fechar aviso' );
		x.textContent = '×';
		x.addEventListener( 'click', () => close( toast ) );
		toast.append( title, line, detail, open, x );
		stack.prepend( toast );
		// No máximo 4 avisos na tela: os mais antigos saem.
		[ ...stack.children ].slice( 4 ).forEach( close );
	};

	$( document ).on( 'heartbeat-send', ( e, data ) => {
		data.gilda_sales = { since };
	} );

	$( document ).on( 'heartbeat-tick', ( e, data ) => {
		const r = data && data.gilda_sales;
		if ( ! r ) {
			return;
		}
		// Volta 2 s para não perder uma venda no mesmo segundo da consulta (as repetidas são ignoradas).
		since = Math.max( since, Number( r.now ) - 2 );
		const fresh = ( r.orders || [] ).filter( ( s ) => ! seen.has( s.key ) );
		fresh.forEach( ( s ) => {
			seen.add( s.key );
			show( s );
		} );
		updateBadge( Number( r.to_ship ) || 0 );
		// Início do painel: o número "Para separar e enviar" também.
		const kpi = document.querySelector( '[data-kpi="to-ship"] .gilda-kpi__value' );
		if ( kpi ) {
			kpi.textContent = String( Number( r.to_ship ) || 0 );
		}
		if ( fresh.length ) {
			chime();
			if ( document.visibilityState !== 'visible' || ! document.hasFocus() ) {
				unread += fresh.length;
				setTitle();
			}
		}
	} );
}( jQuery ) );
