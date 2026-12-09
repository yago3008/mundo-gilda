/**
 * Minha conta → Endereços: pede confirmação antes de apagar um endereço.
 */
( function () {
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target.closest && event.target.closest( 'form[data-gilda-confirmar]' );
		if ( form && ! window.confirm( form.getAttribute( 'data-gilda-confirmar' ) ) ) {
			event.preventDefault();
		}
	} );
} )();
