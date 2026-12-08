<?php
/**
 * Order meta keys owned by the plugin.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Order meta keys (always read/written through the WC order CRUD API).
 */
final class OrderMeta {

	const DEVICE_ID         = '_disputeguard_device_id';
	const ACCEPT_LANGUAGE   = '_disputeguard_accept_language';
	const TERMS_ACCEPTED_AT = '_disputeguard_terms_accepted_at';
	const CHECKOUT_TYPE     = '_disputeguard_checkout_type';
	const CHECKOUT_AT       = '_disputeguard_checkout_at';
	const SYNCED_AT         = '_disputeguard_synced_at';
	const SYNC_ERROR        = '_disputeguard_sync_error';
	const SYNC_ATTEMPTS     = '_disputeguard_sync_attempts';
	const TRACKING_HASH     = '_disputeguard_tracking_hash';

	/**
	 * Keys that contain personal data (removed by the WooCommerce order eraser).
	 *
	 * @return string[]
	 */
	public static function personal_data_keys(): array {
		return array( self::DEVICE_ID, self::ACCEPT_LANGUAGE );
	}
}
