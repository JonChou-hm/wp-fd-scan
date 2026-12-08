<?php
/**
 * Uninstall cleanup.
 *
 * @package Payment_Recovery_Monitor_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
// Preserve incident history and settings by default. Site owners may remove these tables manually if desired.
