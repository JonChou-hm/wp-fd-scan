<?php
/**
 * GreenOrbStatistics_Database
 *
 * Owns all custom table creation, upgrades, and raw query helpers.
 * Nothing outside this class should reference table names directly —
 * always use the static helpers (e.g. GreenOrbStatistics_Database::visits_table()).
 *
 * TABLE OVERVIEW
 * ──────────────
 * greenorb_statistics_visits            — one row per counted page view (the raw event log)
 * greenorb_statistics_visitors          — one row per unique visitor (hashed, GDPR-safe)
 * greenorb_statistics_referrers         — normalised referrer domains (permanent lookup)
 * greenorb_statistics_summary           — pre-aggregated daily totals per post (fast reads)
 * greenorb_statistics_sessions          — one row per visitor session (30-min idle window)
 * greenorb_statistics_events            — engagement events bound to a visit (downloads, plays,
 *                                outbound clicks, scroll milestones)
 * greenorb_statistics_goals             — goal definitions
 * greenorb_statistics_goal_conversions  — one row per goal completion event
 * greenorb_statistics_web_vitals        — Core Web Vitals metrics bound to a visit
 * greenorb_statistics_annotations       — user-defined chart marker events
 * greenorb_statistics_woo_events        — WooCommerce cart/checkout funnel events (server-side)
 * greenorb_statistics_woo_orders        — WooCommerce order snapshot for attribution (no PII)
 * greenorb_statistics_woo_order_items   — per-product line items linked to woo_orders
 *
 * MAINTENANCE CHECKLIST — update ALL locations when adding a new table or column:
 *   1. install()           — CREATE TABLE (dbDelta)
 *   2. run_migrations()    — ALTER TABLE for existing installs (append to migrations())
 *   3. prune_old_visits()  — retention / orphan cleanup
 *   4. uninstall()         — DROP TABLE
 *   5. backfill method     — if new table needs historical data seeded
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Database {

    // Method groups split into traits for maintainability (public API unchanged).
    use GreenOrbStatistics_DB_Reports;
    use GreenOrbStatistics_DB_Audience;
    use GreenOrbStatistics_DB_Engagement;
    use GreenOrbStatistics_DB_Misc;
    use GreenOrbStatistics_DB_Woo;

    // ── Table name helpers ──────────────────────────────────────────────

    public static function visits_table()      { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_visits'; }
    public static function visitors_table()    { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_visitors'; }
    public static function referrers_table()   { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_referrers'; }
    public static function summary_table()     { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_summary'; }
    public static function sessions_table()    { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_sessions'; }
    public static function events_table()      { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_events'; }
    public static function goals_table()       { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_goals'; }
    public static function goal_convs_table()  { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_goal_conversions'; }
    public static function web_vitals_table()  { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_web_vitals'; }
    public static function annotations_table()    { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_annotations'; }
    public static function woo_events_table()     { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_woo_events'; }
    public static function woo_orders_table()     { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_woo_orders'; }
    public static function woo_order_items_table(){ global $wpdb; return $wpdb->prefix . 'greenorb_statistics_woo_order_items'; }
    public static function woo_order_coupons_table(){ global $wpdb; return $wpdb->prefix . 'greenorb_statistics_woo_order_coupons'; }
    public static function woo_summary_table(): string { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_woo_summary'; }
    public static function visitor_summary_table(): string { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_visitor_summary'; }
    public static function exclusions_table(): string { global $wpdb; return $wpdb->prefix . 'greenorb_statistics_exclusions'; }


    // ── Schema installation / upgrade ───────────────────────────────────

    public static function install() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // ── visits ──────────────────────────────────────────────────────
        // One row per counted page view.
        // visitor_hash:     SHA-256 of (salt + IP + UA + month), or UUID cookie value
        // ip_hash:          SHA-256 of (salt + IP) only — used for GDPR erasure by IP without needing the UA
        // referrer_id:      FK into greenorb_statistics_referrers (nullable)
        // device_type:      'desktop' | 'mobile' | 'tablet'
        // browser:          'chrome' | 'firefox' | 'safari' | 'edge' | 'other'
        // browser_version:  Major version string, e.g. '120' (nullable)
        // os_name:          'windows' | 'macos' | 'ios' | 'android' | 'linux' | 'chromeos' | 'other' (nullable)
        // country_code:     ISO 3166-1 alpha-2 e.g. 'GB', 'US' (nullable)
        // city_name:        City name e.g. 'London' (nullable; requires GeoLite2-City or CF Pro+)
        // region_name:      First subdivision (state/region) e.g. 'England' (nullable)
        // postal_code:      Postal/ZIP code (nullable; Cloudflare Pro+ or MaxMind City DB)
        // latitude:         Approximate latitude (nullable; Cloudflare Pro+ or MaxMind City DB)
        // longitude:        Approximate longitude (nullable; Cloudflare Pro+ or MaxMind City DB)
        // duration_seconds: Visible time on page in seconds (updated by JS heartbeat)
        // utm_*:            Campaign attribution captured from URL query string at landing
        // search_query:     The ?s=… string on is_search() pages (null elsewhere)
        dbDelta( "CREATE TABLE " . self::visits_table() . " (
            id               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id          BIGINT(20) UNSIGNED NOT NULL,
            page_type        VARCHAR(100)        NOT NULL DEFAULT 'single',
            visited_at       DATETIME            NOT NULL,
            visitor_hash     VARCHAR(64)         NOT NULL,
            ip_hash          VARCHAR(64)                  DEFAULT NULL,
            referrer_id      BIGINT(20) UNSIGNED          DEFAULT NULL,
            referrer_url     VARCHAR(190)                 DEFAULT NULL,
            device_type      VARCHAR(10)                  DEFAULT 'unknown',
            browser          VARCHAR(20)                  DEFAULT 'unknown',
            browser_version  VARCHAR(20)                  DEFAULT NULL,
            os_name          VARCHAR(20)                  DEFAULT NULL,
            country_code     CHAR(2)                      DEFAULT NULL,
            city_name        VARCHAR(100)                 DEFAULT NULL,
            region_name      VARCHAR(100)                 DEFAULT NULL,
            postal_code      VARCHAR(20)                  DEFAULT NULL,
            latitude         DECIMAL(9,6)                 DEFAULT NULL,
            longitude        DECIMAL(9,6)                 DEFAULT NULL,
            duration_seconds INT UNSIGNED                 DEFAULT NULL,
            last_active_at   DATETIME                     DEFAULT NULL,
            human_input      TINYINT(1)          NOT NULL DEFAULT 0,
            utm_source       VARCHAR(100)                 DEFAULT NULL,
            utm_medium       VARCHAR(100)                 DEFAULT NULL,
            utm_campaign     VARCHAR(100)                 DEFAULT NULL,
            utm_term         VARCHAR(100)                 DEFAULT NULL,
            utm_content      VARCHAR(100)                 DEFAULT NULL,
            search_query     VARCHAR(255)                 DEFAULT NULL,
            requested_url    VARCHAR(512)                 DEFAULT NULL,
            session_id       VARCHAR(32)         NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY idx_visited_at    (visited_at),
            KEY idx_ip_hash       (ip_hash),
            KEY idx_post_date     (post_id, visited_at),
            KEY idx_visitor_date  (visitor_hash, visited_at),
            KEY idx_country       (country_code),
            KEY idx_page_type     (page_type),
            KEY idx_last_active   (last_active_at),
            KEY idx_utm_source    (utm_source),
            KEY idx_utm_campaign  (utm_campaign),
            KEY idx_requested_url (requested_url(191)),
            KEY idx_session       (session_id),
            KEY idx_visitor_country (visitor_hash, country_code)
        ) $charset;" );

        // ── visitors ────────────────────────────────────────────────────
        // One row per unique visitor (identified by monthly-rolling hash or UUID cookie).
        // Stores first_seen and last_seen so we can calculate returning visitors.
        // All-time view totals are computed on demand via COUNT(*) on the visits table.
        dbDelta( "CREATE TABLE " . self::visitors_table() . " (
            id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            visitor_hash  VARCHAR(64)         NOT NULL,
            first_seen    DATETIME            NOT NULL,
            last_seen     DATETIME            NOT NULL,
            suspected_bot TINYINT(1)          NOT NULL DEFAULT 0,
            bot_reason    VARCHAR(20)                  DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_hash (visitor_hash),
            KEY idx_last_seen (last_seen)
        ) $charset;" );

        // ── referrers ───────────────────────────────────────────────────
        // Normalised referrer domains to avoid duplicating long URL strings
        // in the visits table. referrer_type classifies the source.
        dbDelta( "CREATE TABLE " . self::referrers_table() . " (
            id                   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            referrer_host        VARCHAR(255)        NOT NULL,
            referrer_type        VARCHAR(20)         NOT NULL DEFAULT 'other',
            search_engine_name   VARCHAR(50)         NOT NULL DEFAULT '',
            ai_tool_name         VARCHAR(50)         NOT NULL DEFAULT '',
            social_platform_name VARCHAR(50)         NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            UNIQUE KEY uq_host (referrer_host),
            KEY idx_engine   (search_engine_name),
            KEY idx_ai_tool  (ai_tool_name),
            KEY idx_social   (social_platform_name)
        ) $charset;" );

        // ── summary ─────────────────────────────────────────────────────
        // Pre-aggregated daily totals per post. Written to by a daily cron job.
        // Reading from here is fast (no table scan of visits needed for dashboards).
        dbDelta( "CREATE TABLE " . self::summary_table() . " (
            id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id         BIGINT(20) UNSIGNED NOT NULL,
            page_type       VARCHAR(100)        NOT NULL DEFAULT 'single',
            summary_date    DATE                NOT NULL,
            total_views     INT UNSIGNED        NOT NULL DEFAULT 0,
            unique_visitors INT UNSIGNED        NOT NULL DEFAULT 0,
            new_visitors    INT UNSIGNED        NOT NULL DEFAULT 0,
            referrer_views  INT UNSIGNED        NOT NULL DEFAULT 0,
            direct_views    INT UNSIGNED        NOT NULL DEFAULT 0,
            mobile_views    INT UNSIGNED        NOT NULL DEFAULT 0,
            desktop_views   INT UNSIGNED        NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_post_type_date (post_id, page_type, summary_date),
            KEY idx_date    (summary_date),
            KEY idx_post_id (post_id)
        ) $charset;" );

        // ── events ──────────────────────────────────────────────────────
        // Engagement events attached to a specific visit.
        // event_type:    'download' | 'play' | 'outbound' | 'scroll'
        // event_target:  For URL-based events — the clicked/played URL.
        //                For scroll events — empty (depth lives in event_value).
        // event_value:   For scroll  — 25 | 50 | 75 | 100 (depth percent)
        //                For play    — optional duration or position in seconds
        //                For others  — null
        // event_meta:    JSON-encoded extras (e.g. {"ext":"mp3","host":"spotify.com"})
        // visitor_hash:  Denormalised from the visit row so "events by visitor"
        //                queries don't need a JOIN.
        //
        // The partial index on event_target(191) keeps the index size within
        // the utf8mb4 row limit while still allowing aggregation by URL.
        dbDelta( "CREATE TABLE " . self::events_table() . " (
            id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            visit_id     BIGINT(20) UNSIGNED NOT NULL,
            session_id   BIGINT(20) UNSIGNED          DEFAULT NULL,
            visitor_hash VARCHAR(64)         NOT NULL,
            event_type   VARCHAR(32)         NOT NULL,
            event_target VARCHAR(500)        NOT NULL DEFAULT '',
            event_value  INT                          DEFAULT NULL,
            event_meta   TEXT                         DEFAULT NULL,
            occurred_at  DATETIME            NOT NULL,
            PRIMARY KEY (id),
            KEY idx_visit         (visit_id),
            KEY idx_session       (session_id),
            KEY idx_type_time     (event_type, occurred_at),
            KEY idx_visitor_time  (visitor_hash, occurred_at),
            KEY idx_target_prefix (event_target(191))
        ) $charset;" );

        // ── goals ────────────────────────────────────────────────────────
        // One row per admin-defined conversion goal.
        // goal_type:    'url_visit' | 'event'
        // match_value:  For url_visit — URL substring to match against the permalink.
        //               For event    — event_type exact match (download|play|outbound|…)
        // match_target: For event goals only — optional substring filter on event_target.
        //               NULL means "any target of that event type".
        // is_active:    0 = paused (stops recording new conversions), 1 = active
        dbDelta( "CREATE TABLE " . self::goals_table() . " (
            id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name         VARCHAR(200)        NOT NULL,
            goal_type    VARCHAR(20)         NOT NULL DEFAULT 'url_visit',
            match_value  VARCHAR(500)        NOT NULL DEFAULT '',
            match_target VARCHAR(500)                 DEFAULT NULL,
            is_active    TINYINT(1)          NOT NULL DEFAULT 1,
            created_at   DATETIME            NOT NULL,
            PRIMARY KEY (id),
            KEY idx_active (is_active)
        ) $charset;" );

        // ── goal_conversions ─────────────────────────────────────────────
        // One row per conversion event (goal completed by a visitor on a visit).
        // UNIQUE KEY (goal_id, visit_id) prevents double-counting the same
        // visitor completing the same goal twice within a single visit.
        dbDelta( "CREATE TABLE " . self::goal_convs_table() . " (
            id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            goal_id      BIGINT(20) UNSIGNED NOT NULL,
            visit_id     BIGINT(20) UNSIGNED NOT NULL,
            visitor_hash VARCHAR(64)         NOT NULL,
            occurred_at  DATETIME            NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_goal_visit (goal_id, visit_id),
            KEY idx_goal_id     (goal_id),
            KEY idx_visitor     (visitor_hash),
            KEY idx_occurred_at (occurred_at),
            KEY idx_goal_date   (goal_id, occurred_at)
        ) $charset;" );

        // ── Column / index migrations ─────────────────────────────────────
        // ALTER TABLE statements for existing installs are managed by the
        // run_migrations() method below (per-migration completion tracking).
        // install() only handles CREATE TABLE via dbDelta; run_migrations()
        // handles everything that can't be expressed as a CREATE TABLE diff.

        // ── web_vitals ───────────────────────────────────────────────────
        // One row per page load that sent Core Web Vitals metrics.
        // All four metric columns are nullable: a browser may support LCP but
        // not INP (or the visitor left before any interaction), so partial rows
        // are expected and useful.
        // post_id is denormalised from the visits table so per-page aggregate
        // queries need no JOIN.
        // lcp_ms, ttfb_ms, inp_ms: milliseconds stored as MEDIUMINT UNSIGNED (0-16,777,215 ms).
        // Sub-ms precision is not needed; integer storage saves space and avoids float rounding.
        // cls_score: dimensionless Cumulative Layout Shift score (typically 0-1); stays FLOAT.
        dbDelta( "CREATE TABLE " . self::web_vitals_table() . " (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            visit_id    BIGINT(20) UNSIGNED NOT NULL,
            post_id     BIGINT(20) UNSIGNED NOT NULL,
            lcp_ms      MEDIUMINT UNSIGNED           DEFAULT NULL,
            cls_score   FLOAT                        DEFAULT NULL,
            ttfb_ms     MEDIUMINT UNSIGNED           DEFAULT NULL,
            inp_ms      MEDIUMINT UNSIGNED           DEFAULT NULL,
            recorded_at DATETIME            NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_visit (visit_id),
            KEY idx_post_id     (post_id),
            KEY idx_recorded_at (recorded_at),
            KEY idx_post_date   (post_id, recorded_at)
        ) $charset;" );

        // ── annotations ─────────────────────────────────────────────────
        // User-defined events marked on date-based charts.
        // annotation_date: The calendar day the event occurred (Y-m-d).
        // label:           Short human-readable note (≤255 chars).
        // color:           CSS hex color for the marker line, e.g. '#e87200'.
        // created_by:      WP user ID of the author (0 = unknown/migrated).
        dbDelta( "CREATE TABLE " . self::annotations_table() . " (
            id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            annotation_date DATE                NOT NULL,
            label           VARCHAR(255)        NOT NULL DEFAULT '',
            color           VARCHAR(20)         NOT NULL DEFAULT '#e87200',
            created_by      BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at      DATETIME            NOT NULL,
            PRIMARY KEY (id),
            KEY idx_date (annotation_date)
        ) $charset;" );

        // ── sessions ─────────────────────────────────────────────────────
        // One row per visitor session (a group of page views separated by no
        // more than 30 minutes of inactivity — GREENORB_STATISTICS_COOLDOWN).
        //
        // session_token:  Matches visits.session_id (32-char MD5 token); used
        //                 to link visit rows to their parent session.
        // visitor_hash:   Denormalised from visits for fast visitor queries.
        // started_at:     Timestamp of the session's first page view.
        // last_seen_at:   Updated on every new page view in this session.
        // ended_at:       Set when the session is closed by the cron sweep.
        //                 NULL while the session is still open (is_closed = 0).
        // page_count:     Incremented on each page view; used for bounce rate
        //                 (is_bounce = 1 when page_count remains 1).
        // entry_url:      The first URL visited in this session.
        // exit_url:       The most-recently-visited URL; updated on each hit.
        // referrer_id:    FK → greenorb_statistics_referrers, set on session start only.
        // is_bounce:      1 if the session closed with page_count = 1.
        // is_closed:      0 = open (visitor may still be active).
        //                 1 = closed by the 30-min idle cron sweep.
        dbDelta( "CREATE TABLE " . self::sessions_table() . " (
            id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_token VARCHAR(32)         NOT NULL DEFAULT '',
            visitor_hash  VARCHAR(64)         NOT NULL,
            started_at    DATETIME            NOT NULL,
            last_seen_at  DATETIME            NOT NULL,
            ended_at      DATETIME                     DEFAULT NULL,
            page_count    SMALLINT UNSIGNED   NOT NULL DEFAULT 1,
            last_post_id  BIGINT(20) UNSIGNED          DEFAULT NULL,
            last_page_type VARCHAR(100)                DEFAULT NULL,
            entry_url     VARCHAR(512)                 DEFAULT NULL,
            exit_url      VARCHAR(512)                 DEFAULT NULL,
            referrer_id   BIGINT(20) UNSIGNED          DEFAULT NULL,
            device_type   VARCHAR(10)                  DEFAULT 'unknown',
            browser       VARCHAR(20)                  DEFAULT 'unknown',
            os_name       VARCHAR(20)                  DEFAULT NULL,
            country_code  CHAR(2)                      DEFAULT NULL,
            utm_source    VARCHAR(100)                 DEFAULT NULL,
            utm_medium    VARCHAR(100)                 DEFAULT NULL,
            utm_campaign  VARCHAR(100)                 DEFAULT NULL,
            is_bounce     TINYINT(1)          NOT NULL DEFAULT 1,
            is_closed     TINYINT(1)          NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_token        (session_token),
            KEY idx_visitor            (visitor_hash),
            KEY idx_started            (started_at),
            KEY idx_last_seen          (last_seen_at),
            KEY idx_visitor_date       (visitor_hash, started_at),
            KEY idx_country            (country_code),
            KEY idx_open_sessions      (is_closed, last_seen_at)
        ) $charset;" );

        // ── woo_events ───────────────────────────────────────────────────────
        // Server-side WooCommerce cart / checkout funnel events — no PII.
        // event_type:    'add_to_cart' | 'remove_from_cart' | 'checkout_start' | 'purchase'
        // product_id:    WC product post ID (NULL for session-level events like checkout_start).
        // order_id:      Populated only on 'purchase' events; NULL otherwise.
        // session_token: Matches greenorb_statistics_sessions.session_token for cross-table joins.
        dbDelta( "CREATE TABLE " . self::woo_events_table() . " (
            id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type    VARCHAR(32)         NOT NULL,
            product_id    BIGINT(20) UNSIGNED          DEFAULT NULL,
            variation_id  BIGINT(20) UNSIGNED          DEFAULT NULL,
            quantity      SMALLINT UNSIGNED            DEFAULT 1,
            order_id      BIGINT(20) UNSIGNED          DEFAULT NULL,
            visitor_hash  VARCHAR(64)         NOT NULL,
            customer_hash VARCHAR(64)                  DEFAULT NULL,
            session_token VARCHAR(32)         NOT NULL DEFAULT '',
            occurred_at   DATETIME            NOT NULL,
            PRIMARY KEY (id),
            KEY idx_event_type   (event_type),
            KEY idx_visitor      (visitor_hash),
            KEY idx_customer     (customer_hash),
            KEY idx_session      (session_token),
            KEY idx_product      (product_id),
            KEY idx_order        (order_id),
            KEY idx_occurred_at  (occurred_at),
            KEY idx_visitor_type (visitor_hash, event_type),
            KEY idx_type_visitor_time (event_type, visitor_hash, occurred_at)
        ) $charset;" );

        // ── woo_orders ───────────────────────────────────────────────────────
        // Attribution snapshot captured at checkout — no PII stored here.
        // visitor_hash / session_token: last-touch session matched at purchase time.
        // referrer_id: FK → greenorb_statistics_referrers; the attributed traffic source.
        // UNIQUE KEY uq_order_id prevents duplicate snapshots if a hook fires twice.
        dbDelta( "CREATE TABLE " . self::woo_orders_table() . " (
            id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id       BIGINT(20) UNSIGNED NOT NULL,
            order_status   VARCHAR(20)         NOT NULL,
            order_total    DECIMAL(15,4)       NOT NULL DEFAULT 0,
            refund_total   DECIMAL(15,4)                DEFAULT NULL,
            order_currency VARCHAR(10)         NOT NULL DEFAULT 'USD',
            product_count  SMALLINT UNSIGNED   NOT NULL DEFAULT 1,
            visitor_hash   VARCHAR(64)                  DEFAULT NULL,
            session_token  VARCHAR(32)                  DEFAULT NULL,
            referrer_id    BIGINT(20) UNSIGNED          DEFAULT NULL,
            first_referrer_id BIGINT(20) UNSIGNED       DEFAULT NULL,
            device_type    VARCHAR(10)                  DEFAULT NULL,
            browser        VARCHAR(20)                  DEFAULT NULL,
            country_code   CHAR(2)                      DEFAULT NULL,
            utm_source     VARCHAR(100)                 DEFAULT NULL,
            utm_medium     VARCHAR(100)                 DEFAULT NULL,
            utm_campaign   VARCHAR(100)                 DEFAULT NULL,
            payment_method VARCHAR(100)                 DEFAULT NULL,
            total_tax      DECIMAL(15,4)                DEFAULT NULL,
            is_guest       TINYINT(1)                   DEFAULT NULL,
            customer_hash  VARCHAR(64)                  DEFAULT NULL,
            shipping_total DECIMAL(15,4)                DEFAULT NULL,
            shipping_method VARCHAR(100)                DEFAULT NULL,
            ordered_at     DATETIME            NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_order_id  (order_id),
            KEY idx_visitor         (visitor_hash),
            KEY idx_session         (session_token),
            KEY idx_referrer        (referrer_id),
            KEY idx_ordered_at      (ordered_at),
            KEY idx_status          (order_status),
            KEY idx_country         (country_code)
        ) $charset;" );

        // ── woo_order_items ──────────────────────────────────────────────────
        // Per-product line items for the Product Performance report.
        // order_id matches woo_orders.order_id (the WC order ID, not the PK).
        dbDelta( "CREATE TABLE " . self::woo_order_items_table() . " (
            id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id     BIGINT(20) UNSIGNED NOT NULL,
            product_id   BIGINT(20) UNSIGNED NOT NULL,
            variation_id BIGINT(20) UNSIGNED          DEFAULT NULL,
            quantity     SMALLINT UNSIGNED   NOT NULL DEFAULT 1,
            line_total   DECIMAL(15,4)       NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_order_id   (order_id),
            KEY idx_product_id (product_id)
        ) $charset;" );

        // ── woo_order_coupons ────────────────────────────────────────────────
        // One row per coupon code applied to an order (an order may use several).
        // order_id matches woo_orders.order_id; UNIQUE (order_id, code) makes live
        // capture and the history backfill idempotent via INSERT IGNORE.
        dbDelta( "CREATE TABLE " . self::woo_order_coupons_table() . " (
            id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id        BIGINT(20) UNSIGNED NOT NULL,
            code            VARCHAR(100)        NOT NULL,
            discount_amount DECIMAL(15,4)       NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_order_code (order_id, code),
            KEY idx_code (code)
        ) $charset;" );

        // ── woo_summary ──────────────────────────────────────────────────────
        // Daily revenue rollup, one row per calendar day. This is the PERMANENT
        // long-term sales record: it is never pruned (unlike woo_orders, which is
        // trimmed to the retention window), so year-on-year revenue comparison
        // survives even after the underlying raw order rows are deleted. Mirrors
        // greenorb_statistics_summary (the pageview rollup). Populated nightly by the daily
        // summary cron and backfilled from existing orders on upgrade.
        dbDelta( "CREATE TABLE " . self::woo_summary_table() . " (
            id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            summary_date   DATE                NOT NULL,
            revenue        DECIMAL(15,4)       NOT NULL DEFAULT 0,
            refunds        DECIMAL(15,4)       NOT NULL DEFAULT 0,
            order_count    INT UNSIGNED        NOT NULL DEFAULT 0,
            item_count     INT UNSIGNED        NOT NULL DEFAULT 0,
            tax_total      DECIMAL(15,4)       NOT NULL DEFAULT 0,
            shipping_total DECIMAL(15,4)       NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_date (summary_date)
        ) $charset;" );

        // ── visitor_summary ──────────────────────────────────────────────────
        // Monthly TRUE unique-visitor rollup, one row per calendar month. Unique
        // visitors are not additive across days, so summing the daily rollup
        // overcounts; this stores an exact COUNT(DISTINCT visitor_hash) per month,
        // computed from raw visits before they are pruned. Never pruned, so
        // year-on-year visitor comparison survives the retention window. Mirrors
        // greenorb_statistics_summary / greenorb_statistics_woo_summary.
        dbDelta( "CREATE TABLE " . self::visitor_summary_table() . " (
            id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            summary_month   DATE                NOT NULL,
            unique_visitors INT UNSIGNED        NOT NULL DEFAULT 0,
            new_visitors    INT UNSIGNED        NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_month (summary_month)
        ) $charset;" );

        // ── exclusions ───────────────────────────────────────────────────────
        // Daily counts of REJECTED hits by reason (bot_pattern, headless_ua,
        // rate_limited, excluded_ip, dnt, …) so admins can see what the bot
        // filter is actually catching and tune sensitivity with evidence.
        // One row per day per reason — aggregate counts only, no PII, no URLs.
        dbDelta( "CREATE TABLE " . self::exclusions_table() . " (
            id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            exclusion_date DATE                NOT NULL,
            reason         VARCHAR(32)         NOT NULL,
            count          INT UNSIGNED        NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            UNIQUE KEY uq_date_reason (exclusion_date, reason)
        ) $charset;" );
    }


    // ── Per-migration schema upgrade system ─────────────────────────────────
    //
    // Why not embed ALTER TABLEs in install()?
    //   install() is called on every activation and upgrade. If an ALTER TABLE
    //   fails mid-way, the DB version option still gets bumped to the latest
    //   value, so the failed statement is never retried on the next page load.
    //
    // The system below gives every ALTER TABLE its own named key. A completed
    //   set is stored in 'greenorb_statistics_completed_migrations'. Skipped migrations
    //   are retried on every boot until they succeed, regardless of DB version.
    //   Failures are stored in 'greenorb_statistics_migration_errors' and shown to admins.
    //
    // MAINTENANCE: to add a new migration —
    //   1. Write a private static mig_*() method (idempotent, checks before altering).
    //   2. Append its key + method name to the migrations() array.
    //   !! Never change the key or position of an existing entry — that would
    //      cause already-completed migrations to run a second time. !!

    /**
     * Run all pending schema migrations in registration order.
     * Idempotent: already-completed migrations are skipped.
     * Called on activation (greenorb_statistics_activate_for_blog) and on every boot
     * (greenorb_statistics_maybe_upgrade) so failures are always retried.
     */
    public static function run_migrations(): void {
        $completed = (array) get_option( 'greenorb_statistics_completed_migrations', array() );
        $errors    = array();

        foreach ( self::migrations() as $mig ) {
            $key    = $mig['key'];
            $method = $mig['method'];

            if ( in_array( $key, $completed, true ) ) {
                continue; // already done — skip
            }

            try {
                self::$method();
                $completed[] = $key;
                // Persist after each success so a later failure doesn't lose progress.
                update_option( 'greenorb_statistics_completed_migrations', $completed, false );
            } catch ( \Throwable $e ) {
                $errors[] = "[{$key}] " . $e->getMessage();
                GreenOrbStatistics_Error_Store::log( 'migration:' . $key, $e->getMessage() );
            }
        }

        if ( ! empty( $errors ) ) {
            update_option( 'greenorb_statistics_migration_errors', $errors, false );
        } else {
            delete_option( 'greenorb_statistics_migration_errors' );
        }
    }

    /**
     * Ordered list of schema migrations.
     * Each entry: [ 'key' => unique string, 'method' => private static method name ].
     * Keys are permanent — never rename or reorder existing entries.
     */
    private static function migrations(): array {
        return array(
            array( 'key' => 'visits_add_ip_hash',             'method' => 'mig_visits_add_ip_hash' ),
            array( 'key' => 'summary_drop_uq_post_date',      'method' => 'mig_summary_drop_uq_post_date' ),
            array( 'key' => 'goal_convs_add_idx_goal_date',   'method' => 'mig_goal_convs_add_idx_goal_date' ),
            array( 'key' => 'web_vitals_add_idx_post_date',   'method' => 'mig_web_vitals_add_idx_post_date' ),
            array( 'key' => 'visits_add_idx_visitor_country', 'method' => 'mig_visits_add_idx_visitor_country' ),
            array( 'key' => 'visits_drop_old_indexes',        'method' => 'mig_visits_drop_old_indexes' ),
            array( 'key' => 'visits_add_idx_visitor_date',    'method' => 'mig_visits_add_idx_visitor_date' ),
            array( 'key' => 'visits_drop_country_name',       'method' => 'mig_visits_drop_country_name' ),
            array( 'key' => 'visits_drop_entry_exit',         'method' => 'mig_visits_drop_entry_exit' ),
            array( 'key' => 'summary_add_aggregation_cols',   'method' => 'mig_summary_add_aggregation_cols' ),
            array( 'key' => 'web_vitals_float_to_mediumint',  'method' => 'mig_web_vitals_float_to_mediumint' ),
            array( 'key' => 'events_add_session_id',          'method' => 'mig_events_add_session_id' ),
            array( 'key' => 'visitors_drop_view_count',       'method' => 'mig_visitors_drop_view_count' ),
            array( 'key' => 'woo_orders_add_capture_cols',    'method' => 'mig_woo_orders_add_capture_cols' ),
            array( 'key' => 'woo_orders_add_shipping_cols',   'method' => 'mig_woo_orders_add_shipping_cols' ),
            array( 'key' => 'woo_events_add_type_visitor_idx','method' => 'mig_woo_events_add_type_visitor_idx' ),
            array( 'key' => 'woo_orders_add_first_referrer',  'method' => 'mig_woo_orders_add_first_referrer' ),
            array( 'key' => 'visits_drop_redundant_indexes',  'method' => 'mig_visits_drop_redundant_indexes' ),
            array( 'key' => 'visitor_summary_backfill',       'method' => 'mig_visitor_summary_backfill' ),
            array( 'key' => 'sessions_add_last_page',         'method' => 'mig_sessions_add_last_page' ),
            array( 'key' => 'woo_orders_add_refund_total',    'method' => 'mig_woo_orders_add_refund_total' ),
            array( 'key' => 'woo_summary_add_refunds',        'method' => 'mig_woo_summary_add_refunds' ),
            array( 'key' => 'visits_add_referrer_url',        'method' => 'mig_visits_add_referrer_url' ),
            array( 'key' => 'woo_orders_add_customer_hash',   'method' => 'mig_woo_orders_add_customer_hash' ),
            array( 'key' => 'visitors_add_suspected_bot',     'method' => 'mig_visitors_add_suspected_bot' ),
            array( 'key' => 'visits_add_human_input',         'method' => 'mig_visits_add_human_input' ),
            array( 'key' => 'woo_orders_scrub_payment_emails','method' => 'mig_woo_orders_scrub_payment_emails' ),
            array( 'key' => 'woo_events_add_customer_hash',   'method' => 'mig_woo_events_add_customer_hash' ),
            array( 'key' => 'visitors_add_bot_reason',        'method' => 'mig_visitors_add_bot_reason' ),
        );
    }

    /**
     * Add visits.human_input (DB v28) — 1 when the JS tracker observed a real
     * input-device signal (mouse move, key, wheel, pointer or touch) during the
     * visit. A positive human signal the behavioural bot scan uses to spare a
     * visitor from a suspected-bot flag: automated browsers that render a page
     * and click programmatically typically never emit these. Boolean only — no
     * coordinates or input contents are stored.
     */
    private static function mig_visits_add_human_input(): void {
        $table = self::visits_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // fresh installs get the column from install()
        }
        if ( ! self::col_exists( $table, 'human_input' ) ) {
            self::alter( "ALTER TABLE `{$table}` ADD COLUMN `human_input` TINYINT(1) NOT NULL DEFAULT 0 AFTER `last_active_at`" ); // phpcs:ignore
        }
    }

    /**
     * Scrub customer emails out of stored payment-method labels (privacy).
     * Some gateways write the payer's email into the order's payment-method
     * title ("PayPal (payer@example.com)"), and order capture stored that
     * title verbatim in woo_orders.payment_method — a customer email at rest
     * in an analytics table that must never hold one. Capture now sanitizes
     * at source (woo_sanitize_payment_label); this heals rows stored before
     * the fix. Distinct-value pass: one UPDATE per distinct dirty label, so
     * it is cheap and shared-hosting safe regardless of order count.
     */
    private static function mig_woo_orders_scrub_payment_emails(): void {
        global $wpdb;
        $table = self::woo_orders_table();
        if ( ! self::tbl_exists( $table ) || ! self::col_exists( $table, 'payment_method' ) ) {
            return; // no orders table / pre-capture schema — nothing to heal
        }
        // Emails ('@') or possible card fragments (any 4-digit run — no honest
        // gateway title needs one); the sanitizer leaves false positives alone.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $dirty = $wpdb->get_col( "SELECT DISTINCT payment_method FROM `{$table}` WHERE payment_method LIKE '%@%' OR payment_method REGEXP '[0-9]{4}'" );
        foreach ( $dirty ?: array() as $label ) {
            $wpdb->update(
                $table,
                array( 'payment_method' => self::woo_sanitize_payment_label( (string) $label ) ),
                array( 'payment_method' => (string) $label ),
                array( '%s' ),
                array( '%s' )
            );
        }
    }

    /**
     * Add visitors.suspected_bot (DB v27) — set by the daily behaviour scan
     * (GreenOrbStatistics_Bot_Scanner) when a visitor racks up many sessions on a
     * single page without ever producing an interaction event. Flag-only:
     * nothing is excluded from stats; reports render a badge.
     */
    private static function mig_visitors_add_suspected_bot(): void {
        $table = self::visitors_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // fresh installs get the column from install()
        }
        if ( ! self::col_exists( $table, 'suspected_bot' ) ) {
            self::alter( "ALTER TABLE `{$table}` ADD COLUMN `suspected_bot` TINYINT(1) NOT NULL DEFAULT 0 AFTER `last_seen`" ); // phpcs:ignore
        }
    }

    /**
     * Add visitors.bot_reason (DB v30) — which rule of the behaviour scan
     * flagged this visitor ('repeat_sessions' | 'single_burst'), so the reports
     * can show the owner the receipt rather than a bare badge. NULL for clean
     * visitors and for rows flagged before v30 (the reason isn't reconstructable
     * after the fact; those fall back to a generic label until the next scan
     * re-examines them).
     */
    private static function mig_visitors_add_bot_reason(): void {
        $table = self::visitors_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // fresh installs get the column from install()
        }
        if ( ! self::col_exists( $table, 'bot_reason' ) ) {
            self::alter( "ALTER TABLE `{$table}` ADD COLUMN `bot_reason` VARCHAR(20) DEFAULT NULL AFTER `suspected_bot`" ); // phpcs:ignore
        }
    }

    /**
     * Add woo_orders.customer_hash (DB v26) — a stable, salted hash of the order's
     * customer (registered user id, else billing email). Reserved for future
     * repeat-customer / lifetime-value reporting; never stores the raw email.
     */
    /**
     * Add woo_events.customer_hash (DB v29) — the same stable customer identity
     * already stored on woo_orders, so cart-to-purchase analysis can follow one
     * customer across months instead of a browser hash that rotates.
     *
     * Only populated for logged-in shoppers: a guest's email isn't known at
     * add-to-cart time, so their events keep NULL and fall back to visitor_hash.
     */
    private static function mig_woo_events_add_customer_hash(): void {
        $table = self::woo_events_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // fresh installs get the column from install()
        }
        if ( ! self::col_exists( $table, 'customer_hash' ) ) {
            self::alter( "ALTER TABLE `{$table}` ADD COLUMN `customer_hash` VARCHAR(64) DEFAULT NULL AFTER `visitor_hash`" ); // phpcs:ignore
            self::alter( "ALTER TABLE `{$table}` ADD KEY `idx_customer` (`customer_hash`)" ); // phpcs:ignore
        }
    }

    private static function mig_woo_orders_add_customer_hash(): void {
        $table = self::woo_orders_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // fresh installs get the column from install()
        }
        if ( ! self::col_exists( $table, 'customer_hash' ) ) {
            self::alter( "ALTER TABLE `{$table}` ADD COLUMN `customer_hash` VARCHAR(64) DEFAULT NULL AFTER `is_guest`" ); // phpcs:ignore
        }
    }

    /**
     * Add visits.referrer_url (DB v25) — stores the PATH of an external referring
     * page (query string always stripped at capture) for the opt-in "Top Referring
     * Pages" report. Nullable; only populated when the feature is enabled.
     */
    private static function mig_visits_add_referrer_url(): void {
        $table = self::visits_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // fresh installs get the column from install()
        }
        if ( ! self::col_exists( $table, 'referrer_url' ) ) {
            self::alter( "ALTER TABLE `{$table}` ADD COLUMN `referrer_url` VARCHAR(190) DEFAULT NULL AFTER `referrer_id`" ); // phpcs:ignore
        }
    }

    /**
     * Add last_post_id / last_page_type to the sessions table (DB v22) so
     * is_bounce can be based on DISTINCT pages: with raw page-view counting a
     * refresh increments page_count, so "page_count >= 2" would wrongly
     * un-bounce a single-page visit. The hit recorder compares the incoming
     * page against these columns and only clears is_bounce when it differs.
     */
    private static function mig_sessions_add_last_page(): void {
        $table = self::sessions_table();
        if ( ! self::tbl_exists( $table ) ) {
            return; // table is created with the columns by install()
        }
        if ( ! self::col_exists( $table, 'last_post_id' ) ) {
            self::alter( "ALTER TABLE {$table} ADD COLUMN last_post_id BIGINT(20) UNSIGNED DEFAULT NULL AFTER page_count" );
        }
        if ( ! self::col_exists( $table, 'last_page_type' ) ) {
            self::alter( "ALTER TABLE {$table} ADD COLUMN last_page_type VARCHAR(100) DEFAULT NULL AFTER last_post_id" );
        }
    }

    /**
     * Kick off the monthly unique-visitor rollup backfill (one bounded, time-
     * budgeted chunk) so year-on-year history starts populating right after the
     * upgrade. The nightly daily-summary cron resumes it in further chunks until
     * complete, so the upgrade request itself stays shared-hosting friendly.
     */
    private static function mig_visitor_summary_backfill(): void {
        self::backfill_visitor_summary();
    }

    // ── Migration helpers ────────────────────────────────────────────────────

    /** Returns true when the named table exists in the current DB. */
    private static function tbl_exists( string $table ): bool {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore
    }

    /** Returns true when $column exists in $table. */
    private static function col_exists( string $table, string $column ): bool {
        global $wpdb;
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return in_array( $column, $cols, true );
    }

    /** Returns true when $key_name exists as an index on $table. */
    private static function idx_exists( string $table, string $key_name ): bool {
        global $wpdb;
        // SHOW INDEX returns one row per column part; column 2 (0-indexed) is Key_name.
        $keys = $wpdb->get_col( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SHOW INDEX FROM `{$table}` WHERE Key_name = '{$key_name}'",
            2
        );
        return ! empty( $keys );
    }

    /**
     * Execute a raw ALTER TABLE statement.
     * Throws \RuntimeException on failure so run_migrations() can catch and record it.
     */
    private static function alter( string $sql ): void {
        global $wpdb;
        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ( $result === false ) {
            throw new \RuntimeException( esc_html( $wpdb->last_error ?: 'Unknown DB error' ) );
        }
    }

    // ── Individual migration methods ─────────────────────────────────────────

    /** Migration 1: visits — add ip_hash column + index. */
    private static function mig_visits_add_ip_hash(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::col_exists( $t, 'ip_hash' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `ip_hash` VARCHAR(64) DEFAULT NULL AFTER `visitor_hash`" ); // phpcs:ignore
        }
        if ( ! self::idx_exists( $t, 'idx_ip_hash' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_ip_hash` (`ip_hash`)" ); // phpcs:ignore
        }
    }

    /** Migration 2: summary — drop old unique key that conflicted with page_type column. */
    private static function mig_summary_drop_uq_post_date(): void {
        $t = self::summary_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( self::idx_exists( $t, 'uq_post_date' ) ) {
            self::alter( "ALTER TABLE `{$t}` DROP INDEX `uq_post_date`" ); // phpcs:ignore
        }
    }

    /** Migration 3: goal_conversions — add composite (goal_id, occurred_at) index. */
    private static function mig_goal_convs_add_idx_goal_date(): void {
        $t = self::goal_convs_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::idx_exists( $t, 'idx_goal_date' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_goal_date` (`goal_id`, `occurred_at`)" ); // phpcs:ignore
        }
    }

    /** Migration 4: web_vitals — add composite (post_id, recorded_at) index. */
    private static function mig_web_vitals_add_idx_post_date(): void {
        $t = self::web_vitals_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::idx_exists( $t, 'idx_post_date' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_post_date` (`post_id`, `recorded_at`)" ); // phpcs:ignore
        }
    }

    /** Migration 5: visits — add composite (visitor_hash, country_code) index. */
    private static function mig_visits_add_idx_visitor_country(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::idx_exists( $t, 'idx_visitor_country' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_visitor_country` (`visitor_hash`, `country_code`)" ); // phpcs:ignore
        }
    }

    /**
     * Migration 6: visits — drop three low-cardinality / rarely-queried indexes.
     * Each is dropped only if it still exists, so partial runs are safe.
     */
    private static function mig_visits_drop_old_indexes(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        foreach ( array( 'idx_entry', 'idx_exit', 'idx_city' ) as $idx ) {
            if ( self::idx_exists( $t, $idx ) ) {
                self::alter( "ALTER TABLE `{$t}` DROP INDEX `{$idx}`" ); // phpcs:ignore
            }
        }
    }

    /** Migration 7: visits — add composite (visitor_hash, visited_at) index for session reconstruction. */
    private static function mig_visits_add_idx_visitor_date(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::idx_exists( $t, 'idx_visitor_date' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_visitor_date` (`visitor_hash`, `visited_at`)" ); // phpcs:ignore
        }
    }

    /**
     * Visits — drop two single-column indexes made redundant by composites added
     * later: idx_post_id is the leftmost prefix of idx_post_date, and idx_visitor
     * of idx_visitor_date / idx_visitor_country. MySQL serves the single-column
     * lookups from those composites, so dropping these lightens every page-view
     * INSERT (one of the hottest write paths) with no read-side cost. Registered
     * last so the composites are guaranteed present; idempotent via idx_exists().
     */
    private static function mig_visits_drop_redundant_indexes(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        foreach ( array( 'idx_post_id', 'idx_visitor' ) as $idx ) {
            if ( self::idx_exists( $t, $idx ) ) {
                self::alter( "ALTER TABLE `{$t}` DROP INDEX `{$idx}`" ); // phpcs:ignore
            }
        }
    }

    /** Migration 8: visits — drop country_name column (name now derived from country_code via PHP). */
    private static function mig_visits_drop_country_name(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( self::col_exists( $t, 'country_name' ) ) {
            self::alter( "ALTER TABLE `{$t}` DROP COLUMN `country_name`" ); // phpcs:ignore
        }
    }

    /** Migration: woo_orders — payment method, tax, and guest-checkout capture columns (Phase 1b). */
    private static function mig_woo_orders_add_capture_cols(): void {
        $t = self::woo_orders_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::col_exists( $t, 'payment_method' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `payment_method` VARCHAR(100) DEFAULT NULL AFTER `utm_campaign`" ); // phpcs:ignore
        }
        if ( ! self::col_exists( $t, 'total_tax' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `total_tax` DECIMAL(15,4) DEFAULT NULL AFTER `payment_method`" ); // phpcs:ignore
        }
        if ( ! self::col_exists( $t, 'is_guest' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `is_guest` TINYINT(1) DEFAULT NULL AFTER `total_tax`" ); // phpcs:ignore
        }
    }

    /** Migration: woo_orders — per-order refunded amount, so reports can show net sales. */
    private static function mig_woo_orders_add_refund_total(): void {
        $t = self::woo_orders_table();
        if ( ! self::col_exists( $t, 'refund_total' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `refund_total` DECIMAL(15,4) DEFAULT NULL AFTER `order_total`" ); // phpcs:ignore
        }
    }

    /** Migration: woo_summary — daily refunded total, so the rollup carries net sales for year-on-year. */
    private static function mig_woo_summary_add_refunds(): void {
        $t = self::woo_summary_table();
        if ( ! self::col_exists( $t, 'refunds' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `refunds` DECIMAL(15,4) NOT NULL DEFAULT 0 AFTER `revenue`" ); // phpcs:ignore
        }
    }

    /** Migration: woo_orders — shipping total + method capture columns (Phase 1b). */
    private static function mig_woo_orders_add_shipping_cols(): void {
        $t = self::woo_orders_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::col_exists( $t, 'shipping_total' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `shipping_total` DECIMAL(15,4) DEFAULT NULL AFTER `is_guest`" ); // phpcs:ignore
        }
        if ( ! self::col_exists( $t, 'shipping_method' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `shipping_method` VARCHAR(100) DEFAULT NULL AFTER `shipping_total`" ); // phpcs:ignore
        }
    }

    /** Migration: woo_events — covering index (event_type, visitor_hash, occurred_at)
     *  for the abandoned-cart aggregation (2.5 s → 0.45 s on a 1M-event store). */
    private static function mig_woo_events_add_type_visitor_idx(): void {
        $t = self::woo_events_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::idx_exists( $t, 'idx_type_visitor_time' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_type_visitor_time` (`event_type`, `visitor_hash`, `occurred_at`)" ); // phpcs:ignore
        }
    }

    /** Migration: woo_orders — first-touch referrer captured at order time, so the
     *  attribution report stays order-only (a live visits scan was ~3 s on 1M rows). */
    private static function mig_woo_orders_add_first_referrer(): void {
        $t = self::woo_orders_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::col_exists( $t, 'first_referrer_id' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `first_referrer_id` BIGINT(20) UNSIGNED DEFAULT NULL AFTER `referrer_id`" ); // phpcs:ignore
        }
    }

    /**
     * Migration 9: visits — drop is_entry / is_exit columns.
     * Session table now owns entry/exit tracking; these columns are redundant.
     */
    private static function mig_visits_drop_entry_exit(): void {
        $t = self::visits_table();
        if ( ! self::tbl_exists( $t ) ) return;
        foreach ( array( 'is_entry', 'is_exit' ) as $col ) {
            if ( self::col_exists( $t, $col ) ) {
                self::alter( "ALTER TABLE `{$t}` DROP COLUMN `{$col}`" ); // phpcs:ignore
            }
        }
    }

    /** Migration 10: summary — add new_visitors, direct_views, desktop_views aggregation columns. */
    private static function mig_summary_add_aggregation_cols(): void {
        $t = self::summary_table();
        if ( ! self::tbl_exists( $t ) ) return;
        $defs = array(
            'new_visitors'  => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER `unique_visitors`",
            'direct_views'  => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER `referrer_views`",
            'desktop_views' => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER `mobile_views`",
        );
        foreach ( $defs as $col => $def ) {
            if ( ! self::col_exists( $t, $col ) ) {
                self::alter( "ALTER TABLE `{$t}` ADD COLUMN `{$col}` {$def}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
        }
    }

    /**
     * Migration 11: web_vitals — change FLOAT metric columns to MEDIUMINT UNSIGNED.
     * FLOAT introduced rounding artefacts; milliseconds fit in MEDIUMINT (max ~4.7 hrs).
     * Only runs the MODIFY when the column is still typed as FLOAT.
     */
    private static function mig_web_vitals_float_to_mediumint(): void {
        global $wpdb;
        $t = self::web_vitals_table();
        if ( ! self::tbl_exists( $t ) ) return;
        $col_rows = $wpdb->get_results( "SHOW COLUMNS FROM `{$t}`" ); // phpcs:ignore
        $type_map = array();
        foreach ( $col_rows as $row ) {
            $type_map[ $row->Field ] = strtolower( $row->Type );
        }
        foreach ( array( 'lcp_ms', 'ttfb_ms', 'inp_ms' ) as $col ) {
            if ( isset( $type_map[ $col ] ) && strpos( $type_map[ $col ], 'float' ) !== false ) {
                self::alter( "ALTER TABLE `{$t}` MODIFY COLUMN `{$col}` MEDIUMINT UNSIGNED DEFAULT NULL" ); // phpcs:ignore
            }
        }
    }

    /** Migration 12: events — add session_id column + index (links events to their parent session). */
    private static function mig_events_add_session_id(): void {
        $t = self::events_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( ! self::col_exists( $t, 'session_id' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD COLUMN `session_id` BIGINT(20) UNSIGNED DEFAULT NULL AFTER `visit_id`" ); // phpcs:ignore
        }
        if ( ! self::idx_exists( $t, 'idx_session' ) ) {
            self::alter( "ALTER TABLE `{$t}` ADD KEY `idx_session` (`session_id`)" ); // phpcs:ignore
        }
    }

    /**
     * Migration 13: visitors — drop redundant view_count column.
     * All-time totals are computed on demand via COUNT(*) on the visits table.
     */
    private static function mig_visitors_drop_view_count(): void {
        $t = self::visitors_table();
        if ( ! self::tbl_exists( $t ) ) return;
        if ( self::col_exists( $t, 'view_count' ) ) {
            self::alter( "ALTER TABLE `{$t}` DROP COLUMN `view_count`" ); // phpcs:ignore
        }
    }


    // ── Migration: post meta → visits table ────────────────────────────
    //
    // Reads the old greenorb_statistics_view_count post meta values and inserts
    // synthetic visit rows so historical totals are preserved.
    // Each old count becomes one "bulk import" row with a visitor_hash
    // of 'migrated' so it can be identified / excluded if needed.
    // Runs once on activation; subsequent runs are skipped if already done.

    public static function migrate_from_meta() {
        global $wpdb;

        // Skip if migration already done
        if ( get_option( 'greenorb_statistics_meta_migrated' ) ) {
            return;
        }

        $posts_with_meta = $wpdb->get_results(
            "SELECT post_id, meta_value
             FROM {$wpdb->postmeta}
             WHERE meta_key = 'greenorb_statistics_view_count'
               AND meta_value > 0"
        );

        if ( empty( $posts_with_meta ) ) {
            update_option( 'greenorb_statistics_meta_migrated', true );
            return;
        }

        $visits_table   = self::visits_table();
        $summary_table  = self::summary_table();
        $migration_date = current_time( 'mysql' );
        $summary_day    = current_time( 'Y-m-d' );

        foreach ( $posts_with_meta as $row ) {
            $post_id = (int) $row->post_id;
            $count   = (int) $row->meta_value;

            if ( $count <= 0 ) continue;

            // Insert one synthetic visit row representing the migrated total.
            // We don't create thousands of fake rows — just one with the count
            // stored in the summary table instead.
            $wpdb->insert(
                $visits_table,
                array(
                    'post_id'      => $post_id,
                    'visited_at'   => $migration_date,
                    'visitor_hash' => 'migrated',
                    'referrer_id'  => null,
                    'device_type'  => 'unknown',
                    'browser'      => 'unknown',
                ),
                array( '%d', '%s', '%s', null, '%s', '%s' )
            );

            // Write the full historical count into the summary table
            // so totals are accurate from day one.
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$summary_table}
                    (post_id, summary_date, total_views, unique_visitors)
                 VALUES (%d, %s, %d, %d)
                 ON DUPLICATE KEY UPDATE
                    total_views     = total_views     + VALUES(total_views),
                    unique_visitors = unique_visitors + VALUES(unique_visitors)",
                $post_id, $summary_day, $count, $count
            ) );
        }

        update_option( 'greenorb_statistics_meta_migrated', true );
    }


    /**
     * Ensure search_engine_name column exists and backfill existing referrer rows.
     * Called on every upgrade path to DB version 14+.
     * Safe to run multiple times — ADD COLUMN is skipped if column already exists,
     * and the UPDATE only touches rows that still have an empty engine name.
     */
    public static function backfill_search_engine_names(): void {
        global $wpdb;
        $table = self::referrers_table();

        // ── Step 1: guarantee the column exists ──────────────────────────
        // dbDelta can fail to add columns to existing tables in some MySQL/WP
        // combinations. An explicit SHOW COLUMNS + ALTER TABLE is bulletproof.
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore
        if ( ! in_array( 'search_engine_name', $cols, true ) ) {
            $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `search_engine_name` VARCHAR(50) NOT NULL DEFAULT '' AFTER `referrer_type`" ); // phpcs:ignore
            $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `idx_engine` (`search_engine_name`)" ); // phpcs:ignore
        }

        // ── Step 2: backfill rows that are typed 'search' but have no name ──
        if ( ! class_exists( 'GreenOrbStatistics_Search_Engines' ) ) return;

        $rows = $wpdb->get_results(
            "SELECT id, referrer_host FROM `{$table}`
             WHERE referrer_type = 'search'
               AND search_engine_name = ''"
        ); // phpcs:ignore

        if ( empty( $rows ) ) return;

        foreach ( $rows as $row ) {
            $name = GreenOrbStatistics_Search_Engines::get_name( $row->referrer_host );
            if ( $name === '' ) continue;

            $wpdb->update(
                $table,
                array( 'search_engine_name' => $name ),
                array( 'id' => (int) $row->id ),
                array( '%s' ),
                array( '%d' )
            );
        }
    }


    /**
     * Backfill ai_tool_name for existing AI-typed referrer rows, and add
     * the ai_tool_name column if it doesn't exist yet (belt-and-suspenders
     * against dbDelta column-addition failures).
     *
     * Also re-classifies rows that were stored as 'other' but should now be
     * 'ai' (handles hosts stored before AI classification was introduced).
     */
    public static function backfill_ai_tool_names(): void {
        global $wpdb;
        $table = self::referrers_table();

        // ── Step 1: guarantee the column exists ──────────────────────────
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore
        if ( ! in_array( 'ai_tool_name', $cols, true ) ) {
            $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `ai_tool_name` VARCHAR(50) NOT NULL DEFAULT '' AFTER `search_engine_name`" ); // phpcs:ignore
            $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `idx_ai_tool` (`ai_tool_name`)" ); // phpcs:ignore
        }

        if ( ! class_exists( 'GreenOrbStatistics_AI_Tools' ) ) return;

        // ── Step 2: re-classify 'other' rows that should be 'ai' ─────────
        $other_rows = $wpdb->get_results(
            "SELECT id, referrer_host FROM `{$table}` WHERE referrer_type = 'other'"
        ); // phpcs:ignore
        foreach ( $other_rows as $row ) {
            $tool = GreenOrbStatistics_AI_Tools::get_name( $row->referrer_host );
            if ( $tool === '' ) continue;
            $wpdb->update(
                $table,
                array( 'referrer_type' => 'ai', 'ai_tool_name' => $tool ),
                array( 'id' => (int) $row->id ),
                array( '%s', '%s' ),
                array( '%d' )
            );
        }

        // ── Step 3: fill ai_tool_name for existing 'ai' rows with no name ─
        $ai_rows = $wpdb->get_results(
            "SELECT id, referrer_host FROM `{$table}` WHERE referrer_type = 'ai' AND ai_tool_name = ''"
        ); // phpcs:ignore
        foreach ( $ai_rows as $row ) {
            $tool = GreenOrbStatistics_AI_Tools::get_name( $row->referrer_host );
            if ( $tool === '' ) continue;
            $wpdb->update(
                $table,
                array( 'ai_tool_name' => $tool ),
                array( 'id' => (int) $row->id ),
                array( '%s' ),
                array( '%d' )
            );
        }
    }

    /**
     * AI tool views grouped by tool name.
     * Returns rows ordered by view_count DESC.
     */
    public static function get_ai_tool_breakdown( string $from, string $to ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        // Guard: column must exist before querying it.
        static $ai_col_checked = null;
        if ( $ai_col_checked === null ) {
            $cols          = $wpdb->get_col( "SHOW COLUMNS FROM `{$referrers}`" ); // phpcs:ignore
            $ai_col_checked = in_array( 'ai_tool_name', $cols, true );
        }
        if ( ! $ai_col_checked ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.ai_tool_name,
                    COUNT(v.id)                    AS view_count,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND r.referrer_type = 'ai'
               AND r.ai_tool_name != ''
             GROUP BY r.ai_tool_name
             ORDER BY view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return $rows ?: array();
    }


    /**
     * Backfill social_platform_name for existing social-typed referrer rows,
     * add the column if missing, and fix 'other' rows mis-classified before
     * the social platform registry existed (e.g. Pinterest stored as 'other').
     */
    public static function backfill_social_platform_names(): void {
        global $wpdb;
        $table = self::referrers_table();

        // ── Step 1: guarantee the column exists ──────────────────────────
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore
        if ( ! in_array( 'social_platform_name', $cols, true ) ) {
            $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `social_platform_name` VARCHAR(50) NOT NULL DEFAULT '' AFTER `ai_tool_name`" ); // phpcs:ignore
            $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `idx_social` (`social_platform_name`)" ); // phpcs:ignore
        }

        if ( ! class_exists( 'GreenOrbStatistics_Social_Platforms' ) ) return;

        // ── Step 2: re-classify 'other' rows that should be 'social' ─────
        $other_rows = $wpdb->get_results(
            "SELECT id, referrer_host FROM `{$table}` WHERE referrer_type = 'other'"
        ); // phpcs:ignore
        foreach ( $other_rows as $row ) {
            $platform = GreenOrbStatistics_Social_Platforms::get_name( $row->referrer_host );
            if ( $platform === '' ) continue;
            $wpdb->update(
                $table,
                array( 'referrer_type' => 'social', 'social_platform_name' => $platform ),
                array( 'id' => (int) $row->id ),
                array( '%s', '%s' ),
                array( '%d' )
            );
        }

        // ── Step 3: fill social_platform_name for existing 'social' rows ─
        $social_rows = $wpdb->get_results(
            "SELECT id, referrer_host FROM `{$table}` WHERE referrer_type = 'social' AND social_platform_name = ''"
        ); // phpcs:ignore
        foreach ( $social_rows as $row ) {
            $platform = GreenOrbStatistics_Social_Platforms::get_name( $row->referrer_host );
            if ( $platform === '' ) continue;
            $wpdb->update(
                $table,
                array( 'social_platform_name' => $platform ),
                array( 'id' => (int) $row->id ),
                array( '%s' ),
                array( '%d' )
            );
        }
    }

    /**
     * Social platform views grouped by platform name.
     */
    public static function get_social_platform_breakdown( string $from, string $to ): array {
        global $wpdb;
        $visits    = self::visits_table();
        $referrers = self::referrers_table();

        static $social_col_checked = null;
        if ( $social_col_checked === null ) {
            $cols               = $wpdb->get_col( "SHOW COLUMNS FROM `{$referrers}`" ); // phpcs:ignore
            $social_col_checked = in_array( 'social_platform_name', $cols, true );
        }
        if ( ! $social_col_checked ) return array();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.social_platform_name,
                    COUNT(v.id)                    AS view_count,
                    COUNT(DISTINCT v.visitor_hash) AS unique_visitors
             FROM {$visits} v
             INNER JOIN {$referrers} r ON v.referrer_id = r.id
             WHERE v.visited_at BETWEEN %s AND %s
               AND v.visitor_hash != 'migrated'
               AND r.referrer_type = 'social'
               AND r.social_platform_name != ''
             GROUP BY r.social_platform_name
             ORDER BY view_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return $rows ?: array();
    }


}
