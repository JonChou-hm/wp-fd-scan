<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('fajaedeai_geo_entities');
delete_option('fj_seo_entities_v1');   // 0.1.0
