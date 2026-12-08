<?php
/**
 * Norvis Backup — Schedule page (alias, redirects to main schedule).
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// Redirect to the schedule page — this file is kept for backward compatibility only
wp_safe_redirect( admin_url( 'admin.php?page=norvis-backup-schedule' ) );
exit;
