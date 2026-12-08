<?php

/**
 * Translation file editor helpers and admin page.
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Return the default storage directory for override translation files.
 *
 * Uses the uploads directory (resolved at runtime) so the plugin never writes
 * to WordPress's languages directory. Site admins can override the location
 * with the FLUENTOR_TRANSLATION_FILES_BASE_DIR constant.
 *
 * @return string
 */
function fluentor_get_default_translation_files_base_dir() {
    $uploads = wp_upload_dir();
    $base = ( isset( $uploads['basedir'] ) && $uploads['basedir'] !== '' ? $uploads['basedir'] : WP_CONTENT_DIR );
    return trailingslashit( $base ) . 'fluentor';
}

if ( !defined( 'FLUENTOR_TRANSLATION_FILES_BASE_DIR' ) ) {
    define( 'FLUENTOR_TRANSLATION_FILES_BASE_DIR', fluentor_get_default_translation_files_base_dir() );
}
/**
 * Migrate override translation files from the legacy wp-content/languages/fluentor
 * directory to the uploads-based default directory.
 *
 * Runs once. Skips when the site admin has overridden FLUENTOR_TRANSLATION_FILES_BASE_DIR
 * or when the target directory already exists.
 *
 * @return void
 */
function fluentor_maybe_migrate_translation_files_dir() {
    if ( get_option( 'fluentor_translation_files_dir_migrated' ) ) {
        return;
    }
    $legacy = WP_CONTENT_DIR . '/languages/fluentor';
    $current = ( defined( 'FLUENTOR_TRANSLATION_FILES_BASE_DIR' ) ? FLUENTOR_TRANSLATION_FILES_BASE_DIR : '' );
    $default = ( function_exists( 'fluentor_get_default_translation_files_base_dir' ) ? fluentor_get_default_translation_files_base_dir() : '' );
    // Only migrate when the plugin default is in use (no user override).
    if ( $current === '' || $default === '' || $current !== $default || !is_dir( $legacy ) || is_dir( $current ) ) {
        update_option( 'fluentor_translation_files_dir_migrated', 1 );
        return;
    }
    // The direct filesystem class, not WP_Filesystem(): this runs on any
    // request, where no credentials can be asked for, and only moves
    // Fluentor's own folder inside wp-content.
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    $filesystem = new WP_Filesystem_Direct(null);
    if ( $filesystem->move( $legacy, $current ) ) {
        update_option( 'fluentor_translation_files_dir_migrated', 1 );
    }
}

add_action( 'plugins_loaded', 'fluentor_maybe_migrate_translation_files_dir', 20 );
// Sub-modules loaded in dependency order:
// 1. Core utilities (no dependencies)
require_once __DIR__ . '/translation-files/core.php';
// 2. Locale catalog (depends on core)
require_once __DIR__ . '/translation-files/locales.php';
// 3. PO parsing and building tools (depends on core)
require_once __DIR__ . '/translation-files/po-tools.php';
// 4. Project and file discovery (depends on core + locales + po-tools)
require_once __DIR__ . '/translation-files/discovery.php';
// 5. Backup and file system protection (depends on core)
require_once __DIR__ . '/translation-files/backup.php';
// 6. String extraction and POT generation (depends on core + po-tools)
require_once __DIR__ . '/translation-files/extraction.php';
// 7. Save, compile, and file operations (depends on core + po-tools + backup)
require_once __DIR__ . '/translation-files/save.php';
// 7b. Frontend override loader (depends on core). Registers at include time so
//     plugin/theme textdomain loads are overridden with Fluentor files.
require_once __DIR__ . '/translation-files/loader.php';
// 8. AJAX handlers (depends on all above)
require_once __DIR__ . '/translation-files/ajax.php';
require_once __DIR__ . '/translation-files/editor-data.php';
// 9. Admin page render sections (depend on all above). Editor.php is the slim
//    dispatcher; each section renderer lives in its own file for maintainability.
require_once __DIR__ . '/translation-files/editor-actions.php';
require_once __DIR__ . '/translation-files/editor-languages.php';
require_once __DIR__ . '/translation-files/editor-wordpress.php';
require_once __DIR__ . '/translation-files/editor-projects.php';
require_once __DIR__ . '/translation-files/editor-sidebar.php';
require_once __DIR__ . '/translation-files/editor.php';