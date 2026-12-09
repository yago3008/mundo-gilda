<?php
/**
 * "Fotos do site" em Dados da loja: as fotos fixas do site que antes só mudavam por script
 * (opção `gilda_site_images`, preenchida por scripts/import-site-images.php).
 *
 * - Banner da página inicial ("hero"): a foto grande do topo da home.
 * - Login do painel ("login"): a foto ao lado do formulário em /wp-login.php. Vazio = usa o banner.
 * - Login e cadastro da loja ("account_carousel"): as fotos que passam ao lado de "Entrar / Cadastre-se"
 *   em Minha conta. Vazio = usa as fotos das peças.
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Campos do cartão.
 *
 * @return array<string,array{label:string,help:string,max:int,title:string,button:string}>
 */
function gilda_fotos_site_fields(): array {
	return array(
		'hero'             => array(
			'label'  => 'Banner da página inicial',
			'help'   => 'A foto grande do topo da página inicial. Foto na horizontal, com pelo menos 2000 px de largura.',
			'max'    => 1,
			'title'  => 'Foto do banner',
			'button' => 'Usar no banner',
		),
		'login'            => array(
			'label'  => 'Foto do login do painel',
			'help'   => 'Aparece ao lado do formulário de entrar no painel. Sem foto aqui, usa a do banner.',
			'max'    => 1,
			'title'  => 'Foto do login do painel',
			'button' => 'Usar no login',
		),
		'account_carousel' => array(
			'label'  => 'Fotos do login e cadastro da loja',
			'help'   => 'Passam ao lado de "Entrar / Cadastre-se" em Minha conta. Arraste para mudar a ordem. Sem fotos aqui, usa as fotos das peças.',
			'max'    => 0,
			'title'  => 'Fotos do login e cadastro',
			'button' => 'Usar estas fotos',
		),
	);
}

/** IDs salvos de um campo (sempre lista). */
function gilda_fotos_site_ids( string $key ): array {
	$images = (array) get_option( 'gilda_site_images', array() );
	$value  = $images[ $key ] ?? array();
	$ids    = is_array( $value ) ? $value : array( $value );
	return array_values( array_filter( array_map( 'absint', $ids ), 'wp_attachment_is_image' ) );
}

/* Salva junto com Dados da loja. */
add_action(
	'gilda_store_save',
	static function ( array $post ) {
		if ( ! isset( $post['gilda_fotos_site_present'] ) ) {
			return;
		}
		$images = (array) get_option( 'gilda_site_images', array() );
		$input  = (array) ( $post['gilda_fotos_site'] ?? array() );
		foreach ( gilda_fotos_site_fields() as $key => $field ) {
			$raw = $input[ $key ] ?? ( 1 === $field['max'] ? '' : array() );
			$ids = array_values( array_filter( array_map( 'absint', (array) $raw ), 'wp_attachment_is_image' ) );
			if ( 1 === $field['max'] ) {
				if ( $ids ) {
					$images[ $key ] = $ids[0];
				} elseif ( 'hero' !== $key ) {
					unset( $images[ $key ] ); // sem foto: volta para a reserva (o banner nunca fica vazio)
				}
			} else {
				$images[ $key ] = $ids;
			}
		}
		update_option( 'gilda_site_images', $images, false );
		if ( function_exists( 'gilda_catalog_cache_flush' ) ) {
			gilda_catalog_cache_flush();
		}
	}
);

/* Cartão na coluna principal de Dados da loja. */
add_action(
	'gilda_store_main',
	static function () {
		if ( ! function_exists( 'gilda_photo_field' ) ) {
			return;
		}
		?>
		<section class="gilda-card gilda-fotos-site" id="gilda-fotos-site" aria-labelledby="gilda-fotos-site-t">
			<h2 id="gilda-fotos-site-t" class="gilda-h2">Fotos do site</h2>
			<input type="hidden" name="gilda_fotos_site_present" value="1" />
			<?php foreach ( gilda_fotos_site_fields() as $key => $field ) : ?>
				<div class="gilda-field gilda-fotos-site__field">
					<span class="gilda-label"><?php echo esc_html( $field['label'] ); ?></span>
					<?php
					gilda_photo_field(
						'gilda_fotos_site[' . $key . ']',
						gilda_fotos_site_ids( $key ),
						$field['max'],
						array(
							'title'  => $field['title'],
							'button' => $field['button'],
							'alt'    => false,
							'add'    => 1 === $field['max'] ? '+ Escolher foto' : '+ Adicionar fotos',
						)
					);
					?>
					<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
				</div>
			<?php endforeach; ?>
			<p class="description">Salve em "Salvar dados da loja".</p>
		</section>
		<?php
	},
	5 // antes da Faixa de avisos
);
