<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Usage {

	private $api;

	public function __construct( $api ) {
		$this->api = $api;
	}

	public function daily_check() {
		if ( ! $this->api->has_key() ) {
			return;
		}

		// Network-activated: one key, one quota, so one alert from the main site, not one per site.
		if ( edznet_geo_is_network_active() && ! is_main_site() ) {
			return;
		}

		if ( ! edznet_geo_get_shared_option( 'edznet_geo_email_alerts', 1 ) ) {
			return;
		}

		$stats     = $this->api->get_usage_stats();
		$remaining = isset( $stats['remaining'] ) ? (int) $stats['remaining'] : 0;
		$limit     = isset( $stats['limit'] ) ? (int) $stats['limit'] : 0;

		if ( $limit <= 0 ) {
			return;
		}

		$percent   = round( ( $remaining / $limit ) * 100 );
		$threshold = (int) edznet_geo_get_shared_option( 'edznet_geo_email_threshold', 20 );

		if ( $percent >= $threshold ) {
			return;
		}

		$to = edznet_geo_alert_email();
		if ( empty( $to ) || ! is_email( $to ) ) {
			return;
		}

		$subject = sprintf(
			'[EDZNET Geolocation] Low API credit alert — %d%% remaining',
			$percent
		);

		$message = sprintf(
			"Your EDZNET Geolocation API usage is running low.\n\nRemaining: %d / %d lookups (%.1f%%)\n\nUpgrade at: https://edznet.io/api-services\n\nThreshold: %d%%\nNext check: daily\n\nThis email was sent by the EDZNET Geolocation plugin.",
			$remaining,
			$limit,
			$percent,
			$threshold
		);

		wp_mail( $to, $subject, $message );
	}
}
