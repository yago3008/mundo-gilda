<?php
/**
 * Estrela "Destaque no início" da lista de Peças sem recarregar a página.
 *
 * O WooCommerce troca o destaque abrindo um endereço que grava e volta para a lista (a página inteira
 * recarrega). Aqui o clique na estrela pede a troca em segundo plano (mesma permissão e mesmo nonce do
 * WooCommerce) e só a estrela muda. Se der errado, segue o link do WooCommerce, como antes.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_ajax_gilda_toggle_featured',
	static function () {
		check_ajax_referer( 'woocommerce-feature-product' );
		$product = wc_get_product( absint( $_POST['product_id'] ?? 0 ) );
		if ( ! $product || ! current_user_can( 'edit_product', $product->get_id() ) ) {
			wp_send_json_error( null, 403 );
		}
		$product->set_featured( ! $product->get_featured() );
		$product->save();
		wp_send_json_success( array( 'featured' => $product->get_featured() ) );
	}
);

add_action(
	'admin_footer-edit.php',
	static function () {
		if ( 'product' !== ( get_current_screen()->post_type ?? '' ) ) {
			return;
		}
		?>
		<script>
		( function () {
			var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			document.addEventListener( 'click', function ( e ) {
				var link = e.target.closest( 'td.column-featured a[href*="woocommerce_feature_product"]' );
				if ( ! link || e.ctrlKey || e.metaKey || e.shiftKey ) { return; }
				var url = new URL( link.href, location.href ), star = link.querySelector( '.wc-featured' );
				if ( ! star || link.dataset.busy ) { return; }
				e.preventDefault();
				link.dataset.busy = '1';
				var on = star.classList.contains( 'not-featured' ); // estado novo, já mostrado
				star.classList.toggle( 'not-featured', ! on );
				var body = new URLSearchParams( { action: 'gilda_toggle_featured', product_id: url.searchParams.get( 'product_id' ), _wpnonce: url.searchParams.get( '_wpnonce' ) } );
				fetch( ajax, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						if ( ! res || ! res.success ) { throw new Error( 'falhou' ); }
						var featured = !! res.data.featured;
						star.classList.toggle( 'not-featured', ! featured );
						star.textContent = featured ? 'Sim' : 'Não';
						star.setAttribute( 'data-tip', featured ? 'Sim' : 'Não' );
						delete link.dataset.busy;
					} )
					.catch( function () { window.location.href = link.href; } );
			} );
		} )();
		</script>
		<?php
	}
);
