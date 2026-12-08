<?php
/**
 * Uninstall cleanup.
 *
 * Removes the plugin's own settings and bookkeeping meta. Backed-up original images
 * in wp-content/uploads/cdpip-originals/ are deliberately LEFT IN PLACE — they are the
 * only remaining copies of the pre-processing files, and silently deleting them during
 * an uninstall would be unrecoverable.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$cdpip_options = [
    'cdpip_canvas_width',
    'cdpip_canvas_height',
    'cdpip_padding',
    'cdpip_bg_color',
    'cdpip_trim_fuzz',
    'cdpip_bg_fuzz',
    'cdpip_upscale_small',
    'cdpip_process_imports',
];

foreach ($cdpip_options as $cdpip_option) {
    delete_option($cdpip_option);
}

delete_post_meta_by_key('_cdpip_processed');
delete_post_meta_by_key('_cdpip_backup_file');
