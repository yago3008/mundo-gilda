<?php
/**
 * Registro da loja: tabela, gravação, máscaras, consulta e limpeza.
 *
 * {prefix}gilda_registro — uma linha por acontecimento:
 *   created_at   data/hora em UTC
 *   type         pedido | pagamento | checkout | estoque | email | painel | frete | erro
 *   level        info | aviso | erro
 *   order_id     pedido ligado (0 = nenhum)
 *   object_id    peça, cupom, capítulo… (0 = nenhum)
 *   actor        cliente | dona | admin | equipe | sistema | gateway
 *   actor_name   nome curto de quem fez ("Giulia", "Pix", "reserva de estoque")
 *   email_masked e-mail da cliente mascarado ("ma***@gmail.com")
 *   email_hash   HMAC do e-mail (filtro "e-mail da cliente" sem guardar o e-mail)
 *   message      a frase em português simples que aparece no painel
 *   data         JSON com os detalhes (valor, meio de pagamento, ID da transação, de → para, carrinho…)
 *
 * LGPD: sem endereço, CPF, telefone, senha, chave ou dado de cartão (gilda_registro_scrub* limpa o que
 * escapar). Linhas com mais de GILDA_REGISTRO_DIAS dias são apagadas por um cron diário.
 *
 * @package gilda-registro
 */

defined( 'ABSPATH' ) || exit;

const GILDA_REGISTRO_DB_VERSION = '1';
const GILDA_REGISTRO_DIAS       = 180;
const GILDA_REGISTRO_CRON       = 'gilda_registro_cleanup';

function gilda_registro_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'gilda_registro';
}

/** Cria/atualiza a tabela (mu-plugin não tem ativação: confere a versão a cada carga). */
function gilda_registro_install(): void {
	if ( get_option( 'gilda_registro_db_version' ) === GILDA_REGISTRO_DB_VERSION ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = gilda_registro_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			type varchar(20) NOT NULL,
			level varchar(10) NOT NULL DEFAULT 'info',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor varchar(20) NOT NULL DEFAULT '',
			actor_name varchar(100) NOT NULL DEFAULT '',
			email_masked varchar(120) NOT NULL DEFAULT '',
			email_hash char(64) NOT NULL DEFAULT '',
			message text NOT NULL,
			data longtext NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY type_created (type, created_at),
			KEY order_id (order_id),
			KEY email_hash (email_hash)
		) {$charset};"
	);
	update_option( 'gilda_registro_db_version', GILDA_REGISTRO_DB_VERSION );
}
add_action( 'init', 'gilda_registro_install', 5 );

/** Tipos (filtro e etiqueta do painel). */
function gilda_registro_types(): array {
	return array(
		'pedido'    => 'Pedido',
		'pagamento' => 'Pagamento',
		'checkout'  => 'Checkout',
		'estoque'   => 'Estoque',
		'email'     => 'E-mail',
		'painel'    => 'Painel',
		'frete'     => 'Frete',
		'erro'      => 'Erro do site',
	);
}

/** Por quantos dias o registro guarda cada linha. */
function gilda_registro_days(): int {
	return max( 1, (int) apply_filters( 'gilda_registro_days', GILDA_REGISTRO_DIAS ) );
}

/* ---------- Máscaras (LGPD) ---------- */

/** "maria.silva@gmail.com" → "ma***@gmail.com". */
function gilda_mask_email( string $email ): string {
	$email = strtolower( trim( $email ) );
	if ( ! str_contains( $email, '@' ) ) {
		return '';
	}
	[ $local, $domain ] = explode( '@', $email, 2 );
	return mb_substr( $local, 0, 2 ) . '***@' . $domain;
}

/** HMAC do e-mail: dá para filtrar pelo e-mail completo sem guardá-lo. */
function gilda_registro_email_hash( string $email ): string {
	$email = strtolower( trim( $email ) );
	return is_email( $email ) ? hash_hmac( 'sha256', $email, wp_salt( 'auth' ) ) : '';
}

/** "01310-100" → "01310-***". */
function gilda_mask_cep( string $cep ): string {
	$digits = preg_replace( '/\D/', '', $cep );
	return strlen( $digits ) >= 5 ? substr( $digits, 0, 5 ) . '-***' : '';
}

