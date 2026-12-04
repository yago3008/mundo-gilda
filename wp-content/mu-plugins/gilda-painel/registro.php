<?php
/**
 * Painel GILDA; — "O que aconteceu" (Registro): a lista do registro da loja (mu-plugin gilda-registro)
 * com filtros (tipo, só problemas, datas, nº do pedido, e-mail da cliente) e a linha do tempo de cada
 * pedido na tela do pedido. Só a dona (gilda_dona) e o administrador veem (permissão gilda_painel).
 *
 * @package gilda-painel
 */

defined( 'ABSPATH' ) || exit;

const GILDA_REGISTRO_PAGE = 'gilda-registro';

add_action(
	'admin_menu',
	static function () {
		$hook = add_menu_page( 'O que aconteceu', gilda_is_owner() ? 'Registro' : 'Registro da loja', 'gilda_painel', GILDA_REGISTRO_PAGE, 'gilda_registro_screen', 'dashicons-list-view', 3 );
		add_action( 'load-' . $hook, 'gilda_painel_enqueue_ui' );
	}
);

/** Endereço da tela, com filtros. */
function gilda_registro_url( array $filters = array() ): string {
	return add_query_arg( array_filter( array( 'page' => GILDA_REGISTRO_PAGE ) + $filters ), admin_url( 'admin.php' ) );
}

/** Endereço do pedido no painel (sem carregar o pedido). */
function gilda_registro_order_url( int $order_id ): string {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'get_order_admin_edit_url' ) ) {
		return \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( $order_id );
	}
	return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
}

/** Rótulos dos detalhes. */
function gilda_registro_data_label( string $key ): string {
	$labels = array(
		'valor'            => 'Valor',
		'pagamento'        => 'Pagamento',
		'meio'             => 'Meio de pagamento (código)',
		'transacao'        => 'Transação',
		'itens'            => 'Peças',
		'frete'            => 'Frete',
		'origem'           => 'Criado por',
		'status'           => 'Status',
		'de'               => 'Antes',
		'para'             => 'Depois',
		'peça_id'          => 'ID da combinação',
		'mensagens'        => 'O que a cliente viu',
		'carrinho'         => 'Carrinho',
		'registro técnico' => 'Registro técnico (WooCommerce → Status → Registros)',
		'e-mail'           => 'E-mail (código)',
		'arquivo'          => 'Arquivo',
		'linha'            => 'Linha',
		'onde'             => 'Página',
		'origem_log'       => 'Origem',
		'nível'            => 'Nível',
		'cep'              => 'CEP',
		'uf'               => 'Estado',
		'peso'             => 'Peso',
		'peças'            => 'Peças',
		'campos'           => 'Campos',
		'mudanças'         => 'Mudanças',
		'campo'            => 'Campo',
		'reembolso'        => 'Reembolso',
		'total do pedido'  => 'Total do pedido',
		'motivo'           => 'Motivo',
	);
	return $labels[ $key ] ?? mb_convert_case( mb_substr( $key, 0, 1 ), MB_CASE_UPPER ) . mb_substr( $key, 1 );
}

/** Dia por extenso para o cabeçalho do grupo ("Hoje", "Ontem", "sexta, 27 de novembro"). */
function gilda_registro_day_label( string $local_date ): string {
	$today = wp_date( 'Y-m-d' );
	if ( $local_date === $today ) {
		return 'Hoje';
	}
	if ( wp_date( 'Y-m-d', strtotime( $today . ' -1 day' ) ) === $local_date ) {
		return 'Ontem';
	}
	$ts    = strtotime( $local_date . ' 12:00:00' );
	$label = wp_date( 'l, j \d\e F', $ts, wp_timezone() );
	if ( wp_date( 'Y' ) !== substr( $local_date, 0, 4 ) ) {
		$label .= ' de ' . substr( $local_date, 0, 4 );
	}
	return $label;
}

