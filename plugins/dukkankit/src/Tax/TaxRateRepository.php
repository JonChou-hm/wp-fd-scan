<?php
/**
 * Tax persistence boundary.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Tax;

interface TaxRateRepository {
	public function enable_taxes(): void;

	public function ensure_class( string $slug, string $name ): void;

	/** @param array{rate: string, name: string, shipping: bool, class: string} $definition */
	public function save_rate( ?int $managed_id, array $definition ): int;

	public function delete_rate( int $managed_id ): void;
}
