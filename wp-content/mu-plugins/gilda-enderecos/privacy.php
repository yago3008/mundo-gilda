<?php
/**
 * LGPD: os endereços salvos entram na exportação e na exclusão de dados pessoais do WordPress
 * (Ferramentas → Exportar/Apagar dados pessoais).
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $exporters ) {
		$exporters['gilda-enderecos'] = array(
			'exporter_friendly_name' => __( 'Endereços de entrega salvos', 'gilda' ),
			'callback'               => static function ( $email ) {
				$user  = get_user_by( 'email', $email );
				$itens = array();
				if ( $user ) {
					foreach ( gilda_enderecos_get( (int) $user->ID ) as $id => $e ) {
						$itens[] = array(
							'group_id'    => 'gilda-enderecos',
							'group_label' => __( 'Endereços de entrega salvos', 'gilda' ),
							'item_id'     => 'gilda-endereco-' . $id,
							'data'        => array(
								array( 'name' => __( 'Apelido', 'gilda' ), 'value' => $e['apelido'] ?? '' ),
								array( 'name' => __( 'Endereço', 'gilda' ), 'value' => gilda_enderecos_resumo( $e ) ),
								array( 'name' => __( 'Telefone', 'gilda' ), 'value' => $e['phone'] ?? '' ),
							),
						);
					}
				}
				return array( 'data' => $itens, 'done' => true );
			},
		);
		return $exporters;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $erasers ) {
		$erasers['gilda-enderecos'] = array(
			'eraser_friendly_name' => __( 'Endereços de entrega salvos', 'gilda' ),
			'callback'             => static function ( $email ) {
				$user    = get_user_by( 'email', $email );
				$apagado = false;
				if ( $user ) {
					$apagado = (bool) get_user_meta( $user->ID, GILDA_ENDERECOS_META, true );
					// Lista vazia (e não ausente): sem isso a próxima leitura recriaria o endereço a partir do perfil.
					update_user_meta( $user->ID, GILDA_ENDERECOS_META, array() );
					delete_user_meta( $user->ID, GILDA_ENDERECOS_META_PADRAO );
				}
				return array(
					'items_removed'  => $apagado,
					'items_retained' => false,
					'messages'       => array(),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
);
