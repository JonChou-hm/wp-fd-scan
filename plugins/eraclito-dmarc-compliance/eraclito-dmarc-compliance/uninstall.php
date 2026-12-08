<?php
/**
 * Removes plugin data on uninstall.
 *
 * @package Eraclito_DMARC
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$eraclito_dmarc_options = array(
	'eraclito_dcp_Sender',
	'eraclito_dcp_DIKIM_domain',
	'eraclito_dcp_DKIM_private_string',
	'eraclito_dcp_DKIM_selector',
	'eraclito_dcp_DKIM_identity',
	'eraclito_dcp_firma_abilitata',
	'eraclito_dcp_firma_abilitabile',
);

foreach ( $eraclito_dmarc_options as $eraclito_dmarc_option ) {
	delete_option( $eraclito_dmarc_option );
}
