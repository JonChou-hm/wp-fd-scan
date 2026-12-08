<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'content_visibility_scan_signals' );
delete_option( 'content_visibility_scan_report' );
delete_option( 'content_visibility_scan_state' );
delete_option( 'content_visibility_settings' );
delete_option( 'content_visibility_ai_improvement_plan' );
delete_option( 'content_visibility_ai_readable_batch' );
delete_option( 'content_visibility_rewrite_rules_version' );
delete_transient( 'content_visibility_llms_txt_cache' );

delete_metadata( 'post', 0, '_content_visibility_ai_summary', '', true );
delete_metadata( 'user', 0, 'content_visibility_review_invitation_seen', '', true );
