<?php
/**
 * Plugin Name:       LNBuilder - Visual Page Builder
 * Plugin URI:        https://lnbuilder.io/visual-page-builder/
 * Description:       Visual drag-and-drop page builder with header/footer templates, global styles, responsive controls, and 30+ element types.
 * Version: 4.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Team LNSel
 * Author URI:        https://lnbuilder.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lnbuilder-visual-page-builder
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'LNBLD_VERSION', '4.1.0' );
define( 'LNBLD_DIR',     plugin_dir_path( __FILE__ ) );
define( 'LNBLD_URL',     plugin_dir_url( __FILE__ ) );


/* ── Runtime safety / diagnostics ──
   LNBuilder must never take down the whole WordPress frontend. PHP 8.x
   converts several bad-data situations (for example array_filter() on a
   scalar value) into Throwable errors. Log those failures with enough
   detail to identify the exact plugin file/line. */
if(!function_exists('lnbld_runtime_error_log')){
    function lnbld_runtime_error_log($where,$e){
        if(!(defined('WP_DEBUG') && WP_DEBUG))return;
        if($e instanceof \Throwable){
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG, only ever logs this plugin's own caught exceptions
            error_log('[LNBuilder]['.$where.'] '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
        }
    }
}
register_shutdown_function(function(){
    if(!(defined('WP_DEBUG') && WP_DEBUG))return;
    $e=error_get_last();
    if(!$e)return;
    $fatalTypes=[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR];
    if(in_array($e['type'],$fatalTypes,true)){
        $req=isset($_SERVER['REQUEST_URI'])?esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])):'';
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG, diagnostic only
        error_log('[LNBuilder][FATAL] '.$e['message'].' in '.$e['file'].':'.$e['line']);
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG, diagnostic only
        error_log('[LNBuilder][FATAL] Request: '.$req);
    }
});

if(!function_exists('lnbld_json_array_option')){
    function lnbld_json_array_option($key,$default=[]){
        $v=json_decode((string)get_option($key,json_encode($default)),true);
        return is_array($v)?$v:$default;
    }
}

/* ── One-time legacy-prefix migration ──
   Earlier versions of this plugin used a 3-character "vcb_" prefix for
   database tables, options, and post meta keys. WordPress.org's guidelines
   ask for a more distinctive 4+ character prefix, so this plugin now uses
   "lnbld_" everywhere in code — but code identifiers (function/hook names)
   are safe to rename outright since nothing persists them, while renaming a
   database table or option key out from under an existing site would orphan
   that site's data unless it's actually migrated. This function does that
   migration, once, safely:
     - Tables: RENAMEd (not copied) via a single atomic SQL statement, which
       preserves every row, every index, with no data movement at all.
     - Options: the value is copied to the new key. The old key is left in
       place (not deleted) — this is deliberately conservative; a stray old
       option row is harmless, whereas deleting is not reversible if
       something is ever found to have gone wrong.
     - Post meta: renamed in-place via a single UPDATE on meta_key, which is
       the safe, standard way to rename a meta key across every post at once.
   Guarded by the "lnbld_prefix_migrated" flag so it only ever runs once.
   The "vcb_version" option itself is intentionally NOT renamed — it exists
   purely as this plugin's own internal upgrade-check marker, is never read
   by anything else, and keeping its name unchanged avoids a bootstrapping
   chicken-and-egg problem (a version flag can't easily be used to decide
   whether to migrate a version flag). */
