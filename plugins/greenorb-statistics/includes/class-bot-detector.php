<?php
/**
 * GreenOrbStatistics_Bot_Detector
 *
 * Detects bots, crawlers, and headless browsers from the user agent string.
 * Called server-side on every AJAX tracking request as a belt-and-suspenders
 * check (most bots won't execute JS at all, but some sophisticated ones do).
 *
 * UA detection uses the Matomo DeviceDetector bot database (LGPL v3) compiled
 * into a single regex. Run bin/update-bots.php to refresh the pattern list from
 * the latest upstream release. Two caching layers keep overhead low:
 *   1. Per-request static cache — compiled regex built once per PHP process.
 *   2. WordPress transient — is_bot() result cached 24 h per UA hash, so
 *      repeat hits from the same bot skip the regex entirely.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Bot_Detector {

    /**
     * Compiled combined regex built from the Matomo bot patterns.
     * Populated once per request; null means not yet initialised.
     *
     * @var string|false|null  false = patterns file missing (fail-open).
     */
    private static $pattern = null;

    /**
     * In-process UA → bool cache so a single request with multiple calls
     * (unlikely but possible) never re-runs the regex.
     *
     * @var array<string,bool>
     */
    private static $ua_cache = [];

    /**
     * Transient TTL for cached is_bot() results (seconds).
     */
    const BOT_CACHE_TTL = DAY_IN_SECONDS;

    /**
     * Returns true if the given user agent string looks like a bot.
     *
     * Caching layers (fastest first):
     *   1. In-process array — same UA within one request.
     *   2. WordPress transient — same UA across requests (24 h TTL).
     *   3. Regex match against Matomo bot patterns (see bots.php header for count).
     *
     * @param  string $user_agent Raw user agent string
     * @return bool
     */
    public static function is_bot( string $user_agent ): bool {
        if ( empty( $user_agent ) ) {
            return true;
        }

        // Layer 1: in-process cache
        if ( array_key_exists( $user_agent, self::$ua_cache ) ) {
            return self::$ua_cache[ $user_agent ];
        }

        // Layer 2: transient cache (survives across requests).
        // The 'v2' suffix invalidates any stale results cached when the regex
        // delimiter was wrong (PREG_INTERNAL_ERROR made every result '0').
        $cache_key = 'greenorb_statistics_bd2_' . md5( $user_agent );
        $cached    = get_transient( $cache_key );
        if ( $cached !== false ) {
            $result = (bool) $cached;
            self::$ua_cache[ $user_agent ] = $result;
            return $result;
        }

        // Layer 3: regex match
        $result = self::match_bot_pattern( $user_agent );

        // Store in both caches
        self::$ua_cache[ $user_agent ] = $result;
        // Transient stores 1/0 (get_transient returns false for missing keys,
        // so we need a non-false value even for "not a bot").
        set_transient( $cache_key, $result ? '1' : '0', self::BOT_CACHE_TTL );

        return $result;
    }

    /**
     * Runs the actual Matomo regex match against the UA string.
     * Builds and caches the combined pattern once per request.
     *
     * @param  string $user_agent
     * @return bool
     */
    /** True once a preg failure has been logged this request (see below). */
    private static bool $match_error_logged = false;

    private static function match_bot_pattern( string $user_agent ): bool {
        if ( self::$pattern === null ) {
            self::$pattern = self::build_pattern();
        }

        if ( self::$pattern === false ) {
            // Patterns file missing — fail open, behavioural checks still apply.
            return false;
        }

        // preg_match() reports failure by return value, not by throwing, so the
        // result is checked rather than wrapped in a try/catch. build_pattern()
        // has already proved the pattern compiles, which leaves the runtime
        // limits: a pathological UA can exhaust pcre.backtrack_limit, and that
        // also returns false — indistinguishable from "not a bot" unless asked.
        $matched = preg_match( self::$pattern, $user_agent );

        if ( $matched === false ) {
            $err = preg_last_error();
            if ( $err !== PREG_NO_ERROR && ! self::$match_error_logged ) {
                // Logged once per request, not once per call: is_bot() runs for
                // every tracked hit and a repeating fault would flood the log.
                self::$match_error_logged = true;
                error_log( 'GreenOrb Statistics: bot regex match failed (preg error ' . $err . ') — user-agent bot detection is inactive this request; behavioural checks still apply.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            }
            return false; // Fail open: never call a real visitor a bot on our own error.
        }

        return (bool) $matched;
    }

    /**
     * Loads the Matomo bot patterns and compiles them into a single
     * case-insensitive alternation regex.
     *
     * Source priority:
     *   1. wp_options (kept current by GreenOrbStatistics_Bot_List_Updater's weekly cron).
     *   2. Bundled bots.php (fallback for fresh installs before the first cron run).
     *
     * @return string|false  The compiled pattern, or false if no patterns are available.
     */
    private static function build_pattern() {
        // Primary: auto-updated patterns stored in wp_options.
        if ( class_exists( 'GreenOrbStatistics_Bot_List_Updater' ) ) {
            $patterns = GreenOrbStatistics_Bot_List_Updater::get_patterns();
        } else {
            $patterns = array();
        }

        // The stored list came from a third-party file fetched over the network,
        // so it is not trusted to compile. If it doesn't, fall back to the
        // bundled snapshot rather than running with a dead pattern — a regex that
        // fails to compile makes preg_match() return false for every request,
        // which reads as "nobody is a bot" and silently switches UA detection off.
        if ( ! empty( $patterns ) ) {
            $compiled = self::compile( $patterns );
            if ( $compiled !== false ) {
                return $compiled;
            }
            error_log( 'GreenOrb Statistics: stored bot list did not compile — falling back to the bundled snapshot.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
        }

        // Fallback: bundled snapshot (ships with the plugin, always available).
        $file = __DIR__ . '/lib/MatomoBots/bots.php';
        if ( ! file_exists( $file ) ) {
            error_log( 'GreenOrb Statistics: Matomo bots.php not found at ' . $file ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            return false;
        }
        $patterns = include $file;
        if ( ! is_array( $patterns ) || empty( $patterns ) ) {
            error_log( 'GreenOrb Statistics: Matomo bots.php returned no patterns.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            return false;
        }

        return self::compile( $patterns );
    }

    /**
     * Join patterns into one case-insensitive alternation and prove it compiles.
     *
     * Use '#' as the delimiter — three Matomo patterns contain literal '~'
     * which would prematurely terminate a '~'-delimited regex and cause
     * PREG_INTERNAL_ERROR on every call, silently disabling UA detection.
     *
     * The compile test is a real match against an empty subject: preg_match()
     * does NOT throw on a malformed pattern, it emits a warning and returns
     * false, so a try/catch cannot detect this and only the return value can.
     * The '@' keeps that one probe out of the site's error log; the caller logs
     * the outcome in language the site owner can act on.
     *
     * @param  string[] $patterns
     * @return string|false  The compiled pattern, or false if it does not compile.
     */
    private static function compile( array $patterns ) {
        $joined = '#(?:' . implode( '|', $patterns ) . ')#i';
        return @preg_match( $joined, '' ) === false ? false : $joined; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- deliberate: this is the compile probe, and a malformed third-party pattern must not spray warnings on every page view.
    }

    /**
     * Returns the raw user agent from the current server request, sanitised.
     */
    public static function get_user_agent(): string {
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
            : '';
        return $ua;
    }

    /**
     * Check whether an IP address appears in the exclusion list.
     *
     * Supports plain IPs and CIDR notation (e.g. 103.252.200.0/24).
     *
     * @param  string $ip             The IP to check.
     * @param  string $exclusion_list Newline-separated list of IPs/CIDRs.
     * @return bool
     */
    public static function is_ip_excluded( string $ip, string $exclusion_list ): bool {
        if ( $exclusion_list === '' || $ip === '' ) return false;

        $is_ipv6 = strpos( $ip, ':' ) !== false;

        // ── IPv6 path ────────────────────────────────────────────────────────
        // PHP's ip2long/long2ip only handle IPv4. For IPv6 we use inet_pton()
        // for binary comparison.  Full CIDR prefix matching is supported via
        // bitwise comparison of the packed binary strings.
        if ( $is_ipv6 ) {
            $ip_bin = @inet_pton( $ip );
            if ( $ip_bin === false ) return false;

            foreach ( explode( "\n", $exclusion_list ) as $entry ) {
                $entry = trim( $entry );
                if ( $entry === '' || strpos( $entry, ':' ) === false ) continue;

                if ( strpos( $entry, '/' ) !== false ) {
                    // IPv6 CIDR (e.g. 2001:db8::/32)
                    list( $subnet_str, $prefix ) = explode( '/', $entry, 2 );
                    $prefix     = (int) $prefix;
                    $subnet_bin = @inet_pton( $subnet_str );
                    if ( $subnet_bin === false || $prefix < 0 || $prefix > 128 ) continue;

                    // Compare the first $prefix bits of both packed strings.
                    $full_bytes  = (int) ( $prefix / 8 );
                    $remainder   = $prefix % 8;
                    if ( substr( $ip_bin, 0, $full_bytes ) !== substr( $subnet_bin, 0, $full_bytes ) ) continue;
                    if ( $remainder > 0 ) {
                        $mask = 0xff & ( 0xff << ( 8 - $remainder ) );
                        if ( ( ord( $ip_bin[ $full_bytes ] ) & $mask ) !== ( ord( $subnet_bin[ $full_bytes ] ) & $mask ) ) continue;
                    }
                    return true;
                } else {
                    // Exact IPv6 match — normalise via inet_pton to handle
                    // compressed vs. expanded forms (::1 vs 0:0:0:0:0:0:0:1).
                    $entry_bin = @inet_pton( $entry );
                    if ( $entry_bin !== false && $ip_bin === $entry_bin ) return true;
                }
            }
            return false;
        }

        // ── IPv4 path (unchanged) ────────────────────────────────────────────
        $ip_long = ip2long( $ip );
        if ( $ip_long === false ) return false;

        foreach ( explode( "\n", $exclusion_list ) as $entry ) {
            $entry = trim( $entry );
            if ( $entry === '' ) continue;

            if ( strpos( $entry, '/' ) !== false ) {
                // CIDR notation
                list( $subnet, $bits ) = explode( '/', $entry, 2 );
                $bits        = (int) $bits;
                $subnet_long = ip2long( $subnet );
                if ( $subnet_long === false || $bits < 0 || $bits > 32 ) continue;
                $mask = $bits === 0 ? 0 : ( ~0 << ( 32 - $bits ) );
                if ( ( $ip_long & $mask ) === ( $subnet_long & $mask ) ) {
                    return true;
                }
            } else {
                // Exact IP match
                if ( $ip === $entry ) return true;
            }
        }

        return false;
    }

    /**
     * Heuristic check: does the UA string look like it could be a real browser?
     *
     * Every browser capable of executing JavaScript has included 'Mozilla' in
     * its UA string since the late 1990s — Chrome, Firefox, Safari, Edge, IE,
     * Samsung Browser, UC Browser, and every mobile WebKit variant all do.
     *
     * Since greenorb-statistics is JS-only (tracking fires via an AJAX call the visitor's
     * browser makes), any request that reaches this endpoint without 'Mozilla'
     * in its UA almost certainly isn't a real browser. This catches obfuscated
     * crawlers and custom scrapers whose strings don't appear in the bot pattern
     * list but also don't resemble any real browser.
     *
     * The only notable exception is pre-2013 Opera ('Opera/X.X'), but that
     * browser has negligible usage and is already caught by the Matomo patterns.
     *
     * @param  string $user_agent
     * @return bool  true = suspicious (treat as bot), false = looks like a real browser.
     */
    public static function has_suspicious_ua( string $user_agent ): bool {
        if ( $user_agent === '' ) {
            return false; // empty UA is handled separately by block_empty_ua
        }
        return stripos( $user_agent, 'Mozilla' ) === false;
    }

    /**
     * Check whether a Chromium-based UA is missing its Client Hints header.
     *
     * Chrome and Edge (both Chromium) send the Sec-CH-UA request header on
     * every fetch/XHR by default since Chrome 89. Bots that copy a Chrome UA
     * string but don't run a real browser almost never replicate this header,
     * so its absence is a reliable signal when the UA claims to be Chrome.
     *
     * Firefox and Safari do not send Sec-CH-UA at all — the check is skipped
     * entirely for those UAs to avoid false positives.
     *
     * @param  string $user_agent
     * @return bool  true = suspicious (treat as bot), false = looks legitimate.
     */
    public static function has_suspicious_client_hints( string $user_agent ): bool {
        if ( stripos( $user_agent, 'Chrome/' ) === false ) {
            return false;
        }
        $sec_ch_ua = isset( $_SERVER['HTTP_SEC_CH_UA'] )
            ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_CH_UA'] ) ) )
            : '';

        if ( $sec_ch_ua !== '' ) {
            // Header present — record that the hosting stack forwards Sec-CH-UA,
            // so its ABSENCE on other requests is a meaningful signal. Refreshed
            // at most every 6 hours to keep writes off the hot path.
            $seen = (int) get_option( 'greenorb_statistics_sec_ch_ua_seen', 0 );
            if ( time() - $seen > 6 * HOUR_IN_SECONDS ) {
                update_option( 'greenorb_statistics_sec_ch_ua_seen', time() );
            }
            return false;
        }

        // Header absent. Self-calibration: only treat that as a bot signal when
        // the stack has provably delivered Sec-CH-UA within the last 24 hours.
        // Many proxies / CDNs / security layers strip Sec-* headers wholesale —
        // on such hosts EVERY real Chrome and Edge visitor would otherwise be
        // rejected here (while Safari/Firefox still record), silently dropping
        // most of the site's traffic at strict sensitivity.
        $seen = (int) get_option( 'greenorb_statistics_sec_ch_ua_seen', 0 );
        return $seen > 0 && ( time() - $seen ) <= DAY_IN_SECONDS;
    }

    /**
     * Check whether the UA string lacks any recognised browser engine token.
     *
     * Every real browser includes at least one of these in its UA string:
     *   AppleWebKit — Chrome, Safari, Edge, Samsung, and all WebKit variants
     *   Gecko/      — Firefox (the slash distinguishes it from "like Gecko")
     *   Trident/    — Internet Explorer
     *
     * Bots that prepend Mozilla/5.0 to pass the has_suspicious_ua() check
     * typically stop there and omit the engine token, leaving a string like
     * "Mozilla/5.0 (compatible; BotName/1.0)" with no engine fingerprint.
     *
     * @param  string $user_agent
     * @return bool  true = suspicious (treat as bot), false = engine found.
     */
    public static function has_unrecognized_browser_engine( string $user_agent ): bool {
        if ( $user_agent === '' ) {
            return false;
        }
        return stripos( $user_agent, 'AppleWebKit' ) === false
            && strpos(  $user_agent, 'Gecko/' )      === false
            && stripos( $user_agent, 'Trident/' )    === false;
    }

    /**
     * Check whether the UA identifies a headless browser or automation tool.
     *
     * The Matomo pattern list can't be relied on for these: upstream treats
     * Headless Chrome and PhantomJS as browser entries rather than bot entries
     * (see matomo-org/device-detector issues #5691 and #7441), and the
     * automation frameworks (Puppeteer, Playwright, Selenium) have no entry of
     * any kind. Their UAs also carry Mozilla + AppleWebKit tokens, so every UA
     * heuristic above passes them. Catching the tool names here means we no
     * longer depend solely on the navigator.webdriver client signal, which
     * automation frameworks can switch off.
     *
     * @param  string $user_agent
     * @return bool  true = headless/automation UA (treat as bot).
     */
    public static function is_headless_ua( string $user_agent ): bool {
        if ( $user_agent === '' ) {
            return false;
        }
        return (bool) preg_match( '/HeadlessChrome|PhantomJS|Puppeteer|Playwright|Selenium/i', $user_agent );
    }

    // ── Referrer spam ─────────────────────────────────────────────────────────

    /** Option: skip hits whose referrer is a known spam site (on by default). */
    const OPT_REFERRER_SPAM = 'greenorb_statistics_block_referrer_spam';

    /**
     * Known referrer-spam domains, as a lookup set. Bundled with the plugin
     * (includes/lib/ReferrerSpam/spammers.php, Matomo's public-domain list,
     * refreshed each release by bin/update-referrer-spam.php) — nothing is
     * downloaded on the site owner's server.
     *
     * @return array<string, true>
     */
    public static function referrer_spam_domains(): array {
        static $set = null;
        if ( $set === null ) {
            $file = __DIR__ . '/lib/ReferrerSpam/spammers.php';
            $list = file_exists( $file ) ? include $file : array();
            $set  = is_array( $list ) ? array_fill_keys( array_map( 'strval', $list ), true ) : array();
        }
        return $set;
    }

    /**
     * True when a referrer URL belongs to a known spam site, or a subdomain of
     * one (www.spam.example and x.spam.example both match spam.example).
     * Referrer spam is automated: fake "visits" sent so the spammer's address
     * turns up in the site's Referrers report.
     */
    public static function is_referrer_spam( string $referrer ): bool {
        if ( $referrer === '' || ! get_option( self::OPT_REFERRER_SPAM, 1 ) ) {
            return false;
        }
        $host = strtolower( (string) wp_parse_url( $referrer, PHP_URL_HOST ) );
        if ( $host === '' ) {
            return false;
        }
        $set   = self::referrer_spam_domains();
        $parts = explode( '.', $host );
        // Check the host and each parent domain down to two labels.
        while ( count( $parts ) >= 2 ) {
            if ( isset( $set[ implode( '.', $parts ) ] ) ) {
                return true;
            }
            array_shift( $parts );
        }
        return false;
    }

    // ── Hits sent from another website ────────────────────────────────────────

    /**
     * True when the browser says this tracking hit was sent from a page on a
     * different website (Sec-Fetch-Site: cross-site). The tracker always sends
     * from the page itself, so a real hit is same-origin (or same-site for a
     * subdomain); a cross-site one has been forged from elsewhere.
     *
     * Only a hit that SAYS it is cross-site is refused: some privacy browsers
     * and older ones send no Sec-Fetch headers at all, and those still count.
     * Google Translate's translated copy of a page (*.translate.goog) is real
     * people reading the site in another language, so it is allowed; the
     * greenorb_statistics_allowed_cross_site_origin filter can allow others.
     */
    public static function is_cross_site_hit(): bool {
        $site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) ) : '';
        if ( $site !== 'cross-site' ) {
            return false;
        }
        $origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? strtolower( (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ), PHP_URL_HOST ) ) : '';
        $allowed = $origin !== '' && substr( $origin, -strlen( '.translate.goog' ) ) === '.translate.goog';
        return ! (bool) apply_filters( 'greenorb_statistics_allowed_cross_site_origin', $allowed, $origin );
    }

    // ── The owner's own bot keywords ──────────────────────────────────────────

    /** Option: extra bot keywords, one per line. */
    const OPT_KEYWORDS = 'greenorb_statistics_bot_keywords';

    /** Shortest keyword honoured — anything shorter would match ordinary browsers. */
    const KEYWORD_MIN_LENGTH = 4;

    /**
     * The owner's keywords, cleaned: trimmed, at least KEYWORD_MIN_LENGTH
     * characters, no duplicates (case-insensitive).
     *
     * @return string[]
     */
    public static function parse_keywords( string $text ): array {
        $out = array();
        foreach ( preg_split( '/\R/', $text ) ?: array() as $line ) {
            $k = trim( $line );
            if ( strlen( $k ) >= self::KEYWORD_MIN_LENGTH && ! isset( $out[ strtolower( $k ) ] ) ) {
                $out[ strtolower( $k ) ] = $k;
            }
        }
        return array_values( $out );
    }

    /**
     * True when the user agent contains one of the owner's bot keywords (not
     * case-sensitive) — for a scraper or tool the built-in list doesn't know.
     */
    public static function matches_owner_keyword( string $user_agent ): bool {
        if ( $user_agent === '' ) {
            return false;
        }
        foreach ( self::parse_keywords( (string) get_option( self::OPT_KEYWORDS, '' ) ) as $k ) {
            if ( stripos( $user_agent, $k ) !== false ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Daily hit-cap check — flag identities that rack up more page views in a
     * calendar day than any plausible human reader.
     *
     * Complements is_rate_limited(): the per-minute window catches fast
     * scrapers, but a crawler fetching one page every few seconds stays under
     * any per-minute limit while accumulating thousands of views a day. This
     * counts hits per IP per calendar day in a transient (same
     * privacy-preserving hashed-key approach as the rate limiter — the raw IP
     * is never stored). Keyed on IP alone, deliberately: rotating the UA per
     * request is a common evasion trick and must not reset the counter.
     *
     * Disabled unless the admin sets a threshold (Settings → Bot detection).
     *
     * @param  string $ip         Raw visitor IP (used for hash only).
     * @param  int    $threshold  Max hits allowed per day (0 = disabled).
     * @return bool               True if the daily cap is exceeded.
     */
    public static function is_daily_limited( string $ip, int $threshold ): bool {
        if ( $threshold <= 0 || $ip === '' || $ip === '0.0.0.0' ) {
            return false;
        }

        $salt = get_option( 'greenorb_statistics_hash_salt', '' );
        $day  = current_time( 'Y-m-d' );
        $key  = 'greenorb_statistics_dl_' . substr( hash( 'sha256', $salt . $ip . $day ), 0, 24 );

        $count = (int) get_transient( $key );
        $count++;
        set_transient( $key, $count, DAY_IN_SECONDS );

        return $count > $threshold;
    }

    /**
     * Check whether the client-side signals look like a bot.
     *
     * Examines optional client-side signals (webdriver flag, screen size,
     * timezone offset, language count) to detect headless browsers and
     * automated scripts that pass the user agent check.
     *
     * @param  array $signals  Associative array of client signals:
     *                         'webdriver'   => bool,
     *                         'screen_w'    => int,
     *                         'screen_h'    => int,
     *                         'tz_offset'   => int|null  (minutes; null = not sent)
     *                         'lang_count'  => int|null  (navigator.languages.length)
     * @return bool
     */
    public static function has_bot_signals( array $signals ): bool {
        // navigator.webdriver is true in headless/automated browsers
        if ( ! empty( $signals['webdriver'] ) ) {
            return true;
        }

        // Zero screen dimensions indicate headless environments
        $w = (int) ( $signals['screen_w'] ?? 0 );
        $h = (int) ( $signals['screen_h'] ?? 0 );
        if ( $w === 0 && $h === 0 ) {
            return true;
        }

        // Unrealistically small screens — real devices are at least 240px wide
        if ( $w > 0 && $h > 0 && ( $w < 240 || $h < 240 ) ) {
            return true;
        }

        // navigator.languages is typically empty/single only in headless browsers.
        // lang_count is only set when the JS tracker reports it; null means the
        // old tracker without the language field, so we skip the check.
        if ( isset( $signals['lang_count'] ) && $signals['lang_count'] !== null ) {
            $lang_count = (int) $signals['lang_count'];
            if ( $lang_count === 0 ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rate-limit check — flag visitors hitting pages too fast to be human.
     *
     * Uses WordPress transients to track hit counts per anonymised identifier
     * over a short sliding window. Privacy-preserving: stores only a SHA-256
     * hash of IP+UA, never the raw values. Returns true (= "looks like a bot")
     * if the visitor has exceeded the threshold.
     *
     * Defaults: 30 hits in 60 seconds — tuned to allow social preview bursts
     * (Facebook/Twitter/Slack fetching multiple URLs when someone shares a
     * link) and fast navigation through a menu, while catching scrapers.
     *
     * @param  string $ip         Raw visitor IP (used for hash only).
     * @param  string $user_agent Raw user agent (used for hash only).
     * @param  int    $threshold  Max hits allowed in the window.
     * @param  int    $window     Window size in seconds.
     * @return bool               True if rate limit exceeded (treat as bot).
     */
    public static function is_rate_limited(
        string $ip,
        string $user_agent,
        int $threshold = 30,
        int $window = 60
    ): bool {
        if ( $ip === '' || $ip === '0.0.0.0' ) {
            return false;
        }

        // Allow admins to tune via option without touching code
        $threshold = (int) apply_filters( 'greenorb_statistics_rate_limit_threshold', $threshold );
        $window    = (int) apply_filters( 'greenorb_statistics_rate_limit_window', $window );

        if ( $threshold <= 0 ) {
            return false; // Disabled via filter
        }

        // Privacy-preserving key — we never store the raw IP/UA
        $salt = get_option( 'greenorb_statistics_hash_salt', '' );
        $key  = 'greenorb_statistics_rl_' . substr( hash( 'sha256', $salt . $ip . $user_agent ), 0, 24 );

        $count = (int) get_transient( $key );
        $count++;

        // Always refresh the TTL so the sliding window stays active for busy clients
        set_transient( $key, $count, $window );

        return ( $count > $threshold );
    }

    /**
     * Returns the active bot-detection configuration for a given sensitivity preset.
     *
     * Presets control which detection layers are active and how aggressively they
     * are tuned. Security-critical layers (nonces, HMAC tokens, IP exclusion list,
     * admin skip, DNT/consent) are never affected by this setting.
     *
     * @param  string $level  'off' | 'lenient' | 'standard' | 'strict'
     * @return array {
     *     bool $check_ua        Run Matomo bot-pattern UA signature check.
     *     bool $check_signals   Run headless-browser signal check.
     *     bool $block_empty_ua  Treat an empty User-Agent as a bot.
     *     int  $rate_limit      Max hits per window (0 = disabled).
     *     int  $events_rate_limit Max event hits per window (0 = disabled).
     * }
     */
    public static function get_sensitivity_config( string $level ): array {
        switch ( $level ) {
            case 'off':
                return array(
                    'check_ua'            => false,
                    'check_signals'       => false,
                    'block_empty_ua'      => false,
                    'check_ua_heuristic'  => false,
                    'check_client_hints'  => false,
                    'rate_limit'          => 0,
                    'events_rate_limit'   => 0,
                );
            case 'lenient':
                return array(
                    'check_ua'            => false,
                    'check_signals'       => false,
                    'block_empty_ua'      => false,
                    'check_ua_heuristic'  => false,
                    'check_client_hints'  => false,
                    'rate_limit'          => 100,
                    'events_rate_limit'   => 500,
                );
            case 'strict':
                return array(
                    'check_ua'            => true,
                    'check_signals'       => true,
                    'block_empty_ua'      => true,
                    'check_ua_heuristic'  => true,
                    'check_client_hints'  => true,
                    'rate_limit'          => 10,
                    'events_rate_limit'   => 60,
                );
            case 'standard':
            default:
                return array(
                    'check_ua'            => true,
                    'check_signals'       => true,
                    'block_empty_ua'      => true,
                    'check_ua_heuristic'  => true,
                    'check_client_hints'  => false,
                    'rate_limit'          => 30,
                    'events_rate_limit'   => 200,
                );
        }
    }

    /**
     * Returns the visitor's IP address.
     *
     * SECURITY — proxy-header trust policy
     * ─────────────────────────────────────
     * Forwarded headers (X-Forwarded-For, CF-Connecting-IP, X-Real-IP) can be
     * set to any value by the HTTP client. Trusting them unconditionally lets
     * any visitor spoof their IP and bypass IP exclusions or rate limits.
     *
     * Safe default: proxy headers are only trusted when REMOTE_ADDR is a
     * private or reserved address — the expected topology when the web server
     * sits behind a load balancer or reverse proxy on a private network.
     *
     * Sites that terminate TLS at a CDN whose edge IPs are public (e.g.
     * Cloudflare, Fastly) should add the following to a mu-plugin or
     * functions.php so that the real visitor IP is captured correctly:
     *
     *   add_filter( 'greenorb_statistics_trust_proxy_headers', '__return_true' );
     *
     * The IP is NEVER stored — it is only used ephemerally to build the
     * daily anonymised hash and for geo-lookup.
     */
    public static function get_ip(): string {
        $remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
            ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) )
            : '';

        // Is the direct connection coming from a private/reserved address?
        // If yes, we're sitting behind a proxy and can trust forwarded headers.
        // If no, we have a direct public connection — forwarded headers are
        // client-controlled and must be ignored to prevent spoofing.
        $is_private_connection = ! filter_var(
            $remote_addr,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );

        $trust_proxy = $is_private_connection
            || (bool) apply_filters( 'greenorb_statistics_trust_proxy_headers', false );

        if ( $trust_proxy ) {
            foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $header ) {
                if ( ! empty( $_SERVER[ $header ] ) ) {
                    // X-Forwarded-For can be a comma-separated list; the leftmost
                    // entry is the original client IP added by the first proxy.
                    $ip = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
                    $ip = trim( $ip[0] );
                    if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                        return $ip;
                    }
                }
            }
        }

        // Fallback: use the direct connection address.
        if ( filter_var( $remote_addr, FILTER_VALIDATE_IP ) ) {
            return $remote_addr;
        }

        return '0.0.0.0';
    }
}
