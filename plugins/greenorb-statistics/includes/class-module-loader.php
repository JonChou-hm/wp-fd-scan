<?php
/**
 * GreenOrbStatistics_Module_Loader
 *
 * Each module is a self-contained folder under /modules/ with a module.php
 * that defines a class implementing the GreenOrbStatistics_Module interface below.
 *
 * The loader calls activate(), deactivate(), and init() on every registered
 * module without needing to know what any module does internally.
 *
 * TO ADD A NEW MODULE:
 *   1. Create /modules/your-module/module.php
 *   2. Define class GreenOrbStatistics_YourModule_Module extending GreenOrbStatistics_Module
 *   3. require_once the file in greenorb-statistics.php
 *   4. Add GreenOrbStatistics_YourModule_Module::class to the $modules array below
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ── Module interface ────────────────────────────────────────────────────────
// Every module class must implement these three static methods.

interface GreenOrbStatistics_Module {
    /** Called once on plugin activation. Register cron, create terms, etc. */
    public static function activate(): void;

    /** Called once on plugin deactivation. Clear cron hooks, etc. */
    public static function deactivate(): void;

    /** Called on every WordPress request via the 'init' action. Hook in here. */
    public static function init(): void;
}

// ── Loader ──────────────────────────────────────────────────────────────────

class GreenOrbStatistics_Module_Loader {

    /**
     * All registered module class names.
     * Add new modules to this array.
     */
    private static array $modules = array(
        'GreenOrbStatistics_PageViews_Module',
        'GreenOrbStatistics_PopularPosts_Module',
        'GreenOrbStatistics_Referrers_Module',
        'GreenOrbStatistics_Devices_Module',
        // Bot Filtering report — read-only evidence page (core, always on)
        'GreenOrbStatistics_BotFiltering_Module',
        'GreenOrbStatistics_Reports_Module',
        'GreenOrbStatistics_Geography_Module',
        'GreenOrbStatistics_Authors_Module',
        'GreenOrbStatistics_EmailReports_Module',
        'GreenOrbStatistics_Dashboard_Module',
        'GreenOrbStatistics_Events_Module',
        // Media engagement report — plays & downloads
        'GreenOrbStatistics_Media_Report_Module',
        // Goals & conversions tracking (DB version 6+)
        'GreenOrbStatistics_Goals_Module',
        // Traffic spike alert notifications
        'GreenOrbStatistics_Spike_Module',
        // 404 error tracking — Broken Pages report
        'GreenOrbStatistics_BrokenPages_Module',
        // Core Web Vitals — LCP, CLS, TTFB, INP
        'GreenOrbStatistics_WebVitals_Module',
        // Admin bar live stats widget
        'GreenOrbStatistics_AdminBar_Module',
        // SPA / pushState client-side navigation tracking (opt-in)
        'GreenOrbStatistics_SPA_Tracking_Module',
        // WooCommerce funnel, attribution & revenue analytics
        'GreenOrbStatistics_WooCommerce_Module',
        // Form-submission tracking (CF7, WPForms, Gravity, Elementor, Divi)
        'GreenOrbStatistics_FormTracking_Module',
        // First-run setup wizard (core, always on — not user-toggleable)
        'GreenOrbStatistics_Onboarding_Module',
        // AI Abilities (WP 7.0 Abilities API / MCP) — dormant before WP 7.0
        'GreenOrbStatistics_AI_Abilities_Module',
        // AI Assistant — in-dashboard "Ask AI" + weekly summary; needs the WP 7.0 AI client
        'GreenOrbStatistics_AI_Assistant_Module',
        // Leave chosen countries out of the statistics (Pro)
        'GreenOrbStatistics_Country_Exclusion_Module',
        // Flag or exclude visits from cloud/hosting networks (free)
        'GreenOrbStatistics_DataCentre_Module',
    );

