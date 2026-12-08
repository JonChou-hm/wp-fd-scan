<?php
/**
 * GreenOrbStatistics — Geography Module
 *
 * Provides visitor country tracking using the MaxMind GeoLite2 database.
 *
 * Features:
 *   - Settings page to enter MaxMind licence key and download the database
 *   - Weekly WP-Cron job to keep the database up to date automatically
 *   - Country breakdown report: sortable table, bar chart, CSV export
 *   - Flag emoji support for country codes
 *   - Graceful fallback — if the database isn't set up, visits are still
 *     tracked normally, just without country data
 *
 * SETUP REQUIRED:
 *   1. Create a free MaxMind account at https://www.maxmind.com/en/geolite2/signup
 *   2. Generate a licence key in your MaxMind account portal
 *   3. Enter the key in GreenOrb Statistics → Geography → Settings
 *   4. Click "Download Database Now"
 *   The database will then update automatically each week.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Geography_Module implements GreenOrbStatistics_Module {

    /**
     * Opt-in switch for the weekly geo-database refresh. OFF by default.
     *
     * WordPress.org guideline 7/9: activation must not start contacting third
     * parties on its own. Downloading a geo database is always an explicit act
     * by the site owner — either they tick this box, run the setup wizard's
     * geography step, or press the download button on the Geography screen.
     * Until then no request leaves the site and geo lookups simply return
     * nothing.
     */
    const OPTION_AUTO_UPDATE = 'greenorb_statistics_geo_auto_update';

    public static function is_auto_update_enabled(): bool {
        return (bool) get_option( self::OPTION_AUTO_UPDATE, false );
    }

    /**
     * Schedule (or clear) the weekly refresh according to the opt-in.
     *
     * Safe to call on activation and whenever the setting is saved.
     */
    public static function sync_auto_update_schedule(): void {
        if ( ! self::is_auto_update_enabled() ) {
            wp_clear_scheduled_hook( 'greenorb_statistics_geo_update' );
            return;
        }
        if ( ! wp_next_scheduled( 'greenorb_statistics_geo_update' ) ) {
            // Recurring weekly run at 03:00 site time tomorrow, so it fires
            // within 24 hours regardless of the day of the week. ('next monday'
            // could be up to 7 days away if enabled on a Monday.)
            wp_schedule_event( strtotime( 'tomorrow 03:00:00' ), 'weekly', 'greenorb_statistics_geo_update' );
        }
    }

    public static function activate(): void {
        // Nothing is scheduled unless the owner has already opted in (which can
        // only be true on a re-activation). A fresh install contacts nobody.
        self::sync_auto_update_schedule();
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook( 'greenorb_statistics_geo_update' );
    }

    public static function init(): void {
        add_action( 'admin_menu',          array( __CLASS__, 'register_menu' ), 25 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'greenorb_statistics_geo_update',        array( __CLASS__, 'run_auto_update' ) );
        add_action( 'greenorb_statistics_geo_backfill_run',  array( __CLASS__, 'run_backfill_cron' ) );
        add_action( 'admin_post_greenorb_statistics_download_geo_db',   array( __CLASS__, 'handle_download' ) );
        add_action( 'admin_post_greenorb_statistics_download_dbip_db',  array( __CLASS__, 'handle_download_dbip' ) );
        add_action( 'admin_post_greenorb_statistics_upload_geo_db',     array( __CLASS__, 'handle_upload' ) );
        add_action( 'admin_post_greenorb_statistics_save_geo_settings', array( __CLASS__, 'handle_save_settings' ) );
        add_action( 'admin_post_greenorb_statistics_run_geo_backfill',  array( __CLASS__, 'handle_backfill' ) );
        add_action( 'admin_post_greenorb_statistics_clear_city_data',   array( __CLASS__, 'handle_clear_city_data' ) );
        add_action( 'wp_ajax_greenorb_statistics_test_geo',             array( __CLASS__, 'ajax_test_geo' ) );
    }

    public static function enqueue_assets(): void {
        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'greenorb-geography' ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        self::enqueue_jqvmap();
    }

    public static function register_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Geography',
            '🌍 Geography',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-geography',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render' ), 'geography:report' )
        );
    }


    // ── Cron: auto-update database ────────────────────────────────────────────

    public static function run_auto_update(): void {
        // Defence in depth: even if a stale event survives (e.g. scheduled by an
        // older version), an un-opted-in site downloads nothing.
        if ( ! self::is_auto_update_enabled() ) {
            wp_clear_scheduled_hook( 'greenorb_statistics_geo_update' );
            return;
        }

        $source = get_option( 'greenorb_statistics_geo_source', 'auto' );

        // ── MaxMind auto-refresh ─────────────────────────────────────────────
        // MaxMind publishes updates on the first Tuesday of each month and now
        // requires a licence key (no redistribution permitted), so we only
        // auto-refresh it when the user has configured a key. Skip if the database
        // is less than 5 days old. Key-less sites rely on DB-IP Lite (below).
        if ( in_array( $source, array( 'auto', 'maxmind' ), true ) ) {
            $key = get_option( 'greenorb_statistics_maxmind_key', '' );
            if ( ! empty( $key ) ) {
                $age = GreenOrbStatistics_Geo_Detector::db_age_days();
                if ( $age === null || $age >= 5 ) {
                    GreenOrbStatistics_Geo_Detector::download_database( $key );
                }
            }
        }

        // ── DB-IP Lite auto-refresh ──────────────────────────────────────────
        // DB-IP publishes a new edition on the 1st of each month.
        // Skip if the database is less than 28 days old.
        if ( in_array( $source, array( 'auto', 'dbip' ), true ) ) {
            $dbip_age = GreenOrbStatistics_Geo_Detector::dbip_db_age_days();
            if ( $dbip_age === null || $dbip_age >= 28 ) {
                GreenOrbStatistics_Geo_Detector::download_dbip_database();
            }
        }
    }


    // ── Backfill: cron + manual trigger ──────────────────────────────────────

    /**
     * Schedule (or reschedule) the backfill cron job.
     * Safe to call multiple times — won't double-schedule.
     */
    private static function schedule_backfill(): void {
        if ( ! wp_next_scheduled( 'greenorb_statistics_geo_backfill_run' ) ) {
            // 30-second delay lets the download redirect complete before work starts
            wp_schedule_single_event( time() + 30, 'greenorb_statistics_geo_backfill_run' );
        }
        update_option( 'greenorb_statistics_geo_backfill_status', 'scheduled' );
    }

    /**
     * Cron callback — runs one batch of the geo backfill, then reschedules
     * itself if there is still work remaining.
     *
     * Batch size: 500 visitor hashes → at most ~1,000 DB queries.
     * On typical shared hosting this completes in well under 10 seconds.
     * When more work remains the next batch fires 60 seconds later,
     * spreading the load across multiple cron ticks.
     */
    public static function run_backfill_cron(): void {
        $updated = GreenOrbStatistics_Database::run_geo_backfill( 500 );

        // Accumulate total rows updated across all batches
        $prev_total = (int) get_option( 'greenorb_statistics_geo_backfill_total', 0 );
        update_option( 'greenorb_statistics_geo_backfill_total', $prev_total + $updated );
        update_option( 'greenorb_statistics_geo_backfill_last_run', current_time( 'mysql' ) );

        // If this batch did work, check if more remains and self-reschedule
        if ( $updated > 0 ) {
            $still_backfillable = GreenOrbStatistics_Database::count_backfillable_visits();
            if ( $still_backfillable > 0 ) {
                wp_schedule_single_event( time() + 60, 'greenorb_statistics_geo_backfill_run' );
                update_option( 'greenorb_statistics_geo_backfill_status', 'running' );
                return;
            }
        }

        // No more work — mark complete
        update_option( 'greenorb_statistics_geo_backfill_status', 'complete' );
    }

    /**
     * Admin POST handler — manually trigger (or restart) the geo backfill.
     */
    public static function handle_backfill(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_run_geo_backfill' );

        // Clear any previous run totals so the counter reflects this new pass
        update_option( 'greenorb_statistics_geo_backfill_total', 0 );

        self::schedule_backfill();

        wp_safe_redirect( add_query_arg(
            array( 'page' => 'greenorb-settings', 'geo_backfill_scheduled' => '1' ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }


    // ── AJAX handlers ────────────────────────────────────────────────────────

    public static function ajax_test_geo(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_send_json_error( 'Unauthorised', 403 );
        }
        check_ajax_referer( 'greenorb_statistics_test_geo' );

        $detected_ip  = GreenOrbStatistics_Bot_Detector::get_ip();
        $remote_addr  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $cf_ip        = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : null;
        $xff          = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : null;
        $cf_country   = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) : null;
        $sec_ch_ua    = isset( $_SERVER['HTTP_SEC_CH_UA'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_CH_UA'] ) ) : null;
        $source       = get_option( 'greenorb_statistics_geo_source', 'auto' );
        $mmdb_path    = GreenOrbStatistics_Geo_Detector::db_path();
        $dbip_path    = GreenOrbStatistics_Geo_Detector::dbip_db_path();

        // Clear any cached null result for this IP before testing
        $cache_key = 'geo_' . substr( md5( $detected_ip ), 0, 16 );
        wp_cache_delete( $cache_key, 'greenorb_statistics_geo' );

        $geo_result = GreenOrbStatistics_Geo_Detector::lookup( $detected_ip );

        $mmdb_info = null;
        $dbip_info = null;
        if ( file_exists( $mmdb_path ) ) {
            $mmdb_info = GreenOrbStatistics_Geo_Detector::read_mmdb_info( $mmdb_path );
        }
        if ( file_exists( $dbip_path ) ) {
            $dbip_info = GreenOrbStatistics_Geo_Detector::read_mmdb_info( $dbip_path );
        }

        wp_send_json_success( array(
            'detected_ip'      => $detected_ip,
            'remote_addr'      => $remote_addr,
            'cf_connecting_ip' => $cf_ip,
            'x_forwarded_for'  => $xff,
            'cf_ipcountry'     => $cf_country,
            'sec_ch_ua'        => $sec_ch_ua,
            'geo_source'       => $source,
            'mmdb_exists'      => file_exists( $mmdb_path ),
            'mmdb_size'        => file_exists( $mmdb_path ) ? filesize( $mmdb_path ) : 0,
            'mmdb_info'        => $mmdb_info,
            'dbip_exists'      => file_exists( $dbip_path ),
            'dbip_size'        => file_exists( $dbip_path ) ? filesize( $dbip_path ) : 0,
            'dbip_info'        => $dbip_info,
            'geo_result'       => $geo_result,
        ) );
    }


    // ── Admin POST handlers ───────────────────────────────────────────────────

    public static function handle_save_settings(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_geo_settings' );

        $key = isset( $_POST['greenorb_statistics_maxmind_key'] )
            ? sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_maxmind_key'] ) )
            : '';
        update_option( 'greenorb_statistics_maxmind_key', $key );

        $allowed_sources = array( 'auto', 'dbip', 'cloudflare', 'maxmind' );
        $source = isset( $_POST['greenorb_statistics_geo_source'] )
            ? sanitize_key( wp_unslash( $_POST['greenorb_statistics_geo_source'] ) )
            : 'auto';
        if ( ! in_array( $source, $allowed_sources, true ) ) {
            $source = 'auto';
        }
        update_option( 'greenorb_statistics_geo_source', $source );

        // Opt-in for the weekly third-party refresh. Unticked = no scheduled
        // request ever leaves the site.
        update_option(
            self::OPTION_AUTO_UPDATE,
            ! empty( $_POST['greenorb_statistics_geo_auto_update'] ) ? 1 : 0
        );
        self::sync_auto_update_schedule();

        // Country-only: store a visit's country but nothing finer. Applies to
        // new visits; the Clear stored city data button handles older ones.
        update_option(
            GreenOrbStatistics_Geo_Detector::OPTION_COUNTRY_ONLY,
            ! empty( $_POST['greenorb_statistics_geo_country_only'] ) ? 1 : 0
        );

        wp_safe_redirect( add_query_arg(
            array( 'page' => 'greenorb-settings', 'geo_saved' => '1' ),
            admin_url( 'admin.php' )
        ) . '#greenorb-tab-geography' );
        exit;
    }

    /**
     * "Clear stored city data": remove the town, region, postcode and map
     * position from visits already recorded, keeping the country. Irreversible,
     * so it sits behind the manage capability, its own nonce and a confirm().
     */
    public static function handle_clear_city_data(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_clear_city_data' );

        $cleared = GreenOrbStatistics_Database::clear_city_detail();
        $left    = GreenOrbStatistics_Database::count_city_detail();

        wp_safe_redirect( add_query_arg(
            array( 'page' => 'greenorb-settings', 'geo_city_cleared' => $cleared, 'geo_city_left' => $left ),
            admin_url( 'admin.php' )
        ) . '#greenorb-tab-geography' );
        exit;
    }

    public static function handle_download_dbip(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_download_dbip' );

        $result = GreenOrbStatistics_Geo_Detector::download_dbip_database();

        if ( is_wp_error( $result ) ) {
            wp_safe_redirect( add_query_arg(
                array( 'page' => 'greenorb-settings', 'geo_error' => urlencode( $result->get_error_message() ) ),
                admin_url( 'admin.php' )
            ) );
        } else {
            // Auto-schedule a backfill run — any visits recorded before this download
            // that belong to returning visitors will now get their geo filled in.
            self::schedule_backfill();
            wp_safe_redirect( add_query_arg(
                array( 'page' => 'greenorb-settings', 'geo_dbip_downloaded' => '1' ),
                admin_url( 'admin.php' )
            ) );
        }
        exit;
    }

    public static function handle_download(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_download_geo' );

        // MaxMind requires a licence key; download_database() returns a WP_Error if none is set.
        $key    = get_option( 'greenorb_statistics_maxmind_key', '' );
        $result = GreenOrbStatistics_Geo_Detector::download_database( $key );

        if ( is_wp_error( $result ) ) {
            wp_safe_redirect( add_query_arg(
                array( 'page' => 'greenorb-settings', 'geo_error' => urlencode( $result->get_error_message() ) ),
                admin_url( 'admin.php' )
            ) );
        } else {
            // Auto-schedule a backfill run — any visits recorded before this download
            // that belong to returning visitors will now get their geo filled in.
            self::schedule_backfill();
            wp_safe_redirect( add_query_arg(
                array( 'page' => 'greenorb-settings', 'geo_downloaded' => '1' ),
                admin_url( 'admin.php' )
            ) );
        }
        exit;
    }

    /**
     * Manual database upload — for hosts that block outbound HTTP so the automatic
     * download can't reach jsDelivr / MaxMind. The file is validated and atomically
     * installed by GreenOrbStatistics_Geo_Detector::install_uploaded_database().
     */
    public static function handle_upload(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_upload_geo_db' );

        $target = isset( $_POST['geo_db_target'] ) ? sanitize_key( wp_unslash( $_POST['geo_db_target'] ) ) : '';
        $err    = isset( $_FILES['geo_db_file']['error'] ) ? (int) $_FILES['geo_db_file']['error'] : UPLOAD_ERR_NO_FILE;

        if ( $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE ) {
            $msg = 'The file is larger than this server allows for uploads. Upload the compressed .gz / .tar.gz instead, or raise upload_max_filesize / post_max_size.';
        } elseif ( $err !== UPLOAD_ERR_OK || empty( $_FILES['geo_db_file']['tmp_name'] ) ) {
            $msg = 'No file was uploaded, or the upload failed. Please choose a file and try again.';
        } else {
            // Handed to wp_handle_upload() whole -- it does the validating and the
            // moving, so nothing here needs to touch tmp_name directly.
            $upload = $_FILES['geo_db_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passed straight to wp_handle_upload(), which validates it.
            $orig   = sanitize_file_name( wp_unslash( $_FILES['geo_db_file']['name'] ?? '' ) );
            $result = GreenOrbStatistics_Geo_Detector::install_uploaded_database( $upload, $orig, $target );
            if ( is_wp_error( $result ) ) {
                $msg = $result->get_error_message();
            } else {
                self::schedule_backfill();
                wp_safe_redirect( add_query_arg(
                    array( 'page' => 'greenorb-settings', 'geo_uploaded' => '1' ),
                    admin_url( 'admin.php' )
                ) );
                exit;
            }
        }

        wp_safe_redirect( add_query_arg(
            array( 'page' => 'greenorb-settings', 'geo_error' => urlencode( $msg ) ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }


    // ── Main page render ──────────────────────────────────────────────────────

    public static function render(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        // ── Date range ───────────────────────────────────────────────────
                $rp          = GreenOrbStatistics_View::get_range_from_request();
        $range       = $rp['range'];
        $custom_from = $rp['from'];
        $custom_to   = $rp['to'];
        list( $from, $to, $range_label ) = GreenOrbStatistics_Reports_Module::resolve_range( $range, $custom_from, $custom_to );
        $greenorb_cmp = GreenOrbStatistics_View::get_compare_from_request();
        list( $comp_from, $comp_to, $comp_label ) = GreenOrbStatistics_Chart_Helper::resolve_comparison(
            $greenorb_cmp['mode'], $from, $to, $greenorb_cmp['from'], $greenorb_cmp['to']
        );

        // ── Geo status ───────────────────────────────────────────────────
        $geo_available      = GreenOrbStatistics_Geo_Detector::is_available();
        $has_city_db        = GreenOrbStatistics_Geo_Detector::has_city_db();
        $db_updated         = GreenOrbStatistics_Geo_Detector::db_last_updated();
        $db_age             = GreenOrbStatistics_Geo_Detector::db_age_days();
        $licence_key        = get_option( 'greenorb_statistics_maxmind_key', '' );
        $geo_source         = get_option( 'greenorb_statistics_geo_source', 'auto' );
        $next_update_ts     = wp_next_scheduled( 'greenorb_statistics_geo_update' );
        $next_update_str    = $next_update_ts ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_update_ts ), 'Y-m-d H:i' ) : null;
        // DB-IP Lite status
        $dbip_updated       = GreenOrbStatistics_Geo_Detector::dbip_db_last_updated();
        $dbip_age           = GreenOrbStatistics_Geo_Detector::dbip_db_age_days();
        $dbip_available     = ( $dbip_updated !== null );
        // Cloudflare status
        $cf_available       = GreenOrbStatistics_Geo_Detector::is_cloudflare_available();

        // ── Backfill status ──────────────────────────────────────────────
        $backfill_status    = get_option( 'greenorb_statistics_geo_backfill_status', '' );       // 'scheduled'|'running'|'complete'|''
        $backfill_last_run  = get_option( 'greenorb_statistics_geo_backfill_last_run', '' );
        $backfill_total     = (int) get_option( 'greenorb_statistics_geo_backfill_total', 0 );
        $backfill_next_ts   = wp_next_scheduled( 'greenorb_statistics_geo_backfill_run' );
        $visits_no_geo      = GreenOrbStatistics_Database::count_visits_without_geo();
        $visits_backfillable = GreenOrbStatistics_Database::count_backfillable_visits();

        // ── Data ─────────────────────────────────────────────────────────
        $countries     = GreenOrbStatistics_Database::get_country_breakdown( $from, $to, 50 );
        $country_count = GreenOrbStatistics_Database::get_country_count( $from, $to );
        $geo_coverage  = GreenOrbStatistics_Database::get_geo_coverage( $from, $to );
        $totals        = GreenOrbStatistics_Database::get_site_totals( $from, $to );
        $cities        = $has_city_db ? GreenOrbStatistics_Database::get_city_breakdown( $from, $to, 50 ) : array();
        $continents    = GreenOrbStatistics_Database::get_continent_breakdown( $from, $to );

        // ── Comparison period data for stat-card deltas ──────────────────
        $comp_country_count  = GreenOrbStatistics_Database::get_country_count( $comp_from, $comp_to );
        $comp_geo_coverage   = GreenOrbStatistics_Database::get_geo_coverage( $comp_from, $comp_to );
        $comp_top_countries  = GreenOrbStatistics_Database::get_country_breakdown( $comp_from, $comp_to, 1 );
        $comp_top_continents = GreenOrbStatistics_Database::get_continent_breakdown( $comp_from, $comp_to );
        $comp_top_country    = ! empty( $comp_top_countries )
            ? GreenOrbStatistics_Geo_Detector::get_country_name( $comp_top_countries[0]->country_code ?? '' )
            : null;
        $comp_top_continent  = ! empty( $comp_top_continents ) ? $comp_top_continents[0]->continent : null;

        // All countries (no limit) for the choropleth map — code => view_count / code => name
        $all_countries     = GreenOrbStatistics_Database::get_country_breakdown( $from, $to, 300 );
        $map_data          = array();
        $map_data_visitors = array();
        $map_names         = array();
        foreach ( $all_countries as $row ) {
            $map_data[ $row->country_code ]          = (int) $row->view_count;
            $map_data_visitors[ $row->country_code ] = (int) $row->unique_visitors;
            $map_names[ $row->country_code ]         = GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' );
        }

        $cont_chart = self::build_continent_chart( $continents );

        // Pre-attach flag and visits URL to each country row
        $visits_base = admin_url( 'admin.php?page=greenorb-visits' )
                     . '&range=' . $range
                     . ( $range === 'custom' ? '&from=' . $from . '&to=' . $to : '' );
        foreach ( $countries as $row ) {
            $row->flag       = self::flag( $row->country_code );
            $row->visits_url = $visits_base . '&country=' . rawurlencode( $row->country_code );
        }

        // Pre-attach flag and visits URL to each city row
        foreach ( $cities as $row ) {
            $row->flag       = self::flag( $row->country_code ?? '' );
            $row->visits_url = $visits_base
                             . ( ! empty( $row->country_code ) ? '&country=' . rawurlencode( $row->country_code ) : '' )
                             . ( ! empty( $row->city_name )    ? '&city='    . rawurlencode( $row->city_name )    : '' );
        }

        // Pre-attach emoji to each continent row
        foreach ( $continents as $row ) {
            $row->emoji = self::continent_emoji( $row->continent );
        }

        // Pre-compute top-card labels and raw names (raw names used for period comparison)
        $top_country_name    = ! empty( $countries )  ? GreenOrbStatistics_Geo_Detector::get_country_name( $countries[0]->country_code ?? '' ) : null;
        $top_continent_name  = ! empty( $continents ) ? $continents[0]->continent      : null;
        $top_country_label   = $top_country_name   ? $countries[0]->flag . ' ' . $top_country_name   : '—';
        $top_continent_label = $top_continent_name ? $continents[0]->emoji . ' ' . $top_continent_name : '—';

        // Computed totals for tables
        $country_total_views = array_sum( array_map( fn( $r ) => (int) $r->view_count, $countries ) );
        $country_max_views   = ! empty( $countries ) ? (int) $countries[0]->view_count : 1;
        $cont_total          = array_sum( array_map( fn( $r ) => (int) $r->view_count, $continents ) );
        $cont_max            = ! empty( $continents ) ? (int) $continents[0]->view_count : 1;
        $city_total          = array_sum( array_map( fn( $r ) => (int) $r->view_count, $cities ) );
        $city_max            = ! empty( $cities ) ? (int) $cities[0]->view_count : 1;

        // ── Country traffic chart (views per day/hour broken down by top countries) ──
        $is_single_day = ( $from === $to );
        if ( $is_single_day ) {
            $country_traffic_rows  = GreenOrbStatistics_Database::get_hourly_views_by_country( $to, 5 );
            $daily_chart           = self::build_country_traffic_chart_hourly( $to, $country_traffic_rows );
        } else {
            $country_traffic_rows  = GreenOrbStatistics_Database::get_daily_views_by_country( $from, $to, 5 );
            $daily_chart           = self::build_country_traffic_chart_daily( $from, $to, $country_traffic_rows );
        }
        $daily_rows = $country_traffic_rows; // used for empty check

        // Backfill: compute minutes-until-next-batch in module (uses time())
        $backfill_next_mins = $backfill_next_ts
            ? max( 0, (int) round( ( $backfill_next_ts - time() ) / 60 ) )
            : null;

        $registry    = self::get_panel_registry();
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'geography', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'geography' );

        GreenOrbStatistics_View::page( 'geography/report', array(
            'breadcrumbs'         => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title'    => 'Geography',
            'range'               => $range,
            'from'                => $from,
            'to'                  => $to,
            'range_label'         => $range_label,
            'base_url'            => admin_url( 'admin.php?page=greenorb-geography' ),
            // Geo source
            'geo_available'       => $geo_available,
            'has_city_db'         => $has_city_db,
            'country_only'        => GreenOrbStatistics_Geo_Detector::country_only(),
            'db_updated'          => $db_updated,
            'db_age'              => $db_age,
            'licence_key'         => $licence_key,
            'geo_source'          => $geo_source,
            'next_update_str'     => $next_update_str,
            // DB-IP
            'dbip_available'      => $dbip_available,
            'dbip_updated'        => $dbip_updated,
            'dbip_age'            => $dbip_age,
            // Cloudflare
            'cf_available'        => $cf_available,
            // Backfill
            'backfill_status'     => $backfill_status,
            'backfill_last_run'   => $backfill_last_run,
            'backfill_total'      => $backfill_total,
            'backfill_next_ts'    => $backfill_next_ts,
            'backfill_next_mins'  => $backfill_next_mins,
            'visits_no_geo'       => $visits_no_geo,
            'visits_backfillable' => $visits_backfillable,
            // Data
            'countries'           => $countries,
            'country_count'       => $country_count,
            'geo_coverage'        => $geo_coverage,
            'cities'              => $cities,
            'continents'          => $continents,
            'cont_chart'          => $cont_chart,
            'map_data_json'       => wp_json_encode( $map_data ),
            'map_visitors_json'   => wp_json_encode( $map_data_visitors ),
            'map_names_json'      => wp_json_encode( $map_names ),
            // Pre-computed
            'top_country_name'    => $top_country_name,
            'top_continent_name'  => $top_continent_name,
            'top_country_label'   => $top_country_label,
            'top_continent_label' => $top_continent_label,
            'country_total_views' => $country_total_views,
            'country_max_views'   => $country_max_views,
            'cont_total'          => $cont_total,
            'cont_max'            => $cont_max,
            'city_total'          => $city_total,
            'city_max'            => $city_max,
            // Comparison period for stat-card deltas
            'comp_country_count'  => $comp_country_count,
            'comp_geo_coverage'   => $comp_geo_coverage,
            'comp_top_country'    => $comp_top_country,
            'comp_top_continent'  => $comp_top_continent,
            'daily_chart'         => $daily_chart,
            'daily_empty'         => empty( $daily_rows ),
            'layout_order'        => $user_layout['order'],
            'layout_hidden'       => $user_layout['hidden'],
            'layout_registry'     => $registry,
            'layout_widths'       => $user_layout['widths'],
            'layout_visible_rows' => $user_layout['visible_rows'],
        ) );
    }

    private static function get_panel_registry(): array {
        return array(
            'stat_cards'    => array( 'label' => 'Summary Cards',      'can_hide' => false, 'default_order' => 1 ),
            'world_map'     => array( 'label' => 'World Map',           'can_hide' => true,  'default_order' => 2 ),
            'country_trend' => array( 'label' => 'Traffic by Country',  'can_hide' => true,  'default_order' => 3 ),
            'continents'    => array( 'label' => 'By Continent',        'can_hide' => true,  'default_order' => 4 ),
            'cities'        => array( 'label' => 'Top Cities',          'can_hide' => true,  'default_order' => 5 ),
            'all_countries' => array( 'label' => 'All Countries Table', 'can_hide' => true,  'default_order' => 6 ),
        );
    }


    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function enqueue_jqvmap(): void {
        wp_enqueue_style(
            'greenorb-jqvmap',
            GREENORB_STATISTICS_URL . 'assets/css/jqvmap/jqvmap.min.css',
            array(),
            GREENORB_STATISTICS_VERSION
        );
        wp_enqueue_script(
            'greenorb-jqvmap',
            GREENORB_STATISTICS_URL . 'assets/js/jqvmap/jquery.vmap.min.js',
            array( 'jquery' ),
            GREENORB_STATISTICS_VERSION,
            true
        );
        wp_enqueue_script(
            'greenorb-jqvmap-world',
            GREENORB_STATISTICS_URL . 'assets/js/jqvmap/jquery.vmap.world.js',
            array( 'greenorb-jqvmap' ),
            GREENORB_STATISTICS_VERSION,
            true
        );
    }

    /**
     * Convert ISO 3166-1 alpha-2 country code to flag emoji.
     * Works by converting each letter to its Regional Indicator Symbol.
     */
    public static function flag( string $code ): string {
        if ( strlen( $code ) !== 2 ) return '🏳';
        $code = strtoupper( $code );
        $flag = '';
        foreach ( str_split( $code ) as $char ) {
            $flag .= mb_convert_encoding( '&#' . ( ord( $char ) + 127397 ) . ';', 'UTF-8', 'HTML-ENTITIES' );
        }
        return $flag;
    }

    public static function continent_emoji( string $continent ): string {
        $map = array(
            'Africa'        => '🌍',
            'Asia'          => '🌏',
            'Europe'        => '🌍',
            'North America' => '🌎',
            'South America' => '🌎',
            'Oceania'       => '🌏',
            'Antarctica'    => '🧊',
        );
        return $map[ $continent ] ?? '🌐';
    }

    private static function build_continent_chart( array $continents ): array {
        $labels = $data = $colors = array();
        $palette = array(
            '#2271b1', '#d63638', '#1d7917', '#996800',
            '#c6473a', '#3c434a', '#007cba', '#8c8f94',
        );
        foreach ( $continents as $i => $row ) {
            $labels[] = self::continent_emoji( $row->continent ) . ' ' . $row->continent;
            $data[]   = (int) $row->view_count;
            $colors[] = $palette[ $i % count( $palette ) ];
        }
        return array(
            'type' => 'doughnut',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'data'            => $data,
                    'backgroundColor' => $colors,
                    'borderWidth'     => 2,
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'plugins' => array(
                    'legend' => array( 'position' => 'bottom' ),
                ),
            ),
        );
    }

    /**
     * Build a multi-line Chart.js config showing daily views for each of the
     * top countries (one line per country, identified by palette colour).
     *
     * @param  string $from  Period start (Y-m-d).
     * @param  string $to    Period end (Y-m-d).
     * @param  array  $rows  Output of get_daily_views_by_country().
     * @return array  Chart.js config array.
     */
    private static function build_country_traffic_chart_daily( string $from, string $to, array $rows ): array {
        $palette = GreenOrbStatistics_Chart_Helper::PALETTE;

        // Discover which countries appear (in the order they first appear, which is
        // already sorted by total views DESC because the query orders that way per day)
        $country_order = array();
        $country_names = array();
        foreach ( $rows as $row ) {
            if ( ! isset( $country_order[ $row->country_code ] ) ) {
                $country_order[ $row->country_code ] = count( $country_order );
                $country_names[ $row->country_code ] = GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' );
            }
        }

        // Index: date => country_code => view_count
        $indexed = array();
        foreach ( $rows as $row ) {
            $indexed[ $row->summary_date ][ $row->country_code ] = (int) $row->view_count;
        }

        // Build full date label array
        $labels = array();
        $dates  = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $d        = gmdate( 'Y-m-d', $cursor );
            $labels[] = gmdate( 'M j', $cursor );
            $dates[]  = $d;
            $cursor   = strtotime( '+1 day', $cursor );
        }

        $pt       = count( $labels ) > 60 ? 0 : 3;
        $datasets = array();
        foreach ( $country_order as $code => $i ) {
            $data = array();
            foreach ( $dates as $d ) {
                $data[] = $indexed[ $d ][ $code ] ?? 0;
            }
            $color      = $palette[ $i % count( $palette ) ];
            $datasets[] = array(
                'label'           => self::flag( $code ) . ' ' . $country_names[ $code ],
                'data'            => $data,
                'borderColor'     => $color,
                'backgroundColor' => 'transparent',
                'borderWidth'     => 2,
                'pointRadius'     => $pt,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        $options             = GreenOrbStatistics_Chart_Helper::line_options();
        $options['plugins']['legend']['display'] = true;
        return array(
            'type'    => 'line',
            'data'    => array( 'labels' => $labels, 'datasets' => $datasets ),
            'options' => $options,
        );
    }

    /**
     * Build a multi-line Chart.js config showing hourly views per country for
     * a single day (used when the "Today" range is selected).
     *
     * @param  string $date  Date being viewed (Y-m-d).
     * @param  array  $rows  Output of get_hourly_views_by_country().
     * @return array  Chart.js config array.
     */
    private static function build_country_traffic_chart_hourly( string $date, array $rows ): array {
        $palette = GreenOrbStatistics_Chart_Helper::PALETTE;

        // Discover country order (first-seen order = already sorted by views DESC per hour)
        $country_order = array();
        $country_names = array();
        foreach ( $rows as $row ) {
            if ( ! isset( $country_order[ $row->country_code ] ) ) {
                $country_order[ $row->country_code ] = count( $country_order );
                $country_names[ $row->country_code ] = GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' );
            }
        }

        // Index: hour => country_code => view_count
        $indexed = array();
        foreach ( $rows as $row ) {
            $indexed[ (int) $row->hour_of_day ][ $row->country_code ] = (int) $row->view_count;
        }

        // X-axis: 0 – 23
        $labels = array();
        for ( $h = 0; $h < 24; $h++ ) {
            $labels[] = $h . ':00';
        }

        $datasets = array();
        foreach ( $country_order as $code => $i ) {
            $data = array();
            for ( $h = 0; $h < 24; $h++ ) {
                $data[] = $indexed[ $h ][ $code ] ?? 0;
            }
            $color      = $palette[ $i % count( $palette ) ];
            $datasets[] = array(
                'label'           => self::flag( $code ) . ' ' . $country_names[ $code ],
                'data'            => $data,
                'borderColor'     => $color,
                'backgroundColor' => 'transparent',
                'borderWidth'     => 2,
                'pointRadius'     => 3,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        $options             = GreenOrbStatistics_Chart_Helper::line_options();
        $options['plugins']['legend']['display'] = true;
        return array(
            'type'    => 'line',
            'data'    => array( 'labels' => $labels, 'datasets' => $datasets ),
            'options' => $options,
        );
    }

    public static function render_export_form( string $from, string $to ): void {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              class="greenorb-export-form">
            <?php wp_nonce_field( 'greenorb_statistics_export_csv' ); ?>
            <input type="hidden" name="action"      value="greenorb_statistics_export_csv">
            <input type="hidden" name="export_type" value="geography">
            <input type="hidden" name="from"        value="<?php echo esc_attr( $from ); ?>">
            <input type="hidden" name="to"          value="<?php echo esc_attr( $to ); ?>">
            <button type="submit" class="button button-secondary">⬇ Export CSV</button>
        </form>
        <?php
    }

}
