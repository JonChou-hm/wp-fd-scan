<?php
/**
 * Uninstall routine.
 *
 * Runs when the plugin is deleted from the plugins screen, never on deactivation.
 *
 * Data removal is ON by default. Deleting a plugin is an instruction to remove it,
 * and leaving a site's submissions and encrypted Salesforce credentials behind
 * afterwards is retention nobody consented to.
 *
 * Because that default is irreversible and people do delete plugins to troubleshoot,
 * a secret-free configuration snapshot is written to the uploads directory first. It
 * records every feed and its mapping, so a configuration can be rebuilt even when the
 * tables are gone.
 *
 * The opt-out is the `lbsf_delete_data_on_uninstall` option, exposed on the settings
 * screen and gated behind the `lbsf_uninstall` capability.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$lbsf_autoloader = __DIR__ . '/vendor/autoload.php';

if ( is_readable( $lbsf_autoloader ) ) {
	require_once $lbsf_autoloader;
}

// Absent option means a site that never completed activation. Removing is still the
// right default there.
$lbsf_delete_data = (bool) get_option( 'lbsf_delete_data_on_uninstall', true );

if ( $lbsf_delete_data && class_exists( OddevenLeadRouting\Data\Schema::class ) ) {
	if ( class_exists( OddevenLeadRouting\Data\ConfigSnapshot::class ) ) {
		OddevenLeadRouting\Data\ConfigSnapshot::write();
	}

	OddevenLeadRouting\Data\Schema::drop_tables();
}

// Capabilities and options are configuration, so they go regardless of the setting.
if ( class_exists( OddevenLeadRouting\Security\Capabilities::class ) ) {
	OddevenLeadRouting\Security\Capabilities::remove();
}

$lbsf_options = array(
	'lbsf_db_version',
	'lbsf_migration_lock',
	'lbsf_activation_notice_pending',
	'lbsf_identity_key',
	'lbsf_identity_key_version',
	'lbsf_log_level',
	'lbsf_log_payloads',
	'lbsf_retention_days',
	'lbsf_payload_retention_days',
	'lbsf_purge_enabled',
	'lbsf_delete_data_on_uninstall',
	'lbsf_custom_forms',
	'lbsf_custom_form_seen_fields',
	'lbsf_alert_enabled',
	'lbsf_alert_recipient',
);

foreach ( $lbsf_options as $lbsf_option ) {
	delete_option( $lbsf_option );
}

// Notice dismissal state is per user meta, so it is cleared separately.
delete_metadata( 'user', 0, 'lbsf_dismissed_notice_encryption-key', '', true );
