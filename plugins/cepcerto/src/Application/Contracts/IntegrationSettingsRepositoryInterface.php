<?php
/** Integration settings persistence abstraction. */

namespace CepCerto\Application\Contracts;

interface IntegrationSettingsRepositoryInterface {
	/** @return mixed */
	public function get( $key, $default = null );
}
