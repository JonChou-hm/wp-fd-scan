<?php

/**
 * Activation Functions
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Create the Fluentor-owned history, debug, and translation tables.
 *
 * @return void
 */
function fluentor_create_fluentor_tables()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset_collate = $wpdb->get_charset_collate();

    // --- History Table ---
    $history_table_name = fluentor_get_history_table_name();
    $sql_history = "CREATE TABLE {$history_table_name} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        timestamp datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        post_id BIGINT UNSIGNED NOT NULL,
        post_title text NOT NULL,
        search_term text NOT NULL,
        replace_term text NOT NULL,
        search_mode varchar(10) NOT NULL,
        bulk_operation tinyint(1) NOT NULL DEFAULT 0,
        changes_made int(11) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        INDEX idx_timestamp (timestamp),
        INDEX idx_user_id (user_id),
        INDEX idx_post_id (post_id)
    ) {$charset_collate};";
    dbDelta($sql_history); // dbDelta handles creation and updates safely

    // --- Debug Log Table ---
    $debug_table_name = fluentor_get_debug_log_table_name();
    $sql_debug = "CREATE TABLE {$debug_table_name} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        timestamp datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        log_level varchar(10) NOT NULL DEFAULT 'DEBUG', -- e.g., DEBUG, INFO, WARN, ERROR
        message longtext NOT NULL,
        context text DEFAULT NULL, -- Optional: Store related data like post_id, action
        PRIMARY KEY  (id),
        INDEX idx_timestamp (timestamp),
        INDEX idx_log_level (log_level)
    ) {$charset_collate};";
    dbDelta($sql_debug); // dbDelta handles creation and updates safely

    // --- Translation Jobs Table ---
    $jobs_table_name = fluentor_get_translation_jobs_table_name();
    $sql_jobs = "CREATE TABLE {$jobs_table_name} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        updated_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        source_post_id BIGINT UNSIGNED NOT NULL,
        target_post_id BIGINT UNSIGNED DEFAULT NULL,
        source_language varchar(20) NOT NULL,
        target_language varchar(20) NOT NULL,
        provider varchar(20) NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        translation_mode varchar(20) NOT NULL DEFAULT 'draft',
        diff_summary longtext DEFAULT NULL,
        error_message longtext DEFAULT NULL,
        source_signature varchar(64) DEFAULT NULL,
        PRIMARY KEY  (id),
        INDEX idx_created_at (created_at),
        INDEX idx_source_post_id (source_post_id),
        INDEX idx_target_post_id (target_post_id),
        INDEX idx_status (status)
    ) {$charset_collate};";
    dbDelta($sql_jobs);

    // --- Translation Backup Table ---
    $backups_table_name = fluentor_get_translation_backups_table_name();
    $sql_backups = "CREATE TABLE {$backups_table_name} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        source_post_id BIGINT UNSIGNED NOT NULL,
        target_post_id BIGINT UNSIGNED NOT NULL,
        target_language varchar(20) NOT NULL,
        payload longtext NOT NULL,
        PRIMARY KEY  (id),
        INDEX idx_created_at (created_at),
        INDEX idx_source_post_id (source_post_id),
        INDEX idx_target_post_id (target_post_id)
    ) {$charset_collate};";
    dbDelta($sql_backups);

    if (!get_option('fluentor_multilingual_settings', false)) {
        $fluentor_seed_language = function_exists('fluentor_get_site_locale_language') ? fluentor_get_site_locale_language() : null;
        $fluentor_seed_language = $fluentor_seed_language ?: [
            'code' => 'en',
            'name' => 'English',
            'locale' => 'en_US',
            'domain' => '',
        ];
        add_option('fluentor_multilingual_settings', [
            'languages' => [
                [
                    'code' => $fluentor_seed_language['code'],
                    'name' => $fluentor_seed_language['name'],
                    'locale' => $fluentor_seed_language['locale'],
                    'domain' => '',
                ],
            ],
            'default_language' => $fluentor_seed_language['code'],
            'url_mode' => 'directory',
            'hide_default_language' => 1,
            'remove_language_base' => 1,
            'front_page_uses_language_code' => 1,
            'detect_browser_language' => 0,
            'enable_media_translations' => 1,
            'duplicate_media_on_upload' => 0,
            'share_slugs' => 1,
            'translate_slugs' => 1,
            'enabled_post_types' => ['page', 'post'],
            'enabled_taxonomies' => ['category', 'post_tag'],
            'provider' => 'deepl',
            'provider_keys' => function_exists('fluentor_get_default_provider_keys') ? fluentor_get_default_provider_keys() : ['openai' => '', 'deepl' => '', 'gemini' => ''],
            'provider_model' => function_exists('fluentor_get_default_provider_models') ? fluentor_get_default_provider_models() : ['openai' => 'gpt-5-mini', 'deepl' => '', 'gemini' => 'gemini-2.5-flash'],
            'custom_system_prompt' => '',
            'no_translate_terms' => '',
            'glossary_entries' => '',
        ]);

        // First-run only: queue the setup wizard for a genuinely fresh install
        // (no existing settings yet). Re-activations and Free → Pro upgrades
        // already have stored settings, so they must NOT be redirected back
        // into a wizard the user has already completed. The durable
        // "setup completed" marker additionally suppresses the wizard when a
        // later Pro install re-seeds a wiped configuration after a Free → Pro
        // upgrade.
        if (!get_option(FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION, false)) {
            update_option('fluentor_show_setup_wizard', 1, false);
        }
    }
}

