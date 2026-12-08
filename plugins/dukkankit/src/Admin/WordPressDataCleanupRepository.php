<?php
/**
 * WordPress and WooCommerce-backed cleanup persistence.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

use RuntimeException;
use DukkanKit\Tax\WooCommerceTaxRateRepository;

final class WordPressDataCleanupRepository implements DataCleanupRepository {
	private const MANAGED_IDS_OPTION = 'wctt_kdv_managed_rate_ids';

	public function __construct( private readonly WooCommerceTaxRateRepository $tax_rates = new WooCommerceTaxRateRepository() ) {}

	public function managed_tax_rate_ids(): array {
		$ids = get_option( self::MANAGED_IDS_OPTION, array() );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}

	public function delete_tax_rate( int $id ): void {
		$this->tax_rates->delete_rate( $id );
	}

	public function store_managed_tax_rate_ids( array $ids ): void {
		update_option( self::MANAGED_IDS_OPTION, $ids, false );
	}

	public function order_ids( int $page, int $limit ): array {
		$ids = wc_get_orders( self::order_query( $page, $limit, array_keys( wc_get_order_statuses() ) ) );
		return array_map( 'absint', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * @param array<int, string> $statuses Registered WooCommerce order statuses.
	 * @return array<string, mixed>
	 */
	public static function order_query( int $page, int $limit, array $statuses ): array {
		return array(
			'limit'   => $limit,
			'page'    => $page,
			'return'  => 'ids',
			'orderby' => 'ID',
			'order'   => 'ASC',
			'status'  => array_merge( $statuses, array( 'trash' ) ),
		);
	}

	public function delete_order_meta( int $order_id, array $keys ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		foreach ( $keys as $key ) {
			$order->delete_meta_data( $key );
		}
		if ( in_array( '_wctt_custom_fields', $keys, true ) ) {
			\DukkanKit\Checkout\CustomFieldPrivacy::remove_native_values( $order );
		}
		if ( false === $order->save() ) {
			throw new RuntimeException( 'Could not save an order during DükkanKit cleanup.' );
		}
	}

	public function delete_options( array $names ): int {
		if ( in_array( 'wctt_bulk_kdv_journal', $names, true ) ) {
			$deleted = 0;
			BulkOperationLock::locked(
				function () use ( $names, &$deleted ): void {
					$this->delete_product_revisions();
					$deleted = $this->delete_options_unlocked( $names );
				}
			);
			return $deleted;
		}
		return $this->delete_options_unlocked( $names );
	}

	/** @param array<string> $names DükkanKit option names. */
	private function delete_options_unlocked( array $names ): int {
		$deleted = 0;
		foreach ( $names as $name ) {
			if ( ! $this->option_exists( $name ) ) {
				continue;
			}
			delete_option( $name );
			if ( $this->option_exists( $name ) ) {
				throw new RuntimeException( 'Could not delete a DükkanKit option.' );
			}
			++$deleted;
		}
		return $deleted;
	}

	private function delete_product_revisions(): void {
		do {
			$ids   = get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => array_keys( get_post_stati() ),
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'meta_key'       => '_wctt_bulk_kdv_revision', // phpcs:ignore WordPress.DB.SlowDBQuery -- Explicit, exceptional full data cleanup.
				)
			);
			$count = count( $ids );
			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product ) {
					throw new RuntimeException( 'Product unavailable during cleanup.' );
				}
				$product->delete_meta_data( '_wctt_bulk_kdv_revision' );
				$product->save_meta_data();
				$product->read_meta_data( true );
				if ( $product->meta_exists( '_wctt_bulk_kdv_revision' ) ) {
					throw new RuntimeException( 'Product revision cleanup failed.' );
				}
			}
		} while ( 100 === $count );
	}

	/** @phpstan-impure */
	private function option_exists( string $name ): bool {
		return '__dukkankit_missing_option__' !== get_option( $name, '__dukkankit_missing_option__' );
	}
}