    /**
     * Optional feature modules that can be switched off in Settings. Core modules
     * (tracking, the main menu, reports, referrers, devices, geography, events,
     * dashboard, and the auto-gated WooCommerce module) are always loaded and are
     * not listed here.
     *
     * @return array<string,string> class name => human label
     */
    public static function optional_modules(): array {
        // Filtered by class_exists() so a module that isn't installed in this build
        // is never offered as a toggle. Without it the list yields checkboxes for
        // modules whose code is absent — tickable, saveable, and inert — and worse,
        // saving Settings writes every absent module into the disabled list, so it
        // would still be switched off if it were ever installed.
        return array_filter( array(
            'GreenOrbStatistics_Goals_Module'        => 'Goals & Conversions',
            'GreenOrbStatistics_WebVitals_Module'    => 'Core Web Vitals',
            'GreenOrbStatistics_BrokenPages_Module'  => 'Broken Pages (404 tracking)',
            'GreenOrbStatistics_EmailReports_Module' => 'Email Reports',
            'GreenOrbStatistics_Authors_Module'      => 'Author Analytics',
            'GreenOrbStatistics_Media_Report_Module' => 'Media Plays & Downloads',
            'GreenOrbStatistics_Spike_Module'        => 'Traffic Spike Alerts',
            'GreenOrbStatistics_AdminBar_Module'     => 'Admin Bar Widget',
            'GreenOrbStatistics_SPA_Tracking_Module' => 'SPA / pushState Tracking',
            'GreenOrbStatistics_FormTracking_Module' => 'Form Submission Tracking',
        ), static function ( string $class ): bool {
            return class_exists( $class );
        }, ARRAY_FILTER_USE_KEY );
    }

    /**
     * Class names of optional modules the admin has switched off.
     *
     * @return string[]
     */
    public static function disabled_modules(): array {
        $opt = get_option( 'greenorb_statistics_disabled_modules', array() );
        return is_array( $opt )
            ? array_values( array_intersect( $opt, array_keys( self::optional_modules() ) ) )
            : array();
    }

    /**
     * True when WooCommerce analytics can actually be shown.
     *
     * Both halves matter. class_exists( 'WooCommerce' ) alone only says the store
     * is active — it says nothing about whether THIS build ships the module that
     * collects the orders and renders the reports. Gating on the store alone put a
     * WooCommerce card on the Overview, a revenue card in the dashboard widget and
     * a link in the admin bar of every free install running a shop, each pointing
     * at a page that does not exist in that build.
     */
    public static function woo_analytics_available(): bool {
        return class_exists( 'WooCommerce' )
            && class_exists( 'GreenOrbStatistics_WooCommerce_Module' );
    }

    /**
     * True when the given module is actually available to run: its code is part of
     * this build AND the owner hasn't switched it off.
     *
     * The class_exists() half is not redundant. Without it this answers "not in the
     * disabled list", which is trivially true for a module that was never installed
     * — so callers used it to decide whether to show a feature's panel or link, and
     * happily advertised features whose code is absent.
     */
    public static function is_enabled( string $class ): bool {
        return class_exists( $class )
            && ! in_array( $class, self::disabled_modules(), true );
    }


    /**
     * Maps each optional-feature admin page slug to its backing module and label.
     * Read by the in-app nav, so a feature the site owner has switched off drops
     * out of the menu, and by the admin_page_access_denied handler, so its page
     * explains itself instead of returning WordPress's bare 403. Describing a
     * feature here never loads its code.
     *
     * @return array<string,array{module:string,label:string,tier:string}>
     */
    public static function feature_pages(): array {
        return array(
            // Free, user-toggleable.
            'greenorb-broken-pages'    => array( 'module' => 'GreenOrbStatistics_BrokenPages_Module',  'label' => 'Broken Pages',             'tier' => 'free' ),
            'greenorb-authors'         => array( 'module' => 'GreenOrbStatistics_Authors_Module',      'label' => 'Author Analytics',         'tier' => 'free' ),
            'greenorb-email-reports'   => array( 'module' => 'GreenOrbStatistics_EmailReports_Module', 'label' => 'Email Reports',            'tier' => 'free' ),

        );
    }

    /**
     * Persist the disabled-module list, running deactivate() on newly-disabled
     * modules and activate() on newly-re-enabled ones so their cron events are
     * cleaned up / set up. Non-optional entries are ignored.
     *
     * @param string[] $disabled Class names to disable.
     */
    public static function set_disabled_modules( array $disabled ): void {
        $optional = array_keys( self::optional_modules() );
        $new      = array_values( array_intersect( $disabled, $optional ) );
        $old      = self::disabled_modules();

        foreach ( array_diff( $new, $old ) as $module ) { // newly disabled
            if ( class_exists( $module ) ) {
                try { $module::deactivate(); } catch ( \Throwable $e ) { self::note_failure( 'deactivate', $module, $e ); }
            }
        }
        foreach ( array_diff( $old, $new ) as $module ) { // newly re-enabled
            if ( class_exists( $module ) ) {
                try { $module::activate(); } catch ( \Throwable $e ) { self::note_failure( 'activate', $module, $e ); }
            }
        }
        update_option( 'greenorb_statistics_disabled_modules', $new, false );
    }

