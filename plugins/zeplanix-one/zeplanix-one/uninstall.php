<?php
/**
 * Verwijderen van de plugin (Plugins › Verwijderen).
 * Standaard blijven alle voertuigen, aanvragen en instellingen bewaard; alleen als de dealer
 * "Alles wissen bij verwijderen" aanzette (Instellingen › Privacy), wordt alles gewist.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
require_once __DIR__ . '/includes/uninstall-cleanup.php';
zeplanix_uninstall_cleanup();
