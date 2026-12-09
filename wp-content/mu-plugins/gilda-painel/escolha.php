<?php
/**
 * Administrador escolhe para onde ir depois de entrar: o Painel GILDA; ou o painel padrão do WordPress.
 *
 * - Ao entrar (sem destino pedido no endereço), o administrador cai numa tela com as duas opções.
 *   Marcando "Lembrar minha escolha", da próxima vez vai direto (meta gilda_admin_destino).
 * - A barra de cima ganha "Trocar de painel", que volta a essa tela a qualquer hora (e ali dá para
 *   desmarcar o lembrar).
 * - Escolher "Painel GILDA;" liga o modo dona (meta gilda_admin_modo): o administrador vê exatamente o
 *   que as donas veem (menu, visual e telas, role.php/admin-skin.php) até escolher o painel do WordPress.
 * - As donas da loja não passam por aqui: continuam indo direto ao Painel GILDA; (role.php).
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

const GILDA_ESCOLHA_PAGE = 'gilda-escolha';
const GILDA_ESCOLHA_META = 'gilda_admin_destino';
const GILDA_ESCOLHA_MODO = 'gilda_admin_modo'; // 'dona' = administrador vendo o Painel GILDA; como as donas

/** URL de cada destino. */
function gilda_admin_destino_url( string $destino ): string {
	return 'painel' === $destino ? admin_url( 'admin.php?page=' . GILDA_PAINEL_PAGE ) : admin_url();
}

/** Quem escolhe: administradores (as donas vão sempre ao Painel GILDA;). */
function gilda_admin_escolhe( $user = null ): bool {
	$user = $user ? $user : wp_get_current_user();
	return $user instanceof WP_User && user_can( $user, 'manage_options' ) && user_can( $user, 'gilda_painel' );
}

/** Depois de entrar: destino lembrado ou a tela de escolha. Um endereço pedido (redirect_to) é respeitado. */
add_filter(
	'login_redirect',
	static function ( $redirect, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! gilda_admin_escolhe( $user ) ) {
			return $redirect;
		}
		$padrao = array( '', admin_url(), admin_url( '/' ), admin_url( 'index.php' ), admin_url( 'profile.php' ) );
		if ( ! in_array( (string) $requested, $padrao, true ) ) {
			return $redirect;
		}
		$lembrado = (string) get_user_meta( $user->ID, GILDA_ESCOLHA_META, true );
		if ( in_array( $lembrado, array( 'painel', 'wp' ), true ) ) {
			return gilda_admin_destino_url( $lembrado );
		}
		return admin_url( 'admin.php?page=' . GILDA_ESCOLHA_PAGE );
	},
	30,
	3
);

/** Tela de escolha (fora do menu). */
add_action(
	'admin_menu',
	static function () {
		add_submenu_page( '', 'Para onde você quer ir?', 'Para onde você quer ir?', 'manage_options', GILDA_ESCOLHA_PAGE, 'gilda_escolha_render' );
	}
);

/** Sem avisos de plugins por cima da tela de escolha. */
add_action(
	'current_screen',
	static function ( $screen ) {
		if ( $screen && str_ends_with( (string) $screen->id, GILDA_ESCOLHA_PAGE ) ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}
);

/** Grava a escolha e leva ao destino. */
add_action(
	'admin_post_gilda_escolha',
	static function () {
		if ( ! gilda_admin_escolhe() ) {
			wp_die( 'Sem permissão.', 403 );
		}
		check_admin_referer( 'gilda_escolha' );
		$destino = isset( $_POST['destino'] ) && 'painel' === $_POST['destino'] ? 'painel' : 'wp';
		if ( 'painel' === $destino ) {
			update_user_meta( get_current_user_id(), GILDA_ESCOLHA_MODO, 'dona' );
		} else {
			delete_user_meta( get_current_user_id(), GILDA_ESCOLHA_MODO );
		}
		if ( ! empty( $_POST['lembrar'] ) ) {
			update_user_meta( get_current_user_id(), GILDA_ESCOLHA_META, $destino );
		} else {
			delete_user_meta( get_current_user_id(), GILDA_ESCOLHA_META );
		}
		wp_safe_redirect( gilda_admin_destino_url( $destino ) );
		exit;
	}
);

/** "Trocar de painel" na barra de cima, para o administrador. */
add_action(
	'admin_bar_menu',
	static function ( WP_Admin_Bar $bar ) {
		if ( ! gilda_admin_escolhe() ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'gilda-trocar-painel',
				'title' => 'Trocar de painel',
				'href'  => admin_url( 'admin.php?page=' . GILDA_ESCOLHA_PAGE ),
				'meta'  => array( 'title' => 'Escolher entre o Painel GILDA; e o painel do WordPress' ),
			)
		);
	},
	998
);

