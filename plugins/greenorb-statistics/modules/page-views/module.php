<?php
/**
 * GreenOrbStatistics — Page Views Module
 *
 * Responsibilities:
 *   - Enqueue the JS tracker on single post pages
 *   - Handle hits via REST API (cache-compatible) with admin-ajax fallback
 *   - Write raw visit data into greenorb_statistics_visits
 *   - Update greenorb_statistics_visitors (new vs returning)
 *   - Schedule and run the daily summary aggregation cron
 *   - Schedule and run the data pruning cron
 *   - Show the Views column in the WP Posts admin list
 *   - Also updates the legacy post meta (greenorb_statistics_view_count) so the
 *     Popular Posts module can still order by it without a heavy JOIN
 *
 * Cache compatibility:
 *   Full-page cache plugins (WP Rocket, LiteSpeed, W3TC, etc.) serve
 *   cached HTML and bypass wp-admin/admin-ajax.php. The REST endpoint
 *   POST /wp-json/greenorb-statistics/v1/hit is not cached and works on every
 *   page load regardless of cache state. The JS tracker uses REST by
 *   default and falls back to admin-ajax only when the REST URL is
 *   unavailable. A per-post per-day HMAC token (not a time-limited WP
 *   nonce) authenticates the REST request so it remains valid even when
 *   the page HTML was cached hours ago.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_PageViews_Module implements GreenOrbStatistics_Module {

    // ── Lifecycle ───────────────────────────────────────────────────────

    public static function activate(): void {
        if ( ! wp_next_scheduled( 'greenorb_statistics_daily_summary' ) ) {
            // Run at 01:00 site time each day to aggregate the previous day
            wp_schedule_event( strtotime( 'tomorrow 01:00:00' ), 'daily', 'greenorb_statistics_daily_summary' );
        }
        if ( ! wp_next_scheduled( 'greenorb_statistics_prune_visits' ) ) {
            wp_schedule_event( strtotime( 'tomorrow 02:00:00' ), 'weekly', 'greenorb_statistics_prune_visits' );
        }
        // Session closing is NOT scheduled: it runs opportunistically via
        // GreenOrbStatistics_Job_Runner (a sub-daily cron would trip Site Health's
        // "late cron event" check, and with no traffic there is nothing to close).
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook( 'greenorb_statistics_daily_summary' );
        wp_clear_scheduled_hook( 'greenorb_statistics_prune_visits' );
        wp_clear_scheduled_hook( 'greenorb_statistics_close_sessions' );
    }

    public static function init(): void {
        // Front-end tracking script
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tracker' ) );

        // REST API hit endpoint (cache-compatible — preferred path)
        add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );

        // Admin-ajax fallback (non-cached sites, or if REST is disabled)
        add_action( 'wp_ajax_greenorb_statistics_record_view',        array( __CLASS__, 'ajax_record_view' ) );
        add_action( 'wp_ajax_nopriv_greenorb_statistics_record_view', array( __CLASS__, 'ajax_record_view' ) );

        // Cron callbacks — routed through the Job Runner so the cron path and the
        // opportunistic (self-healing) path share one last-run stamp per job.
        add_action( 'greenorb_statistics_daily_summary', static function () { GreenOrbStatistics_Job_Runner::run( 'daily_summary' ); } );
        add_action( 'greenorb_statistics_prune_visits',  static function () { GreenOrbStatistics_Job_Runner::run( 'prune_visits' ); } );

        // v2.21.0: session closing moved to the Job Runner (opportunistic, no
        // cron). Clear the legacy 30-minute event once on sites upgrading from
        // older versions — its custom schedule no longer exists.
        if ( wp_next_scheduled( 'greenorb_statistics_close_sessions' ) ) {
            wp_clear_scheduled_hook( 'greenorb_statistics_close_sessions' );
        }

        // Admin list columns — posts and pages (built-in)
        add_filter( 'manage_posts_columns',              array( __CLASS__, 'add_views_column' ) );
        add_action( 'manage_posts_custom_column',        array( __CLASS__, 'render_views_column' ), 10, 2 );
        add_filter( 'manage_edit-post_sortable_columns', array( __CLASS__, 'sortable_views_column' ) );
        add_filter( 'manage_pages_columns',              array( __CLASS__, 'add_views_column' ) );
        add_action( 'manage_pages_custom_column',        array( __CLASS__, 'render_views_column' ), 10, 2 );
        add_filter( 'manage_edit-page_sortable_columns', array( __CLASS__, 'sortable_views_column' ) );
        add_action( 'pre_get_posts',                     array( __CLASS__, 'sort_by_views' ) );

        // Admin list columns — public custom post types.
        // Deferred to priority 999 so all CPTs are registered before we hook.
        add_action( 'init', array( __CLASS__, 'register_cpt_columns' ), 999 );

        // Exclude-me cookie (opt-in): mark excluded-role users' browsers so
        // their LOGGED-OUT visits are skipped too. Runs directly — init() is
        // itself called on the 'init' action, before headers are sent.
        self::maybe_set_exclude_cookie();
    }

    /**
     * Set a long-lived "exclude this browser" cookie for logged-in users in an
     * excluded role, when the opt-in setting is enabled.
     *
     * Role exclusion only works while logged in, and IP exclusion is unreliable
     * for staff on dynamic IPs — but site owners constantly view their own site
     * logged out, polluting the stats. The cookie keeps the browser excluded
     * across logouts. Enforcement happens server-side in record_view() (the
     * /hit request carries cookies), so it works behind full-page caching where
     * the tracker script is baked into cached HTML. Disabling the setting
     * immediately re-includes those browsers — the cookie is then ignored.
     */
    public static function maybe_set_exclude_cookie(): void {
        if ( ! get_option( 'greenorb_statistics_exclude_cookie', 0 ) ) return;
        if ( ! is_user_logged_in() || isset( $_COOKIE['greenorb_statistics_exclude_me'] ) ) return;
        if ( headers_sent() ) return;
        if ( ! class_exists( 'GreenOrbStatistics_Privacy' ) || ! GreenOrbStatistics_Privacy::is_user_role_excluded() ) return;

        setcookie(
            'greenorb_statistics_exclude_me',
            '1',
            time() + YEAR_IN_SECONDS,
            ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? COOKIEPATH : '/',
            defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : ''
        );
        $_COOKIE['greenorb_statistics_exclude_me'] = '1'; // visible to checks later this request
    }


    // ── Front-end: enqueue tracker ──────────────────────────────────────

    public static function enqueue_tracker(): void {
        if ( GreenOrbStatistics_Privacy::is_user_role_excluded() ) return;
        if ( is_preview() ) return;
        if ( GreenOrbStatistics_GDPR::is_do_not_track() ) return;
        // Consent gate, checked here and not only in record_view(). Refusing to
        // store the hit is not enough on its own: without this the tracker still
        // ships to a visitor who declined and still calls /hit, just to be turned
        // away. No effect in the default anonymous mode, where may_track() is
        // always true — this only tightens strict mode.
        if ( ! GreenOrbStatistics_Privacy::may_track() ) return;

        // Detect what kind of page this is (singular, archive, search, etc.)
        $page = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::detect() : null;
        if ( ! $page ) return;

        $post_id   = $page['post_id'];
        $page_type = $page['page_type'];

        // Search query — only populated on is_search() pages.  Decoded
        // server-side because WordPress already parsed $_GET['s'] and
        // normalised character encoding.  Capped to the column width.
        $search_query = '';
        if ( is_search() ) {
            $raw = get_search_query();
            if ( is_string( $raw ) && $raw !== '' ) {
                $search_query = mb_substr( $raw, 0, 255 );
            }
        }

        // Requested URL — captured for every page view. The Broken Pages report
        // uses it for 404 paths, and the Sessions table uses it to populate
        // entry_url / exit_url so the Entry Page column shows real URLs.
        // We read the server-side path (already parsed by the web server, no
        // injection risk) and sanitize it.
        $requested_path = '';
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unslashed here; the path is extracted with wp_parse_url() and run through sanitize_text_field() below.
            $raw_uri = wp_unslash( $_SERVER['REQUEST_URI'] );
            $path    = (string) wp_parse_url( $raw_uri, PHP_URL_PATH );
            if ( $path !== '' && $path !== false ) {
                $requested_path = mb_substr( sanitize_text_field( $path ), 0, 512 );
            }
        }

        wp_register_script( 'greenorb-stats', false, array(), GREENORB_STATISTICS_VERSION, true );
        wp_enqueue_script( 'greenorb-stats' );

        // View cooldown (seconds) — how long before a repeat view of the SAME
        // page by the same browser counts again. This is deliberately separate
        // from GREENORB_STATISTICS_COOLDOWN: that constant defines the 30-minute SESSION
        // window (idle timeout, live-now, WooCommerce attribution) and is not
        // affected by this setting. The default of 2s counts every genuine page
        // load (raw pageviews, like most analytics tools) while still absorbing
        // prefetches and double-fires. Set to 1800 in Settings to restore the
        // old "once per page per visit" behaviour.
        $view_cooldown = (int) get_option( 'greenorb_statistics_view_cooldown', 2 );
        $view_cooldown = max( 0, min( 86400, $view_cooldown ) );
        $view_cooldown = (int) apply_filters( 'greenorb_statistics_view_cooldown', $view_cooldown );

        wp_localize_script( 'greenorb-stats', 'greenorbStatisticsData', array(
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'restUrl'      => rest_url( 'greenorb-statistics/v1/hit' ),
            'durUrl'       => rest_url( 'greenorb-statistics/v1/duration' ),
            // Events endpoint — forwarded to the events tracker via the
            // visit-ready CustomEvent so they share a single source of truth.
            'eventUrl'     => rest_url( 'greenorb-statistics/v1/event' ),
            'nonce'        => wp_create_nonce( 'greenorb_statistics_record_view' ),
            'token'        => self::generate_page_token( $post_id, $page_type ),
            'postId'       => $post_id,
            'pageType'     => $page_type,
            'cooldown'     => $view_cooldown,
            // Engaged-time idle gate: visible seconds only count within this many
            // seconds of the visitor's last input-device event (pointer/key/wheel/touch)
            // or while embedded media is playing. 0 disables the gate (pre-2.25
            // behaviour: any visible tab accumulates time).
            'idleGrace'    => max( 0, min( 600, (int) apply_filters( 'greenorb_statistics_idle_grace_seconds', 60 ) ) ),
            'searchQuery'   => $search_query,
            'requestedPath' => $requested_path,
            // Cookie-based UUID tracking (admin toggle + consent-gated)
            'consentGiven' => get_option( 'greenorb_statistics_enable_cookies', true )
                ? ( class_exists( 'GreenOrbStatistics_Privacy' ) ? (int) GreenOrbStatistics_Privacy::has_consent() : 1 )
                : 0,
            'cookieName'   => GreenOrbStatistics_GDPR::COOKIE_NAME,
            // Browser storage for the view cooldown (admin toggle). Off → the
            // tracker never reads or writes localStorage.
            'useStorage'   => get_option( 'greenorb_statistics_enable_local_storage', true ) ? 1 : 0,
        ) );

        wp_add_inline_script( 'greenorb-stats', self::tracker_js() );
    }

    private static function tracker_js(): string {
        return <<<'JS'
(function () {
    var d = window.greenorbStatisticsData;
    if (!d || (!d.postId && !d.pageType)) return;

    // ── Early bot abort ───────────────────────────────────────────────────
    // Kill the request before anything is sent — no server hit at all.
    if (navigator.webdriver) return;
    // Cheap UA pre-filter for crawlers and audit tools that execute JS
    // (Lighthouse, GTmetrix, SEO spiders) — they abort before any network
    // request, saving a doomed round-trip. Deliberately conservative: named
    // tools and unambiguous tokens only, never a bare "bot" (real devices like
    // Cubot phones carry "bot" in their UA). Server-side detection remains
    // authoritative for everything that slips past.
    if (/crawler|spider|crawling|headless|lighthouse|gtmetrix|pingdom|slurp|googlebot|bingbot|yandex|baidu|duckduckbot|ahrefsbot|semrushbot|petalbot|bytespider/i.test(navigator.userAgent)) return;

    // ── Prerender gate ────────────────────────────────────────────────────
    // Speculation-Rules prerenders execute JS before the visitor ever sees the
    // page. Legacy API: visibilityState === 'prerender' (never count). Modern
    // Chrome instead exposes document.prerendering and fires
    // 'prerenderingchange' when the prerendered page is actually shown — so we
    // defer counting to activation, and a discarded prerender is never counted.
    if (document.visibilityState === 'prerender') return;
    if (document.prerendering) {
        document.addEventListener('prerenderingchange', greenorbStart, { once: true });
    } else {
        greenorbStart();
    }

    function greenorbStart() {

    // ── Cookie helpers ────────────────────────────────────────────────────
    function getCookie(name) {
        var match = document.cookie.match(
            new RegExp('(?:^|; )' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)')
        );
        return match ? decodeURIComponent(match[1]) : '';
    }
    function setCookie(name, value, maxAge) {
        var s = name + '=' + encodeURIComponent(value)
              + '; max-age=' + maxAge + '; path=/; SameSite=Lax';
        if (location.protocol === 'https:') s += '; Secure';
        document.cookie = s;
    }
    function generateUUID() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        // Fallback for browsers without randomUUID — use getRandomValues for
        // cryptographic randomness rather than Math.random().
        var b = new Uint8Array(16);
        window.crypto.getRandomValues(b);
        b[6] = (b[6] & 0x0f) | 0x40; // version 4
        b[8] = (b[8] & 0x3f) | 0x80; // variant bits
        return Array.from(b).map(function(v, i) {
            var h = v.toString(16).padStart(2, '0');
            return (i === 4 || i === 6 || i === 8 || i === 10) ? '-' + h : h;
        }).join('');
    }

    // ── Step 1: UUID cookie ───────────────────────────────────────────────
    // Set before the cooldown check so the cookie always exists, even on
    // pages where we skip counting this visit.
    var cookieName = d.cookieName || 'greenorb_statistics_visitor';
    // wp_localize_script turns every value into a string, so "no consent"
    // arrives as "0" — which is truthy. Compare explicitly, never by truthiness.
    if (String(d.consentGiven) === '1') {
        var uuid = getCookie(cookieName);
        if (!uuid) {
            uuid = generateUUID();
            setCookie(cookieName, uuid, 365 * 24 * 60 * 60);
        }
    } else {
        // Feature disabled or no consent — expire any cookie that may still
        // be present from a previous session when the feature was enabled.
        if (getCookie(cookieName)) {
            setCookie(cookieName, '', 0);
        }
    }

    // ── Step 2: Rate-limit check ──────────────────────────────────────────
    // 404 pages all share page_type='404' so we use the actual path as the
    // storage key — otherwise hitting two different broken URLs would suppress
    // the second count within the same cooldown window.
    var storageKey = 'greenorb_statistics_viewed_'
        + (d.pageType === '404'
            ? '404_' + (d.requestedPath || window.location.pathname || '404')
            : (d.pageType !== 'single' ? d.pageType : d.postId));
    var now        = Math.floor(Date.now() / 1000);
    // Same "0" is truthy trap as consentGiven. Missing (a page cached before
    // the setting existed) means on, which is how it behaved then.
    var useStorage = String(d.useStorage) !== '0';
    if (useStorage) {
        try {
            var last = parseInt(localStorage.getItem(storageKey) || '0', 10);
            if (last && (now - last) < parseInt(d.cooldown, 10)) return;
        } catch (e) { /* localStorage unavailable — count anyway */ }
    } else {
        // Switched off: clear any cooldown notes left from when it was on.
        try {
            for (var si = localStorage.length - 1; si >= 0; si--) {
                var sk = localStorage.key(si);
                if (sk && sk.indexOf('greenorb_statistics_viewed_') === 0) localStorage.removeItem(sk);
            }
        } catch (e) {}
    }

    // ── Step 3: Send the hit ──────────────────────────────────────────────
    var ref     = encodeURIComponent(document.referrer || '');
    var touch   = navigator.maxTouchPoints || 0;
    var scrW    = screen.width  || 0;
    var scrH    = screen.height || 0;
    // Timezone offset in minutes (JS returns minutes *west* of UTC, so negate
    // to get the conventional "minutes east of UTC" used by most APIs).
    var tzOff   = -(new Date()).getTimezoneOffset();
    // navigator.languages gives an array of preferred languages; headless
    // browsers often report length 0. Only capture a positive count — omit
    // the field entirely when unavailable so the server skips the check
    // rather than treating a missing API as a bot signal.
    var langCount  = (navigator.languages && navigator.languages.length > 0)
                    ? navigator.languages.length : null;
    // Send the webdriver flag as part of the payload so the server can apply
    // its own check. Stealth-mode headless browsers (Playwright default,
    // Puppeteer with AutomationControlled disabled) suppress this property,
    // so the client-side early abort above may not catch them — the server
    // validates the value it actually receives and treats missing/true as a
    // bot signal independently.
    var webdriver  = (navigator.webdriver === true) ? 1 : 0;

    // ── UTM parameter capture ─────────────────────────────────────────────
    // Read from the URL *at runtime* rather than trusting a server-side
    // snapshot, because full-page caches will serve the same cached HTML
    // to visitors with different query strings.  URLSearchParams is
    // available everywhere we care about (IE11 is unsupported anyway).
    var utm = { source: '', medium: '', campaign: '', term: '', content: '' };
    var hasGclid  = 0;
    var hasFbclid = 0;
    var fspSid    = 0;
    try {
        var qs = new URLSearchParams(window.location.search);
        utm.source   = (qs.get('utm_source')   || '').slice(0, 100);
        utm.medium   = (qs.get('utm_medium')   || '').slice(0, 100);
        utm.campaign = (qs.get('utm_campaign') || '').slice(0, 100);
        utm.term     = (qs.get('utm_term')     || '').slice(0, 100);
        utm.content  = (qs.get('utm_content')  || '').slice(0, 100);
        // Click-ID parameters: present only on paid-traffic landing pages.
        // gclid  = Google Ads auto-tagging
        // fbclid = Facebook / Instagram Ads
        hasGclid  = qs.has('gclid')  ? 1 : 0;
        hasFbclid = qs.has('fbclid') ? 1 : 0;
        // FS-Poster tracking ID — appended automatically to every link
        // shared by the FS-Poster social auto-posting plugin. Encodes the
        // schedule ID which maps to a specific social network channel.
        fspSid    = parseInt(qs.get('fsp_sid') || '0', 10) || 0;
    } catch (e) { /* URLSearchParams unsupported — skip UTM capture */ }

    // Search query comes from the server (already URL-decoded) so we
    // just pass it through verbatim.
    var searchQ       = d.searchQuery    || '';
    var requestedPath = d.requestedPath  || '';

    function utmBody() {
        return '&utm_source='     + encodeURIComponent(utm.source)
             + '&utm_medium='     + encodeURIComponent(utm.medium)
             + '&utm_campaign='   + encodeURIComponent(utm.campaign)
             + '&utm_term='       + encodeURIComponent(utm.term)
             + '&utm_content='    + encodeURIComponent(utm.content)
             + '&has_gclid='      + hasGclid
             + '&has_fbclid='     + hasFbclid
             + '&fsp_sid='        + fspSid
             + '&search_query='   + encodeURIComponent(searchQ)
             + '&requested_url='  + encodeURIComponent(requestedPath);
    }

    var useRest = !!(d.restUrl && d.token);
    var hitUrl, hitBody;

    if (useRest) {
        hitUrl  = d.restUrl;
        hitBody = 'post_id=' + encodeURIComponent(d.postId)
                + '&token='      + encodeURIComponent(d.token)
                + '&page_type='  + encodeURIComponent(d.pageType || 'single')
                + '&ref='        + ref
                + '&touch='      + touch
                + '&screen_w='   + scrW
                + '&screen_h='   + scrH
                + '&tz_offset='  + tzOff
                + '&webdriver='  + webdriver
                + (langCount !== null ? '&lang_count=' + langCount : '')
                + utmBody();
    } else {
        hitUrl  = d.ajaxUrl;
        hitBody = 'action=greenorb_statistics_record_view'
                + '&nonce='      + encodeURIComponent(d.nonce)
                + '&post_id='    + encodeURIComponent(d.postId)
                + '&page_type='  + encodeURIComponent(d.pageType || 'single')
                + '&ref='        + ref
                + '&touch='      + touch
                + '&screen_w='   + scrW
                + '&screen_h='   + scrH
                + '&tz_offset='  + tzOff
                + '&webdriver='  + webdriver
                + (langCount !== null ? '&lang_count=' + langCount : '')
                + utmBody();
    }

    var visitId  = 0;
    var durToken = '';

    function handleHitResponse(resp) {
        // WP REST returns data directly; admin-ajax wraps in {success, data}
        var data = resp.data || resp;
        if (data.success || resp.success) {
            if (useStorage) {
                try { localStorage.setItem(storageKey, String(now)); } catch (e) {}
            }
            // Grab visit_id + dur_token for the duration heartbeat
            visitId  = parseInt(data.visit_id  || 0, 10);
            durToken = data.dur_token || '';
            if (visitId && durToken && d.durUrl) {
                startDurationTracking();
            }
            // Notify other in-page trackers (events module: downloads,
            // outbound clicks, scroll, media) that a visit row now
            // exists and authenticated writes are possible.  Each event
            // tracker queues actions until this fires, so clicks made
            // during the brief gap before the hit response arrives are
            // not lost.
            if (visitId && durToken) {
                try {
                    document.dispatchEvent(new CustomEvent('greenorb-statistics:visit-ready', {
                        detail: {
                            visitId:  visitId,
                            durToken: durToken,
                            eventUrl: d.eventUrl || ''
                        }
                    }));
                } catch (e) { /* old browsers without CustomEvent — skip */ }
            }
        }
    }

    // keepalive lets the browser finish delivering the hit even when the page
    // is torn down while the request is in flight (a visitor — typically
    // mobile — closing the browser seconds after landing). The response is
    // still read normally when the page survives, so the visit_id/dur_token
    // handshake is unchanged; on a quick close the view is counted and only
    // that visit's duration/events are lost with the page. Browsers that
    // ignore the keepalive option simply behave like the old XHR path.
    if (window.fetch) {
        fetch(hitUrl, {
            method:      'POST',
            headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:        hitBody,
            credentials: 'include',
            keepalive:   true
        }).then(function (r) {
            return r.ok ? r.json() : null;
        }).then(function (resp) {
            if (resp) handleHitResponse(resp);
        }).catch(function () { /* page died mid-flight or network error */ });
    } else {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', hitUrl, true);
        xhr.withCredentials = true;
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4 || xhr.status !== 200) return;
            try {
                handleHitResponse(JSON.parse(xhr.responseText));
            } catch (e) {}
        };
        xhr.send(hitBody);
    }

    // ── Step 4: Duration tracking (Page Visibility API + idle gate) ───────
    //
    // Tracks the time this tab is actually VISIBLE to the user — pauses when
    // the tab is hidden (backgrounded, minimised, screen off) — AND gated on
    // interaction: visible seconds only count within IDLE_GRACE seconds of
    // the visitor's last input-device event (pointer, key, wheel, touch), or
    // while embedded media is playing (a listener doesn't move the mouse).
    // Bare 'scroll' events deliberately do NOT feed the gate: every human
    // scroll is announced by wheel/touchstart/keydown/pointerdown first, so
    // the only traffic bare scroll uniquely admits is PROGRAMMATIC scrolling
    // — scripts or bots holding the gate open on a page nobody is reading.
    // This is the GA4-style "active engagement" definition: a parked tab, or
    // an automated browser holding the page open, accumulates (almost) nothing.
    //
    // Sends a ping every HEARTBEAT_INTERVAL seconds and a final ping on unload
    // using navigator.sendBeacon() which is guaranteed to fire even if the user
    // closes the tab.

    var HEARTBEAT_INTERVAL = 30; // seconds between pings
    // Arrives as a string (wp_localize_script), so a typeof 'number' test always
    // failed and the greenorb_statistics_idle_grace_seconds filter never applied.
    var IDLE_GRACE = (d.idleGrace !== undefined && d.idleGrace !== '' && isFinite(d.idleGrace))
        ? Number(d.idleGrace) : 60; // 0 = gate off

    var visibleSeconds  = 0;     // accumulated visible time
    var lastPinged      = 0;     // last value sent to server (avoid redundant pings)
    var trackingActive  = false;
    var visibleSince    = null;  // timestamp when tab last became visible
    var heartbeatTimer  = null;
    var lastInteraction = Date.now(); // navigating here counts as the first interaction
    var mediaPlayCount  = 0;     // embedded players currently playing (events module signals)
    var humanInput      = false; // a real input-device signal was seen (positive bot-scan signal)
    var humanReported   = false; // human=1 already delivered to the server

    // Feeds the idle gate; a genuine input-device event also raises humanInput
    // — a positive "a person is here" signal the behavioural bot scan reads in
    // the visitor's favour. The media-state listeners below call this with no
    // event on purpose: playing media keeps the gate open without claiming an
    // input device was touched. Boolean only: no coordinates or key contents
    // are read, and the !humanInput guard makes this a no-op after the first
    // real input.
    function markInteraction(e) {
        lastInteraction = Date.now();
        if (!humanInput && e && e.type) {
            humanInput = true;
        }
    }

    // Media state signals dispatched by the events tracker (YouTube /
    // SoundCloud / native <audio>/<video>). While anything is playing the
    // idle gate is bypassed. Counter clamps at 0 so a missed "playing"
    // signal can never wedge the gate open.
    document.addEventListener('greenorb-statistics:media-playing', function () {
        mediaPlayCount++; markInteraction();
    });
    document.addEventListener('greenorb-statistics:media-stopped', function () {
        mediaPlayCount = Math.max(0, mediaPlayCount - 1); markInteraction();
    });

    function sendDuration(seconds) {
        if (!visitId || !durToken || !d.durUrl || seconds <= 0) return;
        // Send when the duration advanced, or when we still owe the server the
        // human-input flag (it can flip true on a tick that added no new time).
        if (seconds === lastPinged && !(humanInput && !humanReported)) return;
        lastPinged = seconds;
        var body = 'visit_id=' + visitId + '&duration=' + seconds + '&token=' + encodeURIComponent(durToken);
        if (humanInput) { body += '&human=1'; humanReported = true; }
        // sendBeacon works on page unload; falls back to XHR if unavailable
        if (navigator.sendBeacon) {
            var blob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
            navigator.sendBeacon(d.durUrl, blob);
        } else {
            var x = new XMLHttpRequest();
            x.open('POST', d.durUrl, true);
            x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            x.send(body);
        }
    }

    function tickVisible() {
        if (visibleSince !== null) {
            var now     = Date.now();
            var elapsed = Math.floor((now - visibleSince) / 1000);
            // A tick can legitimately measure at most one heartbeat interval —
            // the previous tick reset visibleSince no more than 30s ago. A larger
            // wall-clock delta means JS timers were suspended (laptop sleep,
            // OS suspend, screen lock) with the tab in the foreground, where many
            // platforms fire no visibilitychange. Without this clamp the whole
            // sleep gap would be booked as reading time.
            if (elapsed > HEARTBEAT_INTERVAL + 5) {
                elapsed = HEARTBEAT_INTERVAL + 5;
            }
            // Idle gate: this tick covers [now - elapsed, now]. Only the part
            // within IDLE_GRACE seconds of the last interaction counts, unless
            // embedded media is playing. Reading involves scrolling and mouse
            // drift, so genuine readers lose nothing; a parked or bot-held tab
            // stops accruing one grace-window after its last (only) signal.
            if (IDLE_GRACE > 0 && mediaPlayCount === 0) {
                var idleFor = Math.floor((now - lastInteraction) / 1000);
                if (idleFor >= elapsed + IDLE_GRACE) {
                    elapsed = 0;                          // the whole tick was idle
                } else if (idleFor > IDLE_GRACE) {
                    elapsed -= (idleFor - IDLE_GRACE);    // only the active head counts
                }
            }
            if (elapsed > 0) {
                visibleSeconds += elapsed;
            }
            visibleSince = now; // reset so next tick doesn't double-count
        }
    }

    function onVisibilityChange() {
        if (document.hidden) {
            // Tab became hidden — accumulate time and send a ping
            tickVisible();
            visibleSince = null;
            sendDuration(visibleSeconds);
        } else {
            // Tab became visible — switching back to the tab is itself an
            // interaction; start counting again
            markInteraction();
            visibleSince = Date.now();
        }
    }

    function startDurationTracking() {
        if (trackingActive) return;
        trackingActive = true;
        visibleSince   = Date.now(); // start counting immediately

        document.addEventListener('visibilitychange', onVisibilityChange);

        // Interaction signals for the idle gate. Handlers are a single
        // timestamp assignment (no work), passive, and capture-phase so
        // stopPropagation() in page scripts can't hide activity.
        var interactionEvents = ['pointerdown', 'mousemove', 'keydown', 'wheel', 'touchstart'];
        for (var ie = 0; ie < interactionEvents.length; ie++) {
            window.addEventListener(interactionEvents[ie], markInteraction, { passive: true, capture: true });
        }

        // Regular heartbeat so we capture duration even if the tab stays open
        heartbeatTimer = setInterval(function () {
            tickVisible();
            sendDuration(visibleSeconds);
        }, HEARTBEAT_INTERVAL * 1000);

        // Final ping on unload — sendBeacon is the only reliable way to do this
        window.addEventListener('pagehide', function () {
            clearInterval(heartbeatTimer);
            tickVisible();
            sendDuration(visibleSeconds);
        });
    }

    } // end greenorbStart()
})();
JS;
    }


    // ── REST API: register route ────────────────────────────────────────

    public static function register_rest_routes(): void {
        // ── Hit endpoint (cache-compatible page view counting) ──────────────
        register_rest_route( 'greenorb-statistics/v1', '/hit', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array( __CLASS__, 'rest_record_view' ),
            'permission_callback' => '__return_true', // public; authenticated via page token
            'args'                => array(
                'post_id' => array(
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'token' => array(
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'ref' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'esc_url_raw',
                ),
                'page_type' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => 'single',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'touch' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
                'screen_w' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
                'screen_h' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
                // Declared like every other parameter so the route sanitises it,
                // rather than relying on the handler's own cast. 1 = the client
                // reported navigator.webdriver === true.
                'webdriver' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
                // Timezone offset in minutes east of UTC. Can be negative
                // (e.g. -480 for PST), so we use intval rather than absint.
                'tz_offset' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => null,
                    'sanitize_callback' => function( $v ) { return $v === null ? null : (int) $v; },
                ),
                // navigator.languages.length — humans typically have 2-5,
                // headless browsers usually report 0 or 1.
                'lang_count' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => null,
                    'sanitize_callback' => function( $v ) {
                        return $v === null ? null : absint( $v );
                    },
                ),
                // UTM campaign attribution — all five keys captured
                // client-side from URLSearchParams at page load.
                'utm_source' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'utm_medium' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'utm_campaign' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'utm_term' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'utm_content' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                // FS-Poster schedule ID — automatically appended to every link
                // shared by the FS-Poster social auto-posting plugin as ?fsp_sid=N.
                // Used to look up which social network the link was posted to, so
                // social traffic can be attributed even when document.referrer is absent.
                'fsp_sid' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
                // Click-ID attribution — 1 when the URL contained gclid (Google Ads)
                // or fbclid (Facebook/Instagram Ads). The actual value is not
                // stored — only the presence flag is needed to identify paid traffic.
                'has_gclid' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => function( $v ) { return (int)(bool) $v; },
                ),
                'has_fbclid' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => 0,
                    'sanitize_callback' => function( $v ) { return (int)(bool) $v; },
                ),
                // Search query echoed back from the server on is_search() pages.
                'search_query' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                // Requested URL path — populated for 404 pages so Broken Pages
                // report can show which specific paths are returning 404s.
                'requested_url' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ) );

        // ── Duration endpoint (JS heartbeat / sendBeacon pings) ─────────────
        // Receives the visible time on page in seconds and updates the visit row.
        // Authenticated via a per-visit HMAC token returned by the hit endpoint.
        register_rest_route( 'greenorb-statistics/v1', '/duration', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array( __CLASS__, 'rest_update_duration' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'visit_id' => array(
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'duration' => array(
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'token' => array(
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'human' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
            ),
        ) );
    }

    /**
     * REST handler — POST /wp-json/greenorb-statistics/v1/hit
     * Works even when the referring page was served from a full-page cache.
     */
    public static function rest_record_view( \WP_REST_Request $request ): \WP_REST_Response {
        $post_id      = (int) $request->get_param( 'post_id' );
        $token        = (string) $request->get_param( 'token' );
        $ref          = (string) $request->get_param( 'ref' );
        $page_type    = (string) $request->get_param( 'page_type' );
        $touch_points = (int) $request->get_param( 'touch' );
        $tz_param   = $request->get_param( 'tz_offset' );
        $lang_param = $request->get_param( 'lang_count' );
        $wd_param     = $request->get_param( 'webdriver' );
        $bot_signals  = array(
            // 1 = client reported navigator.webdriver === true.
            // null = field absent entirely (older clients / direct API calls).
            // Treat absent as false; treat 1 as true. Never trust client-side
            // "false" alone — the UA pattern and headless UA checks still run.
            'webdriver'  => $wd_param !== null && (int) $wd_param === 1,
            'screen_w'   => (int) $request->get_param( 'screen_w' ),
            'screen_h'   => (int) $request->get_param( 'screen_h' ),
            'tz_offset'  => $tz_param   !== null ? (int) $tz_param   : null,
            'lang_count' => $lang_param !== null ? (int) $lang_param : null,
        );
        $attribution = array(
            'utm_source'    => (string) $request->get_param( 'utm_source' ),
            'utm_medium'    => (string) $request->get_param( 'utm_medium' ),
            'utm_campaign'  => (string) $request->get_param( 'utm_campaign' ),
            'utm_term'      => (string) $request->get_param( 'utm_term' ),
            'utm_content'   => (string) $request->get_param( 'utm_content' ),
            'fsp_sid'       => (int) $request->get_param( 'fsp_sid' ),
            'has_gclid'     => (int) $request->get_param( 'has_gclid' ),
            'has_fbclid'    => (int) $request->get_param( 'has_fbclid' ),
            'search_query'  => (string) $request->get_param( 'search_query' ),
            'requested_url' => (string) $request->get_param( 'requested_url' ),
        );

        if ( ! self::verify_page_token( $post_id, $token, $page_type ) ) {
            // Visible in the Filtered-traffic panel — previously these 403s were
            // silent, which hid an entire class of lost visits (stale tokens in
            // long-lived page caches) from diagnosis.
            GreenOrbStatistics_Database::record_exclusion( 'invalid_token' );
            return new \WP_REST_Response( array( 'success' => false, 'message' => 'Invalid token' ), 403 );
        }

        try {
            $result = self::record_view( $post_id, $ref, $page_type, $touch_points, $bot_signals, $attribution );
        } catch ( \Throwable $e ) {
            error_log( 'GreenOrb Statistics: record_view exception — ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            return new \WP_REST_Response( array( 'success' => false, 'message' => 'Internal error', 'code' => 500 ), 500 );
        }
        $status = ( $result['success'] || ( $result['code'] ?? 0 ) === 200 ) ? 200 : ( $result['code'] ?? 500 );
        return new \WP_REST_Response( $result, $status );
    }


    /**
     * REST handler — POST /wp-json/greenorb-statistics/v1/duration
     * Receives a visible-time heartbeat from the JS tracker and updates
     * the duration_seconds column for the matching visit row.
     */
    public static function rest_update_duration( \WP_REST_Request $request ): \WP_REST_Response {
        $visit_id = (int) $request->get_param( 'visit_id' );
        $duration = (int) $request->get_param( 'duration' );
        $token    = (string) $request->get_param( 'token' );

        // The duration endpoint is protected by verify_duration_token() below —
        // a valid HMAC token tied to a specific visit_id is required.  We do NOT
        // apply a shared rate-limit counter here because duration heartbeats fire
        // automatically every 30 s and would rapidly exhaust the same quota used
        // by the /event endpoint, causing play / download / scroll events to be
        // silently dropped for long-session visitors.

        if ( ! self::verify_duration_token( $visit_id, $token ) ) {
            return new \WP_REST_Response( array( 'success' => false, 'message' => 'Invalid token' ), 403 );
        }

        if ( $duration <= 0 ) {
            return new \WP_REST_Response( array( 'success' => false, 'message' => 'Invalid duration' ), 400 );
        }

        // human=1 means the JS tracker saw a real input-device signal (mouse
        // move / key / wheel / pointer / touch) — a positive human marker for
        // the behavioural bot scan. Sticky: once set it is never cleared.
        $human_input = 1 === (int) $request->get_param( 'human' );

        $updated = GreenOrbStatistics_Database::update_visit_duration( $visit_id, $duration, $human_input );

        // Allow other modules (e.g. Admin Bar) to react to heartbeat pings so
        // they can keep the "online now" count accurate for long-reading visitors.
        do_action( 'greenorb_statistics_duration_updated', $visit_id );

        return new \WP_REST_Response( array( 'success' => true, 'updated' => $updated ), 200 );
    }


    // ── Admin-ajax: fallback handler ────────────────────────────────────

    public static function ajax_record_view(): void {
        if ( ! isset( $_POST['nonce'] ) ||
             ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'greenorb_statistics_record_view' ) ) {
            wp_send_json_error( 'Invalid nonce', 403 );
        }

        $post_id      = isset( $_POST['post_id'] )   ? absint( $_POST['post_id'] ) : 0;
        $page_type    = isset( $_POST['page_type'] ) ? sanitize_text_field( wp_unslash( $_POST['page_type'] ) ) : 'single';
        // Sanitised here, at the point of entry. The REST route applies the same
        // esc_url_raw() via its sanitize_callback; record_view() trusts both callers
        // to have done it and does not sanitise again.
        $ref          = isset( $_POST['ref'] )        ? esc_url_raw( wp_unslash( $_POST['ref'] ) ) : '';
        $touch_points = isset( $_POST['touch'] )      ? absint( $_POST['touch'] ) : 0;
        $bot_signals  = array(
            'webdriver'  => isset( $_POST['webdriver'] ) && (int) $_POST['webdriver'] === 1,
            'screen_w'   => isset( $_POST['screen_w'] ) ? absint( $_POST['screen_w'] ) : 0,
            'screen_h'   => isset( $_POST['screen_h'] ) ? absint( $_POST['screen_h'] ) : 0,
            // intval (not absint) because tz_offset may be negative
            'tz_offset'  => isset( $_POST['tz_offset'] )  ? (int) $_POST['tz_offset']  : null,
            'lang_count' => isset( $_POST['lang_count'] ) ? absint( $_POST['lang_count'] ) : null,
        );
        $attribution = array(
            'utm_source'    => isset( $_POST['utm_source'] )    ? sanitize_text_field( wp_unslash( $_POST['utm_source'] ) )    : '',
            'utm_medium'    => isset( $_POST['utm_medium'] )    ? sanitize_text_field( wp_unslash( $_POST['utm_medium'] ) )    : '',
            'utm_campaign'  => isset( $_POST['utm_campaign'] )  ? sanitize_text_field( wp_unslash( $_POST['utm_campaign'] ) )  : '',
            'utm_term'      => isset( $_POST['utm_term'] )      ? sanitize_text_field( wp_unslash( $_POST['utm_term'] ) )      : '',
            'utm_content'   => isset( $_POST['utm_content'] )   ? sanitize_text_field( wp_unslash( $_POST['utm_content'] ) )   : '',
            'fsp_sid'       => isset( $_POST['fsp_sid'] )       ? absint( $_POST['fsp_sid'] )       : 0,
            'has_gclid'     => isset( $_POST['has_gclid'] )     ? (int)(bool) $_POST['has_gclid']  : 0,
            'has_fbclid'    => isset( $_POST['has_fbclid'] )    ? (int)(bool) $_POST['has_fbclid'] : 0,
            'search_query'  => isset( $_POST['search_query'] )  ? sanitize_text_field( wp_unslash( $_POST['search_query'] ) )  : '',
            'requested_url' => isset( $_POST['requested_url'] ) ? sanitize_text_field( wp_unslash( $_POST['requested_url'] ) ) : '',
        );

        $result = self::record_view( $post_id, $ref, $page_type, $touch_points, $bot_signals, $attribution );

        if ( $result['success'] ) {
            wp_send_json_success( $result );
        } else {
            wp_send_json_error( $result['message'], $result['code'] ?? 200 );
        }
    }


    // ── Core recording logic (shared by REST, admin-ajax, and SPA module) ─

    /**
     * Validate, filter, and record a page view.
     * All side effects (DB inserts, post meta update) happen here.
     *
     * Public so that sibling modules (e.g. GreenOrbStatistics_SPA_Tracking_Module)
     * can record SPA-navigated views through the same pipeline without
     * duplicating bot detection, consent, geo, or session logic.
     *
     * @param int    $post_id  The post being viewed (0 for archives/home/search).
     * @param string $ref      Raw referrer URL (will be sanitized internally).
     * @return array           Always contains 'success' (bool) and 'message' (string).
     *                         On success also contains 'visit_id', 'dur_token', 'counted'.
     *                         On error also contains 'code' (HTTP status int).
     */
    public static function record_view(
        int $post_id,
        string $ref,
        string $page_type = 'single',
        int $touch_points = 0,
        array $bot_signals = array(),
        array $attribution = array()
    ): array {
        // Validate page_type to prevent abuse
        if ( class_exists( 'GreenOrbStatistics_PageType' ) && ! GreenOrbStatistics_PageType::is_valid_page_type( $page_type ) ) {
            return array( 'success' => false, 'message' => 'Invalid page type', 'code' => 400 );
        }

        // Singular pages must be a valid published post
        if ( $page_type === 'single' ) {
            if ( ! $post_id || get_post_status( $post_id ) !== 'publish' ) {
                return array( 'success' => false, 'message' => 'Invalid post', 'code' => 400 );
            }
        } elseif ( $post_id !== 0 ) {
            // Non-singular pages must have post_id = 0
            return array( 'success' => false, 'message' => 'Invalid post_id for non-singular page', 'code' => 400 );
        }

        // Skip logged-in users in an excluded role (admins/editors by default).
        if ( GreenOrbStatistics_Privacy::is_user_role_excluded() ) {
            GreenOrbStatistics_Database::record_exclusion( 'excluded_role' );
            return array( 'success' => false, 'message' => 'Skipped excluded role', 'code' => 200 );
        }

        // Exclude-me cookie — marks excluded-role staff browsers so their
        // logged-OUT visits are skipped too. Only honoured while the setting is
        // on, so disabling it re-includes those browsers instantly.
        if ( get_option( 'greenorb_statistics_exclude_cookie', 0 ) && isset( $_COOKIE['greenorb_statistics_exclude_me'] ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'excluded_cookie' );
            return array( 'success' => false, 'message' => 'Excluded browser', 'code' => 200 );
        }

        // A tracking hit the browser says was sent from another website. The
        // tracker always sends from the page itself, so this is a forgery.
        if ( GreenOrbStatistics_Bot_Detector::is_cross_site_hit() ) {
            GreenOrbStatistics_Database::record_exclusion( 'cross_site' );
            return array( 'success' => false, 'message' => 'Cross-site hit refused', 'code' => 200 );
        }

        // ── Resolve visitor IP ────────────────────────────────────────────────
        // Done early so IP exclusion and geo both have access to it before any
        // bot-detection early return fires.
        $visitor_ip = GreenOrbStatistics_Bot_Detector::get_ip();

        // IP exclusion list — hard admin override; applies before everything else.
        $excluded_list = get_option( 'greenorb_statistics_excluded_ips', '' );
        if ( $excluded_list !== '' && GreenOrbStatistics_Bot_Detector::is_ip_excluded( $visitor_ip, $excluded_list ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'excluded_ip' );
            return array( 'success' => false, 'message' => 'IP excluded', 'code' => 200 );
        }

        // ── Geo lookup ────────────────────────────────────────────────────────
        // Runs before bot detection so that country data is available regardless
        // of whether the visit is later classified as a bot.  Geo results are
        // cached (WP object cache, keyed by IP hash) so the cost is trivial for
        // repeat hits from the same IP within a single request or cache window.
        $country_code = null;
        $city_name    = null;
        $region_name  = null;
        $latitude     = null;
        $longitude    = null;
        $postal_code  = null;
        if ( class_exists( 'GreenOrbStatistics_Geo_Detector' ) ) {
            try {
                $geo          = GreenOrbStatistics_Geo_Detector::lookup( $visitor_ip );
                $country_code = $geo['code']        ?? null;
                $city_name    = $geo['city']        ?? null;
                $region_name  = $geo['region']      ?? null;
                $latitude     = $geo['latitude']    ?? null;
                $longitude    = $geo['longitude']   ?? null;
                $postal_code  = $geo['postal_code'] ?? null;
                // Country-only mode: keep the country, never store anything finer.
                if ( GreenOrbStatistics_Geo_Detector::country_only() ) {
                    $city_name = $region_name = $latitude = $longitude = $postal_code = null;
                }
            } catch ( \Throwable $e ) {
                error_log( 'GreenOrb Statistics: geo lookup failed — ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            }
        }

        // ── Country exclusion ─────────────────────────────────────────────────
        // After geo, before bot detection, so it applies to bots and humans
        // alike. Core only asks the question: nothing in the free plugin answers
        // it, so the answer there is always no. The Pro country-exclusion module
        // listens. A visit whose country is unknown is never excluded. Stopping
        // here also stops everything that hangs off a recorded visit (events,
        // engaged time, web vitals, forms), because those need the page token
        // that only a successful hit hands out.
        if ( $country_code && apply_filters( 'greenorb_statistics_exclude_country', false, $country_code ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'excluded_country' );
            return array( 'success' => false, 'message' => 'Country excluded', 'code' => 200 );
        }

        // ── Bot detection ─────────────────────────────────────────────────────
        // Load sensitivity preset — controls which bot-detection layers are active.
        $sensitivity = get_option( 'greenorb_statistics_bot_sensitivity', 'standard' );
        $bot_cfg     = GreenOrbStatistics_Bot_Detector::get_sensitivity_config( $sensitivity );

        // User agent check (Matomo bot patterns)
        $ua = GreenOrbStatistics_Bot_Detector::get_user_agent();

        // The owner's own bot keywords — an explicit instruction, so they apply
        // at every sensitivity level, "off" included.
        if ( GreenOrbStatistics_Bot_Detector::matches_owner_keyword( $ua ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'custom_bot' );
            return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
        }

        if ( $bot_cfg['check_ua'] ) {
            if ( $bot_cfg['block_empty_ua'] && $ua === '' ) {
                GreenOrbStatistics_Database::record_exclusion( 'empty_ua' );
                return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
            }
            if ( $ua !== '' && GreenOrbStatistics_Bot_Detector::is_bot( $ua ) ) {
                GreenOrbStatistics_Database::record_exclusion( 'bot_pattern' );
                return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
            }
            // Headless/automation UAs (HeadlessChrome, Puppeteer, …) — the Matomo
            // list deliberately classifies these as browsers, so without this the
            // only defence is the spoofable client-side webdriver signal.
            if ( GreenOrbStatistics_Bot_Detector::is_headless_ua( $ua ) ) {
                GreenOrbStatistics_Database::record_exclusion( 'headless_ua' );
                return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
            }
        }

        // Heuristic UA checks (catches obfuscated/custom crawlers
        // not in the Matomo list: no Mozilla token, no browser engine).
        if ( $bot_cfg['check_ua_heuristic'] ) {
            if ( GreenOrbStatistics_Bot_Detector::has_suspicious_ua( $ua ) ) {
                GreenOrbStatistics_Database::record_exclusion( 'suspicious_ua' );
                return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
            }
            if ( GreenOrbStatistics_Bot_Detector::has_unrecognized_browser_engine( $ua ) ) {
                GreenOrbStatistics_Database::record_exclusion( 'bad_engine' );
                return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
            }
        }
        // Sec-CH-UA Client Hints check — strict tier only, and self-calibrating:
        // it only fires when the hosting stack has provably forwarded Sec-CH-UA
        // within the last 24h, so hosts/CDNs that strip Sec-* headers can never
        // mass-reject real Chrome/Edge visitors.
        if ( ! empty( $bot_cfg['check_client_hints'] ) && GreenOrbStatistics_Bot_Detector::has_suspicious_client_hints( $ua ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'client_hints' );
            return array( 'success' => false, 'message' => 'Bot detected', 'code' => 200 );
        }

        // Behavioural client signals (headless browser, zero screen, etc.)
        if ( $bot_cfg['check_signals'] && ! empty( $bot_signals ) && GreenOrbStatistics_Bot_Detector::has_bot_signals( $bot_signals ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'bot_signals' );
            return array( 'success' => false, 'message' => 'Bot signals detected', 'code' => 200 );
        }

        // Referrer spam: a "visit" claiming to come from a known spam site, sent
        // so the spammer's address shows up in the Referrers report. Checked
        // before the rate limit so spam doesn't use up a real visitor's allowance.
        if ( GreenOrbStatistics_Bot_Detector::is_referrer_spam( $ref ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'referrer_spam' );
            return array( 'success' => false, 'message' => 'Referrer spam', 'code' => 200 );
        }

        // Server-side rate limiting (catches sophisticated bots that pass the UA
        // check but hit pages faster than any real human).
        if ( $bot_cfg['rate_limit'] > 0 && GreenOrbStatistics_Bot_Detector::is_rate_limited( $visitor_ip, $ua, $bot_cfg['rate_limit'] ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'rate_limited' );
            return array( 'success' => false, 'message' => 'Rate limited', 'code' => 200 );
        }

        // Daily hit cap — slow crawlers stay under any per-minute limit but pile
        // up views all day. Admin opt-in (0 = off), independent of sensitivity
        // tier since setting a threshold is itself the explicit choice.
        $daily_cap = (int) get_option( 'greenorb_statistics_daily_hits_threshold', 0 );
        if ( $daily_cap > 0 && GreenOrbStatistics_Bot_Detector::is_daily_limited( $visitor_ip, $daily_cap ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'daily_limit' );
            return array( 'success' => false, 'message' => 'Daily limit reached', 'code' => 200 );
        }

        // ── Data-centre networks ─────────────────────────────────────────────
        // After the bot checks, so a known bot keeps its more specific reason.
        // Core only asks: the answer is '' (nothing to do), 'flag' (record the
        // visit, then mark the visitor as a suspected bot) or 'exclude' (don't
        // record it). The data-centre module answers, and only when the owner has
        // switched it on; it looks the visitor's network up in a local database,
        // and the network is never stored.
        $network_verdict = (string) apply_filters( 'greenorb_statistics_network_verdict', '', $visitor_ip );
        if ( $network_verdict === 'exclude' ) {
            GreenOrbStatistics_Database::record_exclusion( 'data_centre' );
            return array( 'success' => false, 'message' => 'Data-centre network excluded', 'code' => 200 );
        }

        // Browser privacy signals — Do Not Track or Global Privacy Control. The
        // signal name is the exclusion reason, so each is counted separately.
        $privacy_signal = GreenOrbStatistics_GDPR::privacy_signal();
        if ( $privacy_signal !== '' ) {
            GreenOrbStatistics_Database::record_exclusion( $privacy_signal );
            return array( 'success' => false, 'message' => 'Privacy signal respected', 'code' => 200 );
        }

        // Consent check (WP Consent API integration). Strict mode blocks all
        // tracking until 'statistics' consent is granted; the default anonymous
        // mode still counts visitors cookielessly (the UUID cookie below stays
        // consent-gated either way), so analytics keep working pre-consent.
        if ( class_exists( 'GreenOrbStatistics_Privacy' ) && ! GreenOrbStatistics_Privacy::may_track() ) {
            GreenOrbStatistics_Database::record_exclusion( 'no_consent' );
            return array( 'success' => false, 'message' => 'No consent', 'code' => 200 );
        }

        // ── Build visitor hash ────────────────────────────────────────────────
        // Priority order:
        //   1. Random hash (anonymous mode — no persistent identity)
        //   2. First-party UUID cookie (consent given — accurate cross-month returning)
        //   3. Monthly-rolling IP hash (fallback — accurate within a single month)
        $anonymous_mode   = class_exists( 'GreenOrbStatistics_Privacy' ) && GreenOrbStatistics_Privacy::is_anonymous_mode();
        $used_cookie_uuid = false;

        if ( $anonymous_mode ) {
            $visitor_hash = bin2hex( random_bytes( 16 ) );
        } else {
            // Cookie tracking requires BOTH the admin feature flag AND visitor consent.
            // Checking only has_consent() is not enough — the admin may have disabled
            // cookies entirely via the "Visitor cookie" setting, in which case we must
            // ignore any existing cookie the visitor's browser still sends.
            $cookies_enabled = (bool) get_option( 'greenorb_statistics_enable_cookies', true );
            $consent_given   = $cookies_enabled && ( ! class_exists( 'GreenOrbStatistics_Privacy' ) || GreenOrbStatistics_Privacy::has_consent() );

            $cookie_uuid   = isset( $_COOKIE[ GreenOrbStatistics_GDPR::COOKIE_NAME ] )
                ? sanitize_text_field( wp_unslash( $_COOKIE[ GreenOrbStatistics_GDPR::COOKIE_NAME ] ) )
                : '';

            if ( $consent_given && GreenOrbStatistics_GDPR::is_valid_uuid( $cookie_uuid ) ) {
                // Use the visitor's own UUID — accurate cross-month returning visitor detection
                $visitor_hash     = $cookie_uuid;
                $used_cookie_uuid = true;
            } else {
                // Fall back to monthly-rolling hash — no cookie, no consent, or invalid UUID
                $visitor_hash = GreenOrbStatistics_GDPR::make_visitor_hash( $visitor_ip, $ua );
            }
        }

        // ── Blocked identities (bot cleanup) ──────────────────────────────
        // Visitors the site owner deleted with "stop tracking this visitor".
        // Only meaningful for stable identities (cookie UUID / monthly hash) —
        // exactly the ones the behaviour scan can flag in the first place.
        if ( class_exists( 'GreenOrbStatistics_Bot_Scanner' ) && GreenOrbStatistics_Bot_Scanner::is_blocked( $visitor_hash ) ) {
            GreenOrbStatistics_Database::record_exclusion( 'blocked_visitor' );
            return array( 'success' => false, 'message' => 'Excluded', 'code' => 200 );
        }

        // Detect device & browser (pass touch points for iPadOS detection)
        $device = GreenOrbStatistics_Device_Detector::detect( $ua, $touch_points );

        // Resolve referrer — $ref already sanitized via esc_url_raw REST arg callback.
        // Pass $attribution so resolve_referrer() can fall back to click-ID / UTM
        // inference when document.referrer is absent (mobile apps, privacy tools).
        $referrer_id = self::resolve_referrer( $ref, $attribution );

        // ── Insert visit row ──────────────────────────────────────────────
        // Build data array dynamically so the INSERT is resilient to schema
        // upgrades not yet having run (country columns may not exist yet).
        global $wpdb;

        $data    = array(
            'post_id'      => $post_id,
            'visited_at'   => current_time( 'mysql' ),
            'visitor_hash' => $visitor_hash,
            'device_type'  => $device['device'],
            'browser'      => $device['browser'],
        );
        $formats = array( '%d', '%s', '%s', '%s', '%s' );

        if ( $referrer_id !== null ) {
            $data['referrer_id'] = $referrer_id;
            $formats[]           = '%d';
        }

        $table = GreenOrbStatistics_Database::visits_table();

        // Cache column list for the duration of this request to avoid
        // running SHOW COLUMNS on every page view.
        static $cols_cache = null;
        if ( $cols_cache === null ) {
            $cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
        }
        $has_ip_hash      = in_array( 'ip_hash',          $cols_cache, true );
        $has_page_type    = in_array( 'page_type',       $cols_cache, true );
        $has_country      = in_array( 'country_code',    $cols_cache, true );
        $has_city         = in_array( 'city_name',       $cols_cache, true );
        $has_geo_extra    = in_array( 'latitude',        $cols_cache, true );
        $has_last_active  = in_array( 'last_active_at',  $cols_cache, true );
        $has_utm          = in_array( 'utm_source',      $cols_cache, true );
        $has_search       = in_array( 'search_query',    $cols_cache, true );
        $has_req_url      = in_array( 'requested_url',   $cols_cache, true );
        $has_referrer_url = in_array( 'referrer_url',    $cols_cache, true );
        $has_session_id   = in_array( 'session_id',      $cols_cache, true );
        $has_os_name      = in_array( 'os_name',         $cols_cache, true );
        $has_browser_ver  = in_array( 'browser_version', $cols_cache, true );

        if ( $has_ip_hash ) {
            // Store an IP-only hash (no UA) so erasure by IP works without needing
            // the visitor's user agent. NULL for anonymous-mode visits (no persistent
            // identity, so no erasure lookup is needed or possible).
            $data['ip_hash'] = $anonymous_mode ? null : GreenOrbStatistics_GDPR::make_ip_hash( $visitor_ip );
            $formats[]       = '%s';
        }
        if ( $has_page_type ) {
            $data['page_type'] = $page_type;
            $formats[]         = '%s';
        }
        if ( $has_country ) {
            $data['country_code'] = $country_code;
            $formats[]            = '%s';
        }
        if ( $has_city ) {
            $data['city_name']   = $city_name;
            $data['region_name'] = $region_name;
            $formats[]           = '%s';
            $formats[]           = '%s';
        }
        if ( $has_geo_extra ) {
            $data['postal_code'] = $postal_code;
            $data['latitude']    = $latitude;
            $data['longitude']   = $longitude;
            $formats[]           = '%s';
            $formats[]           = $latitude  !== null ? '%f' : '%s';
            $formats[]           = $longitude !== null ? '%f' : '%s';
        }
        if ( $has_last_active ) {
            $data['last_active_at'] = current_time( 'mysql' );
            $formats[]              = '%s';
        }
        if ( $has_os_name ) {
            $data['os_name'] = $device['os_name'] !== '' ? $device['os_name'] : null;
            $formats[]       = '%s';
        }
        if ( $has_browser_ver ) {
            $data['browser_version'] = $device['browser_version'] !== '' ? $device['browser_version'] : null;
            $formats[]               = '%s';
        }

        // UTM columns — store NULL rather than empty string so "has UTM"
        // queries can use IS NOT NULL instead of `<> ''`.
        if ( $has_utm ) {
            foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $key ) {
                $raw        = isset( $attribution[ $key ] ) ? (string) $attribution[ $key ] : '';
                $data[ $key ] = $raw !== '' ? mb_substr( $raw, 0, 100 ) : null;
                $formats[]    = '%s';
            }
        }
        if ( $has_search ) {
            $raw_search           = isset( $attribution['search_query'] ) ? (string) $attribution['search_query'] : '';
            $data['search_query'] = $raw_search !== '' ? mb_substr( $raw_search, 0, 255 ) : null;
            $formats[]            = '%s';
        }
        if ( $has_req_url ) {
            $raw_req_url           = isset( $attribution['requested_url'] ) ? (string) $attribution['requested_url'] : '';
            $data['requested_url'] = $raw_req_url !== '' ? mb_substr( $raw_req_url, 0, 512 ) : null;
            $formats[]             = '%s';
        }

        // Opt-in referrer page path (off by default). Privacy: wp_parse_url with
        // PHP_URL_PATH drops the scheme, host AND query string, so only the page
        // path is ever stored — never query params (where tokens / PII live). Only
        // recorded for external referrers (referrer_id set); the host comes from the
        // referrers lookup, so the path lives once on this prunable visit row.
        if ( $has_referrer_url && $referrer_id !== null && $ref !== ''
            && get_option( 'greenorb_statistics_track_referrer_url', false ) ) {
            $ref_path = (string) wp_parse_url( $ref, PHP_URL_PATH );
            if ( $ref_path !== '' ) {
                $data['referrer_url'] = mb_substr( $ref_path, 0, 190 );
                $formats[]            = '%s';
            }
        }

        // ── Session detection and write ──────────────────────────────────
        // A session groups consecutive page views by the same visitor within a
        // 30-minute idle window (GREENORB_STATISTICS_COOLDOWN seconds).
        //
        // Strategy:
        //   1. Look for an open session row for this visitor with last_seen_at
        //      within the cooldown window.
        //   2. If found  → UPDATE: increment page_count, refresh last_seen_at
        //      and exit_url, clear is_bounce (visitor has now seen >1 page).
        //   3. If not    → INSERT a new session row.
        //   4. Always    → store the session_token on the visit row.
        //
        // The sessions table replaces the old is_entry / is_exit UPDATE-on-
        // previous-row approach entirely; entry/exit are now derived from the
        // session row's entry_url / exit_url at query time.
        $session_id = '';

        // Identity stitch: if this visitor just upgraded from anonymous tracking to
        // their consented UUID cookie, re-key the anonymous session they started
        // moments ago to the UUID — so they count as ONE visitor with one
        // continuous session/journey instead of splitting into two identities.
        if ( $used_cookie_uuid ) {
            $anon_hash = GreenOrbStatistics_GDPR::make_visitor_hash( $visitor_ip, $ua );
            if ( $anon_hash !== $visitor_hash ) {
                GreenOrbStatistics_Database::merge_visitor_identity( $anon_hash, $visitor_hash );
            }
        }

        if ( $has_session_id && ! $anonymous_mode ) {
            $sessions_tbl     = GreenOrbStatistics_Database::sessions_table();
            $sessions_exist   = (bool) $wpdb->get_var(
                $wpdb->prepare( "SHOW TABLES LIKE %s", $sessions_tbl )
            );
            $now_mysql = current_time( 'mysql' );

            if ( $sessions_exist ) {
                // last_post_id / last_page_type (DB v22) let is_bounce mean
                // "saw only one DISTINCT page": with raw view counting a refresh
                // raises page_count, so page_count alone can't define a bounce.
                // Cached per request, mirroring the visits column cache above.
                static $sess_cols_cache = null;
                if ( $sess_cols_cache === null ) {
                    $sess_cols_cache = $wpdb->get_col( "SHOW COLUMNS FROM `{$sessions_tbl}`" );
                }
                $has_last_page = in_array( 'last_post_id', $sess_cols_cache, true );

                // Look for an active (open) session for this visitor.
                $sel_last_page = $has_last_page ? ', last_post_id, last_page_type' : '';
                $active = $wpdb->get_row( $wpdb->prepare(
                    "SELECT id, session_token, page_count, is_bounce{$sel_last_page}
                     FROM {$sessions_tbl}
                     WHERE visitor_hash  = %s
                       AND is_closed     = 0
                       AND last_seen_at >= DATE_SUB(%s, INTERVAL %d SECOND)
                     ORDER BY last_seen_at DESC
                     LIMIT 1",
                    $visitor_hash, $now_mysql, GREENORB_STATISTICS_COOLDOWN
                ) );

                if ( $active ) {
                    // Continue existing session — update it.
                    $session_id  = $active->session_token;
                    $new_count   = (int) $active->page_count + 1;

                    if ( $has_last_page ) {
                        // Bounce clears only when the incoming page DIFFERS from
                        // the session's previous page. Any session with ≥2
                        // distinct pages must contain a differing consecutive
                        // pair, so this is exactly the "one distinct page"
                        // bounce definition; refreshes (same page twice) never
                        // clear it. A NULL last page (row predates v22) is
                        // treated as different — at most one open session per
                        // visitor is affected during the upgrade window.
                        $same_page = $active->last_post_id !== null
                            && (int) $active->last_post_id === (int) $post_id
                            && (string) $active->last_page_type === (string) $page_type;
                        $update_data = array(
                            'last_seen_at'   => $now_mysql,
                            'exit_url'       => isset( $attribution['requested_url'] )
                                                  ? mb_substr( (string) $attribution['requested_url'], 0, 512 )
                                                  : null,
                            'page_count'     => $new_count,
                            'last_post_id'   => (int) $post_id,
                            'last_page_type' => (string) $page_type,
                            'is_bounce'      => ( (int) $active->is_bounce === 1 && $same_page ) ? 1 : 0,
                        );
                        $update_fmt = array( '%s', '%s', '%d', '%d', '%s', '%d' );
                    } else {
                        // Columns not migrated yet — legacy page-count bounce.
                        $update_data = array(
                            'last_seen_at' => $now_mysql,
                            'exit_url'     => isset( $attribution['requested_url'] )
                                                ? mb_substr( (string) $attribution['requested_url'], 0, 512 )
                                                : null,
                            'page_count'   => $new_count,
                            'is_bounce'    => 0,  // ≥ 2 pages → not a bounce
                        );
                        $update_fmt = array( '%s', '%s', '%d', '%d' );
                    }
                    $wpdb->update(
                        $sessions_tbl,
                        $update_data,
                        array( 'id' => (int) $active->id ),
                        $update_fmt,
                        array( '%d' )
                    );
                } else {
                    // Start a new session.
                    $session_id  = substr( md5( uniqid( $visitor_hash, true ) ), 0, 32 );
                    $entry_url   = isset( $attribution['requested_url'] )
                                    ? mb_substr( (string) $attribution['requested_url'], 0, 512 )
                                    : null;
                    $session_data = array(
                        'session_token' => $session_id,
                        'visitor_hash'  => $visitor_hash,
                        'started_at'    => $now_mysql,
                        'last_seen_at'  => $now_mysql,
                        'page_count'    => 1,
                        'entry_url'     => $entry_url,
                        'exit_url'      => $entry_url,
                        'referrer_id'   => $referrer_id,
                        'device_type'   => $device['device'],
                        'browser'       => $device['browser'],
                        'os_name'       => $device['os_name'] ?: null,
                        'country_code'  => $country_code,
                        'utm_source'    => isset( $attribution['utm_source']   ) ? mb_substr( (string) $attribution['utm_source'],   0, 100 ) : null,
                        'utm_medium'    => isset( $attribution['utm_medium']   ) ? mb_substr( (string) $attribution['utm_medium'],   0, 100 ) : null,
                        'utm_campaign'  => isset( $attribution['utm_campaign'] ) ? mb_substr( (string) $attribution['utm_campaign'], 0, 100 ) : null,
                        'is_bounce'     => 1,
                        'is_closed'     => 0,
                    );
                    $session_fmt = array( '%s','%s','%s','%s','%d','%s','%s','%d','%s','%s','%s','%s','%s','%s','%s','%d','%d' );
                    if ( $has_last_page ) {
                        $session_data['last_post_id']   = (int) $post_id;
                        $session_data['last_page_type'] = (string) $page_type;
                        $session_fmt[]                  = '%d';
                        $session_fmt[]                  = '%s';
                    }
                    $wpdb->insert( $sessions_tbl, $session_data, $session_fmt );
                }
            } else {
                // Sessions table not yet available (upgrade in progress) —
                // fall back to token-only approach so visit rows still get a token.
                $last_visit = $wpdb->get_row( $wpdb->prepare(
                    "SELECT session_id FROM {$table}
                     WHERE visitor_hash = %s
                       AND session_id  != ''
                       AND visited_at  >= DATE_SUB(%s, INTERVAL %d SECOND)
                     ORDER BY visited_at DESC LIMIT 1",
                    $visitor_hash, $now_mysql, GREENORB_STATISTICS_COOLDOWN
                ) );
                $session_id = ( $last_visit && $last_visit->session_id )
                    ? $last_visit->session_id
                    : substr( md5( uniqid( $visitor_hash, true ) ), 0, 32 );
            }

            if ( $has_session_id ) {
                $data['session_id'] = $session_id;
                $formats[]          = '%s';
            }
        }

        $result = $wpdb->insert( $table, $data, $formats );
        if ( $result === false ) {
            GreenOrbStatistics_Error_Store::log( 'visit_insert', $wpdb->last_error );
            return array( 'success' => false, 'message' => 'DB insert failed', 'code' => 500 );
        }

        $visit_id = (int) $wpdb->insert_id;

        // Update visitors table — skipped in anonymous mode (random hash per request)
        if ( ! $anonymous_mode ) {
            $now = current_time( 'mysql' );
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO " . GreenOrbStatistics_Database::visitors_table() . "
                    (visitor_hash, first_seen, last_seen)
                 VALUES (%s, %s, %s)
                 ON DUPLICATE KEY UPDATE
                    last_seen = VALUES(last_seen)",
                $visitor_hash, $now, $now
            ) );

            // Data-centre flag mode: the visit is counted, and the visitor carries
            // the suspected-bot badge for the owner to review. Not possible in
            // anonymous mode, where there is no visitor row to mark.
            if ( $network_verdict === 'flag' ) {
                GreenOrbStatistics_Bot_Scanner::flag_visitor( $visitor_hash, GreenOrbStatistics_Bot_Scanner::REASON_DATA_CENTRE );
            }
        }

        // Also update the legacy post meta counter (used by the Reset View Count tool)
        // Only meaningful for singular content with a real post ID.
        if ( $page_type === 'single' && $post_id > 0 ) {
            self::increment_post_meta( $post_id );
        }

        // Notify other modules (Goals, Spike, etc.) that a visit was recorded.
        // Fired after all core DB writes are complete so listeners see a consistent state.
        do_action( 'greenorb_statistics_visit_recorded', $visit_id, $post_id, $page_type, $visitor_hash );

        // Return visit_id and a duration token so JS can send timed heartbeats.
        // The token is a per-visit HMAC — valid only for this visit row ID.
        return array(
            'success'   => true,
            'counted'   => true,
            'visit_id'  => $visit_id,
            'dur_token' => self::generate_duration_token( $visit_id ),
        );
    }


    // ── Page token (cache-safe REST authentication) ─────────────────────

    /**
     * Generate a per-post per-day HMAC token.
     *
     * Unlike wp_create_nonce(), this token is keyed on the UTC date rather
     * than the current user session, so it remains valid when embedded in a
     * cached page that is served hours after it was generated.
     * Tokens are accepted for today and yesterday to handle midnight rollovers.
     */
    /**
     * Returns the HMAC secret, creating and persisting it if it doesn't exist yet.
     * Always uses GreenOrbStatistics_GDPR::get_salt() when available (preferred path).
     * Falls back to a manual get-or-create so the secret is never ephemeral.
     */
    private static function get_hmac_secret(): string {
        if ( class_exists( 'GreenOrbStatistics_GDPR' ) ) {
            return GreenOrbStatistics_GDPR::get_salt();
        }
        $salt = get_option( 'greenorb_statistics_hash_salt' );
        if ( ! $salt ) {
            $salt = bin2hex( random_bytes( 32 ) );
            update_option( 'greenorb_statistics_hash_salt', $salt, false );
        }
        return $salt;
    }

    /**
     * Per-page HMAC token, embedded in the page HTML and required by /hit.
     *
     * Deliberately NOT time-stamped. The token's job is to force a client to
     * actually fetch a page before it can post hits for it (no blind post_id
     * spraying); a static per-page HMAC does that just as well as a rotating
     * one — anyone who can replay a token could equally refetch the page. The
     * previous day-stamped variant (valid ~24-48h) silently broke every site
     * behind full-page caching: cached HTML older than two days carried an
     * expired token, so all hits from those pages were rejected 403 — real
     * long-tail visitors vanished while frequently re-cached pages counted
     * fine. Abuse protection lives in the bot stack and rate limits, not in
     * token freshness.
     */
    private static function generate_page_token( int $post_id, string $page_type = 'single' ): string {
        $secret = self::get_hmac_secret();
        return hash_hmac( 'sha256', "hit:{$post_id}:{$page_type}", $secret );
    }

    private static function verify_page_token( int $post_id, string $token, string $page_type = 'single' ): bool {
        if ( empty( $token ) ) return false;
        $secret = self::get_hmac_secret();

        $valid_static = hash_hmac( 'sha256', "hit:{$post_id}:{$page_type}", $secret );
        if ( hash_equals( $valid_static, $token ) ) {
            return true;
        }

        // Transition compatibility: pages cached shortly before the upgrade
        // still carry the old day-stamped token — accept today's & yesterday's.
        $today     = gmdate( 'Y-m-d' );
        $yesterday = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
        $valid_today     = hash_hmac( 'sha256', "hit:{$post_id}:{$page_type}:{$today}",     $secret );
        $valid_yesterday = hash_hmac( 'sha256', "hit:{$post_id}:{$page_type}:{$yesterday}", $secret );
        return hash_equals( $valid_today, $token ) || hash_equals( $valid_yesterday, $token );
    }


    /**
     * Generate a per-visit HMAC token for the duration endpoint.
     * Keyed on the visit's database ID — not date-based, so it never expires
     * as long as the row exists. Sent to JS in the hit response and required
     * with every subsequent duration ping.
     *
     * Public so other modules (notably the events module) can reuse the same
     * token to authenticate per-visit side-channel endpoints without minting
     * a new token type.
     */
    public static function generate_duration_token( int $visit_id ): string {
        return hash_hmac( 'sha256', "dur:{$visit_id}", self::get_hmac_secret() );
    }

    public static function verify_duration_token( int $visit_id, string $token ): bool {
        if ( empty( $token ) || $visit_id <= 0 ) return false;
        $expected = self::generate_duration_token( $visit_id );
        return hash_equals( $expected, $token );
    }


    // ── Referrer helpers ────────────────────────────────────────────────

    /**
     * Resolve a referrer URL to a referrers table ID.
     * Extracts the host, classifies it, and upserts into the referrers table.
     * Returns null for direct traffic or same-site referrers.
     *
     * When document.referrer is empty, the method attempts to infer the source
     * from click-ID parameters (gclid, fbclid) and utm_source — the same
     * attribution approach used by major analytics platforms.
     *
     * @param string $referrer_url Raw referrer URL (already sanitized).
     * @param array  $attribution  Optional attribution data: has_gclid, has_fbclid,
     *                             utm_source, utm_medium, etc.
     */
    private static function resolve_referrer( string $referrer_url, array $attribution = [] ): ?int {
        global $wpdb;

        if ( empty( $referrer_url ) ) {
            // ── Click-ID & UTM-source attribution fallback ───────────────────
            //
            // document.referrer is absent for:
            //   - Direct navigation (typed URL, bookmarks)
            //   - Links opened from native mobile apps (X/Twitter, Pinterest, etc.)
            //   - Some browsers / privacy extensions that strip Referer headers
            //   - Redirects through HTTPS→HTTP that browsers suppress by spec
            //
            // However, three signals CAN survive when the referrer header doesn't:
            //   gclid  — auto-appended by Google Ads to every landing-page URL
            //   fbclid — appended by Facebook / Instagram Ads
            //   utm_source — manually added by the marketer (survives app referrer stripping)
            //
            // Map these to a canonical host so the visit is stored under the correct
            // referrer row rather than as direct traffic.

            $fsp_sid    = (int) ( $attribution['fsp_sid'] ?? 0 );
            $has_gclid  = ! empty( $attribution['has_gclid'] );
            $has_fbclid = ! empty( $attribution['has_fbclid'] );
            $utm_source = strtolower( trim( (string) ( $attribution['utm_source'] ?? '' ) ) );

            // ── FS-Poster schedule ID lookup ─────────────────────────────────
            // fsp_sid is appended to every link shared by the FS-Poster plugin.
            // We resolve it to a social_network slug via a direct DB query
            // (without using FS-Poster's ORM, which requires is_user_logged_in()).
            if ( $fsp_sid > 0 ) {
                static $fsp_slug_to_host = array(
                    'twitter'    => 'x.com',
                    'pinterest'  => 'pinterest.com',
                    'fb'         => 'facebook.com',
                    'instagram'  => 'instagram.com',
                    'linkedin'   => 'linkedin.com',
                    'reddit'     => 'reddit.com',
                    'tiktok'     => 'tiktok.com',
                    'youtube'    => 'youtube.com',
                    'discord'    => 'discord.com',
                    'telegram'   => 't.me',
                    'threads'    => 'threads.net',
                    'bluesky'    => 'bsky.app',
                    'tumblr'     => 'tumblr.com',
                    'mastodon'   => 'mastodon.social',
                    'medium'     => 'medium.com',
                    'vk'         => 'vk.com',
                    'xing'       => 'xing.com',
                    'ok'         => 'ok.ru',
                );
                $fsp_prefix  = $wpdb->base_prefix . 'fsp_';
                $fsp_network = $wpdb->get_var( $wpdb->prepare(
                    "SELECT cs.social_network
                     FROM `{$fsp_prefix}schedules` s
                     INNER JOIN `{$fsp_prefix}channels`         c  ON c.id  = s.channel_id
                     INNER JOIN `{$fsp_prefix}channel_sessions` cs ON cs.id = c.channel_session_id
                     WHERE s.id = %d
                     LIMIT 1",
                    $fsp_sid
                ) );
                if ( $fsp_network && isset( $fsp_slug_to_host[ $fsp_network ] ) ) {
                    // Definitive network resolved. Setting $referrer_url here makes the
                    // click-ID/UTM fallback chain below skip itself (it only runs when
                    // $referrer_url is still empty), so we go straight to host parsing.
                    $referrer_url = 'https://' . $fsp_slug_to_host[ $fsp_network ];
                }
                // If the fsp_sid lookup failed (tables absent, unknown slug, etc.)
                // fall through to the UTM/click-ID fallbacks below.
            }

            if ( $referrer_url !== '' ) {
                // FS-Poster already resolved a definitive network above; keep it.
            } elseif ( $has_gclid ) {
                // Google Ads click — gclid is exclusive to Google Ads auto-tagging.
                // Use Google's own ad-serving domain so it classifies as a Google
                // search referral; it will appear separately from organic google.com.
                $referrer_url = 'https://googleads.g.doubleclick.net';

            } elseif ( $has_fbclid ) {
                // Facebook / Instagram Ads — fbclid is only appended by Meta's ad platform.
                // l.facebook.com is the link-shim domain Meta uses for outbound clicks.
                $referrer_url = 'https://l.facebook.com';

            } elseif ( $utm_source !== '' ) {
                // UTM-source social/search fallback.
                // Map well-known utm_source slugs to their canonical referrer host so
                // e.g. a link with utm_source=twitter produces the same referrer row
                // as a real x.com desktop click, keeping reporting consolidated.
                static $utm_to_host = null;
                if ( $utm_to_host === null ) {
                    $utm_to_host = array(
                        // Social
                        'twitter'   => 'x.com',
                        'x'         => 'x.com',
                        'pinterest' => 'pinterest.com',
                        'facebook'  => 'facebook.com',
                        'fb'        => 'facebook.com',
                        'instagram' => 'instagram.com',
                        'linkedin'  => 'linkedin.com',
                        'youtube'   => 'youtube.com',
                        'reddit'    => 'reddit.com',
                        'tiktok'    => 'tiktok.com',
                        'snapchat'  => 'snapchat.com',
                        'whatsapp'  => 'whatsapp.com',
                        'telegram'  => 't.me',
                        'discord'   => 'discord.com',
                        'threads'   => 'threads.net',
                        'bluesky'   => 'bsky.app',
                        // Search (organic via UTM — e.g. AdWords auto-tag fallback)
                        'google'    => 'google.com',
                        'bing'      => 'bing.com',
                        'duckduckgo' => 'duckduckgo.com',
                        'yahoo'     => 'yahoo.com',
                        // AI assistants. ChatGPT adds utm_source=chatgpt.com to the
                        // links in its answers, and its apps often send no referrer,
                        // so without this those visits were counted as direct.
                        'chatgpt.com' => 'chatgpt.com',
                        'chatgpt'     => 'chatgpt.com',
                    );
                }
                if ( isset( $utm_to_host[ $utm_source ] ) ) {
                    $referrer_url = 'https://' . $utm_to_host[ $utm_source ];
                } else {
                    // Unknown utm_source — treat as direct; don't guess.
                    return null;
                }
            } else {
                return null; // Genuinely direct — no referrer, no click IDs, no UTMs.
            }
        }

        $site_host     = (string) wp_parse_url( get_site_url(), PHP_URL_HOST );
        $referrer_host = (string) wp_parse_url( $referrer_url, PHP_URL_HOST );

        if ( $referrer_host === '' ) return null;

        // Strip leading 'www.' from both sides so that royaltyfreemusichub.com
        // and www.royaltyfreemusichub.com are treated as the same site. Without
        // this, internal navigation between www and non-www variants is stored
        // as 'other' referral traffic.
        $normalize     = static fn( string $h ): string => preg_replace( '/^www\./i', '', strtolower( $h ) );
        if ( $normalize( $referrer_host ) === $normalize( $site_host ) ) return null;

        $referrer_type = self::classify_referrer( $referrer_host );

        $table = GreenOrbStatistics_Database::referrers_table();

        // Cache the full column list once per request so every visit only pays
        // one SHOW COLUMNS cost rather than one per optional column.
        static $ref_cols = null;
        if ( $ref_cols === null ) {
            $ref_cols = array_flip( $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ) ); // phpcs:ignore
        }
        $has_se_col     = isset( $ref_cols['search_engine_name'] );
        $has_ai_col     = isset( $ref_cols['ai_tool_name'] );
        $has_social_col = isset( $ref_cols['social_platform_name'] );

        // Build SELECT dynamically — only include columns we know exist.
        // Core columns (id, referrer_type) always exist; extras guarded above.
        $select_cols = 'id, referrer_type';
        if ( $has_se_col )     $select_cols .= ', search_engine_name';
        if ( $has_ai_col )     $select_cols .= ', ai_tool_name';
        if ( $has_social_col ) $select_cols .= ', social_platform_name';

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT {$select_cols} FROM {$table} WHERE referrer_host = %s LIMIT 1", // phpcs:ignore
            $referrer_host
        ) );

        if ( $existing ) {
            // Patch up rows stored before the per-type name features existed,
            // or before a particular host was added to a registry. One DB write.
            $updates = array();
            $formats = array();

            // 1. Re-classify if the current system assigns a different type.
            //    Catches chatgpt.com stored as 'other', pinterest.com as 'other', etc.
            $stored_type = $existing->referrer_type ?? 'other';
            if ( $stored_type !== $referrer_type ) {
                $updates['referrer_type'] = $referrer_type;
                $formats[]               = '%s';
            }
            $eff_type = $updates['referrer_type'] ?? $stored_type;

            // 2. Fill search_engine_name for search-typed rows if blank.
            if ( $has_se_col && $eff_type === 'search' && class_exists( 'GreenOrbStatistics_Search_Engines' )
                && ( $existing->search_engine_name ?? '' ) === ''
            ) {
                $eng = GreenOrbStatistics_Search_Engines::get_name( $referrer_host );
                if ( $eng !== '' ) { $updates['search_engine_name'] = $eng; $formats[] = '%s'; }
            }

            // 3. Fill ai_tool_name for AI-typed rows if blank.
            if ( $has_ai_col && $eff_type === 'ai' && class_exists( 'GreenOrbStatistics_AI_Tools' )
                && ( $existing->ai_tool_name ?? '' ) === ''
            ) {
                $tool = GreenOrbStatistics_AI_Tools::get_name( $referrer_host );
                if ( $tool !== '' ) { $updates['ai_tool_name'] = $tool; $formats[] = '%s'; }
            }

            // 4. Fill social_platform_name for social-typed rows if blank.
            if ( $has_social_col && $eff_type === 'social' && class_exists( 'GreenOrbStatistics_Social_Platforms' )
                && ( $existing->social_platform_name ?? '' ) === ''
            ) {
                $plat = GreenOrbStatistics_Social_Platforms::get_name( $referrer_host );
                if ( $plat !== '' ) { $updates['social_platform_name'] = $plat; $formats[] = '%s'; }
            }

            if ( ! empty( $updates ) ) {
                $wpdb->update( $table, $updates, array( 'id' => (int) $existing->id ), $formats, array( '%d' ) );
            }

            return (int) $existing->id;
        }

        // ── New referrer row — build INSERT only with columns that exist ──
        $engine_name   = ( $referrer_type === 'search' && class_exists( 'GreenOrbStatistics_Search_Engines' ) )
            ? GreenOrbStatistics_Search_Engines::get_name( $referrer_host ) : '';
        $ai_tool_name  = ( $referrer_type === 'ai' && class_exists( 'GreenOrbStatistics_AI_Tools' ) )
            ? GreenOrbStatistics_AI_Tools::get_name( $referrer_host ) : '';
        $social_name   = ( $referrer_type === 'social' && class_exists( 'GreenOrbStatistics_Social_Platforms' ) )
            ? GreenOrbStatistics_Social_Platforms::get_name( $referrer_host ) : '';

        $insert_data    = array( 'referrer_host' => $referrer_host, 'referrer_type' => $referrer_type );
        $insert_formats = array( '%s', '%s' );

        if ( $has_se_col )     { $insert_data['search_engine_name']   = $engine_name;  $insert_formats[] = '%s'; }
        if ( $has_ai_col )     { $insert_data['ai_tool_name']         = $ai_tool_name; $insert_formats[] = '%s'; }
        if ( $has_social_col ) { $insert_data['social_platform_name'] = $social_name;  $insert_formats[] = '%s'; }

        $wpdb->insert( $table, $insert_data, $insert_formats );

        return $wpdb->insert_id ? (int) $wpdb->insert_id : null;
    }

    /**
     * Classify a referrer host into a broad channel type.
     * Uses GreenOrbStatistics_Search_Engines for search engine detection so the two
     * systems always agree on what counts as a search referrer.
     *
     * @return string 'search' | 'social' | 'ai' | 'other'
     */
    private static function classify_referrer( string $host ): string {
        $host = strtolower( $host );

        // ── 1. AI assistants — MUST run before search ─────────────────────
        // Google hosts like gemini.google.com and bard.google.com contain
        // 'google.' and would be misclassified as search if we checked search
        // engines first. AI check runs first to prevent that.
        if ( class_exists( 'GreenOrbStatistics_AI_Tools' ) && GreenOrbStatistics_AI_Tools::is_ai_tool( $host ) ) {
            return 'ai';
        }

        // Fallback AI patterns (covers new tools before they reach the registry)
        $ai_fallbacks = array(
            'gemini.google.com', 'bard.google.com', 'aistudio.google.com',
            'chat.openai.com', 'chatgpt.com', 'openai.com',
            'perplexity.ai', 'claude.ai', 'anthropic.com',
            'copilot.microsoft.com',
            'you.com', 'phind.com', 'character.ai', 'poe.com',
            'mistral.ai', 'deepseek.com', 'grok.com', 'meta.ai',
            'huggingface.co', 'pi.ai',
        );
        foreach ( $ai_fallbacks as $a ) {
            if ( strpos( $host, $a ) !== false ) return 'ai';
        }

        // ── 2. Search engines ─────────────────────────────────────────────
        if ( class_exists( 'GreenOrbStatistics_Search_Engines' ) && GreenOrbStatistics_Search_Engines::is_search_engine( $host ) ) {
            return 'search';
        }

        $search_fallbacks = array( 'google.', 'bing.', 'yahoo.', 'duckduckgo.', 'yandex.', 'baidu.' );
        foreach ( $search_fallbacks as $engine ) {
            if ( strpos( $host, $engine ) !== false ) return 'search';
        }

        // ── 3. Social networks ────────────────────────────────────────────
        if ( class_exists( 'GreenOrbStatistics_Social_Platforms' ) && GreenOrbStatistics_Social_Platforms::is_social_platform( $host ) ) {
            return 'social';
        }

        $social_fallbacks = array(
            'facebook.', 'twitter.', 'x.com', 't.co', 'instagram.',
            'linkedin.', 'pinterest.', 'youtube.', 'tiktok.', 'reddit.',
            'threads.', 'snapchat.', 'discord.', 'tumblr.', 'whatsapp.',
        );
        foreach ( $social_fallbacks as $s ) {
            if ( strpos( $host, $s ) !== false ) return 'social';
        }

        return 'other';
    }

    /**
     * Atomic increment of the legacy post meta counter.
     * Kept for the Reset View Count tool on the Popular Pages screen.
     */
    private static function increment_post_meta( int $post_id ): void {
        global $wpdb;
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta}
             WHERE post_id = %d AND meta_key = 'greenorb_statistics_view_count' LIMIT 1",
            $post_id
        ) );
        if ( $exists ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->postmeta}
                 SET meta_value = meta_value + 1
                 WHERE post_id = %d AND meta_key = 'greenorb_statistics_view_count'",
                $post_id
            ) );
        } else {
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
                 VALUES (%d, 'greenorb_statistics_view_count', 1)
                 ON DUPLICATE KEY UPDATE meta_value = meta_value + 1",
                $post_id
            ) );
        }
        wp_cache_delete( $post_id, 'post_meta' );
    }


    // ── Cron: custom interval ───────────────────────────────────────────

    /**
     * Register a 30-minute WP-Cron interval for the session-closing job.
     * Hooked to 'cron_schedules' filter.
     */
    // ── Cron: daily summary aggregation ────────────────────────────────

    public static function run_daily_summary(): void {
        $yesterday = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
        $retention = (int) get_option( 'greenorb_statistics_retention_days', 365 );

        // Rebuild a trailing window, not just yesterday. This job only runs when
        // the site receives a request, so a day followed by a day with no
        // requests at all used to be skipped for good: the next run summarised
        // the quiet day and never went back. The rebuild is an upsert from raw
        // visits, so repeating a day is harmless -- but only while that day's
        // raw rows are complete. The prune cutoff falls part-way through a day,
        // so stay two days inside it: re-summarising a partly pruned day would
        // overwrite good totals with smaller ones.
        //
        // The 7 is quoted to site owners: the erase-visitor wording (Settings →
        // Data & Access, the erase success notices, the WP eraser message in
        // class-privacy.php, docs/22-settings.md) says totals "for the last
        // week are recalculated overnight". Change one, change the other.
        $safe_days = max( 1, $retention - 2 );
        $lookback  = min( 7, $safe_days );
        for ( $i = $lookback; $i >= 1; $i-- ) {
            GreenOrbStatistics_Database::rebuild_summary_for_date( gmdate( 'Y-m-d', (int) strtotime( "-{$i} days" ) ) );
        }

        // Older gaps -- a site idle for more than a week, or days missed before
        // this fix -- are healed from a watermark, a bounded number of days per
        // run so a year-long backlog never lands on one request.
        $window_start = gmdate( 'Y-m-d', (int) strtotime( "-{$lookback} days" ) );
        $safe_start   = gmdate( 'Y-m-d', (int) strtotime( "-{$safe_days} days" ) );
        $through      = (string) get_option( 'greenorb_statistics_summary_healed_through', '' );
        $next         = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $through )
            ? gmdate( 'Y-m-d', (int) strtotime( $through . ' +1 day' ) )
            : $safe_start;
        if ( $next < $safe_start ) {
            $next = $safe_start;
        }
        $healed = 0;
        while ( $next < $window_start && $healed < 60 ) {
            GreenOrbStatistics_Database::rebuild_summary_for_date( $next );
            $through = $next;
            $next    = gmdate( 'Y-m-d', (int) strtotime( $next . ' +1 day' ) );
            $healed++;
        }
        if ( $next >= $window_start ) {
            $through = gmdate( 'Y-m-d', (int) strtotime( $window_start . ' -1 day' ) );
        }
        update_option( 'greenorb_statistics_summary_healed_through', $through, false );

        // WooCommerce revenue rollup — rebuild the whole retained window each
        // night so late status changes / refunds are reflected, then days roll
        // off into permanent settled rows as raw orders age out. Self-guards
        // (no-op) when Woo tracking isn't active.
        $win_start = gmdate( 'Y-m-d', (int) strtotime( '-' . max( 1, $retention ) . ' days' ) );
        GreenOrbStatistics_Database::woo_rebuild_summary_for_range( $win_start, $yesterday );

        // Monthly unique-visitor rollup. A finished month's unique count never
        // changes, so only rebuild a short trailing window each night (cheap on
        // shared hosting — not the whole retention window). Then advance the
        // one-time historical backfill in bounded, time-budgeted chunks until
        // it's complete. Both keep year-on-year visitor counts accurate.
        $cur_month     = gmdate( 'Y-m-01', (int) strtotime( current_time( 'Y-m-d' ) ) );
        $vis_win_start = gmdate( 'Y-m-01', (int) strtotime( $cur_month . ' -2 months' ) );
        GreenOrbStatistics_Database::rebuild_visitor_summary_for_range( $vis_win_start, $yesterday );
        GreenOrbStatistics_Database::backfill_visitor_summary();
    }

    public static function run_prune(): void {
        $days = (int) get_option( 'greenorb_statistics_retention_days', 365 );
        GreenOrbStatistics_Database::prune_old_visits( $days );
        // Record the timestamp so the settings page can show "last pruned" and
        // the overdue-cron admin notice can fire if the prune stops running.
        update_option( 'greenorb_statistics_last_prune', current_time( 'mysql' ), false );
    }

    // ── Job: close idle sessions ─────────────────────────────────────────

    /**
     * Close sessions that have been idle for longer than GREENORB_STATISTICS_COOLDOWN.
     *
     * Runs opportunistically via GreenOrbStatistics_Job_Runner (~every 30 minutes of
     * site activity). Finds all open sessions (is_closed = 0) whose
     * last_seen_at is older than the cooldown threshold, then:
     *   - sets is_closed  = 1
     *   - sets ended_at   = last_seen_at  (best available close time)
     *   - is_bounce is already correct (set to 0 when page_count exceeded 1)
     */
    public static function run_close_sessions(): void {
        global $wpdb;
        $sessions_tbl = GreenOrbStatistics_Database::sessions_table();

        if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $sessions_tbl ) ) ) {
            return;
        }

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$sessions_tbl}
             SET    is_closed = 1,
                    ended_at  = last_seen_at
             WHERE  is_closed     = 0
               AND  last_seen_at < DATE_SUB(%s, INTERVAL %d SECOND)",
            current_time( 'mysql' ),
            GREENORB_STATISTICS_COOLDOWN
        ) );
    }


    // ── Admin: Views column in Posts list ──────────────────────────────

    /**
     * Register the Views column for every public non-built-in CPT.
     * Called at init priority 999 so all CPTs are already registered.
     */
    public static function register_cpt_columns(): void {
        $post_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
        foreach ( $post_types as $pt ) {
            add_filter( "manage_{$pt}_posts_columns",         array( __CLASS__, 'add_views_column' ) );
            add_action( "manage_{$pt}_posts_custom_column",   array( __CLASS__, 'render_views_column' ), 10, 2 );
            add_filter( "manage_edit-{$pt}_sortable_columns", array( __CLASS__, 'sortable_views_column' ) );
        }
    }

    public static function add_views_column( array $columns ): array {
        $columns['greenorb_statistics_views'] = '👁 Views';
        return $columns;
    }

    public static function render_views_column( string $column, int $post_id ): void {
        if ( $column !== 'greenorb_statistics_views' ) return;
        echo number_format( GreenOrbStatistics_Database::get_total_views( $post_id ) );
    }

    public static function sortable_views_column( array $columns ): array {
        $columns['greenorb_statistics_views'] = 'greenorb_statistics_views';
        return $columns;
    }

    public static function sort_by_views( \WP_Query $query ): void {
        if ( ! is_admin() || ! $query->is_main_query() ) return;
        if ( $query->get( 'orderby' ) === 'greenorb_statistics_views' ) {
            $query->set( 'meta_key', 'greenorb_statistics_view_count' );
            $query->set( 'orderby', 'meta_value_num' );
        }
    }
}
