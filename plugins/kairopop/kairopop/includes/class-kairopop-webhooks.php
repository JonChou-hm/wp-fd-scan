<?php
/**
 * WooCommerce webhooks that send orders to Kairopop (docs/baglanti-sozlesmesi.md §5.4).
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and removes the store's Kairopop webhooks.
 */
class Kairopop_Webhooks {

	const OPTION_IDS = 'kairopop_webhook_ids';
	const TOPICS     = array( 'order.created', 'order.updated' );

	/**
	 * Secret WooCommerce signs deliveries with; derived from the site secret, never stored apart.
	 *
	 * @return string
	 */
	public static function secret() {
		return hash_hmac( 'sha256', 'wc-webhooks', Kairopop_Connection::site_secret() );
	}

	/**
	 * Where WooCommerce delivers.
	 *
	 * @return string
	 */
	public static function delivery_url() {
		return rtrim( KAIROPOP_API_URL, '/' ) . '/api/v1/webhooks/woocommerce';
	}

	/**
	 * Replaces the store's Kairopop webhooks with fresh ones for the current secret.
	 *
	 * @param int $user_id Owner; WooCommerce builds payloads with this user's rights.
	 * @return true|WP_Error
	 */
	public static function register( $user_id ) {
		self::delete_all();

		$ids = array();
		foreach ( self::TOPICS as $topic ) {
			$webhook = new WC_Webhook();
			$webhook->set_name( 'Kairopop ' . $topic );
			$webhook->set_user_id( $user_id );
			$webhook->set_topic( $topic );
			$webhook->set_secret( self::secret() );
			$webhook->set_delivery_url( self::delivery_url() );
			$webhook->set_api_version( 'wp_api_v3' );
			$webhook->set_status( 'active' );
			$id = $webhook->save();
			if ( ! $id ) {
				update_option( self::OPTION_IDS, $ids, false );
				self::delete_all();
				return new WP_Error( 'kairopop_webhook_failed', __( 'Could not create the WooCommerce webhooks.', 'kairopop' ) );
			}
			$ids[] = (int) $id;
		}
		update_option( self::OPTION_IDS, $ids, false );
		return true;
	}

	/**
	 * Deletes the webhooks register() created.
	 *
	 * @return void
	 */
	public static function delete_all() {
		foreach ( (array) get_option( self::OPTION_IDS, array() ) as $id ) {
			$webhook = wc_get_webhook( (int) $id );
			if ( $webhook ) {
				$webhook->delete( true );
			}
		}
		delete_option( self::OPTION_IDS );
	}
}
