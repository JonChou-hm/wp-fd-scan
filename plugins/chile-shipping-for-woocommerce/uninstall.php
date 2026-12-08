<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'chileshippingfw_settings' );
delete_option( 'chileshippingfw_commune_rates' );
delete_option( 'chileshippingfw_custom_carriers' );
delete_option( 'chileshippingfw_courier_rates' );
delete_option( 'chileshippingfw_carrier_free_shipping' );