/**
 * Create all Fluentor-owned tables for this package.
 *
 * @return void
 */
function fluentor_create_tables()
{
    fluentor_create_fluentor_tables();
}

/**
 * Activate Fluentor.
 *
 * @return void
 */
function fluentor_activate_fluentor()
{
    // Coexistence guard: production Pro installs live at plugins/fluentor-pro/
    // while the WordPress.org free plugin lives at plugins/fluentor/, so both
    // CAN be active at once (under Model A the free build ships no Freemius
    // SDK, so the SDK's folder-switch auto-deactivation never fires). Both
    // builds share the same DB keys, so leaving both running duplicates menus,
    // tables, and hooks. Pro therefore deactivates the free plugin on
    // activation (the free build never deactivates anything).
    if (fluentor_freemius_active()) {
        fluentor_maybe_deactivate_free_plugin();
        // Belt-and-braces marker for the post-activation redirect (see
        // fluentor_maybe_redirect_to_freemius_activation()). The primary
        // trigger is WordPress's own plugins.php?activate=true landing page,
        // so this only matters if that landing page is never reached.
        set_transient('fluentor_freemius_activation_pending', 1, MINUTE_IN_SECONDS);
    }
    fluentor_maybe_migrate_legacy_storage();
    fluentor_create_fluentor_tables();
    flush_rewrite_rules();

    // Schedule the daily translation-jobs prune if not already scheduled.
    if (!wp_next_scheduled('fluentor_prune_translation_jobs_cron')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'fluentor_prune_translation_jobs_cron');
    }
}

/**
 * Deactivate Fluentor.
 *
 * Clears the scheduled translation-jobs prune cron event.
 *
 * @return void
 */
function fluentor_deactivate_fluentor()
{
    $timestamp = wp_next_scheduled('fluentor_prune_translation_jobs_cron');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'fluentor_prune_translation_jobs_cron');
    }
}

/**
 * Whether the separate Fluentor Pro plugin is installed on this site.
 *
 * Production Freemius Pro installs into the premium-slug folder
 * (plugins/fluentor-pro/). The SDK-free WordPress.org build consults this before
 * wiping shared configuration on uninstall, so deleting the free plugin after
 * switching to Pro never destroys the site's multilingual setup.
 *
 * @return bool
 */
