<?php
/** Package preset persistence contract. */

namespace CepCerto\Application\Contracts;

interface PackagePresetRepositoryInterface {
	public function load();

	public function save( array $packages );

	public function legacy_default();

	public function sync_legacy_default( array $package );
}