/**
 * Texto limpo para o registro: sem HTML, e-mails mascarados, sem CPF/CNPJ e sem números com cara de
 * cartão. Curto (500 caracteres).
 */
function gilda_registro_scrub( string $text ): string {
	// Só tira HTML de verdade ("syntax error, unexpected token "<<"" fica inteiro). A tela escapa tudo.
	if ( preg_match( '#</?[a-z][^<>]*>#i', $text ) ) {
		$text = wp_strip_all_tags( $text );
	}
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	$text = preg_replace_callback( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', static fn( $m ) => gilda_mask_email( $m[0] ), $text );
	$text = preg_replace( '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/', '[CPF removido]', $text );
	$text = preg_replace( '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/', '[CNPJ removido]', $text );
	$text = preg_replace( '/\b\d(?:[ \-]?\d){12,18}\b/', '[número removido]', $text );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	return mb_strlen( $text ) > 500 ? mb_substr( $text, 0, 497 ) . '…' : $text;
}

/** Detalhes: tira chaves sensíveis e limpa os textos. */
function gilda_registro_scrub_data( array $data, int $depth = 0 ): array {
	$out = array();
	foreach ( $data as $key => $value ) {
		if ( is_string( $key ) && preg_match( '/pass|senha|token|secret|segredo|card|cart[aã]o|cvv|cpf|cnpj|address|endere[cç]o|phone|telefone|celular|order_key|api_?key|authorization/i', $key ) ) {
			continue;
		}
		if ( is_array( $value ) ) {
			$out[ $key ] = $depth < 3 ? gilda_registro_scrub_data( $value, $depth + 1 ) : array();
		} elseif ( is_string( $value ) ) {
			$out[ $key ] = gilda_registro_scrub( $value );
		} elseif ( is_scalar( $value ) || null === $value ) {
			$out[ $key ] = $value;
		}
	}
	return $out;
}

/* ---------- Quem fez ---------- */

/**
 * Contexto forçado (ex.: "gateway" durante o pagamento aprovado). Sem argumento: lê; null: limpa.
 *
 * @param array|null|false $set array{0:string,1:string} para definir, null para limpar.
 * @return array|null
 */
function gilda_registro_context( $set = false ): ?array {
	static $context = null;
	if ( false !== $set ) {
		$context = $set;
	}
	return $context;
}

/**
 * Quem está fazendo a ação agora.
 *
 * @return array{0:string,1:string} [actor, nome]
 */
function gilda_registro_actor(): array {
	$forced = gilda_registro_context();
	if ( $forced ) {
		return $forced;
	}
	if ( doing_action( 'woocommerce_cancel_unpaid_orders' ) ) {
		return array( 'sistema', 'reserva de estoque' );
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return array( 'sistema', 'WP-CLI' );
	}
	// Aviso (webhook) de um meio de pagamento: ?wc-api=… do WooCommerce.
	if ( isset( $_GET['wc-api'] ) || did_action( 'woocommerce_api_request' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return array( 'gateway', '' );
	}
	if ( wp_doing_cron() || doing_action( 'action_scheduler_run_queue' ) ) {
		return array( 'sistema', 'tarefa automática' );
	}
	$user = wp_get_current_user();
	if ( $user->exists() ) {
		$name = $user->first_name ? $user->first_name : $user->display_name;
		if ( user_can( $user, 'manage_options' ) ) {
			return array( 'admin', $name );
		}
		if ( user_can( $user, 'gilda_painel' ) ) {
			return array( 'dona', $name );
		}
		if ( user_can( $user, 'edit_shop_orders' ) ) {
			return array( 'equipe', $name );
		}
		return array( 'cliente', '' );
	}
	// Chamada externa à API REST sem login (fora do carrinho/checkout da loja): aviso de um serviço.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		if ( $route && ! preg_match( '#^/(wc/store|gilda)/#', $route ) ) {
			return array( 'gateway', strtok( ltrim( $route, '/' ), '/' ) );
		}
	}
	return array( 'cliente', '' );
}