function fluentor_pro_plugin_is_present()
{
    // Canonical production Pro main file.
    if (file_exists(WP_PLUGIN_DIR . '/fluentor-pro/fluentor.php')) {
        return true;
    }

    // Canonical active-plugin check (covers installs in that slug).
    if (function_exists('is_plugin_active') && is_plugin_active('fluentor-pro/fluentor.php')) {
        return true;
    }

    return false;
}

/**
 * Deactivate the WordPress.org free plugin.
 *
 * Only ever called by builds that carry the Freemius SDK (guarded via
 * fluentor_freemius_active() at the call sites). The point is to drop the
 * separate WordPress.org free plugin (plugins/fluentor/) when the paid build is
 * running from its own production folder (plugins/fluentor-pro/) — both share
 * the same DB keys, so leaving both active duplicates menus, tables, and hooks.
 *
 * @return bool True when the free plugin was active and has been deactivated.
 */
function fluentor_maybe_deactivate_free_plugin()
{
    if (!function_exists('is_plugin_active') || !function_exists('deactivate_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    // Never deactivate this plugin's own file. The Pro zip is also packaged with
    // the top-level `fluentor/` folder, and the raw Freemius free artifact
    // carries the SDK too — so a build running from plugins/fluentor/fluentor.php
    // must not treat itself as "the free plugin" and deactivate itself right
    // after activation (which left the plugin stuck deactivated with the
    // "Fluentor Pro is now the only active Fluentor plugin" notice). Only a
    // build running from a DIFFERENT folder (production Pro at fluentor-pro/)
    // should deactivate the free plugin at plugins/fluentor/.
    if (plugin_basename(FLUENTOR_PLUGIN_FILE) === 'fluentor/fluentor.php') {
        return false;
    }

    if (is_plugin_active('fluentor/fluentor.php')) {
        deactivate_plugins('fluentor/fluentor.php');
        // The deactivated plugin's code stays loaded for the rest of this
        // request, so its one-time "redirect to the setup wizard" helper could
        // still fire on this very page load — pointing at a wizard whose menu is
        // now gone (the plugin is inactive), which WordPress answers with a bare
        // "Sorry, you are not allowed to access this page." Clear the pending
        // flag so no stale wizard redirect survives the deactivation.
        delete_option('fluentor_show_setup_wizard');
        return true;
    }

    return false;
}

/**
 * Admin-init safety net (Pro only): if the free plugin ever ends up active
 * alongside Pro, keep Pro and drop the free plugin, with a one-time notice.
 *
 * @return void
 */
function fluentor_pro_enforce_single_build()
{
    if (!fluentor_freemius_active() || wp_doing_ajax()) {
        return;
    }

    if (fluentor_maybe_deactivate_free_plugin()) {
        set_transient('fluentor_free_plugin_auto_deactivated', 1, MINUTE_IN_SECONDS * 5);
    }
}
add_action('admin_init', 'fluentor_pro_enforce_single_build', 5);

/**
 * One-time admin notice explaining the automatic free-plugin deactivation.
 *
 * @return void
 */
function fluentor_pro_free_deactivated_admin_notice()
{
    if (!fluentor_freemius_active() || !current_user_can('manage_options') || !get_transient('fluentor_free_plugin_auto_deactivated')) {
        return;
    }

    delete_transient('fluentor_free_plugin_auto_deactivated');
    echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__('Fluentor Pro is now the only active Fluentor plugin. The WordPress.org free plugin was deactivated automatically because both plugins share the same settings and must not run at the same time.', 'fluentor') . '</p></div>';
}
add_action('admin_notices', 'fluentor_pro_free_deactivated_admin_notice');

/**
 * Post-activation redirect to the Freemius activation screen (Pro).
 *
 * The Freemius SDK already redirects to its activation page right after
 * activation, but only when its own short-lived activation marker survives to
 * the next page load — API reachability at the exact moment of activation,
 * bulk activation, or troubleshooting mode can suppress that, leaving the
 * admin on the Plugins screen with a "complete activation" nag.
 *
 * This companion redirect is deterministic: after a single-plugin activation
 * WordPress always lands on plugins.php?activate=true, so that landing page is
 * used as the primary, storage-free trigger. A short activation-pending
 * transient (set in fluentor_activate_fluentor()) is kept as a fallback for
 * activation flows that never reach that landing page. Both paths only act
 * while the SDK genuinely still needs activation, never on bulk activation,
 * and never on the SDK-free WordPress.org build (no SDK = nothing to
 * activate).
 *
 * @return void
 */
function fluentor_maybe_redirect_to_freemius_activation()
{
    if (wp_doing_ajax() || !is_admin() || !current_user_can('manage_options')) {
        return;
    }

    // The free build ships no SDK — there is no activation screen to lead to.
    if (!fluentor_freemius_active()) {
        return;
    }

    // Primary trigger: the single-plugin activation landing page
    // (plugins.php?activate=true). Bulk activation lands on
    // ?activate-multi=true and is never hijacked.
    $fluentor_is_activation_landing = !empty($_GET['activate']) && !isset($_GET['activate-multi']);

    // Fallback trigger: activation-pending marker set during activation.
    $fluentor_has_pending_marker = (bool) get_transient('fluentor_freemius_activation_pending');
    if ($fluentor_has_pending_marker) {
        // Only ever attempt the redirect once.
        delete_transient('fluentor_freemius_activation_pending');
    }

    if (!$fluentor_is_activation_landing && !$fluentor_has_pending_marker) {
        return;
    }

    // If the SDK no longer needs activation (already connected or opted out),
    // there is nothing to activate and no screen to send the user to.
    if (!fluentor_freemius_is_activation_mode()) {
        return;
    }

    // Already on the plugin's own admin page (the SDK renders the activation
    // screen there when activation is pending) — never bounce the user.
    $fluentor_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ($fluentor_page === fluentor_get_admin_parent_slug()) {
        return;
    }

    $fluentor_activation_url = fluentor_freemius_activation_url();
    if ($fluentor_activation_url === '') {
        return;
    }

    wp_safe_redirect($fluentor_activation_url);
    exit;
}
add_action('admin_init', 'fluentor_maybe_redirect_to_freemius_activation', 20);

/**
 * Clean up every Fluentor-owned option, table, meta key, and transient on
 * uninstall.
 *
 * Registered by includes/freemius-bridge.php. In Pro builds the Freemius SDK
 * fires its uninstall event during the plugin-delete flow (Freemius deployment
 * forbids shipping a plain uninstall.php, which would bypass that event); in
 * the SDK-free WordPress.org build the same cleanup is registered with core's
 * register_uninstall_hook().
 *
 * @return void
 */
function fluentor_uninstall_cleanup()
{
    global $wpdb;

    // Pro-aware wipe. In the SDK-free WordPress.org build (fluentor_freemius_active()
    // is false there) deleting the free plugin must NOT wipe the shared configuration
    // while Fluentor Pro is installed: the Free → Pro upgrade flow is "activate Pro,
    // then delete the free plugin", and both builds read the same options/tables/meta.
    // A genuine uninstall (no Pro present) still wipes everything. The Pro build
    // itself (SDK active) always wipes.
    if (!fluentor_freemius_active() && fluentor_pro_plugin_is_present()) {
        return;
    }

    // Every option Fluentor creates. Deleting these (especially the multilingual
    // settings and Polylang bridge state) is what stops previous configuration from
    // surviving an uninstall.
    //
    // NOTE: fluentor_setup_wizard_completed (FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION)
    // is deliberately NOT listed here — it is the durable marker that survives
    // uninstall so a later Pro install never forces the wizard again.
    $fluentor_options = [
        'fluentor_multilingual_settings',
        'fluentor_show_setup_wizard',
        'fluentor_db_version',
        'fluentor_last_translation_provider_error',
        'fluentor_hide_default_language_migrated',
        'fluentor_storage_schema_version',
        'fluentor_enable_persistent_debug_log',
        'fluentor_runtime_mode',
        'fluentor_polylang_migration_status',
        'fluentor_polylang_migration_backup',
        'fluentor_delete_data_on_uninstall',
        // Legacy (pre-rename) options. These were never written by the current code
        // but are still read by fluentor_maybe_migrate_legacy_storage() on every
        // plugin load, so a leftover value would resurrect the old multilingual
        // settings (languages + provider keys) on a fresh install. Delete them too.
        'etp_multilingual_settings',
        'etp_show_setup_wizard',
        'etp_last_translation_provider_error',
        'etp_hide_default_language_migrated',
    ];

    foreach ($fluentor_options as $fluentor_option_name) {
        delete_option($fluentor_option_name);
    }

    $fluentor_plugin_tables = [
        $wpdb->prefix . 'fluentor_history',
        $wpdb->prefix . 'fluentor_debug_log',
        $wpdb->prefix . 'fluentor_translation_jobs',
        $wpdb->prefix . 'fluentor_translation_backups',
        // Legacy table names that fluentor_maybe_rename_legacy_table() would
        // otherwise bring back on the next install.
        $wpdb->prefix . 'elementor_text_replacer_history',
        $wpdb->prefix . 'elementor_text_replacer_debug_log',
        $wpdb->prefix . 'elementor_text_replacer_translation_jobs',
        $wpdb->prefix . 'elementor_text_replacer_translation_backups',
    ];

    foreach ($fluentor_plugin_tables as $fluentor_table_name) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $fluentor_table_name)) {
            continue;
        }

        // Plugin-owned identifier validated against /^[A-Za-z0-9_]+$/; identifiers
        // cannot be passed through $wpdb->prepare() (WP < 6.2). One-time uninstall cleanup.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query("DROP TABLE IF EXISTS `{$fluentor_table_name}`");
    }

    // One-time uninstall cleanup of plugin meta keys. Iterating every post with
    // delete_post_meta() would be impractical, and no cache concerns apply on uninstall.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_backups'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_language'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_translation_group'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_source_signature'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_translation_source_post'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_translation_source_language'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_fluentor_translation_outdated'], ['%s']);
    $wpdb->delete($wpdb->termmeta, ['meta_key' => '_fluentor_language'], ['%s']);
    $wpdb->delete($wpdb->termmeta, ['meta_key' => '_fluentor_translation_group'], ['%s']);
    // Legacy meta keys that the one-time rename would otherwise re-import.
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_elementor_text_replacer_backups'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_etp_language'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_etp_translation_group'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_etp_source_signature'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_etp_translation_source_post'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_etp_translation_source_language'], ['%s']);
    $wpdb->delete($wpdb->postmeta, ['meta_key' => '_etp_translation_outdated'], ['%s']);
    $wpdb->delete($wpdb->termmeta, ['meta_key' => '_etp_language'], ['%s']);
    $wpdb->delete($wpdb->termmeta, ['meta_key' => '_etp_translation_group'], ['%s']);

    // Remove the per-user unsent Early Access feedback draft.
    $wpdb->delete($wpdb->usermeta, ['meta_key' => 'fluentor_feedback_draft'], ['%s']);

    // Remove plugin-owned transients: the AI translation cache (`fluentor_tr_*`),
    // per-user daily usage counters (`fluentor_tr_usage_*`), and the translation
    // file project caches (`fluentor_projects_*`, plus legacy `fl_projects_*`).
    $wpdb->query(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_fluentor_tr_%' OR option_name LIKE '_transient_timeout_fluentor_tr_%' OR option_name LIKE '_transient_fluentor_projects_%' OR option_name LIKE '_transient_timeout_fluentor_projects_%' OR option_name LIKE '_transient_fl_projects_%' OR option_name LIKE '_transient_timeout_fl_projects_%'"
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
}

