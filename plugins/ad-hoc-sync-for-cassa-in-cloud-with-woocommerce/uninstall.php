<?php

/**
 * Eseguito da WordPress solo quando il plugin viene ELIMINATO (non alla semplice disattivazione).
 * Rimuove opzioni, tabelle, pianificazioni e file di log/cache.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

defined('CASSASYNC_DIR') || define('CASSASYNC_DIR', plugin_dir_path(__FILE__));
defined('CASSASYNC_FILE') || define('CASSASYNC_FILE', __DIR__ . '/ad-hoc-sync-for-cassa-in-cloud-with-woocommerce.php');

require_once CASSASYNC_DIR . 'includes/class-cassasync-storage.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-cron.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-installer.php';

CassaSync_Installer::uninstall();
