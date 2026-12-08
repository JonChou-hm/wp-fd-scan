<?php
/**
 * Plugin Name: SBA Site Backup
 * Description: Full-site WordPress backups: database, files, themes, plugins and uploads in one downloadable archive, restorable on any host with this plugin. Completely free and unlimited: backups and restores of any size, scheduled backups and Google Drive included.
 * Version: 1.4.6
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: SBA Commerce
 * License: GPL-2.0-or-later
 * Text Domain: sba-site-backup
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('AIOB_VERSION', '1.4.6');
define('AIOB_PLUGIN_FILE', __FILE__);
define('AIOB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AIOB_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AIOB_BASENAME', plugin_basename(__FILE__));

define('AIOB_ABSPATH', true);

require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-archive.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-replace.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-db.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-export.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-import.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-wpress.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-scheduler.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-drive.php';
require_once AIOB_PLUGIN_DIR . 'includes/class-aiob-admin.php';

/** Absolute path of the local backup directory (created on demand). */
/**
 * Validate a backup file name received from the browser.
 *
 * Backup names are machine-generated (backup-<date>-<random>.aiob,
 * plus .NNN part and .parts.json suffixes). sanitize_file_name() must
 * NOT be used on them: it rewrites intermediate extensions it does not
 * recognise (backup-x.aiob.001 becomes backup-x.aiob_.001), which
 * breaks nonce checks, downloads, deletes and uploaded-set detection
 * for every multi-part set. Instead the name is accepted only when it
 * consists entirely of the characters such names are made of; anything
 * else is rejected outright (callers then apply their own extension
 * whitelist before touching the file).
 */
function aiob_clean_backup_name($name) {
    $name = basename((string) $name);
    if ($name === '' || $name[0] === '.') {
        return '';
    }
    if (preg_match('/^[A-Za-z0-9._-]+$/', $name) !== 1) {
        return '';
    }
    return $name;
}

/**
 * Write a complete string to a file, verifying every byte landed.
 * file_put_contents() alone is not enough: it reports a partial write
 * as a positive byte count, so a disk filling up mid-write leaves a
 * truncated file that callers mistake for a good one. Returns true
 * only when the whole string is on disk.
 */
function aiob_put_contents($path, $data) {
    $fh = fopen($path, 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Verified streaming write helper; WP_Filesystem cannot verify byte counts.
    if (!$fh) {
        return false;
    }
    $len = strlen($data);
    $off = 0;
    while ($off < $len) {
        $w = fwrite($fh, substr($data, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Verified streaming write helper; WP_Filesystem cannot verify byte counts.
        if ($w === false || $w === 0) {
            fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Verified streaming write helper; WP_Filesystem cannot verify byte counts.
            return false;
        }
        $off += $w;
    }
    fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Verified streaming write helper; WP_Filesystem cannot verify byte counts.
    return true;
}

function aiob_backup_dir() {
    return WP_CONTENT_DIR . '/aiob-backups';
}

/** Create the backup dir with protection files. Returns path or WP_Error. */
function aiob_ensure_backup_dir() {
    $dir = aiob_backup_dir();
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0755, true)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return new WP_Error('aiob_mkdir', __('Could not create the backup directory.', 'sba-site-backup'));
        }
    }
    // Block web access and directory listing. Two server flavours:
    // .htaccess for Apache/LiteSpeed, web.config for IIS, because a
    // server that ignores one must still be stopped by the other.
    $ht = $dir . '/.htaccess';
    if (!file_exists($ht)) {
        aiob_put_contents($ht, "Require all denied\n");
    }
    $wc = $dir . '/web.config';
    if (!file_exists($wc)) {
        aiob_put_contents($wc, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <authorization>\n      <deny users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n");
    }
    $idx = $dir . '/index.php';
    if (!file_exists($idx)) {
        aiob_put_contents($idx, "<?php // Silence is golden.\n");
    }
    return $dir;
}

/** Temp working dir for in-progress backups. */
function aiob_temp_dir() {
    // The temp dir lives inside the backups dir: make sure the parent's
    // protection files (.htaccess, web.config, index.php) exist first,
    // because restore state files are written under here.
    aiob_ensure_backup_dir();
    $dir = aiob_backup_dir() . '/tmp';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
    }
    return $dir;
}

/**
 * Whether the Pro add-on is active. The free plugin ships no licensing of
 * its own: the separate Pro add-on (sold by SBA Commerce) hooks this
 * filter after validating the buyer's license on its own side.
 */
function aiob_init() {
    AIOB_Admin::init();
    AIOB_Scheduler::init();
    AIOB_Drive::maybe_handle_oauth_callback();
}
add_action('plugins_loaded', 'aiob_init');

function aiob_activate() {
    aiob_ensure_backup_dir();
}
register_activation_hook(__FILE__, 'aiob_activate');

function aiob_deactivation() {
    AIOB_Scheduler::unschedule();
}
register_deactivation_hook(__FILE__, 'aiob_deactivation');