// Register the uninstall cleanup through the SDK bridge: the SDK's uninstall
// event in Pro builds, core's register_uninstall_hook() in the SDK-free
// WordPress.org build (see includes/freemius-bridge.php).
fluentor_freemius_register_uninstall();

// Hooked in main plugin file: register_activation_hook(FLUENTOR_PLUGIN_FILE, 'fluentor_create_tables');

/**
 * Run one-time version-gated migrations on plugin load.
 */
function fluentor_run_db_migrations()
{
    fluentor_maybe_migrate_legacy_storage();

    if (!defined('FLUENTOR_MULTILINGUAL_OPTION')) {
        return;
    }

    $migrated_version = get_option('fluentor_db_version', '0');

    if (version_compare($migrated_version, '1.5.1', '<')) {
        // 1.5.1: enable share_slugs for existing installs where it was the old default (0).
        $raw = get_option(FLUENTOR_MULTILINGUAL_OPTION);
        if (is_array($raw) && array_key_exists('share_slugs', $raw) && $raw['share_slugs'] === 0) {
            $raw['share_slugs'] = 1;
            update_option(FLUENTOR_MULTILINGUAL_OPTION, $raw, false);
            if (function_exists('fluentor_reset_multilingual_settings_cache')) {
                fluentor_reset_multilingual_settings_cache();
            }
            flush_rewrite_rules();
        }
    }

    if (version_compare($migrated_version, '1.5.3', '<')) {
        // 1.5.3: encrypt stored AI provider API keys at rest. Existing plaintext
        // keys are migrated once; fluentor_get_translation_provider_config()
        // decrypts transparently, so legacy values keep working before this runs.
        $raw = get_option(FLUENTOR_MULTILINGUAL_OPTION);
        if (is_array($raw) && isset($raw['provider_keys']) && is_array($raw['provider_keys'])) {
            $changed = false;
            foreach ($raw['provider_keys'] as $provider_key => $stored_value) {
                if (!is_string($stored_value) || $stored_value === '' || fluentor_is_encrypted_secret($stored_value)) {
                    continue;
                }
                $raw['provider_keys'][$provider_key] = fluentor_encrypt_secret($stored_value);
                $changed = true;
            }
            if ($changed) {
                update_option(FLUENTOR_MULTILINGUAL_OPTION, $raw, false);
                if (function_exists('fluentor_reset_multilingual_settings_cache')) {
                    fluentor_reset_multilingual_settings_cache();
                }
            }
        }
    }

    if (version_compare($migrated_version, '1.6.0', '<')) {
        // 1.6.0: unwrap provider API keys that were accidentally stored
        // double-encrypted (an encrypted marker treated as plain text and
        // encrypted again, e.g. by an older save path). Such values decrypt to
        // another fluentor_v1:/fluentor_b64: marker, which was then sent to
        // providers verbatim and rejected. Unwrap every layer and re-encrypt
        // the real key exactly once.
        $raw = get_option(FLUENTOR_MULTILINGUAL_OPTION);
        if (is_array($raw) && isset($raw['provider_keys']) && is_array($raw['provider_keys'])) {
            $changed = false;
            foreach ($raw['provider_keys'] as $provider_key => $stored_value) {
                if (!is_string($stored_value) || $stored_value === '' || !fluentor_is_encrypted_secret($stored_value)) {
                    continue;
                }
                $decoded = fluentor_decrypt_secret($stored_value);
                $layers = 0;
                while ($decoded !== '' && fluentor_is_encrypted_secret($decoded) && $layers < 10) {
                    $decoded = fluentor_decrypt_secret($decoded);
                    $layers++;
                }
                if ($layers === 0) {
                    continue;
                }
                $raw['provider_keys'][$provider_key] = $decoded !== '' ? fluentor_encrypt_secret($decoded) : '';
                $changed = true;
            }
            if ($changed) {
                update_option(FLUENTOR_MULTILINGUAL_OPTION, $raw, false);
                if (function_exists('fluentor_reset_multilingual_settings_cache')) {
                    fluentor_reset_multilingual_settings_cache();
                }
            }
        }
    }

    if (version_compare($migrated_version, '1.6.1', '<')) {
        // 1.6.1: purge any legacy (pre-rename) etp_* option rows left behind by
        // older uninstalls. fluentor_maybe_migrate_legacy_storage() has already
        // copied their values into the fluentor_* options above, so these rows
        // are now dead weight — and if one survives an uninstall it would
        // resurrect the old multilingual settings (languages + provider keys) on
        // the next fresh install. Deleting them once here makes that impossible.
        delete_option('etp_multilingual_settings');
        delete_option('etp_show_setup_wizard');
        delete_option('etp_last_translation_provider_error');
        delete_option('etp_hide_default_language_migrated');
    }

    if (version_compare($migrated_version, '1.6.2', '<')) {
        // 1.6.2: seed the wizard with the site's own language. Installs created
        // before this release stored a hard-coded English default; if the config
        // is still the untouched English seed (a single English default) and the
        // site's WP language is something else (e.g. Bulgarian), swap it so the
        // setup wizard's first step starts with the site's language instead of
        // English. Configs that were customized (extra languages, changed
        // default) are left untouched; a stored provider API key does not block
        // the swap, it is preserved as-is.
        $raw = get_option(FLUENTOR_MULTILINGUAL_OPTION);
        if (is_array($raw)) {
            $pristine_english = isset($raw['default_language']) && $raw['default_language'] === 'en'
                && isset($raw['languages']) && is_array($raw['languages'])
                && count($raw['languages']) === 1
                && isset($raw['languages'][0]['code']) && $raw['languages'][0]['code'] === 'en'
                && isset($raw['languages'][0]['locale']) && $raw['languages'][0]['locale'] === 'en_US';
            $site_language = function_exists('fluentor_get_site_locale_language') ? fluentor_get_site_locale_language() : null;
            if ($pristine_english && $site_language && $site_language['code'] !== 'en') {
                $raw['languages'] = [
                    [
                        'code' => $site_language['code'],
                        'name' => $site_language['name'],
                        'locale' => $site_language['locale'],
                        'domain' => '',
                    ],
                ];
                $raw['default_language'] = $site_language['code'];
                update_option(FLUENTOR_MULTILINGUAL_OPTION, $raw, false);
                if (function_exists('fluentor_reset_multilingual_settings_cache')) {
                    fluentor_reset_multilingual_settings_cache();
                }
            }
        }
    }

    if (version_compare($migrated_version, '1.6.7', '<')) {
        // 1.6.7: repair language rows whose display name is just the bare code
        // (e.g. "bg" instead of "Bulgarian"), which happened when a language was
        // seeded from a locale that could not be mapped at the time. Fixing the
        // stored name corrects every display (list tables, selectors, settings).
        $raw = get_option(FLUENTOR_MULTILINGUAL_OPTION);
        if (is_array($raw) && isset($raw['languages']) && is_array($raw['languages'])) {
            $changed = false;
            foreach ($raw['languages'] as $index => $language) {
                if (!is_array($language)) {
                    continue;
                }

                $code = isset($language['code']) ? (string) $language['code'] : '';
                $name = isset($language['name']) ? trim((string) $language['name']) : '';
                if ($name !== '' && strcasecmp($name, $code) !== 0) {
                    continue;
                }

                $proper = function_exists('fluentor_get_language_display_name') ? fluentor_get_language_display_name($language) : '';
                if ($proper !== '' && $proper !== $name) {
                    $raw['languages'][$index]['name'] = $proper;
                    $changed = true;
                }
            }

            if ($changed) {
                update_option(FLUENTOR_MULTILINGUAL_OPTION, $raw, false);
                if (function_exists('fluentor_reset_multilingual_settings_cache')) {
                    fluentor_reset_multilingual_settings_cache();
                }
            }
        }
    }

    // Ensure the daily translation-jobs prune is scheduled on upgrades where the
    // plugin was already active before this cron was introduced.
    if (!wp_next_scheduled('fluentor_prune_translation_jobs_cron')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'fluentor_prune_translation_jobs_cron');
    }

    update_option('fluentor_db_version', FLUENTOR_VERSION);
}
add_action('plugins_loaded', 'fluentor_run_db_migrations', 5);

