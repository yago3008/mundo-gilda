/**
 * Páginas de texto (paginas.php): adicionar, apagar (com desfazer), subir/descer e arrastar as caixas
 * de pergunta/seção. Os nomes dos campos (items[N][…]) são renumerados na ordem da tela antes de salvar.
 */
( function ( $ ) {
	'use strict';

	var $form = $( '#gilda-pg-form' );
	if ( ! $form.length ) {
		return;
	}
	var $list = $form.find( '[data-gilda-pg-list]' );
	var faq = 'faq' === $list.data( 'kind' );
	var template = $form.find( '[data-gilda-pg-template]' ).html();
	var $undo = $form.find( '[data-gilda-pg-undo]' );
	var removed = null; // { $item, $after, timer }
	var dirty = false;

	function renumber() {
		var $items = $list.children( '[data-gilda-pg-item]' );
		$items.each( function ( i ) {
			$( this ).find( '[data-gilda-pg-num]' ).text( ( faq ? 'Pergunta ' : 'Parte ' ) + ( i + 1 ) );
			$( this ).find( 'input, textarea' ).each( function () {
				this.name = this.name.replace( /^items\[[^\]]*\]/, 'items[' + i + ']' );
			} );
			$( this ).find( '[data-gilda-pg-move="up"]' ).prop( 'disabled', i === 0 );
			$( this ).find( '[data-gilda-pg-move="down"]' ).prop( 'disabled', i === $items.length - 1 );
		} );
		var n = $items.length;
		$form.find( '[data-gilda-pg-count]' ).text( n + ( faq ? ( n === 1 ? ' pergunta' : ' perguntas' ) : ( n === 1 ? ' parte' : ' partes' ) ) );
	}

	function grow( textarea ) {
		textarea.style.height = 'auto';
		textarea.style.height = Math.min( textarea.scrollHeight + 2, 640 ) + 'px';
	}

	function hideUndo() {
		if ( removed ) {
			clearTimeout( removed.timer );
			removed.$item.remove();
			removed = null;
		}
		$undo.prop( 'hidden', true );
	}

	$form.on( 'click', '[data-gilda-pg-add]', function () {
		hideUndo();
		var $item = $( template.replace( /__i__/g, String( Date.now() ) ) );
		$list.append( $item );
		renumber();
		dirty = true;
		$item.find( '.gilda-pg-item__title' ).trigger( 'focus' );
		$item.get( 0 ).scrollIntoView( { block: 'nearest', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
	} );

	$form.on( 'click', '[data-gilda-pg-remove]', function () {
		hideUndo();
		var $item = $( this ).closest( '[data-gilda-pg-item]' );
		var title = $.trim( $item.find( '.gilda-pg-item__title' ).val() );
		removed = { $item: $item, $after: $item.prev(), $parent: $list };
		$item.detach();
		renumber();
		dirty = true;
		$form.find( '[data-gilda-pg-undo-text]' ).text( ( faq ? 'Pergunta apagada' : 'Parte apagada' ) + ( title ? ': “' + title + '”.' : '.' ) );
		$undo.prop( 'hidden', false );
		$form.find( '[data-gilda-pg-undo-btn]' ).trigger( 'focus' );
		removed.timer = setTimeout( hideUndo, 12000 );
	} );

	$form.on( 'click', '[data-gilda-pg-undo-btn]', function () {
		if ( ! removed ) {
			return;
		}
		clearTimeout( removed.timer );
		if ( removed.$after.length && $.contains( $list.get( 0 ), removed.$after.get( 0 ) ) ) {
			removed.$item.insertAfter( removed.$after );
		} else {
			$list.prepend( removed.$item );
		}
		var $back = removed.$item;
		removed = null;
		$undo.prop( 'hidden', true );
		renumber();
		$back.find( '.gilda-pg-item__title' ).trigger( 'focus' );
	} );

	$form.on( 'click', '[data-gilda-pg-move]', function () {
		var $item = $( this ).closest( '[data-gilda-pg-item]' );
		var up = 'up' === $( this ).data( 'gilda-pg-move' );
		if ( up && $item.prev().length ) {
			$item.insertBefore( $item.prev() );
		} else if ( ! up && $item.next().length ) {
			$item.insertAfter( $item.next() );
		}
		renumber();
		dirty = true;
		var $same = $item.find( '[data-gilda-pg-move="' + ( up ? 'up' : 'down' ) + '"]' );
		( $same.prop( 'disabled' ) ? $item.find( '[data-gilda-pg-move="' + ( up ? 'down' : 'up' ) + '"]' ) : $same ).trigger( 'focus' );
	} );

	if ( $.fn.sortable ) {
		$list.sortable( {
			handle: '.gilda-pg-item__handle',
			items: '> [data-gilda-pg-item]',
			placeholder: 'gilda-pg-item gilda-pg-item--placeholder',
			forcePlaceholderSize: true,
			update: function () {
				renumber();
				dirty = true;
			},
		} );
	}

	$form.on( 'input', 'textarea', function () {
		grow( this );
	} );
	$form.on( 'input', 'input, textarea', function () {
		dirty = true;
	} );
	$form.find( 'textarea' ).each( function () {
		grow( this );
	} );

	// Não perder o que foi escrito ao sair sem salvar.
	$form.on( 'submit', function () {
		hideUndo();
		renumber();
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	renumber();
} )( jQuery );