/** "a cliente", "Giulia (dona)", "o sistema (reserva de estoque)", "Pix (aviso do pagamento)". */
function gilda_registro_actor_label( string $actor, string $name ): string {
	switch ( $actor ) {
		case 'dona':
			return $name ? $name . ' (dona)' : 'dona da loja';
		case 'admin':
			return $name ? $name . ' (administrador)' : 'administrador';
		case 'equipe':
			return $name ? $name . ' (equipe)' : 'equipe';
		case 'sistema':
			return $name ? 'sistema (' . $name . ')' : 'sistema';
		case 'gateway':
			return $name ? $name . ' (aviso do pagamento)' : 'aviso do pagamento';
		case 'cliente':
			return 'cliente';
	}
	return $actor;
}

/* ---------- Gravação ---------- */

/**
 * Grava um acontecimento.
 *
 * @param string $type    Ver gilda_registro_types().
 * @param string $message Frase em português simples.
 * @param array  $args    level, order_id, object_id, email (completo: é mascarado aqui), actor, actor_name, data.
 * @return int ID da linha (0 se não gravou).
 */
function gilda_log( string $type, string $message, array $args = array() ): int {
	static $busy = false;
	if ( $busy || ! isset( gilda_registro_types()[ $type ] ) ) {
		return 0;
	}
	$busy = true;
	try {
		global $wpdb;
		if ( ! isset( $args['actor'] ) ) {
			[ $args['actor'], $actor_name ] = gilda_registro_actor();
			$args['actor_name']             = $args['actor_name'] ?? $actor_name;
		}
		$email = (string) ( $args['email'] ?? '' );
		$data  = gilda_registro_scrub_data( (array) ( $args['data'] ?? array() ) );
		$row   = array(
			'created_at'   => current_time( 'mysql', true ),
			'type'         => $type,
			'level'        => in_array( $args['level'] ?? '', array( 'info', 'aviso', 'erro' ), true ) ? $args['level'] : 'info',
			'order_id'     => absint( $args['order_id'] ?? 0 ),
			'object_id'    => absint( $args['object_id'] ?? 0 ),
			'actor'        => substr( sanitize_key( (string) $args['actor'] ), 0, 20 ),
			'actor_name'   => mb_substr( gilda_registro_scrub( (string) ( $args['actor_name'] ?? '' ) ), 0, 100 ),
			'email_masked' => mb_substr( gilda_mask_email( $email ), 0, 120 ),
			'email_hash'   => gilda_registro_email_hash( $email ),
			'message'      => gilda_registro_scrub( $message ),
			'data'         => $data ? wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : null,
		);
		$suppress = $wpdb->suppress_errors( true ); // o registro nunca pode quebrar a loja
		$ok       = $wpdb->insert( gilda_registro_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return $ok ? (int) $wpdb->insert_id : 0;
	} catch ( Throwable $e ) {
		return 0;
	} finally {
		$busy = false;
	}
}

/**
 * Limite para o que visitantes disparam (falhas de checkout, frete): no máximo $max por hora por IP e
 * assunto. Evita que um robô encha o registro.
 */
function gilda_registro_rate_ok( string $bucket, int $max = 30 ): bool {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'gilda_reg_rl_' . md5( $bucket . '|' . $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return true;
}

/** Mesma coisa repetida (erro que se repete a cada página): grava uma vez a cada $ttl segundos. */
function gilda_registro_once( string $key, int $ttl = 600 ): bool {
	$key = 'gilda_reg_once_' . md5( $key );
	if ( get_transient( $key ) ) {
		return false;
	}
	set_transient( $key, 1, $ttl );
	return true;
}

/* ---------- Consulta ---------- */

/**
 * Linhas do registro, mais recentes primeiro.
 *
 * @param array $filters type, problems (bool), order_id, email, from (Y-m-d, horário da loja), to, order ('DESC'|'ASC').
 * @return array{rows:array<int,object>,total:int}
 */
function gilda_registro_query( array $filters, int $page = 1, int $per_page = 50 ): array {
	global $wpdb;
	$table = gilda_registro_table();
	$where = array( '1=1' );
	$args  = array();
	if ( ! empty( $filters['type'] ) && isset( gilda_registro_types()[ $filters['type'] ] ) ) {
		$where[] = 'type = %s';
		$args[]  = $filters['type'];
	}
	if ( ! empty( $filters['problems'] ) ) {
		$where[] = "level IN ('aviso','erro')";
	}
	if ( ! empty( $filters['order_id'] ) ) {
		$where[] = 'order_id = %d';
		$args[]  = absint( $filters['order_id'] );
	}
	if ( ! empty( $filters['email'] ) ) {
		$where[] = 'email_hash = %s';
		$args[]  = gilda_registro_email_hash( (string) $filters['email'] );
	}
	if ( ! empty( $filters['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['from'] ) ) {
		$where[] = 'created_at >= %s';
		$args[]  = get_gmt_from_date( $filters['from'] . ' 00:00:00' );
	}
	if ( ! empty( $filters['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['to'] ) ) {
		$where[] = 'created_at <= %s';
		$args[]  = get_gmt_from_date( $filters['to'] . ' 23:59:59' );
	}
	$order    = 'ASC' === ( $filters['order'] ?? '' ) ? 'ASC' : 'DESC';
	$sql      = implode( ' AND ', $where );
	$per_page = max( 1, min( 200, $per_page ) );
	$offset   = ( max( 1, $page ) - 1 ) * $per_page;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
	$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql}";
	$total     = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_sql, $args ) : $count_sql );
	$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY created_at {$order}, id {$order} LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ) );
	// phpcs:enable
	return array(
		'rows'  => (array) $rows,
		'total' => $total,
	);
}

/* ---------- Limpeza diária (retenção) ---------- */

add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( GILDA_REGISTRO_CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', GILDA_REGISTRO_CRON );
		}
	}
);

