<?php
/**
 * Which admin files an admin request loads (1.3.14, P7 D2).
 *
 * Until 1.3.13 every admin request, admin-ajax included, loaded all admin
 * screens: settings, meta boxes, audit, dashboard, CSV, .htaccess editor,
 * tour, media and the report button, about 1.2 MB of PHP. The heartbeat
 * (every 15-60 s on every open admin tab) and the content analysis (1.5 s
 * after every typing pause) carried all of it.
 *
 * An admin-ajax request now loads only the components its action needs:
 *   - an action of one of these components: that component;
 *   - an action of FREE code that is always loaded (content analysis, GSC,
 *     redirects, schema, ...) and the core heartbeat: none of them;
 *   - any other action (core, PRO, other plugins): all of them, as before.
 * Onboarding and settings always load: onboarding consumes its activation
 * redirect on any admin request, and the settings sanitize every option an
 * AJAX handler may save (register_setting on admin_init).
 *
 * Every other admin request loads everything, as before. On admin requests
 * the component classes are autoloaded as well, so code that calls one
 * (FREE or PRO) gets it on an AJAX request that skipped its file.
 *
 * @package TamRank
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Admin_Loader
{
    /**
     * Components and their files, in load order.
     */
    const COMPONENTS = array(
        'tour'       => array('includes/class-tamrank-tour.php'),
        'report'     => array('includes/report-problem.php'),
        'meta_boxes' => array('admin/meta-boxes.php', 'admin/class-tamrank-taxonomy-meta.php'),
        'csv'        => array('admin/class-tamrank-meta-csv-ui.php'),
        'htaccess'   => array('admin/class-tamrank-server-rules-editor.php'),
        'audit'      => array('admin/audit-page.php'),
        'media'      => array('admin/media-library-integration.php'),
        'dashboard'  => array('admin/dashboard.php'),
    );

    /**
     * AJAX actions registered by a component (tests/admin-loader-1314-harness.php
     * checks this list against the add_action calls in the files).
     */
    const AJAX_OWNER = array(
        'tam_rank_tour_done'                 => 'tour',
        'tam_rank_tour_reset'                => 'tour',
        'tam_rank_calculate_score'           => 'meta_boxes',
        'tam_rank_slug_notice'               => 'meta_boxes',
        'tamrank_get_schema_velden'          => 'meta_boxes',
        'tamrank_save_schema_template'       => 'meta_boxes',
        'tamrank_schema_editorstaat'         => 'meta_boxes',
        'tamrank_csv_discard'                => 'csv',
        'tamrank_csv_plan'                   => 'csv',
        'tamrank_csv_rollback'               => 'csv',
        'tamrank_csv_run'                    => 'csv',
        'tamrank_htaccess_client_verify'     => 'htaccess',
        'tamrank_htaccess_restore'           => 'htaccess',
        'tamrank_htaccess_save'              => 'htaccess',
        'tam_rank_bulk_audit'                => 'audit',
        'tam_rank_export_audit_results'      => 'audit',
        'tam_rank_reset_audit_data'          => 'audit',
        'tam_rank_reset_scan_lock'           => 'audit',
        'tam_rank_run_stats_scan'            => 'audit',
        'tam_rank_save_audit_exclusions'     => 'audit',
        'tam_rank_search_posts_for_exclusion' => 'audit',
        'tam_rank_add_manual_task'           => 'dashboard',
        'tam_rank_toggle_quick_win'          => 'dashboard',
        'tamrank_gsc_dismiss_connect'        => 'dashboard',
    );

    /**
     * AJAX actions that need none of the components: the core heartbeat and
     * the actions of FREE files that load on every admin request.
     */
    const AJAX_NONE = array(
        'heartbeat',
        'tamrank_analyze_content', 'tamrank_content_howto_dismiss', 'tamrank_content_save_alt',
        'tamrank_get_total_score',
        'tam_rank_mark_404_seen',
        'tamrank_create_bulk_delete_redirects', 'tamrank_create_delete_redirect', 'tamrank_dismiss_delete_redirect',
        'tam_rank_accept_suggestion', 'tam_rank_dismiss_suggestion', 'tam_rank_generate_suggestions', 'tam_rank_get_suggestions', 'tam_rank_run_learning',
        'tam_rank_request_indexing',
        'tam_rank_link_graph_ignore', 'tam_rank_link_graph_scan',
        'tam_rank_scan_outdated',
        'tamrank_gsc_disconnect', 'tamrank_gsc_dismiss_next_step', 'tamrank_gsc_fetch_data', 'tamrank_gsc_select_property',
        'tamrank_alt_bulk_preview', 'tamrank_alt_bulk_run', 'tamrank_alt_bulk_undo', 'tamrank_alt_settings_save',
        'tamrank_generate_webp_batch',
        'tam_rank_clear_404_log', 'tam_rank_create_redirect', 'tam_rank_delete_redirect', 'tam_rank_export_redirects', 'tam_rank_ignore_404_urls', 'tam_rank_import_redirects', 'tam_rank_toggle_redirect', 'tam_rank_update_redirect',
        'tamrank_inhoud_controleer', 'tamrank_inhoud_opnieuw',
        'tamrank_delete_schema_template_ajax', 'tamrank_preview_localbusiness_schema', 'tamrank_save_global_schema_ajax', 'tamrank_save_schema_template_ajax', 'tamrank_schema_typepoort_overnemen', 'tamrank_validate_jsonld',
        'tamrank_preview_schema',
        'tamrank_accepteer_schema', 'tamrank_detecteer_schema', 'tamrank_reset_schema_keuze', 'tamrank_sla_handmatig_schema_op', 'tamrank_sla_schema_bron_op', 'tamrank_sla_schema_template_op',
        'tam_rank_signal_dismiss',
        'tam_rank_regenerate_sitemap',
        'tam_rank_toggle_sitemap_type',
        'tamrank_dismiss_coex_migrate_first', 'tamrank_dismiss_coex_still_active', 'tamrank_dismiss_migration_banner', 'tamrank_onboarding_complete', 'tamrank_onboarding_detect', 'tamrank_onboarding_migrate', 'tamrank_onboarding_rollback', 'tamrank_onboarding_scan', 'tamrank_onboarding_set_language', 'tamrank_onboarding_settings_preview', 'tamrank_onboarding_skip',
    );

    /**
     * Classes of the components, for the autoloader.
     */
    const CLASSES = array(
        'TamRank_Tour'                      => 'includes/class-tamrank-tour.php',
        'TamRank_Meta_Boxes'                => 'admin/meta-boxes.php',
        'TamRank_Taxonomy_Meta'             => 'admin/class-tamrank-taxonomy-meta.php',
        'TamRank_Meta_CSV_UI'               => 'admin/class-tamrank-meta-csv-ui.php',
        'TamRank_Htaccess_Editor'           => 'admin/class-tamrank-server-rules-editor.php',
        'TamRank_Audit_Page'                => 'admin/audit-page.php',
        'TamRank_Media_Library_Integration' => 'admin/media-library-integration.php',
        'TamRank_Dashboard'                 => 'admin/dashboard.php',
    );

    /**
     * Components loaded on this request.
     *
     * @var array<string,bool>
     */
    private static $loaded = array();

    /**
     * The components this admin request needs.
     *
     * @return string[]
     */
    public static function components_for_request()
    {
        $all = array_keys(self::COMPONENTS);
        if (!wp_doing_ajax() || (defined('TAMRANK_ADMIN_LOAD_ALL') && TAMRANK_ADMIN_LOAD_ALL)) {
            return $all;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which files to load; every handler checks its own nonce.
        $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        if (isset(self::AJAX_OWNER[$action])) {
            return array(self::AJAX_OWNER[$action]);
        }
        if (in_array($action, self::AJAX_NONE, true)) {
            return array();
        }
        return $all;
    }

    /**
     * Require the files of the components this request needs and register
     * the autoloader for the rest.
     *
     * @return string[] Loaded components.
     */
    public static function load()
    {
        spl_autoload_register(array(__CLASS__, 'autoload'));
        $components = self::components_for_request();
        foreach ($components as $component) {
            self::load_component($component);
        }
        return $components;
    }

    /**
     * Whether a component's files are loaded on this request.
     *
     * @param string $component Component key.
     * @return bool
     */
    public static function is_loaded($component)
    {
        return !empty(self::$loaded[$component]);
    }

    /**
     * Require one component's files.
     *
     * @param string $component Component key.
     */
    private static function load_component($component)
    {
        if (!isset(self::COMPONENTS[$component]) || !empty(self::$loaded[$component])) {
            return;
        }
        self::$loaded[$component] = true;
        foreach (self::COMPONENTS[$component] as $file) {
            require_once TAM_RANK_PLUGIN_PATH . $file;
        }
    }

    /**
     * Autoload a component class that this request skipped.
     *
     * @param string $class Class name.
     */
    public static function autoload($class)
    {
        if (isset(self::CLASSES[$class])) {
            require_once TAM_RANK_PLUGIN_PATH . self::CLASSES[$class];
        }
    }
}