/**
 * Return whether a table exists.
 *
 * @param string $table_name Table name.
 * @return bool
 */
function fluentor_table_exists($table_name)
{
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time schema-existence helper for activation migration; a single scalar result, not cacheable.
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name;
}

/**
 * Rename a legacy table when the Fluentor-owned target table does not exist yet.
 *
 * @param string $legacy_table Legacy table name.
 * @param string $target_table Target table name.
 * @return void
 */
function fluentor_maybe_rename_legacy_table($legacy_table, $target_table)
{
    global $wpdb;

    if (
        !preg_match('/^[A-Za-z0-9_]+$/', $legacy_table)
        || !preg_match('/^[A-Za-z0-9_]+$/', $target_table)
        || fluentor_table_exists($target_table)
        || !fluentor_table_exists($legacy_table)
    ) {
        return;
    }

    // Plugin-owned table identifiers validated against /^[A-Za-z0-9_]+$/ above;
    // identifiers cannot be passed through $wpdb->prepare() (WP < 6.2).
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $wpdb->query("RENAME TABLE `{$legacy_table}` TO `{$target_table}`");
}

/**
 * Move a legacy option value into a Fluentor-owned option.
 *
 * @param string $legacy_option Legacy option name.
 * @param string $target_option Target option name.
 * @return void
 */
