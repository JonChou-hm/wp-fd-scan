<?php
/** Log file discovery contract. */

namespace CepCerto\Application\Contracts;

interface LogFileProviderInterface {
	/** @return string|false */
	public function latest();
}
