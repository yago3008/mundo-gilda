<?php
/**
 * Minha conta → Endereços: lista dos endereços salvos (com apelido), adicionar, editar, apagar e
 * marcar o padrão. Substitui as telas de endereço do WooCommerce (/edit-address/shipping|billing/).
 *
 * URLs: /minha-conta/enderecos/ (endpoint edit-address; lista), ?endereco=novo (novo), ?endereco=<id> (editar).
 */

defined( 'ABSPATH' ) || exit;

/** Troca a tela de endereços do WooCommerce pela nossa. */
add_action(
	'wp',
	static function () {
		remove_action( 'woocommerce_account_edit-address_endpoint', 'woocommerce_account_edit_address' );
		add_action( 'woocommerce_account_edit-address_endpoint', 'gilda_enderecos_tela_conta' );
	}
);

function gilda_enderecos_url( array $args = array() ): string {
	$url = wc_get_endpoint_url( 'edit-address', '', wc_get_page_permalink( 'myaccount' ) );
	return $args ? add_query_arg( $args, $url ) : $url;
}

function gilda_enderecos_na_tela(): bool {
	return function_exists( 'is_account_page' ) && is_account_page() && is_user_logged_in()
		&& function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' );
}

/**
 * Formulários (salvar, apagar, tornar padrão) e o redirecionamento das URLs antigas
 * /edit-address/shipping/ e /edit-address/billing/ para a lista.
 */
