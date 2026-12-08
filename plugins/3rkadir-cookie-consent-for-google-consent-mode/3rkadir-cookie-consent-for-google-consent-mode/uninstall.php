<?php
/**
 * Eklenti silindiğinde ayarları temizler.
 *
 * @package R3_ConsentMode
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'r3cm_options' );
