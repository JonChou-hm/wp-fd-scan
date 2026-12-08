<?php
/** Sender persistence contract. */

namespace CepCerto\Application\Contracts;

interface SenderRepositoryInterface {
	/** @return array */
	public function get();
	public function save( array $sender );
}
