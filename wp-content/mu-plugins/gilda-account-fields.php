<?php
/**
 * Plugin Name: GILDA; Campos do cadastro
 * Description: Cadastro em "Minha conta" com Nome, CPF e Confirmar senha (requisito 7.2). Valida e salva nome e CPF no perfil do cliente.
 *
 * CPF: guardado no user meta billing_document (o mesmo campo "CPF" do checkout, do plugin de campos
 * brasileiros), formatado 000.000.000-00. O checkout de quem já tem conta vem com ele preenchido; o painel
 * mostra o do pedido. Funções gilda_cpf_*() abaixo também valem para "Detalhes da conta".
 */

defined( 'ABSPATH' ) || exit;

/** Só os dígitos do CPF. */
function gilda_cpf_digitos( $cpf ): string {
	return preg_replace( '/\D+/', '', (string) $cpf );
}

/** CPF válido (11 dígitos, não repetidos, dígitos verificadores certos). */
function gilda_cpf_valido( $cpf ): bool {
	$d = gilda_cpf_digitos( $cpf );
	if ( 11 !== strlen( $d ) || preg_match( '/^(\d)\1{10}$/', $d ) ) {
		return false;
	}
	for ( $t = 9; $t < 11; $t++ ) {
		$soma = 0;
		for ( $i = 0; $i < $t; $i++ ) {
			$soma += (int) $d[ $i ] * ( $t + 1 - $i );
		}
		$dv = ( ( 10 * $soma ) % 11 ) % 10;
		if ( (int) $d[ $t ] !== $dv ) {
			return false;
		}
	}
	return true;
}

/** 000.000.000-00 (se não tiver 11 dígitos, volta como veio). */
function gilda_cpf_formatar( $cpf ): string {
	$d = gilda_cpf_digitos( $cpf );
	return 11 === strlen( $d ) ? substr( $d, 0, 3 ) . '.' . substr( $d, 3, 3 ) . '.' . substr( $d, 6, 3 ) . '-' . substr( $d, 9 ) : trim( (string) $cpf );
}

/** CPF salvo da cliente ('' se não tem). */
function gilda_cpf_do_usuario( int $user_id ): string {
	$cpf = (string) get_user_meta( $user_id, 'billing_document', true );
	if ( '' === $cpf ) {
		$cpf = (string) get_user_meta( $user_id, 'billing_cpf', true ); // campo antigo (Brazilian Market)
	}
	return $cpf ? gilda_cpf_formatar( $cpf ) : '';
}

/** Grava o CPF no perfil (mesmas chaves que o checkout grava). */
function gilda_cpf_salvar( int $user_id, string $cpf ): void {
	update_user_meta( $user_id, 'billing_document', gilda_cpf_formatar( $cpf ) );
	update_user_meta( $user_id, 'billing_cpf', gilda_cpf_formatar( $cpf ) ); // espelho que o plugin de campos também grava
	update_user_meta( $user_id, 'billing_persontype', '1' ); // pessoa física
}

/** Máscara 000.000.000-00 nos campos com a classe gilda-cpf-input. */
function gilda_cpf_mascara_js(): string {
	return "(function(){document.addEventListener('input',function(e){var i=e.target;if(!i.classList||!i.classList.contains('gilda-cpf-input'))return;var d=i.value.replace(/\D+/g,'').slice(0,11),o=d;if(d.length>3)o=d.slice(0,3)+'.'+d.slice(3);if(d.length>6)o=o.slice(0,7)+'.'+d.slice(6);if(d.length>9)o=o.slice(0,11)+'-'+d.slice(9);i.value=o;});})();";
}

