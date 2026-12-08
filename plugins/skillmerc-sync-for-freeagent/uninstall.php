<?php
/**
 * Removes the plugin settings and stored FreeAgent tokens. Order notes and order meta stay, because they record what was sent to FreeAgent.
 *
 * @package SKM_SFA
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$skm_sfa_options = array(
	'skm_sfa_client_id',
	'skm_sfa_client_secret',
	'skm_sfa_sandbox',
	'skm_sfa_tokens',
	'skm_sfa_company_name',
	'skm_sfa_company_currency',
	'skm_sfa_vat_registered',
	'skm_sfa_bank_account',
	'skm_sfa_sales_category',
	'skm_sfa_shipping_category',
	'skm_sfa_statuses',
	'skm_sfa_record_payment',
	'skm_sfa_debug',
	'skm_sfa_refresh_lock',
);
foreach ( $skm_sfa_options as $skm_sfa_option ) {
	delete_option( $skm_sfa_option );
}
delete_transient( 'skm_sfa_lists' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'skm_sfa_sync_order' );
}