add_action(
	'template_redirect',
	static function () {
		if ( ! gilda_enderecos_na_tela() ) {
			return;
		}
		global $wp;
		$user_id = get_current_user_id();
		$acao    = isset( $_POST['gilda_endereco_acao'] ) ? sanitize_key( wp_unslash( $_POST['gilda_endereco_acao'] ) ) : '';

		if ( '' === $acao ) {
			if ( ! empty( $wp->query_vars['edit-address'] ) ) {
				wp_safe_redirect( gilda_enderecos_url() );
				exit;
			}
			return;
		}
		if ( ! isset( $_POST['_gilda_endereco_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_gilda_endereco_nonce'] ) ), 'gilda_endereco' ) ) {
			wc_add_notice( __( 'A página expirou. Tente de novo.', 'gilda' ), 'error' );
			wp_safe_redirect( gilda_enderecos_url() );
			exit;
		}

		$list   = gilda_enderecos_get( $user_id );
		$padrao = gilda_enderecos_padrao_id( $user_id );
		$id     = isset( $_POST['gilda_endereco_id'] ) ? sanitize_key( wp_unslash( $_POST['gilda_endereco_id'] ) ) : '';

		if ( 'apagar' === $acao && isset( $list[ $id ] ) ) {
			$apelido = $list[ $id ]['apelido'];
			unset( $list[ $id ] );
			gilda_enderecos_salvar_lista( $user_id, $list, $padrao === $id ? '' : $padrao );
			/* translators: %s: apelido do endereço */
			wc_add_notice( sprintf( __( 'Endereço "%s" apagado.', 'gilda' ), $apelido ) );
			wp_safe_redirect( gilda_enderecos_url() );
			exit;
		}

		if ( 'padrao' === $acao && isset( $list[ $id ] ) ) {
			gilda_enderecos_salvar_lista( $user_id, $list, $id );
			/* translators: %s: apelido do endereço */
			wc_add_notice( sprintf( __( '"%s" agora é o seu endereço padrão.', 'gilda' ), $list[ $id ]['apelido'] ) );
			wp_safe_redirect( gilda_enderecos_url() );
			exit;
		}

		if ( 'salvar' === $acao ) {
			$novo = ! isset( $list[ $id ] );
			if ( $novo && count( $list ) >= GILDA_ENDERECOS_MAX ) {
				/* translators: %d: número máximo de endereços */
				wc_add_notice( sprintf( __( 'Você pode guardar até %d endereços. Apague um para adicionar outro.', 'gilda' ), GILDA_ENDERECOS_MAX ), 'error' );
				wp_safe_redirect( gilda_enderecos_url() );
				exit;
			}
			$raw = array( 'apelido' => wp_unslash( $_POST['gilda_apelido'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validado em gilda_enderecos_validar().
			foreach ( array_keys( gilda_enderecos_campos() ) as $campo ) {
				$raw[ $campo ] = wp_unslash( $_POST[ "shipping_{$campo}" ] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			}
			list( $endereco, $erros ) = gilda_enderecos_validar( $raw );
			if ( $erros ) {
				foreach ( $erros as $erro ) {
					wc_add_notice( $erro, 'error' );
				}
				return; // a tela mostra o formulário de novo, com o que foi digitado
			}
			if ( $novo ) {
				$id = gilda_enderecos_novo_id();
			}
			$list[ $id ] = array_merge( array( 'id' => $id ), $endereco );
			$tornar      = ! empty( $_POST['gilda_padrao'] ) || ! $padrao;
			gilda_enderecos_salvar_lista( $user_id, $list, $tornar ? $id : $padrao );
			wc_add_notice(
				$novo
					/* translators: %s: apelido do endereço */
					? sprintf( __( 'Endereço "%s" salvo.', 'gilda' ), $endereco['apelido'] )
					/* translators: %s: apelido do endereço */
					: sprintf( __( 'Endereço "%s" atualizado.', 'gilda' ), $endereco['apelido'] )
			);
			wp_safe_redirect( gilda_enderecos_url() );
			exit;
		}
	},
	5
);

/** Conteúdo da aba Endereços: lista ou formulário. */
function gilda_enderecos_tela_conta(): void {
	$user_id = get_current_user_id();
	$editar  = isset( $_GET['endereco'] ) ? sanitize_key( wp_unslash( $_GET['endereco'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$list    = gilda_enderecos_get( $user_id );
	$postado = isset( $_POST['gilda_endereco_acao'] ) && 'salvar' === $_POST['gilda_endereco_acao']; // phpcs:ignore WordPress.Security.NonceVerification

	if ( $postado || 'novo' === $editar || isset( $list[ $editar ] ) ) {
		gilda_enderecos_formulario( $list[ $editar ] ?? null, $postado, $user_id );
		return;
	}
	gilda_enderecos_lista( $list, gilda_enderecos_padrao_id( $user_id ) );
}

function gilda_enderecos_lista( array $list, string $padrao ): void {
	$cheio = count( $list ) >= GILDA_ENDERECOS_MAX;
	?>
	<section class="gilda-enderecos" aria-labelledby="gilda-enderecos-titulo">
		<header class="gilda-enderecos__topo">
			<div>
				<h2 id="gilda-enderecos-titulo"><?php esc_html_e( 'Endereços de entrega', 'gilda' ); ?></h2>
				<p class="gilda-enderecos__dica"><?php esc_html_e( 'Guarde os lugares para onde você costuma mandar suas peças. No checkout, é só escolher um.', 'gilda' ); ?></p>
			</div>
			<?php if ( ! $cheio ) : ?>
				<a class="gilda-enderecos__novo" href="<?php echo esc_url( gilda_enderecos_url( array( 'endereco' => 'novo' ) ) ); ?>"><?php esc_html_e( 'Adicionar endereço', 'gilda' ); ?></a>
			<?php endif; ?>
		</header>

		<?php if ( ! $list ) : ?>
			<p class="gilda-enderecos__vazio"><?php esc_html_e( 'Você ainda não guardou nenhum endereço.', 'gilda' ); ?></p>
		<?php else : ?>
			<ul class="gilda-enderecos__lista">
				<?php
				// O padrão primeiro.
				uksort( $list, static fn( $a, $b ) => (int) ( (string) $b === $padrao ) - (int) ( (string) $a === $padrao ) );
				foreach ( $list as $id => $e ) :
					$id       = (string) $id;
					$e_padrao = $id === $padrao;
					$titulo   = 'gilda-endereco-' . $id;
					?>
					<li class="gilda-endereco<?php echo $e_padrao ? ' is-padrao' : ''; ?>" aria-labelledby="<?php echo esc_attr( $titulo ); ?>">
						<div class="gilda-endereco__cabeca">
							<h3 class="gilda-endereco__apelido" id="<?php echo esc_attr( $titulo ); ?>"><?php echo esc_html( $e['apelido'] ); ?></h3>
							<?php if ( $e_padrao ) : ?>
								<span class="gilda-endereco__selo"><?php esc_html_e( 'Padrão', 'gilda' ); ?></span>
							<?php endif; ?>
						</div>
						<address class="gilda-endereco__texto">
							<?php
							$linha1 = implode( ', ', array_filter( array( $e['address_1'], $e['number'], $e['address_2'] ), 'strlen' ) );
							$linha2 = implode( ' · ', array_filter( array( $e['neighborhood'], $e['city'] . '/' . $e['state'] ), 'strlen' ) );
							echo esc_html( $linha1 ) . '<br>' . esc_html( $linha2 ) . '<br>' . esc_html( sprintf( /* translators: %s: CEP */ __( 'CEP %s', 'gilda' ), $e['postcode'] ) );
							if ( ! empty( $e['phone'] ) ) {
								echo '<br>' . esc_html( function_exists( 'gilda_account_format_phone' ) ? gilda_account_format_phone( $e['phone'] ) : $e['phone'] );
							}
							?>
						</address>
						<div class="gilda-endereco__acoes">
							<a class="gilda-endereco__botao" href="<?php echo esc_url( gilda_enderecos_url( array( 'endereco' => $id ) ) ); ?>">
								<?php esc_html_e( 'Editar', 'gilda' ); ?><span class="screen-reader-text"> <?php echo esc_html( $e['apelido'] ); ?></span>
							</a>
							<?php if ( ! $e_padrao ) : ?>
								<form method="post" class="gilda-endereco__form">
									<?php gilda_enderecos_campos_ocultos( 'padrao', $id ); ?>
									<button type="submit" class="gilda-endereco__botao">
										<?php esc_html_e( 'Tornar padrão', 'gilda' ); ?><span class="screen-reader-text"> <?php echo esc_html( $e['apelido'] ); ?></span>
									</button>
								</form>
							<?php endif; ?>
							<form method="post" class="gilda-endereco__form" data-gilda-confirmar="<?php echo esc_attr( sprintf( /* translators: %s: apelido */ __( 'Apagar o endereço "%s"?', 'gilda' ), $e['apelido'] ) ); ?>">
								<?php gilda_enderecos_campos_ocultos( 'apagar', $id ); ?>
								<button type="submit" class="gilda-endereco__botao gilda-endereco__botao--apagar">
									<?php esc_html_e( 'Apagar', 'gilda' ); ?><span class="screen-reader-text"> <?php echo esc_html( $e['apelido'] ); ?></span>
								</button>
							</form>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $cheio ) : ?>
				<p class="gilda-enderecos__dica">
					<?php
					/* translators: %d: número máximo de endereços */
					echo esc_html( sprintf( __( 'Você chegou ao limite de %d endereços. Apague um para adicionar outro.', 'gilda' ), GILDA_ENDERECOS_MAX ) );
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}

function gilda_enderecos_campos_ocultos( string $acao, string $id = '' ): void {
	wp_nonce_field( 'gilda_endereco', '_gilda_endereco_nonce', false );
	echo '<input type="hidden" name="gilda_endereco_acao" value="' . esc_attr( $acao ) . '">';
	echo '<input type="hidden" name="gilda_endereco_id" value="' . esc_attr( $id ) . '">';
}

/**
 * Formulário de endereço. Os campos usam o prefixo shipping_ e as definições do WooCommerce (rótulos,
 * máscaras e o preenchimento pelo CEP de gilda-account-dashboard.php funcionam igual).
 */
function gilda_enderecos_formulario( ?array $endereco, bool $postado, int $user_id ): void {
	// phpcs:disable WordPress.Security.NonceVerification -- só repõe o que foi digitado (o nonce é verificado ao salvar).
	$id      = $endereco['id'] ?? ( $postado ? sanitize_key( wp_unslash( $_POST['gilda_endereco_id'] ?? '' ) ) : '' );
	$valor   = static function ( string $campo ) use ( $endereco, $postado ) {
		if ( $postado ) {
			$chave = 'apelido' === $campo ? 'gilda_apelido' : "shipping_{$campo}";
			return sanitize_text_field( wp_unslash( $_POST[ $chave ] ?? '' ) );
		}
		return (string) ( $endereco[ $campo ] ?? '' );
	};
	$e_padrao = $id && gilda_enderecos_padrao_id( $user_id ) === $id;
	$primeiro = ! gilda_enderecos_get( $user_id );
	// phpcs:enable

	$definicoes = WC()->countries->get_address_fields( 'BR', 'shipping_' );
	$titulo     = $id ? __( 'Editar endereço', 'gilda' ) : __( 'Novo endereço', 'gilda' );
	?>
	<form method="post" class="gilda-enderecos-form" novalidate>
		<h2><?php echo esc_html( $titulo ); ?></h2>
		<div class="woocommerce-address-fields">
			<div class="woocommerce-address-fields__field-wrapper">
				<?php
				woocommerce_form_field(
					'gilda_apelido',
					array(
						'type'              => 'text',
						'label'             => __( 'Apelido do endereço', 'gilda' ),
						'placeholder'       => __( 'Ex.: Minha casa, Casa da minha mãe', 'gilda' ),
						'required'          => true,
						'class'             => array( 'form-row-wide' ),
						'id'                => 'gilda_apelido',
						'maxlength'         => GILDA_ENDERECOS_APELIDO_MAX,
						'autocomplete'      => 'off',
						'custom_attributes' => array( 'aria-required' => 'true' ),
					),
					$valor( 'apelido' )
				);
				echo '<input type="hidden" name="shipping_country" id="shipping_country" value="BR">';
				foreach ( array_keys( gilda_enderecos_campos() ) as $campo ) {
					$chave = "shipping_{$campo}";
					$def   = $definicoes[ $chave ] ?? array(
						'type'  => 'text',
						'label' => gilda_enderecos_campos()[ $campo ],
					);
					$def['required'] = ! in_array( $campo, gilda_enderecos_opcionais(), true );
					if ( 'address_2' === $campo ) {
						$def['label']       = __( 'Complemento', 'gilda' );
						$def['label_class'] = array();
						$def['placeholder'] = __( 'Apto, bloco, casa… (opcional)', 'gilda' );
					}
					if ( 'phone' === $campo ) {
						$def['label'] = __( 'Telefone de quem recebe', 'gilda' );
					}
					if ( 'state' === $campo ) {
						$def['country'] = 'BR';
					}
					woocommerce_form_field( $chave, $def, $valor( $campo ) );
				}
				if ( ! $e_padrao && ! $primeiro ) {
					woocommerce_form_field(
						'gilda_padrao',
						array(
							'type'  => 'checkbox',
							'label' => __( 'Usar como endereço padrão', 'gilda' ),
							'class' => array( 'form-row-wide', 'gilda-enderecos-form__padrao' ),
						),
						$postado && ! empty( $_POST['gilda_padrao'] ) ? 1 : 0 // phpcs:ignore WordPress.Security.NonceVerification
					);
				}
				?>
			</div>
			<p class="gilda-enderecos-form__rodape">
				<a class="gilda-enderecos-form__voltar" href="<?php echo esc_url( gilda_enderecos_url() ); ?>"><?php esc_html_e( 'Cancelar', 'gilda' ); ?></a>
				<?php gilda_enderecos_campos_ocultos( 'salvar', (string) $id ); ?>
				<button type="submit" class="button" name="save_address" value="1"><?php esc_html_e( 'Salvar endereço', 'gilda' ); ?></button>
			</p>
		</div>
	</form>
	<?php
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! gilda_enderecos_na_tela() ) {
			return;
		}
		wp_enqueue_style( 'gilda-enderecos', GILDA_ENDERECOS_URL . 'assets/enderecos.css', array(), GILDA_ENDERECOS_VERSION );
		wp_enqueue_script( 'gilda-enderecos-conta', GILDA_ENDERECOS_URL . 'assets/conta.js', array(), GILDA_ENDERECOS_VERSION, array( 'in_footer' => true ) );

		// Número e bairro no formulário: os do endereço em edição (ou os digitados), não os do perfil.
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_POST['shipping_number'] ) ) {
			$numero = sanitize_text_field( wp_unslash( $_POST['shipping_number'] ) );
			$bairro = sanitize_text_field( wp_unslash( $_POST['shipping_neighborhood'] ?? '' ) );
		} else {
			$list   = gilda_enderecos_get( get_current_user_id() );
			$editar = isset( $_GET['endereco'] ) ? sanitize_key( wp_unslash( $_GET['endereco'] ) ) : '';
			$numero = (string) ( $list[ $editar ]['number'] ?? '' );
			$bairro = (string) ( $list[ $editar ]['neighborhood'] ?? '' );
		}
		// phpcs:enable
		gilda_enderecos_valores_do_plugin( $numero, $bairro );
	}
);
