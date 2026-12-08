<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function neuroon_on_connector_connected( $shop_id = '', $origin = '' ) {
	require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
	neuroon_record_service_consent( $origin );
	if ( (int) get_option( 'neuroon_wizard_step', 0 ) < 2 ) {
		update_option( 'neuroon_wizard_step', 2 );
	}
	if ( ! get_option( 'neuroon_wizard_completed', false ) ) {
		update_option( 'neuroon_connector_onboarding_pending', 1, false );
	}
	neuroon_log_connector_key_verified( $shop_id );
	Neuroon_Product_Sync_DB::restore_from_disconnected();
	if ( Neuroon_Dependency_Checker::is_woocommerce_active() && class_exists( 'Neuroon_Auto_Sync_Manager' ) ) {
		Neuroon_Auto_Sync_Manager::schedule_orphan_detection();
	}
}

function neuroon_record_service_consent( $origin ) {
	if ( get_option( 'neuroon_data_processing_consent' ) ) {
		return;
	}
	update_option( 'neuroon_data_processing_consent', true );
	update_option( 'neuroon_data_processing_consent_at', current_time( 'mysql', true ) );
	$clean_origin = sanitize_key( $origin );
	update_option( 'neuroon_data_processing_consent_origin', '' === $clean_origin ? 'unknown' : $clean_origin );
}

function neuroon_log_connector_key_verified( $shop_id ) {
	require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
	Neuroon_Activity_Logger::log(
		'key_verified',
		/* translators: %s: store/shop name */
		sprintf( esc_html__( 'API Key verified for store "%s"', 'neuroon-search' ), get_bloginfo( 'name' ) ),
		array( 'shop_id' => (string) $shop_id ),
		'success'
	);
}

function neuroon_on_connector_site_url_adopted( $url ) {
	require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
	Neuroon_Activity_Logger::log(
		'config_changed',
		/* translators: %s: address of this site remembered as the one Neuroon has for the store */
		sprintf( esc_html__( 'Store address remembered: %s', 'neuroon-search' ), (string) $url ),
		array( 'site_url' => (string) $url ),
		'info'
	);
}