/**
 * Linhas do registro (lista e linha do tempo do pedido).
 *
 * @param array<int,object> $rows Linhas.
 * @param array             $opts by_day (agrupa por dia), order_links (link do pedido).
 */
function gilda_registro_render_rows( array $rows, array $opts = array() ): void {
	$types   = function_exists( 'gilda_registro_types' ) ? gilda_registro_types() : array();
	$by_day  = $opts['by_day'] ?? true;
	$links   = $opts['order_links'] ?? true;
	$current = '';
	echo '<ol class="gilda-log">';
	foreach ( $rows as $row ) {
		$local = get_date_from_gmt( $row->created_at, 'Y-m-d' );
		if ( $by_day && $local !== $current ) {
			$current = $local;
			printf( '<li class="gilda-log__day"><span class="gilda-eyebrow">%s</span></li>', esc_html( gilda_registro_day_label( $local ) ) );
		}
		$data  = $row->data ? (array) json_decode( $row->data, true ) : array();
		$level = in_array( $row->level, array( 'aviso', 'erro' ), true ) ? $row->level : 'info';
		$who   = function_exists( 'gilda_registro_actor_label' ) && $row->actor ? gilda_registro_actor_label( $row->actor, $row->actor_name ) : '';
		?>
		<li class="gilda-log__row is-<?php echo esc_attr( $level ); ?>" data-type="<?php echo esc_attr( $row->type ); ?>" data-level="<?php echo esc_attr( $level ); ?>"<?php echo $row->order_id ? ' data-order="' . (int) $row->order_id . '"' : ''; ?>>
			<time datetime="<?php echo esc_attr( gmdate( 'c', (int) strtotime( $row->created_at . ' UTC' ) ) ); ?>" title="<?php echo esc_attr( get_date_from_gmt( $row->created_at, 'd/m/Y H:i:s' ) ); ?>"><?php echo esc_html( get_date_from_gmt( $row->created_at, $by_day ? 'H:i' : 'd/m H:i' ) ); ?></time>
			<span class="gilda-tag gilda-tag--<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $types[ $row->type ] ?? $row->type ); ?></span>
			<div class="gilda-log__body">
				<p class="gilda-log__msg"><?php echo esc_html( $row->message ); ?></p>
				<p class="gilda-log__meta">
					<?php
					$meta = array();
					if ( $who ) {
						$meta[] = esc_html( 'por ' . $who );
					}
					if ( $row->email_masked ) {
						$meta[] = esc_html( $row->email_masked );
					}
					if ( $links && $row->order_id ) {
						$meta[] = sprintf( '<a href="%1$s">abrir o pedido nº %2$d</a>', esc_url( gilda_registro_order_url( (int) $row->order_id ) ), (int) $row->order_id );
						$meta[] = sprintf( '<a href="%1$s">tudo deste pedido</a>', esc_url( gilda_registro_url( array( 'pedido' => (int) $row->order_id ) ) ) );
					}
					echo implode( ' · ', $meta ); // phpcs:ignore WordPress.Security.EscapeOutput -- partes já escapadas
					?>
				</p>
				<?php if ( $data ) : ?>
					<details class="gilda-log__details">
						<summary>detalhes</summary>
						<dl>
							<?php foreach ( $data as $key => $value ) : ?>
								<?php
								if ( is_array( $value ) ) {
									$value = implode( ' · ', array_map( static fn( $v ) => is_scalar( $v ) ? (string) $v : wp_json_encode( $v ), $value ) );
								}
								if ( null === $value || '' === $value ) {
									continue;
								}
								?>
								<dt><?php echo esc_html( gilda_registro_data_label( (string) $key ) ); ?></dt>
								<dd><?php echo esc_html( is_bool( $value ) ? ( $value ? 'sim' : 'não' ) : (string) $value ); ?></dd>
							<?php endforeach; ?>
						</dl>
					</details>
				<?php endif; ?>
			</div>
		</li>
		<?php
	}
	echo '</ol>';
}