function lnbld_migrate_legacy_prefix(){
    if(get_option('lnbld_prefix_migrated'))return;
    global $wpdb;

    // Tables — atomic rename, zero data movement. This is one-time schema
    // migration code (runs once per site, ever, guarded by the flag above),
    // not a per-request data read, so caching doesn't apply here — there is
    // nothing to cache. $old_t/$new_t are table identifiers built from a
    // fixed internal array (not user input), and table/column identifiers
    // cannot be passed through $wpdb->prepare() at all (it only parameterizes
    // values, not identifiers), so a literal query is the only option.
    $table_map=['vcb_pages'=>'lnbld_pages','vcb_templates'=>'lnbld_templates','vcb_form_submissions'=>'lnbld_form_submissions'];
    foreach($table_map as $old=>$new){
        $old_t=$wpdb->prefix.$old; $new_t=$wpdb->prefix.$new;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration, not a cacheable data read
        $exists_old=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$old_t));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration, not a cacheable data read
        $exists_new=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$new_t));
        if($exists_old&&!$exists_new){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $old_t/$new_t are table identifiers from a fixed internal array above, not user input; identifiers cannot be passed through $wpdb->prepare()
            $wpdb->query("RENAME TABLE `{$old_t}` TO `{$new_t}`");
        }
    }

    // Options — copy value to the new key; old key left in place, harmless.
    $option_map=[
        'vcb_ftr_on'=>'lnbld_ftr_on','vcb_global_bg'=>'lnbld_global_bg',
        'vcb_global_buttons_2'=>'lnbld_global_buttons_2','vcb_global_buttons_3'=>'lnbld_global_buttons_3',
        'vcb_global_buttons'=>'lnbld_global_buttons','vcb_global_colors'=>'lnbld_global_colors',
        'vcb_global_custom_colors'=>'lnbld_global_custom_colors','vcb_global_links'=>'lnbld_global_links',
        'vcb_global_typography'=>'lnbld_global_typography','vcb_hdr_on'=>'lnbld_hdr_on',
        'vcb_hide_ftr_all'=>'lnbld_hide_ftr_all','vcb_hide_hdr_all'=>'lnbld_hide_hdr_all',
        'vcb_load_anim'=>'lnbld_load_anim','vcb_load_fe'=>'lnbld_load_fe','vcb_single_on'=>'lnbld_single_on',
    ];
    foreach($option_map as $old=>$new){
        if(get_option($new,false)===false){
            $old_val=get_option($old,null);
            if($old_val!==null){
                update_option($new,$old_val);
            }
        }
    }

    // Post meta — rename the key in place across every post at once.
    $meta_map=[
        '_vcb_full_width'=>'_lnbld_full_width','_vcb_hide_footer'=>'_lnbld_hide_footer',
        '_vcb_hide_header'=>'_lnbld_hide_header','_vcb_hide_title'=>'_lnbld_hide_title',
    ];
    foreach($meta_map as $old=>$new){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration, not a cacheable data read; $wpdb->postmeta is a core WP property, not user input; the actual values (meta_key names) are passed through $wpdb->prepare()
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key=%s WHERE meta_key=%s",$new,$old));
    }

    update_option('lnbld_prefix_migrated',LNBLD_VERSION);
}

/* ── Database tables ── */
function lnbld_install_tables(){
    lnbld_migrate_legacy_prefix();
    global $wpdb;
    $ch = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}lnbld_pages (
        id BIGINT UNSIGNED AUTO_INCREMENT,
        post_id BIGINT UNSIGNED NOT NULL,
        page_data LONGTEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY(id), UNIQUE KEY post_id(post_id)) $ch;");
    dbDelta("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}lnbld_templates (
        id BIGINT UNSIGNED AUTO_INCREMENT,
        name VARCHAR(255),
        type VARCHAR(50) DEFAULT 'page',
        template_data LONGTEXT,
        conditions TEXT,
        status VARCHAR(20) DEFAULT 'active',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY(id)) $ch;");
    dbDelta("CREATE TABLE IF NOT EXISTS {$wpdb->prefix}lnbld_form_submissions (
        id BIGINT UNSIGNED AUTO_INCREMENT,
        form_id VARCHAR(64) NOT NULL,
        post_id BIGINT UNSIGNED DEFAULT 0,
        form_name VARCHAR(255) DEFAULT '',
        submission LONGTEXT,
        ip VARCHAR(100) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY(id), KEY form_id(form_id), KEY post_id(post_id)) $ch;");
    update_option( 'vcb_version', LNBLD_VERSION );
}

register_activation_hook( __FILE__, 'lnbld_install_tables' );

/* Run table creation/upgrade on plugins_loaded so sites upgrading from older
   versions (where the activation hook won't re-fire) still get new tables. */
add_action( 'plugins_loaded', function(){
    if ( get_option('vcb_version') !== LNBLD_VERSION ) {
        lnbld_install_tables();
    }
});

/* Load includes */
foreach ( ['admin','ajax','shortcode','metabox','hf','form-handler','global-styles'] as $lnbld_inc_file ) {
    require_once LNBLD_DIR . "includes/$lnbld_inc_file.php";
}
