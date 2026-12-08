<?php
/**
 * RankStorm — desinstalación.
 * Borra las opciones del plugin y sus transients. Los metadatos por artículo/término
 * (_rankstorm_*) se conservan a propósito: son contenido del usuario y reaparecen si reinstala.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

delete_option('rankstorm_options');
delete_option('rankstorm_redirects');
delete_option('rankstorm_404_log');
delete_option('rankstorm_autolinks');
delete_option('rankstorm_rules_version');
delete_option('rankstorm_share_clicks');
delete_option('rankstorm_setup_wizard');

global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key = 'rankstorm_geekpost_dismissed'");
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_rankstorm_%' OR option_name LIKE '_transient_timeout_rankstorm_%'");
