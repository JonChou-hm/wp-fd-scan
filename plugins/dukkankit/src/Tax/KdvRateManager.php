<?php
/**
 * Synchronizes DükkanKit-owned KDV rates.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Tax;

final class KdvRateManager {
	public function __construct( private TaxRateRepository $repository ) {}

	/**
	 * @param array<int, array{enabled: bool, rate: string, name: string, shipping: bool, class: string, class_name: string}> $configuration
	 * @param array<int, int> $managed_ids
	 * @param null|callable(array<int, int>): void $checkpoint Persists the ID map after each successful rate mutation.
	 * @return array<int, int>
	 */
	public function apply( array $configuration, array $managed_ids, ?callable $checkpoint = null ): array {
		$this->repository->enable_taxes();
		foreach ( $configuration as $key => $definition ) {
			$id = isset( $managed_ids[ $key ] ) ? (int) $managed_ids[ $key ] : null;
			if ( ! $definition['enabled'] ) {
				if ( null !== $id ) {
					$this->repository->delete_rate( $id );
					unset( $managed_ids[ $key ] );
					if ( null !== $checkpoint ) {
						$checkpoint( $managed_ids );
					}
				}
				continue;
			}
			$this->repository->ensure_class( $definition['class'], $definition['class_name'] );
			$managed_ids[ $key ] = $this->repository->save_rate( $id, $definition );
			if ( null !== $checkpoint ) {
				$checkpoint( $managed_ids );
			}
		}
		return $managed_ids;
	}
}
