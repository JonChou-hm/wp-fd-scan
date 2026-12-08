<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Presentation\Admin\Controllers;

use ThunayAuditTrailMonitor\Infrastructure\WordPress\Capabilities;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\RetentionSettings;

/**
 * Handles the retention settings admin screen.
 */
final class SettingsController {

	public function __construct(
		private readonly RetentionSettings $retentionSettings,
	) {
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Thunay Audit Trail Monitor settings.', 'thunay-audit-trail-monitor' ) );
		}

		$notice = null;
		$error  = null;

		if ( isset( $_POST['thunay_audit_trail_save'] ) ) {
			check_admin_referer( 'thunay_audit_trail_settings', '_wpnonce' );

			$days = isset( $_POST['retention_days'] ) ? absint( $_POST['retention_days'] ) : 0;

			if ( in_array( $days, RetentionSettings::ALLOWED_DAYS, true ) ) {
				$this->retentionSettings->update( $days );
				$notice = __( 'Settings saved.', 'thunay-audit-trail-monitor' );
			} else {
				$error = __( 'Invalid retention period.', 'thunay-audit-trail-monitor' );
			}
		}

		$days        = $this->retentionSettings->days();
		$allowedDays = RetentionSettings::ALLOWED_DAYS;

		include __DIR__ . '/../Views/settings.php';
	}
}
