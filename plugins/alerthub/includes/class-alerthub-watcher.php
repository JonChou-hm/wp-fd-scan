<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AlertHub_Watcher {

	private $plugin_name;
	private $version;
	private $alerts;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		
		// Load custom alerts
		$this->register_dynamic_alerts();
	}

	private function register_dynamic_alerts() {
		$alerts = get_option( 'alerthub_custom_alerts', array() );

		if ( ! empty( $alerts ) && is_array( $alerts ) ) {
			foreach ( $alerts as $key => $alert ) {
				// Check if alert is active (default to true if not set for backward compatibility)
				if ( isset( $alert['active'] ) && ! $alert['active'] ) {
					continue;
				}

				// We use a closure to capture the alert details
				// Priority 10, accepted args 1 (we don't use args yet but good practice)
				if ( ! empty( $alert['hook'] ) ) {
					add_action( $alert['hook'], function() use ( $alert, $key ) {
						// Optional: You could capture args here with func_get_args() if we wanted to append to description
                        $args = func_get_args();
                        
						// Use the key as alert_id
						AlertHub_API::send_alert( $key, $alert['title'], $alert['description'], $alert['level'], $args );
					}, 10, 5 );
				}
			}
		}
	}
}
