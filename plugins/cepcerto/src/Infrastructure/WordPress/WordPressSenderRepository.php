<?php
/** WordPress options implementation for sender data. */

namespace CepCerto\Infrastructure\WordPress;

use CepCerto\Application\Contracts\SenderRepositoryInterface;

final class WordPressSenderRepository implements SenderRepositoryInterface {
	public function get() {
		return array(
			'name' => get_option( 'cepcerto_nome_remetente', '' ),
			'document' => get_option( 'cepcerto_cpf_cnpj_remetente', '' ),
			'whatsapp' => get_option( 'cepcerto_whatsapp_remetente', '' ),
			'email' => get_option( 'cepcerto_email_remetente', '' ),
			'postal_code' => get_option( 'cepcerto_origin_cep', '' ),
			'street' => get_option( 'cepcerto_logradouro_remetente', '' ),
			'neighborhood' => get_option( 'cepcerto_bairro_remetente', '' ),
			'number' => get_option( 'cepcerto_numero_endereco_remetente', '' ),
			'complement' => get_option( 'cepcerto_complemento_remetente', '' ),
			'city' => get_option( 'cepcerto_cidade_remetente', '' ),
			'state' => get_option( 'cepcerto_uf_remetente', '' ),
		);
	}

	public function save( array $sender ) {
		$options = array(
			'cepcerto_nome_remetente'            => $sender['name'],
			'cepcerto_cpf_cnpj_remetente'        => $sender['document'],
			'cepcerto_whatsapp_remetente'        => $sender['whatsapp'],
			'cepcerto_email_remetente'           => $sender['email'],
			'cepcerto_origin_cep'                 => $sender['postal_code'],
			'cepcerto_logradouro_remetente'      => $sender['street'],
			'cepcerto_bairro_remetente'          => $sender['neighborhood'],
			'cepcerto_numero_endereco_remetente' => $sender['number'],
			'cepcerto_complemento_remetente'     => $sender['complement'],
			'cepcerto_cidade_remetente'          => $sender['city'],
			'cepcerto_uf_remetente'              => $sender['state'],
		);

		foreach ( $options as $option => $value ) {
			cepcerto_update_option( $option, $value );
		}
	}
}