    /**
     * Activates every module whose code is installed, which is deliberately a
     * wider set than init_all() boots. Activation is the only place cron events
     * get scheduled — activate() runs once, on plugin activation — so a module
     * skipped here would never get its events even if it started loading later.
     * Modules that aren't part of this build are skipped by class_exists().
     */
    public static function activate_all(): void {
        $disabled = self::disabled_modules();
        foreach ( self::$modules as $module ) {
            if ( ! class_exists( $module ) || in_array( $module, $disabled, true ) ) {
                continue;
            }
            try {
                $module::activate();
            } catch ( \Throwable $e ) {
                self::note_failure( 'activate', $module, $e );
            }
        }
    }

    /**
     * Put back any scheduled event that has gone missing.
     *
     * activate() is the only place these events are scheduled, so one that is
     * lost (another plugin clearing the cron list, a database restore, a failed
     * save of the cron option) used to stay lost until the plugin was switched
     * off and on again. Each activate() listed here only schedules what is not
     * already scheduled, so calling it again is safe. Onboarding is left out on
     * purpose: its activate() arms the setup-wizard redirect.
     *
     * Runs on admin_init. wp_next_scheduled() reads the autoloaded cron option,
     * so the healthy path costs no query.
     */
    public static function reschedule_missing(): void {
        $owners = array(
            'greenorb_statistics_daily_summary'       => 'GreenOrbStatistics_PageViews_Module',
            'greenorb_statistics_prune_visits'        => 'GreenOrbStatistics_PageViews_Module',
            'greenorb_statistics_email_report_check'  => 'GreenOrbStatistics_EmailReports_Module',
            'greenorb_statistics_spike_check'         => 'GreenOrbStatistics_Spike_Module',
            'greenorb_statistics_woo_abandoned_check' => 'GreenOrbStatistics_WooCommerce_Module',
            // Opt-in: its activate() schedules only when the owner has switched
            // the weekly location-database refresh on.
            'greenorb_statistics_geo_update'          => 'GreenOrbStatistics_Geography_Module',
        );
        $disabled = self::disabled_modules();
        $done     = array();
        foreach ( $owners as $hook => $module ) {
            if ( isset( $done[ $module ] ) || wp_next_scheduled( $hook ) ) {
                continue;
            }
            if ( ! class_exists( $module ) || in_array( $module, $disabled, true ) ) {
                continue;
            }
            $done[ $module ] = true;
            try {
                $module::activate();
            } catch ( \Throwable $e ) {
                self::note_failure( 'reschedule', $module, $e );
            }
        }
    }

    public static function deactivate_all(): void {
        foreach ( self::$modules as $module ) {
            if ( ! class_exists( $module ) ) {
                continue;
            }
            try {
                $module::deactivate();
            } catch ( \Throwable $e ) {
                self::note_failure( 'deactivate', $module, $e );
            }
        }
    }

    public static function init_all(): void {
        $disabled = self::disabled_modules();
        foreach ( self::$modules as $module ) {
            if ( ! class_exists( $module )
                || in_array( $module, $disabled, true )
            ) {
                continue;
            }
            try {
                $module::init();
            } catch ( \Throwable $e ) {
                // One module failing to initialise must not take down the rest of
                // the plugin — or the whole site. Log it and carry on to the next.
                self::note_failure( 'init', $module, $e );
            }
        }
    }

    /**
     * Record a module lifecycle failure to the admin-visible error log without
     * interrupting the loop. Falls back to error_log() if the store isn't loaded.
     */
    private static function note_failure( string $phase, string $module, \Throwable $e ): void {
        $message = $module . '::' . $phase . '() failed — ' . $e->getMessage()
            . ' @ ' . $e->getFile() . ':' . $e->getLine();
        if ( class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
            GreenOrbStatistics_Error_Store::log( 'module_' . $phase, $message );
        } else {
            error_log( 'GreenOrb Statistics [module_' . $phase . ']: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }
}
