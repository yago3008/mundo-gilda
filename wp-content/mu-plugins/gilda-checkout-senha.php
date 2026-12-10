<?php
/**
 * Plugin Name: GILDA; Conta criada no checkout
 * Description: Quem compra sem estar logada cria a conta no próprio checkout: senha e confirmação na etapa Cliente. Não existe mais compra como visitante.
 *
 * Por quê: no checkout a cliente já digita e-mail, nome, CPF, telefone e endereço; só faltava a senha para
 * a conta existir. Com a conta ela acompanha o pedido, pede cancelamento ou devolução e volta com tudo preenchido.
 *
 * Como: a compra como visitante fica desligada (opção woocommerce_enable_guest_checkout = no, com o cadastro
 * pelo checkout ligado), então o WooCommerce exige o campo account_password e cria a conta ao finalizar.
 * Aqui entra o campo de confirmação, a conferência das duas e mensagens em português claro.
 * As etapas da tela (gilda.js) põem os dois campos na etapa Cliente.
 */

defined( 'ABSPATH' ) || exit;

// Mantém as opções como esta tela precisa, mesmo se alguém mexer nas configurações do WooCommerce.
add_filter( 'pre_option_woocommerce_enable_guest_checkout', static fn() => 'no' );
add_filter( 'pre_option_woocommerce_enable_signup_and_login_from_checkout', static fn() => 'yes' );
add_filter( 'pre_option_woocommerce_registration_generate_password', static fn() => 'no' );

add_filter(
	'woocommerce_checkout_fields',
	static function ( $fields ) {
		if ( is_user_logged_in() ) {
			return $fields;
		}
		$fields['account']['account_password'] = array_merge(
			$fields['account']['account_password'] ?? array(),
			array(
				'type'              => 'password',
				'label'             => __( 'Crie uma senha', 'gilda' ),
				'placeholder'       => '',
				'required'          => true,
				'autocomplete'      => 'new-password',
				'priority'          => 10,
				'custom_attributes' => array( 'minlength' => defined( 'GILDA_PASSWORD_MIN_LENGTH' ) ? GILDA_PASSWORD_MIN_LENGTH : 6 ),
			)
		);
		$fields['account']['account_password_confirm'] = array(
			'type'         => 'password',
			'label'        => __( 'Confirme a senha', 'gilda' ),
			'required'     => true,
			'autocomplete' => 'new-password',
			'priority'     => 20,
		);
		return $fields;
	},
	20
);

add_action(
	'woocommerce_after_checkout_validation',
	static function ( $data, $errors ) {
		if ( is_user_logged_in() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- o WooCommerce já verificou o nonce; senha não é limpa
		$confirm = isset( $_POST['account_password_confirm'] ) ? (string) wp_unslash( $_POST['account_password_confirm'] ) : '';
		$pass    = (string) ( $data['account_password'] ?? '' );
		if ( '' !== $pass && $pass !== $confirm ) {
			$errors->add( 'gilda_password_confirm', __( 'As duas senhas não estão iguais. Digite a mesma senha nos dois campos.', 'gilda' ), array( 'id' => 'account_password_confirm' ) );
		}
		$email = (string) ( $data['billing_email'] ?? '' );
		if ( '' !== $email && email_exists( $email ) ) {
			$errors->add(
				'gilda_email_exists',
				sprintf(
					/* translators: %s: link para entrar */
					__( 'Já existe uma conta com este e-mail. %s para finalizar a compra (o carrinho fica guardado).', 'gilda' ),
					'<a href="' . esc_url( add_query_arg( 'redirect_to', rawurlencode( wc_get_checkout_url() ), wc_get_page_permalink( 'myaccount' ) ) ) . '">' . esc_html__( 'Entre com a sua senha', 'gilda' ) . '</a>'
				),
				array( 'id' => 'billing_email' )
			);
		}
	},
	20,
	2
);

// O campo de confirmação não é dado da conta: não vai para o pedido nem para o perfil.
add_filter(
	'woocommerce_checkout_posted_data',
	static function ( $data ) {
		unset( $data['account_password_confirm'] );
		return $data;
	}
);

// Texto do formulário "Já é cliente? Entrar" no topo do checkout: o padrão manda para a "seção de cobrança".
add_filter(
	'gettext_woocommerce',
	static function ( $translation, $text ) {
		if ( 'If you have shopped with us before, please enter your details below. If you are a new customer, please proceed to the Billing section.' === $text ) {
			return __( 'Já tem conta? Entre com seu e-mail e senha. Se é a sua primeira compra, é só seguir preenchendo abaixo.', 'gilda' );
		}
		return $translation;
	},
	10,
	2
);
