<?php
/**
 * Guia de tamanhos: medidas do corpo (busto, cintura, quadril, em cm) guardadas em cada tamanho
 * (termo pa_tamanho, meta gilda_medidas). O guia de cada peça é montado sozinho com os tamanhos dela.
 *
 * - Onde as donas preenchem: na tela "Nova peça" (a tabela abaixo dos tamanhos mostra só os tamanhos
 *   marcados) e em Categorias e cores → Tamanhos. Mudou num lugar, muda no outro e em todas as peças
 *   com aquele tamanho.
 * - Na página da peça, o botão "Guia de tamanhos" abre a tabela (tema: inc/woocommerce.php).
 *
 * Para o tema (com function_exists): gilda_product_size_guide( $product ).
 *
 * @package gilda
 */

defined( 'ABSPATH' ) || exit;

/** Colunas do guia, na ordem: chave => rótulo. */
function gilda_size_measure_fields(): array {
	return array(
		'busto'   => 'Busto',
		'cintura' => 'Cintura',
		'quadril' => 'Quadril',
	);
}

/** Medidas de um tamanho (só as preenchidas): chave => texto, ex. array( 'busto' => '88' ). */
function gilda_size_measures( int $term_id ): array {
	$saved = get_term_meta( $term_id, 'gilda_medidas', true );
	$out   = array();
	foreach ( array_keys( gilda_size_measure_fields() ) as $key ) {
		$value = is_array( $saved ) ? trim( (string) ( $saved[ $key ] ?? '' ) ) : '';
		if ( '' !== $value ) {
			$out[ $key ] = $value;
		}
	}
	return $out;
}

/**
 * Limpa um valor digitado: número com vírgula ou faixa ("88", "88,5", "88-90"). Vazio se não for medida.
 */
function gilda_size_measure_clean( $raw ): string {
	$value = trim( str_replace( array( '–', '—', ' a ' ), '-', wp_strip_all_tags( (string) $raw ) ) );
	$value = str_replace( array( 'cm', ' ' ), '', strtolower( $value ) );
	$value = str_replace( '.', ',', $value );
	return preg_match( '/^\d{1,3}(,\d)?(-\d{1,3}(,\d)?)?$/', $value ) ? $value : '';
}

/** Grava as medidas de um tamanho a partir de array( 'busto' => '88', ... ). Campos vazios saem. */
function gilda_size_measures_save( int $term_id, array $raw ): void {
	$clean = array();
	foreach ( array_keys( gilda_size_measure_fields() ) as $key ) {
		$value = gilda_size_measure_clean( $raw[ $key ] ?? '' );
		if ( '' !== $value ) {
			$clean[ $key ] = $value;
		}
	}
	if ( $clean ) {
		update_term_meta( $term_id, 'gilda_medidas', $clean );
	} else {
		delete_term_meta( $term_id, 'gilda_medidas' );
	}
}

/**
 * Guia de uma peça: os tamanhos dela (na ordem da peça) com as medidas, e só as colunas que têm algum
 * valor. Vazio quando a peça não tem tamanhos ou nenhum tamanho tem medida.
 *
 * @return array{columns: array<string,string>, rows: array<int,array{slug:string,name:string,values:array<string,string>}>}|array{}
 */
