<?php
/**
 * The plugin's own WP-Cron hooks, in one place (1.3.14).
 *
 * Deactivation and uninstall both clear every hook listed here, so no event
 * of the plugin stays behind in the cron array. A new cron hook belongs in
 * HOOKS; tests/cron-hooks-1314-harness.php fails on one that is missing.
 *
 * Loaded by tam-rank.php and by uninstall.php (the plugin itself is not
 * loaded during uninstall), so it depends on nothing but WordPress.
 *
 * @package TamRank
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TamRank_Cron')) {

    class TamRank_Cron
    {
        /** Recurring schedule of the score recalculation (one run a minute). */
        const SCHEDULE_RECALC = 'tamrank_recalc';

        /** Recurring schedule of the content-check sweep (one run per 5 minutes). */
        const SCHEDULE_SWEEP = 'tamrank_sweep';

        /**
         * Every cron hook FREE schedules. Single events with post-ID args are
         * included: wp_unschedule_hook() removes every instance, whatever its args.
         *
         * @var string[]
         */
        const HOOKS = array(
            'tamrank_weekly_learning',            // recurring weekly  (class-redirect-suggestions.php)
            'tamrank_daily_cleanup',              // recurring daily   (class-redirect-suggestions.php)
            'tamrank_link_graph_scan',            // recurring weekly  (class-tamrank-link-graph.php)
            'tamrank_signals_scan',               // recurring daily   (class-tamrank-signal-registry.php)
            'tamrank_signals_relabel',            // single-event      (class-tamrank-signal-registry.php)
            'tamrank_score_recalc',               // recurring while a recalculation runs (class-tamrank-score-service.php)
            'tamrank_proef_veeg',                 // recurring sweep   (class-inhoud-uitkomst.php)
            'tamrank_proef_bericht',              // single-event WITH post-ID arg (class-inhoud-uitkomst.php)
            'tamrank_run_schema_upgrade',         // single-event      (class-schema-manager.php)
            'tamrank_request_indexing',           // single-event WITH post-ID arg (class-tamrank-indexing.php)
            'tamrank_indexnow_submit',            // single-event WITH post-ID arg (class-tamrank-indexnow.php)
            'tamrank_refresh_post_score',         // single-event WITH post-ID arg (class-tamrank-score-service.php)
            'tamrank_score_refresh_queue',        // single-event      (class-tamrank-score-service.php)
            'tamrank_email_optin_register',       // single-event      (class-tamrank-onboarding.php)
            'tamrank_rendered_source_cleanup',    // single-event      (class-tamrank-rendered-source-store.php)
            'tamrank_scan_external_faqpage',      // single-event WITH post-ID arg (helpers.php)
            'tamrank_scan_external_schema_types', // single-event WITH post-ID arg (helpers.php)
            'tamrank_product_list_scan',          // recurring weekly  (class-schema-product-list.php)
        );

        /**
         * Remove every event of every hook in HOOKS.
         *
         * @return void
         */
        public static function clear_all()
        {
            foreach (self::HOOKS as $hook) {
                wp_unschedule_hook($hook);
            }
        }

        /**
         * Filter: the plugin's recurring schedules.
         *
         * @param array $schedules Registered schedules.
         * @return array
         */
        public static function schedules($schedules)
        {
            if (!is_array($schedules)) {
                $schedules = array();
            }
            $schedules[self::SCHEDULE_RECALC] = array(
                'interval' => MINUTE_IN_SECONDS,
                'display'  => 'TamRank score recalculation',
            );
            $schedules[self::SCHEDULE_SWEEP] = array(
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display'  => 'TamRank content check',
            );
            return $schedules;
        }

        /**
         * Make sure a recurring hook has its event; plans it at $first when absent.
         * One read of the cached cron array when it is there.
         *
         * @param string $hook     Hook.
         * @param string $schedule One of the SCHEDULE_* constants.
         * @param int    $first    Timestamp of the first run.
         * @return void
         */
        public static function ensure_recurring($hook, $schedule, $first)
        {
            if (!wp_next_scheduled($hook)) {
                wp_schedule_event((int) $first, $schedule, $hook);
            }
        }
    }

    if (function_exists('add_filter')) {
        add_filter('cron_schedules', array('TamRank_Cron', 'schedules'));
    }
}