// Nome (antes do e-mail).
add_action(
	'woocommerce_register_form_start',
	static function () {
		$value = isset( $_POST['gilda_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['gilda_full_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label for="reg_gilda_full_name"><?php esc_html_e( 'Nome', 'gilda' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Obrigatório', 'gilda' ); ?></span></label>
			<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="gilda_full_name" id="reg_gilda_full_name" autocomplete="name" value="<?php echo esc_attr( $value ); ?>" required aria-required="true" />
		</p>
		<?php
		$cpf = isset( $_POST['gilda_cpf'] ) ? sanitize_text_field( wp_unslash( $_POST['gilda_cpf'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label for="reg_gilda_cpf"><?php esc_html_e( 'CPF', 'gilda' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Obrigatório', 'gilda' ); ?></span></label>
			<input type="text" class="woocommerce-Input woocommerce-Input--text input-text gilda-cpf-input" name="gilda_cpf" id="reg_gilda_cpf" inputmode="numeric" autocomplete="off" maxlength="14" placeholder="000.000.000-00" value="<?php echo esc_attr( $cpf ); ?>" required aria-required="true" aria-describedby="reg_gilda_cpf_dica" />
			<span class="gilda-form-hint" id="reg_gilda_cpf_dica"><?php esc_html_e( 'Vai na nota da entrega dos Correios. Assim você não precisa digitar no checkout.', 'gilda' ); ?></span>
		</p>
		<?php
	}
);

// Máscara do CPF no cadastro.
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_user_logged_in() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		wp_register_script( 'gilda-cpf-mask', '', array(), '1', true );
		wp_enqueue_script( 'gilda-cpf-mask' );
		wp_add_inline_script( 'gilda-cpf-mask', gilda_cpf_mascara_js() );
	}
);

// Confirmar senha (depois da senha).
add_action(
	'woocommerce_register_form',
	static function () {
		if ( 'yes' === get_option( 'woocommerce_registration_generate_password' ) ) {
			return;
		}
		?>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label for="reg_gilda_password2"><?php esc_html_e( 'Confirmar senha', 'gilda' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Obrigatório', 'gilda' ); ?></span></label>
			<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="gilda_password2" id="reg_gilda_password2" autocomplete="new-password" required aria-required="true" />
		</p>
		<?php
	}
);

// Validação (só no formulário de "Minha conta"; o checkout tem os próprios campos).
add_action(
	'woocommerce_register_post',
	static function ( $username, $email, $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification -- o WooCommerce já verificou o nonce do formulário.
		if ( ! isset( $_POST['register'] ) ) {
			return;
		}
		$name = isset( $_POST['gilda_full_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['gilda_full_name'] ) ) ) : '';
		if ( '' === $name ) {
			$errors->add( 'gilda_full_name', __( 'Informe seu nome.', 'gilda' ) );
		}
		$cpf = isset( $_POST['gilda_cpf'] ) ? sanitize_text_field( wp_unslash( $_POST['gilda_cpf'] ) ) : '';
		if ( '' === gilda_cpf_digitos( $cpf ) ) {
			$errors->add( 'gilda_cpf', __( 'Informe seu CPF.', 'gilda' ) );
		} elseif ( ! gilda_cpf_valido( $cpf ) ) {
			$errors->add( 'gilda_cpf', __( 'Confira o CPF: os números não batem.', 'gilda' ) );
		}
		if ( 'yes' !== get_option( 'woocommerce_registration_generate_password' ) ) {
			$pass  = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$pass2 = isset( $_POST['gilda_password2'] ) ? (string) wp_unslash( $_POST['gilda_password2'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( $pass !== $pass2 ) {
				$errors->add( 'gilda_password2', __( 'As senhas não coincidem.', 'gilda' ) );
			}
		}
		// phpcs:enable
	},
	10,
	3
);

// Salva nome e sobrenome no usuário e no endereço de cobrança.
add_action(
	'woocommerce_created_customer',
	static function ( $customer_id ) {
		if ( empty( $_POST['gilda_full_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$name  = trim( sanitize_text_field( wp_unslash( $_POST['gilda_full_name'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$parts = preg_split( '/\s+/', $name, 2 );
		$first = $parts[0];
		$last  = $parts[1] ?? '';

		$customer = new WC_Customer( $customer_id );
		$customer->set_first_name( $first );
		$customer->set_last_name( $last );
		$customer->set_display_name( $first ); // nome de exibição = primeiro nome (gilda-account-details.php)
		$customer->set_billing_first_name( $first );
		$customer->set_billing_last_name( $last );
		$customer->save();
	}
);

// CPF do cadastro (o do checkout o WooCommerce já grava em billing_document).
add_action(
	'woocommerce_created_customer',
	static function ( $customer_id ) {
		$cpf = isset( $_POST['gilda_cpf'] ) ? sanitize_text_field( wp_unslash( $_POST['gilda_cpf'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( gilda_cpf_valido( $cpf ) ) {
			gilda_cpf_salvar( (int) $customer_id, $cpf );
		}
	}
);
