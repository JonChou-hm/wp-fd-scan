<?php
/**
 * Setup checks for the things that break self-hosted stores most often.
 *
 * @package MultiVendo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain permalinks, a store without HTTPS, an unreachable REST API and stuck
 * webhook deliveries are what support asks about first; this answers them on
 * the page.
 */
class MultiVendo_Diagnostics {

	/**
	 * @return array<int, array{key: string, label: string, ok: bool, detail: string}>
	 */
	public static function run() {
		$checks = array();

		$checks[] = array(
			'key'    => 'woocommerce',
			'label'  => __( 'WooCommerce', 'multivendo' ),
			'ok'     => defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '8.0', '>=' ),
			'detail' => defined( 'WC_VERSION' )
				/* translators: %s: WooCommerce version. */
				? sprintf( __( 'Version %s.', 'multivendo' ), WC_VERSION )
				: __( 'WooCommerce is not active.', 'multivendo' ),
		);

		$https    = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$checks[] = array(
			'key'    => 'https',
			'label'  => __( 'HTTPS', 'multivendo' ),
			'ok'     => $https,
			'detail' => $https
				? __( 'The store is served over HTTPS.', 'multivendo' )
				: __( 'WooCommerce only shares API keys over HTTPS. Install an SSL certificate and use an https:// site address.', 'multivendo' ),
		);

		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$checks[] = array(
			'key'    => 'permalinks',
			'label'  => __( 'Permalinks', 'multivendo' ),
			'ok'     => $pretty,
			'detail' => $pretty
				? __( 'Pretty permalinks are on.', 'multivendo' )
				: __( 'Settings > Permalinks is set to "Plain"; choose any other option so the REST API is reachable.', 'multivendo' ),
		);

		$checks[] = self::rest_check();

		$connection = MultiVendo_Connection::get();
		$checks[]   = array(
			'key'    => 'connection',
			'label'  => __( 'Connection', 'multivendo' ),
			'ok'     => null !== $connection,
			'detail' => $connection
				/* translators: %s: MultiVendo instance id. */
				? sprintf( __( 'Connected (instance %s).', 'multivendo' ), $connection['instance_id'] )
				: __( 'Not connected yet.', 'multivendo' ),
		);

		if ( $connection ) {
			$checks[] = self::webhook_check();
		}

		return $checks;
	}

	/**
	 * Is the WooCommerce REST API answering on this site? Security plugins
	 * and firewalls often block it.
	 *
	 * @return array{key: string, label: string, ok: bool, detail: string}
	 */
	private static function rest_check() {
		$response = wp_remote_get(
			rest_url( 'wc/v3' ),
			array(
				'timeout'   => 10,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			)
		);
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$ok       = 200 === $status;

		if ( $ok ) {
			$detail = __( 'The WooCommerce REST API answers.', 'multivendo' );
		} elseif ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			$detail = sprintf( __( 'The site could not reach its own REST API: %s', 'multivendo' ), $response->get_error_message() );
		} else {
			/* translators: %d: HTTP status code. */
			$detail = sprintf( __( 'The REST API answered with HTTP %d. A security plugin or firewall may be blocking /wp-json/.', 'multivendo' ), $status );
		}

		return array(
			'key'    => 'rest_api',
			'label'  => __( 'REST API', 'multivendo' ),
			'ok'     => $ok,
			'detail' => $detail,
		);
	}

	/**
	 * Our webhooks exist and are active, and their deliveries are not piling
	 * up in Action Scheduler (WP-Cron not running).
	 *
	 * @return array{key: string, label: string, ok: bool, detail: string}
	 */
	private static function webhook_check() {
		$host     = wp_parse_url( MultiVendo_Connection::api_url(), PHP_URL_HOST );
		$active   = 0;
		$disabled = 0;

		if ( class_exists( 'WC_Data_Store' ) ) {
			$store = WC_Data_Store::load( 'webhook' );

			foreach ( $store->search_webhooks( array( 'limit' => -1 ) ) as $webhook_id ) {
				$webhook = wc_get_webhook( $webhook_id );

				if ( ! $webhook || wp_parse_url( $webhook->get_delivery_url(), PHP_URL_HOST ) !== $host ) {
					continue;
				}

				if ( 'active' === $webhook->get_status() ) {
					++$active;
				} else {
					++$disabled;
				}
			}
		}

		$late = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$late = count(
				as_get_scheduled_actions(
					array(
						'hook'     => 'woocommerce_deliver_webhook_async',
						'status'   => 'pending',
						'date'     => gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS ),
						'per_page' => 50,
					),
					'ids'
				)
			);
		}

		$ok = $active > 0 && 0 === $disabled && $late < 10;

		if ( 0 === $active && 0 === $disabled ) {
			$detail = __( 'No MultiVendo webhooks yet. They are created a few seconds after connecting; press Reconnect if they do not appear.', 'multivendo' );
		} else {
			$detail = sprintf(
				/* translators: 1: active webhooks, 2: disabled webhooks, 3: late deliveries. */
				__( '%1$d active, %2$d disabled, %3$d deliveries waiting for more than 15 minutes.', 'multivendo' ),
				$active,
				$disabled,
				$late
			);

			if ( $late >= 10 ) {
				$detail .= ' ' . __( 'WP-Cron may not be running on this site.', 'multivendo' );
			}
		}

		return array(
			'key'    => 'webhooks',
			'label'  => __( 'Webhooks', 'multivendo' ),
			'ok'     => $ok,
			'detail' => $detail,
		);
	}

	/**
	 * Plain-text report for support (no secrets).
	 *
	 * @param array<int, array{key: string, label: string, ok: bool, detail: string}> $checks Checks.
	 */
	public static function report( array $checks ) {
		$lines = array(
			'Site: ' . home_url( '/' ),
			'MultiVendo plugin: ' . MULTIVENDO_VERSION,
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'API: ' . MultiVendo_Connection::api_url(),
		);

		foreach ( $checks as $check ) {
			$lines[] = sprintf( '[%s] %s: %s', $check['ok'] ? 'ok' : '!!', $check['label'], $check['detail'] );
		}

		return implode( "\n", $lines );
	}
}
