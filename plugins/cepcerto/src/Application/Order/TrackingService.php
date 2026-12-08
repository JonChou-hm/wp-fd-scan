<?php
/** Order tracking use case. */

namespace CepCerto\Application\Order;

use CepCerto\Application\Contracts\TrackingGatewayInterface;

final class TrackingService {
	/** @var TrackingGatewayInterface */
	private $gateway;

	public function __construct( TrackingGatewayInterface $gateway ) {
		$this->gateway = $gateway;
	}

	/** @return array{code:string,url:string,description:string,date:string}|null */
	public function summary( $tracking_code ) {
		$code = trim( (string) $tracking_code );
		if ( '' === $code ) {
			return null;
		}
		$data  = $this->gateway->find( $code );
		$url   = $this->gateway->public_url( $code );
		$event = is_array( $data ) && ! empty( $data['eventos'][0] ) && is_array( $data['eventos'][0] ) ? $data['eventos'][0] : array();
		if ( is_array( $data ) && ! empty( $data['link_cepcerto'] ) ) {
			$url = (string) $data['link_cepcerto'];
		}
		return array(
			'code' => $code,
			'url' => $url,
			'description' => isset( $event['descricao'] ) ? (string) $event['descricao'] : '',
			'date' => isset( $event['data_br'] ) ? (string) $event['data_br'] : '',
		);
	}
}