function gilda_product_size_guide( $product ): array {
	if ( ! $product instanceof WC_Product ) {
		return array();
	}
	$attributes = $product->get_attributes();
	$attribute  = $attributes['pa_tamanho'] ?? null;
	if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->is_taxonomy() ) {
		return array();
	}
	$rows    = array();
	$options = array_map( 'intval', $attribute->get_options() );
	// Mesma ordem dos botões de tamanho (PP→GG, 36→44: a ordem do atributo), não a alfabética.
	$terms = array_filter(
		wc_get_product_terms( $product->get_id(), 'pa_tamanho', array( 'fields' => 'all' ) ),
		static fn( $term ) => in_array( (int) $term->term_id, $options, true )
	);
	foreach ( $terms as $term ) {
		$rows[] = array(
			'slug'   => $term->slug,
			'name'   => $term->name,
			'values' => gilda_size_measures( (int) $term->term_id ),
		);
	}
	$columns = array_filter(
		gilda_size_measure_fields(),
		static function ( $key ) use ( $rows ) {
			foreach ( $rows as $row ) {
				if ( isset( $row['values'][ $key ] ) ) {
					return true;
				}
			}
			return false;
		},
		ARRAY_FILTER_USE_KEY
	);
	return $columns ? array( 'columns' => $columns, 'rows' => $rows ) : array();
}

/* -------------------------------------------------------------------------
 * Categorias e cores → Tamanhos: campos de medida ao criar/editar e coluna na lista
 * ---------------------------------------------------------------------- */

add_action(
	'pa_tamanho_add_form_fields',
	static function () {
		?>
		<div class="form-field gilda-measures-field">
			<label>Medidas do corpo para o guia de tamanhos (cm)</label>
			<div class="gilda-measures-inputs">
				<?php foreach ( gilda_size_measure_fields() as $key => $label ) : ?>
					<label><?php echo esc_html( $label ); ?> <input type="text" name="gilda_medidas[<?php echo esc_attr( $key ); ?>]" inputmode="decimal" size="6" autocomplete="off"></label>
				<?php endforeach; ?>
			</div>
			<p>Aparecem no botão "Guia de tamanhos" de todas as peças com este tamanho. Pode deixar vazio.</p>
		</div>
		<?php
	}
);

add_action(
	'pa_tamanho_edit_form_fields',
	static function ( $term ) {
		$values = gilda_size_measures( (int) $term->term_id );
		?>
		<tr class="form-field gilda-measures-field">
			<th scope="row"><label>Medidas do corpo (cm)</label></th>
			<td>
				<div class="gilda-measures-inputs">
					<?php foreach ( gilda_size_measure_fields() as $key => $label ) : ?>
						<label><?php echo esc_html( $label ); ?> <input type="text" name="gilda_medidas[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $values[ $key ] ?? '' ); ?>" inputmode="decimal" size="6" autocomplete="off"></label>
					<?php endforeach; ?>
				</div>
				<p class="description">Aparecem no botão "Guia de tamanhos" de todas as peças com este tamanho.</p>
			</td>
		</tr>
		<?php
	}
);

/** Salva as medidas vindas da tela do tamanho (o WordPress já conferiu o nonce e a permissão do termo). */
function gilda_size_term_save( $term_id ): void {
	if ( ! isset( $_POST['gilda_medidas'] ) || ! is_array( $_POST['gilda_medidas'] ) || ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	gilda_size_measures_save( (int) $term_id, wp_unslash( $_POST['gilda_medidas'] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- limpo em gilda_size_measure_clean().
}
add_action( 'created_pa_tamanho', 'gilda_size_term_save' );
add_action( 'edited_pa_tamanho', 'gilda_size_term_save' );

add_filter(
	'manage_edit-pa_tamanho_columns',
	static function ( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['gilda_medidas'] = 'Medidas (cm)';
			}
		}
		return $out;
	}
);

add_filter(
	'manage_pa_tamanho_custom_column',
	static function ( $content, $column, $term_id ) {
		if ( 'gilda_medidas' !== $column ) {
			return $content;
		}
		$values = gilda_size_measures( (int) $term_id );
		if ( ! $values ) {
			return '<span aria-hidden="true">—</span><span class="screen-reader-text">sem medidas</span>';
		}
		$fields = gilda_size_measure_fields();
		$parts  = array();
		foreach ( $values as $key => $value ) {
			$parts[] = esc_html( $fields[ $key ] . ' ' . $value );
		}
		return implode( ' · ', $parts );
	},
	10,
	3
);