/** Tela com as duas opções. */
function gilda_escolha_render(): void {
	$lembrado = (string) get_user_meta( get_current_user_id(), GILDA_ESCOLHA_META, true );
	$opcoes   = array(
		'painel' => array( 'Painel GILDA;', 'Peças, capítulos, pedidos, cupons e reembolsos, do jeito das donas da loja.' ),
		'wp'     => array( 'Painel do WordPress', 'Tudo do WordPress e do WooCommerce: plugins, configurações, usuários e telas técnicas.' ),
	);
	?>
	<style>
		body[class*="gilda-escolha"] .notice, body[class*="gilda-escolha"] .update-nag, body[class*="gilda-escolha"] .updated, body[class*="gilda-escolha"] .error { display: none !important; }
		.gilda-escolha { max-width: 760px; margin: 56px auto; padding: 0 20px; color: #241A16; }
		.gilda-escolha h1 { font: italic 300 34px/1.2 Fraunces, Georgia, serif; margin: 0 0 8px; color: #241A16; }
		.gilda-escolha > p { font-size: 16px; color: #676767; margin: 0 0 28px; }
		.gilda-escolha__opcoes { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
		.gilda-escolha__opcao { display: flex; flex-direction: column; gap: 10px; text-align: left; cursor: pointer; padding: 26px 24px; background: #FBF7EE; border: 1px solid #E4D9C6; border-radius: 6px; font: inherit; color: inherit; transition: border-color .15s, box-shadow .15s; }
		.gilda-escolha__opcao:hover, .gilda-escolha__opcao:focus-visible { border-color: #77270C; box-shadow: 0 0 0 2px rgba(119, 39, 12, .15); outline: none; }
		.gilda-escolha__opcao strong { font: 400 24px/1.2 Fraunces, Georgia, serif; color: #77270C; }
		.gilda-escolha__opcao span { font-size: 15px; line-height: 1.5; color: #4A403B; }
		.gilda-escolha__opcao em { margin-top: auto; font-style: normal; font-size: 12px; letter-spacing: .12em; text-transform: uppercase; color: #77270C; }
		.gilda-escolha__lembrar { display: flex; align-items: center; gap: 8px; margin-top: 22px; font-size: 15px; }
		@media (max-width: 640px) { .gilda-escolha__opcoes { grid-template-columns: 1fr; } }
	</style>
	<div class="wrap gilda-escolha">
		<h1>Para onde você quer ir?</h1>
		<p>Dá para trocar a qualquer hora em <strong>Trocar de painel</strong>, na barra de cima.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="gilda_escolha" />
			<?php wp_nonce_field( 'gilda_escolha' ); ?>
			<div class="gilda-escolha__opcoes">
				<?php foreach ( $opcoes as $valor => $opcao ) : ?>
					<button type="submit" name="destino" value="<?php echo esc_attr( $valor ); ?>" class="gilda-escolha__opcao">
						<strong><?php echo esc_html( $opcao[0] ); ?></strong>
						<span><?php echo esc_html( $opcao[1] ); ?></span>
						<em><?php echo $lembrado === $valor ? 'Sua escolha lembrada ·' : ''; ?> Entrar →</em>
					</button>
				<?php endforeach; ?>
			</div>
			<label class="gilda-escolha__lembrar">
				<input type="checkbox" name="lembrar" value="1" <?php checked( '' !== $lembrado ); ?> />
				Lembrar minha escolha e ir direto da próxima vez
			</label>
		</form>
	</div>
	<?php
}
