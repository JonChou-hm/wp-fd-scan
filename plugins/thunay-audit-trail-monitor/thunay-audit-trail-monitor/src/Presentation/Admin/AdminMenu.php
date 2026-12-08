<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Presentation\Admin;

use ThunayAuditTrailMonitor\Infrastructure\WordPress\Capabilities;
use ThunayAuditTrailMonitor\Presentation\Admin\Controllers\AuditLogController;
use ThunayAuditTrailMonitor\Presentation\Admin\Controllers\SettingsController;

/**
 * Registers the admin menu pages and their assets.
 */
final class AdminMenu {

	private const LIST_HOOK = 'toplevel_page_thunay-audit-trail-monitor';

	private const SETTINGS_HOOK = 'thunay-audit-trail-monitor_page_thunay-audit-trail-monitor-settings';

	public function __construct(
		private readonly AuditLogController $auditLogController,
		private readonly SettingsController $settingsController,
	) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'addMenus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueueAssets' ) );
		add_action( 'load-' . self::LIST_HOOK, array( $this->auditLogController, 'maybeHandleExport' ) );
	}

	public function addMenus(): void {
		add_menu_page(
			__( 'Audit Log', 'thunay-audit-trail-monitor' ),
			__( 'Thunay Audit Trail Monitor', 'thunay-audit-trail-monitor' ),
			Capabilities::VIEW_LOGS,
			'thunay-audit-trail-monitor',
			array( $this->auditLogController, 'render' ),
			'dashicons-list-view',
			80,
		);

		add_submenu_page(
			'thunay-audit-trail-monitor',
			__( 'Audit Log', 'thunay-audit-trail-monitor' ),
			__( 'Audit Log', 'thunay-audit-trail-monitor' ),
			Capabilities::VIEW_LOGS,
			'thunay-audit-trail-monitor',
			array( $this->auditLogController, 'render' ),
		);

		add_submenu_page(
			'thunay-audit-trail-monitor',
			__( 'Settings', 'thunay-audit-trail-monitor' ),
			__( 'Settings', 'thunay-audit-trail-monitor' ),
			Capabilities::MANAGE_SETTINGS,
			'thunay-audit-trail-monitor-settings',
			array( $this->settingsController, 'render' ),
		);
	}

	public function enqueueAssets( string $hook ): void {
		if ( ! in_array( $hook, array( self::LIST_HOOK, self::SETTINGS_HOOK ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'thunay-audit-trail-monitor-admin',
			plugin_dir_url( THUNAY_AUDIT_TRAIL_MONITOR_FILE ) . 'assets/css/admin.css',
			array(),
			THUNAY_AUDIT_TRAIL_MONITOR_VERSION
		);

		wp_enqueue_script(
			'thunay-audit-trail-monitor-admin',
			plugin_dir_url( THUNAY_AUDIT_TRAIL_MONITOR_FILE ) . 'assets/js/admin.js',
			array(),
			THUNAY_AUDIT_TRAIL_MONITOR_VERSION,
			true
		);
	}
}
