<?php
/** Label payload builder contract. */

namespace CepCerto\Application\Contracts;

interface LabelPayloadBuilderInterface {
	public function build( $order, $token );
}