/** Filtros da tela, lidos do endereço. */
function gilda_registro_filters(): array {
	// phpcs:disable WordPress.Security.NonceVerification -- só leitura (GET de filtro)
	$get = static fn( string $key ) => isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	// phpcs:enable
	$email = sanitize_email( $get( 'email' ) );
	return array(
		'type'     => sanitize_key( $get( 'tipo' ) ),
		'problems' => '1' === $get( 'problemas' ),
		'from'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'de' ) ) ? $get( 'de' ) : '',
		'to'       => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'ate' ) ) ? $get( 'ate' ) : '',
		'order_id' => absint( preg_replace( '/\D/', '', $get( 'pedido' ) ) ),
		'email'    => is_email( $email ) ? $email : '',
	);
}

/** A tela. */
function gilda_registro_screen(): void {
	if ( ! current_user_can( 'gilda_painel' ) ) {
		wp_die( 'Sem permissão.' );
	}
	$filters = gilda_registro_filters();
	$page    = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$ready   = function_exists( 'gilda_registro_query' );
	$result  = $ready ? gilda_registro_query( $filters, $page, 50 ) : array( 'rows' => array(), 'total' => 0 );
	$pages   = (int) ceil( $result['total'] / 50 );
	$active  = array_filter( $filters );
	$keep    = array_filter(
		array(
			'tipo'      => $filters['type'],
			'problemas' => $filters['problems'] ? '1' : '',
			'de'        => $filters['from'],
			'ate'       => $filters['to'],
			'pedido'    => $filters['order_id'] ? $filters['order_id'] : '',
			'email'     => $filters['email'],
		)
	);
	$days    = function_exists( 'gilda_registro_days' ) ? gilda_registro_days() : 180;
	?>
	<div class="wrap gilda-panel gilda-registro">
		<header class="gilda-page-head">
			<span class="gilda-eyebrow">Registro da loja</span>
			<h1 class="gilda-display">o que aconteceu;</h1>
			<p class="gilda-lead">Pedidos, pagamentos, estoque, e-mails e o que a cliente viu quando algo não deu certo, em ordem. Fica guardado por <?php echo (int) $days; ?> dias.</p>
		</header>

		<?php if ( ! $ready ) : ?>
			<div class="gilda-notice gilda-notice--err"><p>O registro da loja (mu-plugin gilda-registro) não está ativo.</p></div>
		<?php endif; ?>

		<form method="get" class="gilda-card gilda-log-filters" role="search" aria-label="Filtrar o registro">
			<input type="hidden" name="page" value="<?php echo esc_attr( GILDA_REGISTRO_PAGE ); ?>" />
			<label class="gilda-label">Tipo
				<select name="tipo" id="gilda-log-tipo" class="gilda-input">
					<option value="">Tudo</option>
					<?php foreach ( ( $ready ? gilda_registro_types() : array() ) as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="gilda-label">De
				<input type="date" name="de" id="gilda-log-de" class="gilda-input" value="<?php echo esc_attr( $filters['from'] ); ?>" />
			</label>
			<label class="gilda-label">Até
				<input type="date" name="ate" id="gilda-log-ate" class="gilda-input" value="<?php echo esc_attr( $filters['to'] ); ?>" />
			</label>
			<label class="gilda-label gilda-log-filters__order">Pedido nº
				<input type="text" inputmode="numeric" name="pedido" id="gilda-log-pedido" class="gilda-input" value="<?php echo $filters['order_id'] ? (int) $filters['order_id'] : ''; ?>" placeholder="455" />
			</label>
			<label class="gilda-label gilda-log-filters__email">E-mail da cliente
				<input type="email" name="email" id="gilda-log-email" class="gilda-input" value="<?php echo esc_attr( $filters['email'] ); ?>" placeholder="o e-mail completo" />
			</label>
			<label class="gilda-check gilda-log-filters__problems">
				<input type="checkbox" name="problemas" value="1" <?php checked( $filters['problems'] ); ?> /> Só problemas
			</label>
			<div class="gilda-log-filters__actions">
				<button type="submit" class="gilda-btn">Filtrar</button>
				<?php if ( $active ) : ?>
					<a class="gilda-link" href="<?php echo esc_url( gilda_registro_url() ); ?>">limpar filtros</a>
				<?php endif; ?>
			</div>
		</form>

		<section class="gilda-card gilda-log-card" aria-labelledby="gilda-log-t">
			<div class="gilda-card__head">
				<h2 id="gilda-log-t" class="gilda-h2"><?php echo $filters['order_id'] ? esc_html( sprintf( 'Pedido nº %d', $filters['order_id'] ) ) : 'Acontecimentos'; ?></h2>
				<span class="gilda-muted" data-gilda-log-total><?php echo esc_html( sprintf( _n( '%s acontecimento', '%s acontecimentos', $result['total'], 'gilda' ), number_format_i18n( $result['total'] ) ) ); ?></span>
			</div>
			<?php if ( ! $result['rows'] ) : ?>
				<p class="gilda-empty"><?php echo $active ? 'Nada encontrado com esses filtros.' : 'Ainda não aconteceu nada. Pedidos, pagamentos e mudanças de estoque aparecem aqui assim que acontecerem.'; ?></p>
			<?php else : ?>
				<?php gilda_registro_render_rows( $result['rows'] ); ?>
			<?php endif; ?>
			<?php if ( $pages > 1 ) : ?>
				<nav class="gilda-log-pages" aria-label="Páginas do registro">
					<?php if ( $page > 1 ) : ?>
						<a class="gilda-btn gilda-btn--ghost" href="<?php echo esc_url( gilda_registro_url( $keep + array( 'paged' => $page - 1 ) ) ); ?>">← mais recentes</a>
					<?php endif; ?>
					<span class="gilda-muted"><?php echo esc_html( sprintf( 'página %1$d de %2$d', $page, $pages ) ); ?></span>
					<?php if ( $page < $pages ) : ?>
						<a class="gilda-btn gilda-btn--ghost" href="<?php echo esc_url( gilda_registro_url( $keep + array( 'paged' => $page + 1 ) ) ); ?>">mais antigos →</a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
		</section>
	</div>
	<?php
}

/* ---------- Linha do tempo na tela do pedido ---------- */

add_action(
	'add_meta_boxes',
	static function () {
		if ( ! current_user_can( 'gilda_painel' ) || ! function_exists( 'gilda_registro_query' ) ) {
			return;
		}
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		gilda_painel_enqueue_ui();
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'gilda-registro-pedido', 'O que aconteceu', 'gilda_registro_order_box', $screen, 'normal', 'low' );
		}
	},
	40
);

