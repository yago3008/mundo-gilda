<?php
/**
 * Checkout: escolher um endereço salvo ou usar outro (e salvá-lo com um apelido).
 *
 * O checkout do tema é o clássico (shortcode) com etapas; o endereço de entrega são os campos billing_*
 * (os de shipping_* são removidos pelo tema, e o WooCommerce entrega no endereço de cobrança).
 * O seletor é posto na etapa "Entrega" por assets/checkout.js e preenche esses campos; o frete
 * recalcula pelo CEP (update_checkout).
 *
 * Campos enviados com o pedido:
 *  - gilda_endereco: id do endereço salvo escolhido, ou "novo";
 *  - gilda_endereco_salvar (1) e gilda_endereco_apelido: salvar o endereço novo na conta.
 *
 * Depois do pedido, o endereço da conta volta a ser o padrão: mandar um presente para outro lugar não
 * troca o endereço da cliente.
 */

defined( 'ABSPATH' ) || exit;

function gilda_enderecos_no_checkout(): bool {
	return is_user_logged_in() && function_exists( 'is_checkout' ) && is_checkout()
		&& ! is_order_received_page() && ! is_wc_endpoint_url( 'order-pay' );
}

/** Campos do checkout (billing_*) que vêm de um endereço salvo. */
function gilda_enderecos_campos_checkout(): array {
	return array( 'postcode', 'address_1', 'number', 'address_2', 'neighborhood', 'city', 'state' );
}

/** O checkout abre com o endereço padrão (e não com o do último pedido, que pode ter sido um presente). */
add_filter(
	'woocommerce_checkout_get_value',
	static function ( $value, $input ) {
		if ( null !== $value || ! is_user_logged_in() || 0 !== strpos( (string) $input, 'billing_' ) ) {
			return $value;
		}
		$campo = substr( $input, 8 );
		if ( ! in_array( $campo, gilda_enderecos_campos_checkout(), true ) ) {
			return $value;
		}
		$padrao = gilda_enderecos_padrao( get_current_user_id() );
		return $padrao ? (string) ( $padrao[ $campo ] ?? '' ) : $value;
	},
	10,
	2
);

