<?php
use heyrecruit\JobSync\HeyrecruitJobSyncPlugin;

defined('ABSPATH') || exit;

/**
 * @since             1.0.0
 * @package           heyrecruit_job_sync
 * @wordpress-plugin
 * Plugin Name:       Heyrecruit Job Sync
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  heyrecruit
 * Author:            Heyrecruit
 * Author URI:        https://www.heyrecruit.de
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       heyrecruit-job-sync
 * Domain Path:       /languages
 * Description:       Erweiterung für das Heyrecruit-Plugin: synchronisiert Deine Stellen als eigene WordPress-Seiten – mit eigener URL, Eintrag in der Sitemap und Bewerbungsformular.
 */

const
HEYRECRUIT_JOB_SYNC_VERSION = '1.0.1',
HEYRECRUIT_JOB_SYNC_PLUGIN_FILE = __FILE__,
// Derselbe Praefix wie im Basis-Plugin, aber als eigene Konstante: die
// Erweiterung muss ihre Optionen auch dann finden, wenn das Basis-Plugin nicht
// geladen ist - beim Deaktivieren etwa, oder wenn jemand es vorher entfernt hat.
HEYRECRUIT_JOB_SYNC_OPTION_PREFIX = 'heyrecruit';

define('HEYRECRUIT_JOB_SYNC_PLUGIN_DIR', plugin_dir_path(__FILE__));

spl_autoload_register(function ($class) {
    $prefix = 'heyrecruit\\JobSync\\';
    $base_dir = rtrim(HEYRECRUIT_JOB_SYNC_PLUGIN_DIR, '/\\') . '/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

register_activation_hook(__FILE__, [HeyrecruitJobSyncPlugin::class, 'activate']);
register_deactivation_hook(__FILE__, [HeyrecruitJobSyncPlugin::class, 'deactivate']);

// Erst auf plugins_loaded und nicht sofort: WordPress laedt die Plugins in der
// Reihenfolge ihrer Pfade, und "heyrecruit-job-sync/" sortiert vor
// "heyrecruit/". Beim Laden dieser Datei ist das Basis-Plugin also noch gar
// nicht da.
add_action('plugins_loaded', [HeyrecruitJobSyncPlugin::class, 'boot']);
