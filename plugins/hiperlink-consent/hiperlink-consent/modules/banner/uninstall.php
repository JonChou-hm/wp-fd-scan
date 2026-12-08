<?php
/** Included by the plugin's uninstall.php, which already removes hiperlink_consent_banner: the consent statistics and the cached AdSense check. */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'hiperlink_consent_stats' );
delete_transient( 'hiperlink_consent_adsense' );