/** Apaga o que passou do prazo (em lotes). Devolve quantas linhas apagou. */
function gilda_registro_cleanup(): int {
	global $wpdb;
	$table   = gilda_registro_table();
	$limit   = gmdate( 'Y-m-d H:i:s', time() - gilda_registro_days() * DAY_IN_SECONDS );
	$deleted = 0;
	for ( $i = 0; $i < 50; $i++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s LIMIT 5000", $limit ) );
		$deleted += $n;
		if ( $n < 5000 ) {
			break;
		}
	}
	return $deleted;
}
add_action( GILDA_REGISTRO_CRON, 'gilda_registro_cleanup' );

/* ---------- Ferramentas de privacidade do WordPress (exportar/apagar dados de uma pessoa) ---------- */

add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $erasers ) {
		$erasers['gilda-registro'] = array(
			'eraser_friendly_name' => 'Registro da loja',
			'callback'             => static function ( $email ) {
				global $wpdb;
				$hash = gilda_registro_email_hash( (string) $email );
				$n    = 0;
				if ( $hash ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$n = (int) $wpdb->update( gilda_registro_table(), array( 'email_masked' => '', 'email_hash' => '' ), array( 'email_hash' => $hash ) );
				}
				return array(
					'items_removed'  => $n > 0,
					'items_retained' => false,
					'messages'       => $n ? array( sprintf( 'Registro da loja: e-mail tirado de %d linha(s).', $n ) ) : array(),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
);

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $exporters ) {
		$exporters['gilda-registro'] = array(
			'exporter_friendly_name' => 'Registro da loja',
			'callback'               => static function ( $email ) {
				$hash  = gilda_registro_email_hash( (string) $email );
				$items = array();
				if ( $hash ) {
					foreach ( gilda_registro_query( array( 'email' => $email ), 1, 200 )['rows'] as $row ) {
						$items[] = array(
							'group_id'    => 'gilda-registro',
							'group_label' => 'Registro da loja',
							'item_id'     => 'gilda-registro-' . $row->id,
							'data'        => array(
								array( 'name' => 'Data', 'value' => get_date_from_gmt( $row->created_at, 'd/m/Y H:i' ) ),
								array( 'name' => 'O que aconteceu', 'value' => $row->message ),
							),
						);
					}
				}
				return array( 'data' => $items, 'done' => true );
			},
		);
		return $exporters;
	}
);
