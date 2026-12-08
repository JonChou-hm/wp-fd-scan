<?php
/** Tracking provider abstraction. */

namespace CepCerto\Application\Contracts;

interface TrackingGatewayInterface {
	/** @return array|null */
	public function find( $tracking_code );
	/** @return string */
	public function public_url( $tracking_code );
}