function fluentor_maybe_migrate_option($legacy_option, $target_option)
{
    if (get_option($target_option, null) !== null) {
        return;
    }

    $legacy_value = get_option($legacy_option, null);
    if ($legacy_value === null) {
        return;
    }

    add_option($target_option, $legacy_value, '', false);
}

/**
 * Move legacy shared storage into Fluentor-owned storage keys.
 *
 * @return void
 */
function fluentor_maybe_migrate_legacy_storage()
{
    global $wpdb;

    if (get_option('fluentor_storage_schema_version', '') === '1') {
        return;
    }

    fluentor_maybe_rename_legacy_table($wpdb->prefix . 'elementor_text_replacer_history', fluentor_get_history_table_name());
    fluentor_maybe_rename_legacy_table($wpdb->prefix . 'elementor_text_replacer_debug_log', fluentor_get_debug_log_table_name());
    fluentor_maybe_rename_legacy_table($wpdb->prefix . 'elementor_text_replacer_translation_jobs', fluentor_get_translation_jobs_table_name());
    fluentor_maybe_rename_legacy_table($wpdb->prefix . 'elementor_text_replacer_translation_backups', fluentor_get_translation_backups_table_name());

    // One-time bulk meta-key rename on core meta tables during migration. Iterating
    // every row with update_post_meta() would be impractical; all values are prepared.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
            fluentor_get_backup_meta_key(),
            '_elementor_text_replacer_backups'
        )
    );
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_language', '_etp_language'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_translation_group', '_etp_translation_group'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_source_signature', '_etp_source_signature'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_translation_source_post', '_etp_translation_source_post'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_translation_source_language', '_etp_translation_source_language'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_translation_outdated', '_etp_translation_outdated'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->termmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_language', '_etp_language'));
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->termmeta} SET meta_key = %s WHERE meta_key = %s", '_fluentor_translation_group', '_etp_translation_group'));
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

    fluentor_maybe_migrate_option('etp_multilingual_settings', 'fluentor_multilingual_settings');
    fluentor_maybe_migrate_option('etp_show_setup_wizard', 'fluentor_show_setup_wizard');
    fluentor_maybe_migrate_option('etp_last_translation_provider_error', 'fluentor_last_translation_provider_error');
    fluentor_maybe_migrate_option('etp_hide_default_language_migrated', 'fluentor_hide_default_language_migrated');

    // Consume the legacy source options now that their values have been copied,
    // so a later partial uninstall (one that leaves wp_options rows behind) can
    // never resurrect the old multilingual settings / languages / provider keys.
    delete_option('etp_multilingual_settings');
    delete_option('etp_show_setup_wizard');
    delete_option('etp_last_translation_provider_error');
    delete_option('etp_hide_default_language_migrated');

    update_option('fluentor_storage_schema_version', '1', false);
}
