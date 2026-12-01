/**
 * GILDA; "você também vai gostar" na página da peça: ao escolher a cor, as peças que existem nessa cor
 * vão para a frente, já com a foto daquela cor e com o link abrindo nela ("também em Marrom"). As outras
 * seguem na ordem do servidor (mesmo capítulo, cor em comum, mesmo tipo: inc/woocommerce.php).
 * Sem cor escolhida, volta tudo ao original. Dados: <script class="gilda-related-data"> logo depois do grupo .gilda-related.
 */
( function () {
	'use strict';

	const ATTR = 'attribute_pa_cor';
	const section = document.querySelector( '.gilda-related' );
	const dataEl = document.querySelector( 'script.gilda-related-data' ); // logo depois do grupo
	const list = section && section.querySelector( '.wc-block-product-template' );
	if ( ! dataEl || ! list ) {
		return;
	}
	let data;
	try {
		data = JSON.parse( dataEl.textContent );
	} catch ( e ) {
		return;
	}

	const cards = Array.from( list.children ).map( ( li, index ) => {
		const match = /(?:^|\s)post-(\d+)(?:\s|$)/.exec( li.className );
		const img = li.querySelector( '.wc-block-components-product-image img, img' );
		const title = li.querySelector( '.wp-block-post-title' );
		return {
			li,
			index,
			info: ( match && data[ match[ 1 ] ] ) || { chapter: false, colors: {} },
			img,
			title,
			links: Array.from( li.querySelectorAll( 'a[href]' ) ),
			original: img ? { src: img.getAttribute( 'src' ), srcset: img.getAttribute( 'srcset' ) || '' } : null,
		};
	} );
	cards.forEach( ( card ) => {
		card.links.forEach( ( a ) => ( a.dataset.gildaHref = a.getAttribute( 'href' ) ) );
	} );

	/** Etiqueta sobre a foto (canto de baixo): "também em Marrom" ou "do mesmo capítulo". */
	function setTag( card, text ) {
		let tag = card.li.querySelector( '.gilda-related__why' );
		if ( ! text ) {
			if ( tag ) {
				tag.remove();
			}
			return;
		}
		if ( ! tag ) {
			tag = document.createElement( 'span' );
			tag.className = 'gilda-related__why';
			const media = card.li.querySelector( '.gilda-card-media' );
			if ( media ) {
				media.appendChild( tag );
			} else {
				( card.title || card.li.lastElementChild ).before( tag );
			}
		}
		tag.textContent = text;
	}

	function setImage( card, photo ) {
		if ( ! card.img ) {
			return;
		}
		const next = photo && photo.src ? photo : card.original;
		// Compara com o alvo (não com o src atual): uma troca ainda carregando é cancelada pela próxima.
		if ( ( card.target || card.original.src ) === next.src ) {
			return;
		}
		card.target = next.src;
		// Carrega e decodifica antes de trocar, para não piscar.
		const probe = new Image();
		if ( next.srcset ) {
			probe.sizes = card.img.sizes || '';
			probe.srcset = next.srcset;
		}
		probe.src = next.src;
		const swap = () => {
			if ( card.target !== next.src ) {
				return;
			}
			card.img.removeAttribute( 'loading' );
			if ( next.srcset ) {
				card.img.setAttribute( 'srcset', next.srcset );
			} else {
				card.img.removeAttribute( 'srcset' );
			}
			card.img.setAttribute( 'src', next.src );
		};
		( probe.decode ? probe.decode() : Promise.resolve() ).then( swap, swap );
	}

	function setLinks( card, color ) {
		card.links.forEach( ( a ) => {
			const base = a.dataset.gildaHref;
			if ( ! color ) {
				a.setAttribute( 'href', base );
				return;
			}
			try {
				const url = new URL( base, window.location.href );
				url.searchParams.set( ATTR, color );
				a.setAttribute( 'href', url.toString() );
			} catch ( e ) {
				a.setAttribute( 'href', base );
			}
		} );
	}

	let current = null;
	function apply( color ) {
		color = color || '';
		if ( color === current ) {
			return;
		}
		current = color;
		const ordered = cards.slice().sort( ( a, b ) => {
			const am = color && a.info.colors[ color ] ? 1 : 0;
			const bm = color && b.info.colors[ color ] ? 1 : 0;
			return bm - am || a.index - b.index;
		} );
		const changed = ordered.some( ( card, i ) => list.children[ i ] !== card.li );
		ordered.forEach( ( card ) => {
			const photo = color ? card.info.colors[ color ] : null;
			setImage( card, photo );
			setLinks( card, photo ? color : '' );
			setTag( card, photo ? `também em ${ photo.name }` : card.info.chapter ? 'do mesmo capítulo' : '' );
		} );
		if ( changed ) {
			ordered.forEach( ( card ) => list.appendChild( card.li ) );
			list.scrollTo( { left: 0, behavior: 'auto' } );
		}
	}

	const select = document.querySelector( `form.variations_form select[name="${ ATTR }"]` );
	apply( select ? select.value : '' );
	if ( ! select ) {
		return;
	}
	// O WooCommerce dispara "change" pelo jQuery (não chega a um addEventListener nativo).
	if ( window.jQuery ) {
		window.jQuery( select ).on( 'change', () => apply( select.value ) );
		window.jQuery( select.form ).on( 'reset_data', () => window.setTimeout( () => apply( select.value ), 0 ) );
	}
	select.addEventListener( 'change', () => apply( select.value ) );
} )();