/** Seletor (o JS o leva para a etapa "Entrega"). */
add_action(
	'woocommerce_checkout_before_customer_details',
	static function () {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$user_id = get_current_user_id();
		$list    = gilda_enderecos_get( $user_id );
		$padrao  = gilda_enderecos_padrao_id( $user_id );
		if ( $list ) {
			uksort( $list, static fn( $a, $b ) => (int) ( (string) $b === $padrao ) - (int) ( (string) $a === $padrao ) );
		}
		?>
		<div class="gilda-enderecos-checkout" id="gilda-enderecos-checkout" hidden>
			<?php if ( $list ) : ?>
				<fieldset class="gilda-enderecos-picker">
					<legend class="gilda-enderecos-picker__legenda"><?php esc_html_e( 'Entregar em', 'gilda' ); ?></legend>
					<div class="gilda-enderecos-picker__opcoes">
						<?php
						foreach ( $list as $id => $e ) :
							$id    = (string) $id;
							$dados = array_intersect_key( $e, array_flip( gilda_enderecos_campos_checkout() ) );
							?>
							<label class="gilda-enderecos-opcao">
								<input type="radio" name="gilda_endereco" value="<?php echo esc_attr( $id ); ?>" data-endereco="<?php echo esc_attr( wp_json_encode( $dados ) ); ?>"<?php checked( $id, $padrao ); ?>>
								<span class="gilda-enderecos-opcao__texto">
									<span class="gilda-enderecos-opcao__apelido">
										<?php echo esc_html( $e['apelido'] ); ?>
										<?php if ( $id === $padrao ) : ?>
											<span class="gilda-enderecos-opcao__selo"><?php esc_html_e( 'Padrão', 'gilda' ); ?></span>
										<?php endif; ?>
									</span>
									<span class="gilda-enderecos-opcao__resumo"><?php echo esc_html( gilda_enderecos_resumo( $e ) ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
						<label class="gilda-enderecos-opcao gilda-enderecos-opcao--novo">
							<input type="radio" name="gilda_endereco" value="novo">
							<span class="gilda-enderecos-opcao__texto">
								<span class="gilda-enderecos-opcao__apelido"><?php esc_html_e( 'Outro endereço', 'gilda' ); ?></span>
								<span class="gilda-enderecos-opcao__resumo"><?php esc_html_e( 'Para um presente ou outro lugar', 'gilda' ); ?></span>
							</span>
						</label>
					</div>
					<a class="gilda-enderecos-picker__gerenciar" href="<?php echo esc_url( gilda_enderecos_url() ); ?>"><?php esc_html_e( 'Gerenciar endereços', 'gilda' ); ?></a>
				</fieldset>
			<?php else : ?>
				<input type="hidden" name="gilda_endereco" value="novo">
			<?php endif; ?>

			<div class="gilda-enderecos-salvar">
				<?php if ( $list ) : ?>
					<?php if ( count( $list ) < GILDA_ENDERECOS_MAX ) : ?>
						<p class="form-row gilda-checkout-field--full gilda-enderecos-salvar__caixa">
							<label class="checkbox">
								<input type="checkbox" class="input-checkbox" name="gilda_endereco_salvar" id="gilda_endereco_salvar" value="1">
								<span><?php esc_html_e( 'Salvar este endereço na minha conta', 'gilda' ); ?></span>
							</label>
						</p>
					<?php endif; ?>
				<?php else : ?>
					<input type="hidden" name="gilda_endereco_salvar" value="1">
				<?php endif; ?>
				<p class="form-row gilda-checkout-field--full gilda-enderecos-salvar__apelido"<?php echo $list ? ' hidden' : ''; ?>>
					<label for="gilda_endereco_apelido">
						<?php echo $list ? esc_html__( 'Apelido do endereço', 'gilda' ) : esc_html__( 'Apelido do endereço (opcional)', 'gilda' ); ?>
					</label>
					<span class="woocommerce-input-wrapper">
						<input type="text" class="input-text" name="gilda_endereco_apelido" id="gilda_endereco_apelido" maxlength="<?php echo (int) GILDA_ENDERECOS_APELIDO_MAX; ?>" autocomplete="off" placeholder="<?php echo esc_attr( $list ? __( 'Ex.: Casa da minha mãe', 'gilda' ) : __( 'Ex.: Minha casa', 'gilda' ) ); ?>" aria-describedby="gilda_endereco_apelido_dica">
					</span>
					<span class="gilda-enderecos-salvar__dica" id="gilda_endereco_apelido_dica">
						<?php echo $list ? esc_html__( 'Fica guardado em Minha conta → Endereços.', 'gilda' ) : esc_html__( 'Guardamos este endereço em Minha conta → Endereços para as próximas compras.', 'gilda' ); ?>
					</span>
				</p>
			</div>
		</div>
		<?php
	}
);

/** Endereço salvo escolhido no pedido (só se for da cliente), ou null. */
function gilda_enderecos_escolhido( array $list ): ?array {
	$id = isset( $_POST['gilda_endereco'] ) ? sanitize_key( wp_unslash( $_POST['gilda_endereco'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- o WooCommerce verifica o nonce do checkout.
	return $list[ $id ] ?? null;
}

function gilda_enderecos_quer_salvar(): bool {
	return ! empty( $_POST['gilda_endereco_salvar'] ) && 'novo' === ( $_POST['gilda_endereco'] ?? 'novo' ); // phpcs:ignore WordPress.Security.NonceVerification
}

/** Apelido obrigatório para salvar um endereço a mais. */
add_action(
	'woocommerce_after_checkout_validation',
	static function ( $data, $errors ) {
		if ( ! is_user_logged_in() || ! gilda_enderecos_quer_salvar() ) {
			return;
		}
		$list    = gilda_enderecos_get( get_current_user_id() );
		$apelido = trim( sanitize_text_field( wp_unslash( $_POST['gilda_endereco_apelido'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $list && '' === $apelido ) {
			$errors->add( 'gilda_endereco_apelido', __( 'Dê um apelido para o endereço que você quer salvar, por exemplo "Casa da minha mãe".', 'gilda' ), array( 'id' => 'gilda_endereco_apelido' ) );
		}
	},
	10,
	2
);

/**
 * Antes de o WooCommerce gravar o cliente: salva o endereço novo (se pedido, ou se é o primeiro) e
 * devolve ao cliente o endereço padrão, para o endereço deste pedido não virar o da conta.
 */
add_action(
	'woocommerce_checkout_update_customer',
	static function ( $customer, $data ) {
		$user_id = (int) $customer->get_id();
		if ( $user_id <= 0 ) {
			return;
		}
		$list   = gilda_enderecos_get( $user_id );
		$padrao = gilda_enderecos_padrao_id( $user_id );

		if ( ! gilda_enderecos_escolhido( $list ) && ( gilda_enderecos_quer_salvar() || ! $list ) && count( $list ) < GILDA_ENDERECOS_MAX ) {
			$raw = array( 'apelido' => wp_unslash( $_POST['gilda_endereco_apelido'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
			foreach ( gilda_enderecos_campos_checkout() as $campo ) {
				$raw[ $campo ] = (string) ( $data[ "billing_{$campo}" ] ?? '' );
			}
			$raw['phone']             = (string) ( $data['billing_phone'] ?? '' );
			list( $endereco, $erros ) = gilda_enderecos_validar( $raw, false );
			$repetido                 = array_filter( $list, static fn( $e ) => gilda_enderecos_mesmo_lugar( $e, $endereco ) );
			if ( ! $erros && ! $repetido ) {
				if ( '' === $endereco['apelido'] ) {
					$endereco['apelido'] = $list
						/* translators: %d: número do endereço */
						? sprintf( __( 'Endereço %d', 'gilda' ), count( $list ) + 1 )
						: __( 'Minha casa', 'gilda' );
				}
				$id          = gilda_enderecos_novo_id();
				$list[ $id ] = array_merge( array( 'id' => $id ), $endereco );
				update_user_meta( $user_id, GILDA_ENDERECOS_META, $list );
				if ( ! $padrao ) {
					$padrao = $id;
					update_user_meta( $user_id, GILDA_ENDERECOS_META_PADRAO, $id );
				}
			}
		}

		if ( isset( $list[ $padrao ] ) ) {
			gilda_enderecos_aplicar_no_cliente( $customer, $list[ $padrao ] );
		}
	},
	10,
	2
);

/** Telefone de quem recebe: o do endereço salvo escolhido, se tiver. */
add_action(
	'woocommerce_checkout_create_order',
	static function ( $order ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$escolhido = gilda_enderecos_escolhido( gilda_enderecos_get( get_current_user_id() ) );
		if ( $escolhido && ! empty( $escolhido['phone'] ) ) {
			$order->set_shipping_phone( $escolhido['phone'] );
		}
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! gilda_enderecos_no_checkout() ) {
			return;
		}
		wp_enqueue_style( 'gilda-enderecos', GILDA_ENDERECOS_URL . 'assets/enderecos.css', array(), GILDA_ENDERECOS_VERSION );
		wp_enqueue_script( 'gilda-enderecos-checkout', GILDA_ENDERECOS_URL . 'assets/checkout.js', array( 'jquery' ), GILDA_ENDERECOS_VERSION, array( 'in_footer' => true ) );

		$padrao = gilda_enderecos_padrao( get_current_user_id() );
		if ( $padrao ) {
			gilda_enderecos_valores_do_plugin( (string) $padrao['number'], (string) $padrao['neighborhood'] );
		}
	}
);
