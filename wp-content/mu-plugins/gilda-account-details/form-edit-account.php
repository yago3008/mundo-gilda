<?php
/**
 * "Detalhes da conta" da GILDA; (substitui myaccount/form-edit-account.php do WooCommerce 11.0.0).
 *
 * Diferenças do original:
 * - sem "Nome de exibição": é sempre o primeiro nome (mu-plugin gilda-account-details);
 * - com "CPF" (billing_document, o mesmo do checkout) e "Telefone para contato" (salvo como telefone de
 *   cobrança): o checkout já vem preenchido;
 * - sem "Alteração de senha": virou o item "Senha" do menu da conta;
 * - em cartão (gilda-account-card): título curto, campos em dois grupos ("Quem é você" e "Como falar com
 *   você") e o botão num rodapé. Visual em mu-plugins/gilda-account-dashboard.php.
 *
 * @package gilda
 */

defined( 'ABSPATH' ) || exit;

$gilda_phone = (string) get_user_meta( $user->ID, 'billing_phone', true );

do_action( 'woocommerce_before_edit_account_form' );
?>

<form class="woocommerce-EditAccountForm edit-account gilda-account-card" action="" method="post" <?php do_action( 'woocommerce_edit_account_form_tag' ); ?> >

	<header class="gilda-account-card__head">
		<p class="gilda-account-card__lead"><?php esc_html_e( 'Usamos estes dados nos seus pedidos e para falar com você sobre eles.', 'gilda' ); ?></p>
	</header>

	<?php do_action( 'woocommerce_edit_account_form_start' ); ?>

	<fieldset class="gilda-account-card__group">
	<legend><?php esc_html_e( 'Quem é você', 'gilda' ); ?></legend>
	<p class="woocommerce-form-row woocommerce-form-row--first form-row form-row-first">
		<label for="account_first_name"><?php esc_html_e( 'Nome', 'gilda' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
		<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="account_first_name" id="account_first_name" autocomplete="given-name" value="<?php echo esc_attr( $user->first_name ); ?>" aria-required="true" />
	</p>
	<p class="woocommerce-form-row woocommerce-form-row--last form-row form-row-last">
		<label for="account_last_name"><?php esc_html_e( 'Sobrenome', 'gilda' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
		<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="account_last_name" id="account_last_name" autocomplete="family-name" value="<?php echo esc_attr( $user->last_name ); ?>" aria-required="true" />
	</p>
	<p class="woocommerce-form-row woocommerce-form-row--first form-row form-row-first">
		<label for="account_cpf"><?php esc_html_e( 'CPF', 'gilda' ); ?></label>
		<input type="text" class="woocommerce-Input woocommerce-Input--text input-text gilda-cpf-input" name="account_cpf" id="account_cpf" inputmode="numeric" autocomplete="off" maxlength="14" placeholder="000.000.000-00" value="<?php echo esc_attr( function_exists( 'gilda_cpf_do_usuario' ) ? gilda_cpf_do_usuario( $user->ID ) : '' ); ?>" aria-describedby="account_cpf_description" />
		<span id="account_cpf_description"><em><?php esc_html_e( 'Vai na nota da entrega dos Correios. Com ele aqui, o checkout já vem preenchido.', 'gilda' ); ?></em></span>
	</p>
	<div class="clear"></div>
	</fieldset>

	<fieldset class="gilda-account-card__group">
	<legend><?php esc_html_e( 'Como falar com você', 'gilda' ); ?></legend>
	<p class="woocommerce-form-row woocommerce-form-row--first form-row form-row-first">
		<label for="account_email"><?php esc_html_e( 'E-mail', 'gilda' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span></label>
		<input type="email" class="woocommerce-Input woocommerce-Input--email input-text" name="account_email" id="account_email" autocomplete="email" value="<?php echo esc_attr( $user->user_email ); ?>" aria-required="true" />
	</p>

	<p class="woocommerce-form-row woocommerce-form-row--last form-row form-row-last">
		<label for="account_phone"><?php esc_html_e( 'Telefone para contato', 'gilda' ); ?></label>
		<input type="tel" class="woocommerce-Input woocommerce-Input--text input-text gilda-phone-input" name="account_phone" id="account_phone" autocomplete="tel-national" inputmode="tel" placeholder="(41) 99999-9999" maxlength="16" value="<?php echo esc_attr( gilda_account_format_phone( $gilda_phone ) ); ?>" aria-describedby="account_phone_description" />
		<span id="account_phone_description"><em><?php esc_html_e( 'Usamos só para falar com você sobre os seus pedidos.', 'gilda' ); ?></em></span>
	</p>
	<div class="clear"></div>
	</fieldset>

	<?php do_action( 'woocommerce_edit_account_form_fields' ); ?>

	<?php do_action( 'woocommerce_edit_account_form' ); ?>

	<p class="gilda-account-card__foot">
		<?php wp_nonce_field( 'save_account_details', 'save-account-details-nonce' ); ?>
		<button type="submit" class="woocommerce-Button button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" name="save_account_details" value="<?php esc_attr_e( 'Salvar alterações', 'gilda' ); ?>"><?php esc_html_e( 'Salvar alterações', 'gilda' ); ?></button>
		<input type="hidden" name="action" value="save_account_details" />
	</p>

	<?php do_action( 'woocommerce_edit_account_form_end' ); ?>
</form>

<?php do_action( 'woocommerce_after_edit_account_form' ); ?>