/**
 * Caixa "O que aconteceu" do pedido.
 *
 * @param WP_Post|WC_Order $post_or_order Pedido (tela nova) ou post (tela antiga).
 */
function gilda_registro_order_box( $post_or_order ): void {
	$order_id = $post_or_order instanceof WC_Order ? $post_or_order->get_id() : ( $post_or_order instanceof WP_Post ? $post_or_order->ID : 0 );
	if ( ! $order_id ) {
		return;
	}
	$result = gilda_registro_query( array( 'order_id' => $order_id, 'order' => 'ASC' ), 1, 100 );
	echo '<div class="gilda-panel gilda-registro gilda-registro--order">';
	if ( ! $result['rows'] ) {
		echo '<p class="gilda-empty">Nada registrado para este pedido ainda.</p>';
	} else {
		gilda_registro_render_rows( $result['rows'], array( 'by_day' => false, 'order_links' => false ) );
	}
	printf(
		'<p class="gilda-log__more"><a class="gilda-link" href="%1$s">abrir no Registro%2$s</a></p>',
		esc_url( gilda_registro_url( array( 'pedido' => $order_id ) ) ),
		$result['total'] > 100 ? esc_html( sprintf( ' (%d no total)', $result['total'] ) ) : ''
	);
	echo '</div>';
}
