<?php
/**
 * GreenOrbStatistics — Events Module
 *
 * Responsibilities:
 *   - Register the REST endpoint POST /wp-json/greenorb-statistics/v1/event
 *   - Authenticate incoming events by reusing the existing per-visit
 *     duration HMAC token (GreenOrbStatistics_PageViews_Module::verify_duration_token)
 *   - Pass validated events to GreenOrbStatistics_Events::record() for storage
 *   - Enqueue the client-side events tracker that watches for downloads
 *     and outbound link clicks (Phase 3).  Media plays (Phase 4) and
 *     scroll milestones (Phase 5) extend the same JS module.
 *
 * Design notes:
 *   - The endpoint is the only public side-channel; event_type is
 *     whitelist-validated here rather than relying on DB constraints.
 *   - The visitor_hash for an event is pulled from the visit row rather
 *     than trusted from the client, so a tampered client cannot forge a
 *     different visitor identity.
 *   - Rate limiting reuses the same transient-keyed helper as pageviews
 *     but with a higher threshold because a single pageview can legitimately
 *     fire 4-6 events (initial load, scroll milestones, click).
 *   - The tracker waits for a `greenorb-statistics:visit-ready` CustomEvent
 *     dispatched by the page-views tracker once the /hit request has
 *     returned a valid visit_id and dur_token.  Clicks made before that
 *     event arrives are queued (max 50) and flushed on ready.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Events_Module implements GreenOrbStatistics_Module {

    // ── Lifecycle ───────────────────────────────────────────────────────

    public static function activate(): void {
        // Nothing yet — schema is owned by GreenOrbStatistics_Database.
    }

    public static function deactivate(): void {
        // Nothing to tear down at module level; no cron hooks registered.
    }

    public static function init(): void {
        add_action( 'rest_api_init',       array( __CLASS__, 'register_rest_routes' ) );
        add_action( 'wp_enqueue_scripts',  array( __CLASS__, 'enqueue_events_tracker' ), 20 );

        if ( class_exists( 'GreenOrbStatistics_Pretty_Links' ) ) {
            GreenOrbStatistics_Pretty_Links::init();
        }
    }


    // ── Defaults and option helpers ─────────────────────────────────────

    /**
     * Default download file extensions (without the leading dot).
     * Anchor hrefs whose pathname ends with any of these are classified
     * as downloads rather than outbound clicks.
     *
     * Phase 3 list (audio / archives / documents):
     *   mp3 wav flac ogg m4a aiff aac  — audio formats a royalty-free
     *                                    music site delivers
     *   zip rar 7z                     — archive bundles
     *   pdf                            — legal / licence documents
     *   doc docx                       — Word documents
     */
    const DEFAULT_DOWNLOAD_EXTENSIONS = 'mp3,wav,flac,ogg,m4a,aiff,aac,zip,rar,7z,pdf,doc,docx';

    /**
     * @return array  Lower-case extension strings, without the leading dot.
     */
    public static function get_download_extensions(): array {
        $raw = (string) get_option( 'greenorb_statistics_download_extensions', self::DEFAULT_DOWNLOAD_EXTENSIONS );
        $parts = preg_split( '/[\s,]+/', strtolower( $raw ), -1, PREG_SPLIT_NO_EMPTY );
        $parts = array_map( function( $p ) {
            return ltrim( $p, '.' );
        }, $parts );
        // Whitelist to a-z0-9 only — no wildcards, no regex, no injection.
        $parts = array_filter( $parts, function( $p ) {
            return (bool) preg_match( '/^[a-z0-9]{1,10}$/', $p );
        } );
        return array_values( array_unique( $parts ) );
    }

    /**
     * Additional hostnames to treat as internal (not outbound).  Beyond
     * the current site's host and any subdomain sharing its registrable
     * root, an admin can list further hosts here (e.g. a CloudFront URL
     * on a different domain that actually serves this site's assets).
     *
     * @return array  Lower-case hostnames, no protocol, no path.
     */
    public static function get_internal_hosts(): array {
        $raw = (string) get_option( 'greenorb_statistics_internal_hosts', '' );
        $parts = preg_split( '/[\s,]+/', strtolower( $raw ), -1, PREG_SPLIT_NO_EMPTY );
        // Accept host names only — strip protocol/path if the user pasted a URL.
        $parts = array_map( function( $p ) {
            if ( preg_match( '#^https?://#i', $p ) ) {
                $p = (string) wp_parse_url( $p, PHP_URL_HOST );
            }
            return $p;
        }, $parts );
        $parts = array_filter( $parts, function( $p ) {
            return $p !== '' && (bool) preg_match( '/^[a-z0-9.\-]+$/', $p );
        } );
        return array_values( array_unique( $parts ) );
    }


    /**
     * URL path prefixes that identify cloaked affiliate links on this domain.
     *
     * Stored as newline-separated paths (e.g. "/recommends/\n/go/").  Each
     * entry is normalised to lowercase with a leading and trailing slash so
     * that the JS prefix check is unambiguous — "/recommends/" will never
     * accidentally match "/recommends-something/" because the slug boundary
     * is always a slash.
     *
     * Accepts full URLs in the textarea — the host portion is stripped so
     * copy-pasting "https://royaltyfreemusichub.com/recommends/" just works.
     *
     * @return string[]  Lower-case path strings, each starting and ending with /
     */
    public static function get_affiliate_paths(): array {
        $raw   = (string) get_option( 'greenorb_statistics_affiliate_paths', '' );
        $parts = preg_split( '/[\r\n,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array();

        $paths = array();
        foreach ( $parts as $p ) {
            $p = trim( $p );
            if ( $p === '' ) continue;

            // Strip protocol + host if the user pasted a full URL.
            if ( preg_match( '#^https?://#i', $p ) ) {
                $parsed = (string) wp_parse_url( $p, PHP_URL_PATH );
                $p      = $parsed ?: '';
            }

            $p = strtolower( $p );

            // Ensure a leading slash.
            if ( $p === '' || $p[0] !== '/' ) {
                $p = '/' . $p;
            }

            // Ensure a trailing slash so "/recommends" doesn't accidentally
            // match "/recommends-something".
            if ( substr( $p, -1 ) !== '/' ) {
                $p .= '/';
            }

            // Allow only path-safe characters: letters, digits, hyphens,
            // underscores, dots, and forward slashes.
            if ( ! preg_match( '#^(/[a-z0-9._/-]+)+/$#', $p ) ) {
                continue;
            }

            $paths[] = $p;
        }

        return array_values( array_unique( $paths ) );
    }

    /**
     * CSS selectors the admin has opted into for generic click tracking.
     * Stored one-per-line in greenorb_statistics_click_selectors. Clicks on elements
     * matching any of these (or carrying a data-greenorb-track attribute, handled
     * client-side with zero config) are recorded as 'click' events. Empty by
     * default — the feature does nothing until selectors or attributes exist.
     *
     * @return string[]  Up to 30 sanitised selector strings (≤200 chars each).
     */
    public static function get_click_selectors(): array {
        $raw   = (string) get_option( 'greenorb_statistics_click_selectors', '' );
        $parts = preg_split( '/[\r\n]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array();

        $selectors = array();
        foreach ( $parts as $sel ) {
            $sel = trim( sanitize_text_field( $sel ) );
            if ( $sel === '' || strlen( $sel ) > 200 ) {
                continue;
            }
            $selectors[] = $sel;
            if ( count( $selectors ) >= 30 ) {
                break;
            }
        }
        return array_values( array_unique( $selectors ) );
    }


    /**
     * True when the admin has opted into looking up media titles from YouTube's
     * and SoundCloud's public oEmbed endpoints. Off by default: this is the only
     * part of media tracking that makes an outbound request from the site's own
     * server, so it is never made on the owner's behalf without them asking.
     *
     * Turning it off costs very little. The player APIs hand the title to the
     * tracker client-side on virtually every play, and that path is unaffected —
     * the oEmbed call is only a fallback for the rare play that starts before the
     * player is ready (autoplay). Without it those rows show the URL instead.
     */
    public static function title_lookup_enabled(): bool {
        return (bool) get_option( 'greenorb_statistics_media_title_lookup', false );
    }


    // ── Front-end: enqueue the events tracker ──────────────────────────

    /**
     * Enqueued at priority 20 so it runs after the page-views tracker
     * (default priority 10).  The events tracker listens for a custom
     * event dispatched by the page-views tracker once the visit row is
     * authenticated — until that arrives it simply queues clicks.
     *
     * We intentionally mirror the page-views tracker's own skip rules
     * (admins, DNT, non-trackable pages) so we don't attach a click
     * listener on pages that won't record the visit anyway.
     */
    public static function enqueue_events_tracker(): void {
        if ( GreenOrbStatistics_Privacy::is_user_role_excluded() ) return;
        if ( class_exists( 'GreenOrbStatistics_GDPR' ) && GreenOrbStatistics_GDPR::is_do_not_track() ) return;
        // Matches the page-views tracker's consent gate. This one matters more:
        // on a page with a YouTube or SoundCloud embed this tracker injects that
        // provider's player API, so without the gate a visitor who declined
        // statistics still gets a third-party script attached on their behalf.
        if ( ! GreenOrbStatistics_Privacy::may_track() ) return;

        // Only attach where a visit will actually be recorded.
        $page = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::detect() : null;
        if ( ! $page ) return;

        $site_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        $site_host = strtolower( $site_host );
        // Strip a leading "www." so subdomain-of-root matching works for both
        // "example.com" and "www.example.com" deployments.
        $site_root = preg_replace( '/^www\./', '', $site_host );

        // Events tracker depends on the page-views tracker so the CustomEvent
        // dispatch is guaranteed to run *after* this listener is installed.
        wp_register_script(
            'greenorb-events',
            false,
            array( 'greenorb-stats' ),
            GREENORB_STATISTICS_VERSION,
            true
        );
        wp_enqueue_script( 'greenorb-events' );

        // A subdirectory install (example.com/blog) serves Pretty Links at
        // /blog/<slug>, but stores just <slug>; the tracker strips this first.
        $home_path = strtolower( trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) );

        wp_localize_script( 'greenorb-events', 'greenorbStatisticsEvents', array(
            'downloadExts'    => self::get_download_extensions(),
            'siteHost'        => $site_host,
            'siteRoot'        => $site_root,
            'homePath'        => $home_path,
            'internalHosts'   => self::get_internal_hosts(),
            'affiliatePaths'  => self::get_affiliate_paths(),
            'affiliateSlugs'  => class_exists( 'GreenOrbStatistics_Pretty_Links' ) ? GreenOrbStatistics_Pretty_Links::get_slugs() : array(),
            'clickSelectors'  => self::get_click_selectors(),
        ) );

        wp_add_inline_script( 'greenorb-events', self::tracker_js() );
    }

    /**
     * The event tracker IIFE.  Keeps all state inside a closure so nothing
     * leaks to the global scope.
     *
     * Behaviour:
     *   - Installs a capture-phase click listener on document as soon as
     *     the script runs, so clicks during the initial hit-request window
     *     are not lost.
     *   - Classifies each anchor click as download / outbound / ignored.
     *   - Installs a capture-phase 'play' listener for <audio> and <video>
     *     elements.  Fires on every play start (cold start and resume after
     *     pause), recording the track URL and current position in seconds so
     *     re-listens and seek-plays can be distinguished at analysis time.
     *   - If the visit-ready context has arrived, sends immediately with
     *     sendBeacon (which survives page navigation).  Otherwise queues
     *     up to QUEUE_MAX entries and flushes on visit-ready.
     *   - Never interferes with the default click or media behaviour — we do
     *     not preventDefault or stopPropagation.
     */
    private static function tracker_js(): string {
        return <<<'JS'
(function () {
    var cfg = window.greenorbStatisticsEvents || null;
    if (!cfg) return;

    var downloadExts   = Array.isArray(cfg.downloadExts)   ? cfg.downloadExts   : [];
    var internalHosts  = Array.isArray(cfg.internalHosts)  ? cfg.internalHosts  : [];
    var affiliatePaths = Array.isArray(cfg.affiliatePaths) ? cfg.affiliatePaths : [];
    var clickSelectors = Array.isArray(cfg.clickSelectors) ? cfg.clickSelectors : [];
    var siteHost       = (cfg.siteHost || '').toLowerCase();
    var siteRoot       = (cfg.siteRoot || '').toLowerCase();
    var homePath       = (cfg.homePath || '').toLowerCase();

    // Exact link slugs from an affiliate plugin (Pretty Links), stored
    // lower-case without surrounding slashes. Kept as an object for lookup.
    var affiliateSlugs = Object.create(null);
    var hasAffiliateSlugs = false;
    if (Array.isArray(cfg.affiliateSlugs)) {
        for (var si = 0; si < cfg.affiliateSlugs.length; si++) {
            if (cfg.affiliateSlugs[si]) {
                affiliateSlugs[String(cfg.affiliateSlugs[si])] = true;
                hasAffiliateSlugs = true;
            }
        }
    }

    // ── Visit context (populated on greenorb-statistics:visit-ready) ─────────────
    var ctx       = null;            // { visitId, durToken, eventUrl }
    var queue     = [];              // buffered events until context arrives
    var QUEUE_MAX = 50;

    document.addEventListener('greenorb-statistics:visit-ready', function (ev) {
        if (!ev || !ev.detail) return;
        ctx = ev.detail;
        // Flush anything that happened before the hit response came back.
        // Queue items: { type, target, value, meta } — value/meta are null when unused.
        while (queue.length) {
            var item = queue.shift();
            sendEvent(item.type, item.target, item.value, item.meta || null);
        }
    }, false);

    // ── Anchor walk / classification ────────────────────────────────────
    function findAnchor(node) {
        while (node && node.nodeType === 1 && node.nodeName !== 'A') {
            node = node.parentNode;
        }
        return (node && node.nodeName === 'A') ? node : null;
    }

    function isInternal(host) {
        if (!host) return true;                       // relative / javascript:
        host = host.toLowerCase();
        if (host === siteHost) return true;
        if (host === siteRoot) return true;
        if (siteRoot && host.substr(host.length - siteRoot.length - 1) === '.' + siteRoot) return true;
        for (var i = 0; i < internalHosts.length; i++) {
            var ih = internalHosts[i];
            if (!ih) continue;
            if (host === ih) return true;
            if (host.substr(host.length - ih.length - 1) === '.' + ih) return true;
        }
        return false;
    }

    function isDownloadPath(pathname) {
        if (!pathname) return false;
        var lower = pathname.toLowerCase();
        // Strip any query string from the path before extension check
        var qmark = lower.indexOf('?');
        if (qmark !== -1) lower = lower.substr(0, qmark);
        for (var i = 0; i < downloadExts.length; i++) {
            if (lower.substr(lower.length - downloadExts[i].length - 1) === '.' + downloadExts[i]) {
                return true;
            }
        }
        return false;
    }

    // Returns true if the pathname starts with a configured affiliate path
    // prefix, meaning this same-domain URL is a cloaked affiliate redirect.
    function isAffiliatePath(pathname) {
        if (!pathname || !affiliatePaths.length) return false;
        var lower = pathname.toLowerCase();
        for (var i = 0; i < affiliatePaths.length; i++) {
            var p = affiliatePaths[i];
            if (p && lower.indexOf(p) === 0) return true;
        }
        return false;
    }

    // Returns true if the pathname is exactly one of the affiliate plugin's
    // link slugs. Mirrors how Pretty Links resolves a request: decoded,
    // surrounding slashes and a subdirectory install's home path removed,
    // compared case-insensitively.
    function isAffiliateSlug(pathname) {
        if (!hasAffiliateSlugs || !pathname) return false;
        var p = pathname;
        try { p = decodeURIComponent(p); } catch (e) {}
        p = p.toLowerCase().replace(/^\/+|\/+$/g, '');
        if (homePath) {
            if (p === homePath) return false;
            if (p.indexOf(homePath + '/') === 0) p = p.slice(homePath.length + 1);
        }
        if (p.indexOf('index.php/') === 0) p = p.slice(10);
        return p !== '' && affiliateSlugs[p] === true;
    }

    /**
     * @return { type: 'download'|'outbound'|'affiliate', target: string }  or  null
     */
    function classify(anchor) {
        // Skip anchors without a real navigable href.
        var href = anchor.getAttribute('href');
        if (!href) return null;
        if (href.charAt(0) === '#' || href.charAt(0) === '?') return null;
        var lowerHref = href.toLowerCase();
        if (lowerHref.indexOf('javascript:') === 0) return null;
        if (lowerHref.indexOf('mailto:')     === 0) return null;
        if (lowerHref.indexOf('tel:')        === 0) return null;

        // Resolve relative URLs against the document base.
        var url;
        try {
            url = new URL(anchor.href, window.location.href);
        } catch (e) { return null; }

        // Downloads are recognised by extension regardless of host — a click
        // on a CDN-hosted MP3 is still a download event, not an outbound.
        if (isDownloadPath(url.pathname)) {
            return { type: 'download', target: url.href };
        }

        // Outbound = anything not on our hostname(s).  Same-origin navigation
        // is page-view traffic; we don't want to double-count it as an event.
        if (!isInternal(url.hostname)) {
            return { type: 'outbound', target: url.href };
        }

        // Affiliate = same-domain URL whose path starts with a configured
        // cloaked-link prefix (e.g. /recommends/), or is exactly one of the
        // affiliate plugin's link slugs (Pretty Links).  These look internal to
        // the hostname check above but are actually redirects to external merchants.
        if (isAffiliatePath(url.pathname) || isAffiliateSlug(url.pathname)) {
            return { type: 'affiliate', target: url.href };
        }

        return null;
    }

    // ── Generic opt-in click tracking ───────────────────────────────────
    // Records a 'click' event for elements the admin opted in: any element
    // carrying a data-greenorb-track attribute (zero config) or matching one of the
    // configured CSS selectors. The element text (or the attribute value) is
    // the label. Independent of the download/outbound/affiliate logic below.
    function genericLabel(el) {
        var label = (el.getAttribute && el.getAttribute('data-greenorb-track')) || '';
        if (!label) {
            var txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
            if (txt) label = txt;
        }
        if (!label && el.getAttribute) {
            label = el.getAttribute('aria-label') || el.getAttribute('title') || '';
        }
        if (!label && el.nodeName === 'A' && el.getAttribute) {
            label = el.getAttribute('href') || '';
        }
        if (!label) label = el.nodeName ? el.nodeName.toLowerCase() : 'element';
        return label.length > 120 ? label.substr(0, 120) : label;
    }

    function matchGeneric(start) {
        if (!start || !start.closest) return null;
        var attrEl = start.closest('[data-greenorb-track]');
        if (attrEl) return { el: attrEl, sel: 'data-greenorb-track' };
        for (var i = 0; i < clickSelectors.length; i++) {
            var sel = clickSelectors[i];
            if (!sel) continue;
            try {
                var m = start.closest(sel);
                if (m) return { el: m, sel: sel };
            } catch (err) { /* invalid selector — skip */ }
        }
        return null;
    }

    // Suppress accidental double-/rage-clicks: ignore a repeat on the SAME
    // element within this window. Genuine intentional repeats are far enough
    // apart (> 1s) to still each count.
    var GENERIC_DEDUP_MS = 1000;
    var lastGenericEl    = null;
    var lastGenericT     = 0;

    function trackGenericClick(target) {
        var hit = matchGeneric(target);
        if (!hit) return;

        var now = Date.now();
        if (hit.el === lastGenericEl && (now - lastGenericT) < GENERIC_DEDUP_MS) return;
        lastGenericEl = hit.el;
        lastGenericT  = now;

        var label = genericLabel(hit.el);
        if (!label) return;
        var meta = { sel: hit.sel };
        var href = hit.el.getAttribute && hit.el.getAttribute('href');
        if (href) meta.href = href.length > 200 ? href.substr(0, 200) : href;
        if (ctx) {
            sendEvent('click', label, null, meta);
        } else if (queue.length < QUEUE_MAX) {
            queue.push({ type: 'click', target: label, value: null, meta: meta });
        }
    }

    // ── Click capture ───────────────────────────────────────────────────
    function onClick(e) {
        // Only primary-button clicks — ignore middle/right and modifier
        // clicks (they're ambiguous; may or may not navigate).  sendBeacon
        // is tolerant of page navigation, so a simple left-click is enough.
        if (e.button !== undefined && e.button !== 0) return;

        // Generic opt-in click tracking runs first and independently of the
        // anchor (download/outbound/affiliate) classification below.
        trackGenericClick(e.target);

        var a = findAnchor(e.target);
        if (!a) return;

        var info = classify(a);
        if (!info) return;

        // Cap target length defensively — the server will re-cap at 500.
        var tgt = info.target.length > 500 ? info.target.substr(0, 500) : info.target;

        if (ctx) {
            sendEvent(info.type, tgt, null);
        } else if (queue.length < QUEUE_MAX) {
            queue.push({ type: info.type, target: tgt, value: null });
        }
    }
    document.addEventListener('click', onClick, true);

    // ── Media state signals (idle-gate bypass) ──────────────────────────
    // The page-views duration tracker gates engaged time on interaction, but
    // someone watching or listening to embedded media doesn't move the mouse.
    // Every media tracker below reports play/stop transitions here; the
    // duration tracker listens for these CustomEvents and suspends the idle
    // gate while anything is playing. Transitions are balanced per player
    // (a playing flag per element/widget) so re-buffering or duplicate API
    // events can never leave the gate stuck open or closed.
    function mediaState(playing) {
        try {
            document.dispatchEvent(new CustomEvent(
                playing ? 'greenorb-statistics:media-playing' : 'greenorb-statistics:media-stopped'
            ));
        } catch (e) { /* old browsers without CustomEvent — gate just stays interaction-only */ }
    }

    // ── Media play capture (Phase 4) ────────────────────────────────────
    // Fires on every play start — cold start and resume after pause alike.
    // We intentionally do NOT deduplicate here; the user explicitly asked
    // us to track every play event.
    //
    // event_target: resolved media URL (currentSrc is authoritative because
    //   it reflects the source the browser actually chose, whether the URL
    //   is on the <audio src="…"> attribute or a <source> child).
    // event_value: currentTime in whole seconds so re-listens and seek-plays
    //   are distinguishable at analysis time.  0 means a cold play from the
    //   start; > 0 means the visitor resumed mid-track.
    //
    // The HTML5 spec fires 'pause' before 'ended', so listening to 'pause'
    // alone is sufficient for the stopped signal.
    document.addEventListener('pause', function (e) {
        var el = e.target;
        if (!el || !el.__greenorbPlaying) return;
        var tag = el.nodeName ? el.nodeName.toUpperCase() : '';
        if (tag !== 'AUDIO' && tag !== 'VIDEO') return;
        el.__greenorbPlaying = false;
        mediaState(false);
    }, true);
    document.addEventListener('play', function (e) {
        var el = e.target;
        if (!el) return;
        var tag = el.nodeName ? el.nodeName.toUpperCase() : '';
        if (tag !== 'AUDIO' && tag !== 'VIDEO') return;

        if (!el.__greenorbPlaying) {
            el.__greenorbPlaying = true;
            mediaState(true);
        }

        // currentSrc is the browser-resolved URL; falls back to the src
        // attribute on browsers that don't populate currentSrc early.
        var src = el.currentSrc || el.getAttribute('src') || '';
        if (!src) return;

        // Resolve the src against the page origin.
        var url;
        try {
            url = new URL(src, window.location.href);
        } catch (ex) { return; }

        var tgt = url.href.length > 500 ? url.href.substr(0, 500) : url.href;

        // Current playback position in whole seconds (null-safe).
        var pos = (typeof el.currentTime === 'number' && isFinite(el.currentTime))
            ? Math.floor(el.currentTime)
            : null;

        if (ctx) {
            sendEvent('play', tgt, pos);
        } else if (queue.length < QUEUE_MAX) {
            queue.push({ type: 'play', target: tgt, value: pos });
        }
    }, true);

    // ── Scroll-depth milestones (Phase 5) ───────────────────────────────
    // Fires at 25 / 50 / 75 / 100 % — at most once per milestone per page
    // load.  Uses the "content reached" model:
    //
    //   depth = (scrollY + viewport height) / total page height × 100
    //
    // This means a visitor who opens the page on a long monitor and the
    // entire content fits in the viewport scores 100 % immediately, which
    // accurately reflects that they had the full article in view.  Scroll
    // listeners are throttled with requestAnimationFrame so no frame is
    // skipped under rapid scrolling.
    //
    // Milestones are deliberately sent with event_target = '' because the
    // target is implicitly the current page (already stored in the visit
    // row) — there is no value in duplicating the URL for every milestone.
    (function () {
        var MILESTONES  = [25, 50, 75, 100];
        var mileSent    = {};   // milestone (int) → true once fired
        var ticking     = false;

        function getDepth() {
            var el    = document.documentElement;
            var total = Math.max(el.scrollHeight, el.offsetHeight, 1);
            var reach = (window.scrollY || window.pageYOffset || 0) + window.innerHeight;
            return Math.min(100, Math.floor(reach / total * 100));
        }

        function checkMilestones() {
            var depth = getDepth();
            for (var mi = 0; mi < MILESTONES.length; mi++) {
                var m = MILESTONES[mi];
                if (depth >= m && !mileSent[m]) {
                    mileSent[m] = true;
                    if (ctx) {
                        sendEvent('scroll', '', m);
                    } else if (queue.length < QUEUE_MAX) {
                        queue.push({ type: 'scroll', target: '', value: m });
                    }
                }
            }
            ticking = false;
        }

        function onScroll() {
            if (!ticking) {
                ticking = true;
                if (window.requestAnimationFrame) {
                    window.requestAnimationFrame(checkMilestones);
                } else {
                    checkMilestones();
                }
            }
        }

        window.addEventListener('scroll', onScroll, { passive: true });

        // Check immediately on load — the page may be short enough that 100 %
        // is already visible without any scrolling.
        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(checkMilestones);
        } else {
            checkMilestones();
        }
    })();

    // ── YouTube / SoundCloud iframe tracking ─────────────────────────────
    // Uses YouTube's official IFrame API (YT.Player) for reliable state-change
    // events — raw postMessage listening requires an internal handshake that
    // YouTube's own library manages, making DIY postMessage unreliable.
    //
    // MutationObserver + src attribute observation covers every page-builder
    // pattern: lazy facades (iframe injected on click), AJAX tabs/popups, and
    // builder lazy-loaders that insert <iframe src=""> then set src later.
    (function () {
        // (?:https?:)? tolerates protocol-relative src attributes (//www.youtube.com/…)
        // that some lazy-loaders set before the browser resolves them.
        var YT_RE = /^(?:https?:)?\/\/(www\.)?youtube(?:-nocookie)?\.com\/embed\//i;
        var SC_RE  = /^(?:https?:)?\/\/w\.soundcloud\.com\/player\//i;

        var ytRegistered = [];  // iframe elements already processed
        var ytIdCounter  = 0;   // for assigning unique iframe IDs

        // YouTube IFrame API lazy-load state
        var ytApiReady   = false;
        var ytApiLoading = false;
        var ytApiQueue   = [];

        // ── YouTube ──────────────────────────────────────────────────────
        // Uses the official YouTube IFrame API (YT.Player) for reliable
        // onStateChange events — raw postMessage listening requires a
        // complex internal handshake that the IFrame API manages for us.
        //
        // We chain onto window.onYouTubeIframeAPIReady rather than replacing
        // it, so we coexist safely with Divi, Elementor, and other builders.
        //
        // Complianz GDPR strips the real src from YouTube iframes and stores
        // it in data-src-cmplz until the user consents.  The MutationObserver
        // below watches for the src attribute being restored, so we bind each
        // YT.Player after consent is given — not at page-load time when the
        // src is still absent.

        function ytVideoId(src) {
            var m = src.match(/\/embed\/([a-zA-Z0-9_-]{11})/);
            return m ? m[1] : null;
        }

        function ensureJsApi(iframe) {
            var src = iframe.src || '';
            if (!src || src.indexOf('enablejsapi=1') !== -1) return;
            iframe.src = src + (src.indexOf('?') !== -1 ? '&' : '?') + 'enablejsapi=1';
        }

        function loadYTApi(cb) {
            // Already ready — call synchronously so facade-click iframes bind fast.
            if (ytApiReady && window.YT && window.YT.Player) { cb(); return; }
            ytApiQueue.push(cb);
            if (ytApiLoading) return;
            ytApiLoading = true;

            // Chain any existing onYouTubeIframeAPIReady set by the theme/page.
            var prev = window.onYouTubeIframeAPIReady;
            window.onYouTubeIframeAPIReady = function () {
                ytApiReady = true; ytApiLoading = false;
                if (typeof prev === 'function') try { prev(); } catch (ex) {}
                var q = ytApiQueue.splice(0);
                for (var i = 0; i < q.length; i++) q[i]();
            };

            // If YT is already on the page (another plugin loaded it), resolve now.
            if (window.YT && window.YT.Player) {
                window.onYouTubeIframeAPIReady();
                return;
            }

            var s = document.createElement('script');
            s.src = 'https://www.youtube.com/iframe_api';
            document.head.appendChild(s);

            // Clobber-resilience: if a theme/builder later assigns its own
            // onYouTubeIframeAPIReady without chaining ours, our callback never
            // runs and the queue would sit dead. Poll for YT.Player as a
            // fallback and flush the queue when it appears (give up after ~30s
            // — e.g. an ad blocker stopped the API script from loading at all).
            var polls = 0;
            var poll = setInterval(function () {
                if (ytApiReady) { clearInterval(poll); return; }
                if (window.YT && window.YT.Player) {
                    clearInterval(poll);
                    ytApiReady = true; ytApiLoading = false;
                    var q = ytApiQueue.splice(0);
                    for (var i = 0; i < q.length; i++) q[i]();
                } else if (++polls > 100) {
                    clearInterval(poll);
                }
            }, 300);
        }

        // ── Play counting rules ──────────────────────────────────────────
        // YouTube reports PLAYING again after every buffer and every seek, so
        // counting each PLAYING state inflated plays badly (one visitor who
        // skipped around two videos logged 55 plays in five minutes). A play
        // is now counted only for:
        //   • the first PLAYING of a video (including the next playlist item),
        //   • a replay after the video ended,
        //   • a genuine resume: paused, then played again from the same spot.
        // Not counted: PLAYING after buffering, or after a seek. A seek shows
        // up either as PLAYING → BUFFERING → PLAYING (no pause at all), or as
        // a pause followed almost at once by PLAYING, or as a resume at a
        // different position from where the pause happened.
        //
        // st: per-iframe state. state: 'playing' | 'paused' | 'ended'.
        // vidId: video id from the player (may be null). pos: seconds into
        // the video (may be null). Returns true when a play should be sent.
        var YT_SEEK_GAP_MS  = 1500;  // pause → play faster than this = a seek
        var YT_SEEK_JUMP_S  = 3;     // resume this far from the pause point = a seek
        var YT_FACADE_MS    = 30000; // facade fallback already counted this play
        var ytStates = [];           // parallel to ytRegistered

        function ytNewState() {
            return { playing: false, started: false, ended: false, lastVid: null,
                     pausedAt: 0, pausedPos: null, facadeAt: 0, facadeVid: null };
        }

        function ytShouldCount(st, state, vidId, pos, now) {
            if (state === 'paused') {
                st.playing = false; st.pausedAt = now; st.pausedPos = pos;
                return false;
            }
            if (state === 'ended') {
                st.playing = false; st.ended = true;
                return false;
            }
            if (state !== 'playing') return false;

            var wasPlaying = st.playing;
            var count;
            if (vidId && st.lastVid && vidId !== st.lastVid) {
                count = true;                      // next video in a playlist
            } else if (wasPlaying) {
                count = false;                     // buffering or a seek while playing
            } else if (!st.started || st.ended) {
                count = true;                      // first play, or a replay
            } else {
                var quick  = (now - st.pausedAt) < YT_SEEK_GAP_MS;
                var jumped = pos !== null && st.pausedPos !== null &&
                             Math.abs(pos - st.pausedPos) > YT_SEEK_JUMP_S;
                count = !(quick || jumped);        // resume, unless it was a seek
            }

            st.playing = true; st.started = true; st.ended = false;
            if (vidId) st.lastVid = vidId;

            // The facade fallback (autoplay=1 in the src) already sent this play.
            if (count && st.facadeAt) {
                var same = !vidId || !st.facadeVid || vidId === st.facadeVid;
                var recent = (now - st.facadeAt) < YT_FACADE_MS;
                st.facadeAt = 0;
                if (same && recent) count = false;
            }
            return count;
        }
        // ── /Play counting rules ─────────────────────────────────────────

        function registerYT(iframe) {
            var src = iframe.src || iframe.getAttribute('src') || '';
            var vid = ytVideoId(src);
            // Playlist embeds (/embed/videoseries?list=… or /embed/?listType=playlist…)
            // carry no single video id. Track them too — the actual video URL is
            // resolved from the player at play time (getVideoData), with the
            // playlist URL as a fallback target.
            var listMatch = vid ? null : src.match(/[?&]list=([a-zA-Z0-9_-]+)/);
            if (!vid && !listMatch) return;

            for (var i = 0; i < ytRegistered.length; i++) {
                if (ytRegistered[i] === iframe) {
                    // Already registered — but detect Divi/page-builder overlay clicks:
                    // these work by changing an existing iframe's src to add autoplay=1.
                    // The first registration had no autoplay, so the facade check was
                    // skipped.  Catch it here so the play is still recorded.
                    // (Single videos only — playlist plays are recorded by YT.Player.)
                    if (vid && src.indexOf('autoplay=1') !== -1) {
                        var videoUrlAuto = 'https://www.youtube.com/watch?v=' + vid;
                        if (ctx) { sendEvent('play', videoUrlAuto, null, null); }
                        else if (queue.length < QUEUE_MAX) { queue.push({ type: 'play', target: videoUrlAuto, value: null, meta: null }); }
                        // Tell the YT.Player handler this play is already counted.
                        ytStates[i].facadeAt = Date.now(); ytStates[i].facadeVid = vid;
                        ytStates[i].started = true; ytStates[i].lastVid = vid;
                    }
                    return;
                }
            }
            ytRegistered.push(iframe);
            var st = ytNewState();
            ytStates.push(st);

            ensureJsApi(iframe);

            // YT.Player requires an id attribute on the iframe element to
            // register its internal postMessage player map correctly.
            if (!iframe.id) {
                iframe.id = 'greenorb-yt-' + (++ytIdCounter);
            }

            var videoUrl = vid
                ? 'https://www.youtube.com/watch?v=' + vid
                : 'https://www.youtube.com/playlist?list=' + listMatch[1];

            // Facade pattern: builders inject the iframe with autoplay=1 on user
            // click, so the play intent is already known.  Fire immediately as a
            // reliable fallback in case the async YT.Player setup loses the race.
            // (Single videos only — for playlists we wait for YT.Player so the
            // event carries the actual video that played, not the playlist.)
            if (vid && (iframe.src || '').indexOf('autoplay=1') !== -1) {
                if (ctx) { sendEvent('play', videoUrl, null, null); }
                else if (queue.length < QUEUE_MAX) { queue.push({ type: 'play', target: videoUrl, value: null, meta: null }); }
                st.facadeAt = Date.now(); st.facadeVid = vid;
            }

            // YT.Player is the authoritative tracker for all other plays.
            // The IFrame API handles timing and retries internally — we do not
            // need to wait for the iframe load event before calling new YT.Player().
            loadYTApi(function () {
                if (!window.YT || !window.YT.Player) return;
                try {
                    var ytPlaying = false; // per-player, balances the media-state counter
                    new YT.Player(iframe, {
                        events: {
                            onStateChange: function (ev) {
                                if (ev.data === YT.PlayerState.PLAYING) {
                                    if (!ytPlaying) { ytPlaying = true; mediaState(true); }
                                } else if (ev.data === YT.PlayerState.PAUSED || ev.data === YT.PlayerState.ENDED) {
                                    if (ytPlaying) { ytPlaying = false; mediaState(false); }
                                }
                                var state = ev.data === YT.PlayerState.PLAYING ? 'playing'
                                          : ev.data === YT.PlayerState.PAUSED  ? 'paused'
                                          : ev.data === YT.PlayerState.ENDED   ? 'ended' : '';
                                if (!state) return;
                                var meta = null, target = videoUrl, vidNow = null, pos = null;
                                try {
                                    var vd = ev.target.getVideoData();
                                    if (vd && vd.title) { meta = { title: vd.title }; }
                                    // Prefer the video actually playing — essential for
                                    // playlist embeds (each video is tracked as itself),
                                    // identical to videoUrl for single-video embeds.
                                    if (vd && vd.video_id) { vidNow = vd.video_id; target = 'https://www.youtube.com/watch?v=' + vd.video_id; }
                                } catch (ex) {}
                                try {
                                    var t = ev.target.getCurrentTime();
                                    if (typeof t === 'number' && isFinite(t)) pos = t;
                                } catch (ex) {}
                                // Only real play starts are recorded — see ytShouldCount.
                                if (!ytShouldCount(st, state, vidNow, pos, Date.now())) return;
                                if (ctx) { sendEvent('play', target, null, meta); }
                                else if (queue.length < QUEUE_MAX) { queue.push({ type: 'play', target: target, value: null, meta: meta }); }
                            }
                        }
                    });
                } catch (ex) {}
            });
        }

        // ── SoundCloud ───────────────────────────────────────────────────
        // Uses the official SC Widget API (w.soundcloud.com/player/api.js).
        // The script is lazy-loaded once when the first SC embed is found.
        // SC.Widget(iframe) handles all internal ready/retry timing, so we
        // don't need to manage postMessage subscriptions manually.
        //
        // SC.Widget.Events.PLAY fires once per play-start (not every second).
        // We still apply a 5-second dedup guard in case any player version
        // fires it more than once on a single user action.

        var scApiLoading = false;
        var scApiReady   = false;
        var scApiQueue   = [];
        var scRegistered = []; // iframe elements already bound

        function loadScApi(cb) {
            if (scApiReady && window.SC && window.SC.Widget) { cb(); return; }
            scApiQueue.push(cb);
            if (scApiLoading) return;
            scApiLoading = true;
            var s = document.createElement('script');
            s.src = 'https://w.soundcloud.com/player/api.js';
            s.onload = function () {
                scApiReady = true; scApiLoading = false;
                var q = scApiQueue.splice(0);
                for (var i = 0; i < q.length; i++) q[i]();
            };
            document.head.appendChild(s);
        }

        function registerSC(iframe) {
            for (var i = 0; i < scRegistered.length; i++) {
                if (scRegistered[i] === iframe) return;
            }
            scRegistered.push(iframe);

            // Extract track URL from the embed's ?url= parameter.
            // Covers both https://api.soundcloud.com/tracks/12345 and
            // https://soundcloud.com/artist/track-name formats.
            var iframeSrc = iframe.src || iframe.getAttribute('src') || '';
            var trackUrl  = iframeSrc;
            try {
                var urlParam = new URL(iframeSrc).searchParams.get('url');
                if (urlParam) trackUrl = decodeURIComponent(urlParam);
            } catch (e) {}
            trackUrl = trackUrl.length > 500 ? trackUrl.substr(0, 500) : trackUrl;

            var lastPlayMs  = 0;
            var SC_GAP_MS   = 5000;
            var widgetBound = false;

            function bindWidget() {
                loadScApi(function () {
                    if (widgetBound || !window.SC || !window.SC.Widget) return;
                    try {
                        var widget = SC.Widget(iframe);
                        var scPlaying = false; // per-widget, balances the media-state counter
                        widget.bind(SC.Widget.Events.PAUSE, function () {
                            if (scPlaying) { scPlaying = false; mediaState(false); }
                        });
                        widget.bind(SC.Widget.Events.FINISH, function () {
                            if (scPlaying) { scPlaying = false; mediaState(false); }
                        });
                        // Bind PLAY directly on the widget. SC.Widget queues the
                        // binding until the player is ready and then delivers every
                        // play-start. Do NOT nest this inside the READY event — if
                        // READY has already fired before we bind (common, and made
                        // worse by the src reload below), the callback never runs and
                        // no SoundCloud plays are ever recorded.
                        widget.bind(SC.Widget.Events.PLAY, function () {
                            if (!scPlaying) { scPlaying = true; mediaState(true); }
                            var now = Date.now();
                            if (lastPlayMs && (now - lastPlayMs) < SC_GAP_MS) return;
                            lastPlayMs = now;

                            widget.getCurrentSound(function (sound) {
                                var title  = (sound && typeof sound.title === 'string')
                                             ? sound.title.trim() : '';
                                var artist = (sound && sound.user &&
                                              typeof sound.user.username === 'string')
                                             ? sound.user.username.trim() : '';
                                if (artist && artist !== title) {
                                    title = title ? title + ' — ' + artist : artist;
                                }
                                var meta = title ? { title: title } : null;
                                if (ctx) { sendEvent('play', trackUrl, null, meta); }
                                else if (queue.length < QUEUE_MAX) {
                                    queue.push({ type: 'play', target: trackUrl, value: null, meta: meta });
                                }
                            });
                        });
                        widgetBound = true;
                    } catch (e) {}
                });
            }

            // Re-bind on load — covers two cases:
            // 1. Complianz restored the real src after consent (most important).
            // 2. We're about to inject enable_api=1 and need to wait for the reload.
            iframe.addEventListener('load', function onLoad() {
                iframe.removeEventListener('load', onLoad);
                widgetBound = false;
                bindWidget();
            });

            // The SC player only responds to Widget API postMessages when
            // enable_api=1 is present in its src URL — same requirement as
            // enablejsapi=1 for YouTube.  Inject it if missing; the load
            // listener above calls bindWidget() once the player has reloaded.
            var rawSrc = iframe.getAttribute('src') || '';
            if (rawSrc && rawSrc.indexOf('enable_api=1') === -1) {
                var sep = rawSrc.indexOf('?') !== -1 ? '&' : '?';
                iframe.setAttribute('src', rawSrc + sep + 'enable_api=1');
            } else {
                bindWidget();
            }
        }

        // ── Inspect / observe ────────────────────────────────────────────
        function inspect(iframe) {
            var src = iframe.src || iframe.getAttribute('src') || '';
            if (YT_RE.test(src)) { registerYT(iframe); }
            else if (SC_RE.test(src)) { registerSC(iframe); }
        }

        function checkNode(node) {
            if (!node || node.nodeType !== 1) return;
            if (node.nodeName.toUpperCase() === 'IFRAME') { inspect(node); return; }
            var frames = node.querySelectorAll('iframe');
            for (var i = 0; i < frames.length; i++) inspect(frames[i]);
        }

        var observer = new MutationObserver(function (mutations) {
            for (var mi = 0; mi < mutations.length; mi++) {
                var mut = mutations[mi];
                if (mut.type === 'childList') {
                    for (var ni = 0; ni < mut.addedNodes.length; ni++) checkNode(mut.addedNodes[ni]);
                } else if (mut.type === 'attributes'
                           && mut.target.nodeName.toUpperCase() === 'IFRAME') {
                    inspect(mut.target);
                }
            }
        });
        observer.observe(document.documentElement, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['src']
        });

        // Scan iframes already in the DOM at script-load time.
        var existing = document.querySelectorAll('iframe');
        for (var i = 0; i < existing.length; i++) inspect(existing[i]);
    })();

    // ── Transport ───────────────────────────────────────────────────────
    // value is an integer or null; meta is a plain object or null.
    function sendEvent(type, target, value, meta) {
        if (!ctx || !ctx.eventUrl || !ctx.visitId || !ctx.durToken) return;

        var body = 'visit_id='      + encodeURIComponent(ctx.visitId)
                 + '&token='        + encodeURIComponent(ctx.durToken)
                 + '&event_type='   + encodeURIComponent(type)
                 + '&event_target=' + encodeURIComponent(target);

        if (value !== null && value !== undefined) {
            body += '&event_value=' + encodeURIComponent(value);
        }
        if (meta && typeof meta === 'object') {
            try { body += '&event_meta=' + encodeURIComponent(JSON.stringify(meta)); } catch(e) {}
        }

        // sendBeacon is the only reliable transport on a link that will
        // navigate away in the next animation frame.  Falls back to async
        // XHR on browsers that don't support it (<1% globally).
        var sent = false;
        if (navigator.sendBeacon) {
            try {
                var blob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
                sent = navigator.sendBeacon(ctx.eventUrl, blob);
            } catch (e) { sent = false; }
        }
        if (!sent) {
            try {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', ctx.eventUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.send(body);
            } catch (e) { /* swallow — never break the host page */ }
        }
    }

    // Public API: let site / plugin JS record custom events through the same
    // beacon (the visit and visitor are resolved server-side). Register the type
    // with the `greenorb_statistics_event_types` PHP filter first. Example:
    //   window.greenorbStatistics.track('form', 'contact-form-7');
    window.greenorbStatistics = window.greenorbStatistics || {};
    window.greenorbStatistics.track = function (type, target, value, meta) {
        if (typeof type !== 'string' || !type) return;
        sendEvent(
            type,
            (target == null ? '' : String(target)),
            (value == null || value === '' ? null : parseInt(value, 10)),
            (meta && typeof meta === 'object') ? meta : null
        );
    };
})();
JS;
    }


    // ── REST: POST /wp-json/greenorb-statistics/v1/event ─────────────────────────

    public static function register_rest_routes(): void {
        register_rest_route( 'greenorb-statistics/v1', '/event', array(
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => array( __CLASS__, 'rest_record_event' ),
            'permission_callback' => '__return_true', // authenticated via dur_token
            'args'                => array(
                'visit_id' => array(
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'token' => array(
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'event_type' => array(
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_key',
                ),
                // URL or short identifier.  esc_url_raw accepts non-URL
                // strings gracefully (it won't corrupt a plain filename).
                'event_target' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => array( __CLASS__, 'sanitize_target' ),
                ),
                // Optional numeric payload: scroll %, play position, etc.
                // intval (not absint) so negative values are rejected cleanly
                // in the handler rather than silently flipped positive.
                'event_value' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'default'           => null,
                    'sanitize_callback' => function( $v ) { return $v === null ? null : (int) $v; },
                ),
                // JSON string — decoded and re-validated in the handler.
                'event_meta' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'wp_kses_post', // permissive; JSON is parsed below
                ),
            ),
        ) );
    }

    /**
     * REST handler — POST /wp-json/greenorb-statistics/v1/event
     *
     * Response shape mirrors the hit / duration endpoints for consistency:
     *   { success: bool, message?: string, event_id?: int }
     *
     * All non-fatal rejections (bot, rate-limit, invalid type) return HTTP 200
     * with success:false.  Only hard errors (invalid token, DB failure) return
     * 4xx/5xx — matches the existing hit-endpoint convention.
     */
    public static function rest_record_event( \WP_REST_Request $request ): \WP_REST_Response {
        $visit_id   = (int)    $request->get_param( 'visit_id' );
        $token      = (string) $request->get_param( 'token' );
        $event_type = (string) $request->get_param( 'event_type' );
        $target     = (string) $request->get_param( 'event_target' );
        $value      = $request->get_param( 'event_value' );
        $meta_raw   = (string) $request->get_param( 'event_meta' );

        // 1. Token check — closes the door on bots that skip the initial /hit.
        if ( ! GreenOrbStatistics_PageViews_Module::verify_duration_token( $visit_id, $token ) ) {
            return new \WP_REST_Response(
                array( 'success' => false, 'message' => 'Invalid token' ),
                403
            );
        }

        // 2. Event type whitelist.
        if ( ! GreenOrbStatistics_Events::is_valid_type( $event_type ) ) {
            return new \WP_REST_Response(
                array( 'success' => false, 'message' => 'Unknown event type' ),
                400
            );
        }

        // 3. Scroll events MUST carry a recognised milestone; other events
        //    may omit event_value entirely.  Keeps garbage out of the column.
        $value_int = null;
        if ( $value !== null && $value !== '' ) {
            $value_int = (int) $value;
            if ( $event_type === GreenOrbStatistics_Events::TYPE_SCROLL
                 && ! in_array( $value_int, array( 25, 50, 75, 100 ), true ) ) {
                return new \WP_REST_Response(
                    array( 'success' => false, 'message' => 'Invalid scroll milestone' ),
                    400
                );
            }
        } elseif ( $event_type === GreenOrbStatistics_Events::TYPE_SCROLL ) {
            return new \WP_REST_Response(
                array( 'success' => false, 'message' => 'Scroll event requires milestone' ),
                400
            );
        }

        // 4. Rate limit — higher threshold than pageviews because one page can
        //    legitimately fire several events in quick succession (load, scroll
        //    at 25/50/75/100, a download click).
        $ip      = GreenOrbStatistics_Bot_Detector::get_ip();
        $ua      = GreenOrbStatistics_Bot_Detector::get_user_agent();
        $bot_cfg = GreenOrbStatistics_Bot_Detector::get_sensitivity_config(
            get_option( 'greenorb_statistics_bot_sensitivity', 'standard' )
        );
        if ( $bot_cfg['events_rate_limit'] > 0
             && GreenOrbStatistics_Bot_Detector::is_rate_limited( $ip, $ua, $bot_cfg['events_rate_limit'], 60 ) ) {
            return new \WP_REST_Response(
                array( 'success' => false, 'message' => 'Rate limited' ),
                200
            );
        }

        // 5. Pull the canonical visitor_hash from the visit row — never trust
        //    the client to tell us who they are.
        $visitor_hash = GreenOrbStatistics_Events::get_visitor_hash_for_visit( $visit_id );
        if ( $visitor_hash === null ) {
            // Visit was pruned between /hit and /event; token was valid but
            // the row is gone.  Silently accept as a no-op.
            return new \WP_REST_Response(
                array( 'success' => false, 'message' => 'Visit no longer exists' ),
                200
            );
        }

        // 6. Decode optional JSON meta.  We deliberately accept { } or empty
        //    string as "no meta" without erroring.
        $meta_arr = null;
        if ( $meta_raw !== '' ) {
            $decoded = json_decode( $meta_raw, true );
            if ( is_array( $decoded ) && ! empty( $decoded ) ) {
                // Cap to 20 keys to discourage abuse — real events won't need more.
                $meta_arr = array_slice( $decoded, 0, 20, true );
            }
        }

        // 7. For play events, persist the track title so the reports UI can show
        //    a human-readable name instead of a raw URL.
        //
        //    Primary path: the JavaScript sends the title directly in event_meta
        //    (pulled from the player's own API — getCurrentSound for SoundCloud,
        //    getVideoData for YouTube).  We store it immediately; no HTTP request.
        //
        //    Fallback: if no client-side title arrived (e.g. autoplay before the
        //    player was ready), attempt the oEmbed fetch as before.
        if ( $event_type === GreenOrbStatistics_Events::TYPE_PLAY ) {
            $client_title = isset( $meta_arr['title'] ) && is_string( $meta_arr['title'] )
                            ? sanitize_text_field( trim( $meta_arr['title'] ) )
                            : '';

            if ( $client_title !== '' ) {
                self::store_play_title( $target, $client_title );
            } elseif ( self::title_lookup_enabled() ) {
                self::maybe_cache_youtube_title( $target );
                self::maybe_cache_sc_title( $target );
            }
        }

        // 8. Record.
        $event_id = GreenOrbStatistics_Events::record(
            $visit_id,
            $visitor_hash,
            $event_type,
            $target,
            $value_int,
            $meta_arr
        );

        if ( $event_id === false ) {
            return new \WP_REST_Response(
                array( 'success' => false, 'message' => 'DB insert failed' ),
                500
            );
        }

        // Notify other modules (Goals, etc.) that an engagement event was recorded.
        // Fired after the DB insert so listeners can safely query the new row.
        do_action( 'greenorb_statistics_event_recorded', (int) $event_id, $visit_id, $event_type, $target, $value_int, $visitor_hash );

        return new \WP_REST_Response(
            array( 'success' => true, 'event_id' => $event_id ),
            200
        );
    }


    // ── Title storage ───────────────────────────────────────────────────

    /**
     * Store a play title that the client sent directly in event_meta.
     * Works for both YouTube and SoundCloud URLs — whichever option key
     * matches is written; unrecognised URLs are ignored.
     */
    private static function store_play_title( string $url, string $title ): void {
        if ( $title === '' ) return;

        // YouTube
        if ( preg_match( '#^https?://(?:www\.)?youtube\.com/watch\?v=([a-zA-Z0-9_-]{11})#', $url, $m ) ) {
            update_option( 'greenorb_statistics_yt_' . $m[1], $title, false );
            return;
        }

        // SoundCloud (both api.soundcloud.com and soundcloud.com formats)
        $sc_key = self::sc_cache_key( $url );
        if ( $sc_key !== null ) {
            update_option( $sc_key, $title, false );
        }
    }

    // ── YouTube title cache ─────────────────────────────────────────────

    /**
     * Fetch a YouTube video title via the public oEmbed endpoint and store it
     * permanently in a wp_options entry so it survives transient flushes and
     * the 30-day expiry that previously caused titles to disappear.  A 1-hour
     * transient is used only as a retry-cooldown guard so we don't hammer the
     * oEmbed endpoint on every play event when the fetch fails.
     *
     * Option key    : 'greenorb_statistics_yt_{11-char video ID}'
     * Cooldown key  : transient 'greenorb_statistics_ytc_{video ID}'  (1 h on failure)
     *
     * @param string $url  The event_target URL (https://www.youtube.com/watch?v=…)
     */
    private static function maybe_cache_youtube_title( string $url ): void {
        if ( ! preg_match(
            '#^https?://(?:www\.)?youtube\.com/watch\?v=([a-zA-Z0-9_-]{11})#',
            $url,
            $m
        ) ) {
            return; // not a YouTube watch URL
        }

        $video_id   = $m[1];
        $option_key = 'greenorb_statistics_yt_' . $video_id;

        // Already stored permanently — nothing to do.
        $stored = get_option( $option_key, null );
        if ( $stored !== null && $stored !== '' ) {
            return;
        }

        // Respect the per-URL retry cooldown set on previous failed fetches.
        $cooldown_key = 'greenorb_statistics_ytc_' . $video_id;
        if ( get_transient( $cooldown_key ) !== false ) {
            return;
        }

        $oembed_url = 'https://www.youtube.com/oembed?' . http_build_query( array(
            'format' => 'json',
            'url'    => 'https://www.youtube.com/watch?v=' . $video_id,
        ) );

        $response = wp_remote_get( $oembed_url, array(
            'timeout' => 8,
            // Explicit: WordPress would otherwise send the site's URL and version.
            'headers' => array( 'User-Agent' => greenorb_statistics_http_user_agent() ),
        ) );

        if ( is_wp_error( $response )
             || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            $err = is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response );
            error_log( 'GreenOrb Statistics: YouTube oEmbed failed for ' . $video_id . ' — ' . $err ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            set_transient( $cooldown_key, '1', HOUR_IN_SECONDS );
            return;
        }

        $data  = json_decode( wp_remote_retrieve_body( $response ), true );
        $title = isset( $data['title'] ) && is_string( $data['title'] )
                 ? trim( $data['title'] )
                 : '';

        if ( $title !== '' ) {
            update_option( $option_key, $title, false ); // false = don't autoload
            error_log( 'GreenOrb Statistics: Cached YouTube title "' . $title . '" for ' . $video_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
        } else {
            set_transient( $cooldown_key, '1', HOUR_IN_SECONDS );
        }
    }

    /**
     * Return the stored YouTube title for a watch URL, or null if not yet
     * resolved.  Used by the reports module to display human-readable names.
     *
     * @param  string $url  https://www.youtube.com/watch?v=VIDEO_ID
     * @return string|null  Title string, or null if not yet fetched / non-YT URL.
     */
    public static function get_youtube_title( string $url ): ?string {
        if ( ! preg_match(
            '#^https?://(?:www\.)?youtube\.com/watch\?v=([a-zA-Z0-9_-]{11})#',
            $url,
            $m
        ) ) {
            return null;
        }
        $stored = get_option( 'greenorb_statistics_yt_' . $m[1], null );
        return ( $stored !== null && $stored !== '' ) ? (string) $stored : null;
    }


    // ── SoundCloud title cache ──────────────────────────────────────────

    /**
     * Derive the wp_options key for any recognised SoundCloud URL.
     *
     * Accepts two URL formats that appear in the ?url= parameter of SC embeds:
     *   • https://api.soundcloud.com/tracks/12345   → greenorb_statistics_sc_{id}
     *   • https://soundcloud.com/artist/track-name  → greenorb_statistics_sc_{md5}
     *
     * Returns null for URLs that don't look like SC track URLs at all.
     */
    private static function sc_cache_key( string $url ): ?string {
        if ( preg_match( '#^https?://api\.soundcloud\.com/tracks/(?:soundcloud:tracks:)?(\d+)#', $url, $m ) ) {
            return 'greenorb_statistics_sc_' . $m[1];
        }
        if ( preg_match( '~^https?://(?:www\.)?soundcloud\.com/[^/?#]+/[^/?#]+~', $url ) ) {
            return 'greenorb_statistics_sc_' . md5( strtolower( rtrim( $url, '/' ) ) );
        }
        return null;
    }

    /**
     * Fetch a SoundCloud track title via the public oEmbed endpoint and store
     * it permanently in wp_options so it survives transient flushes.
     *
     * Accepts both api.soundcloud.com/tracks/ID and soundcloud.com/artist/track
     * URL formats.  A 1-hour transient acts only as a retry-cooldown guard on
     * failure — it never blocks a successful title from being persisted.
     *
     * @param string $url  The event_target URL
     */
    private static function maybe_cache_sc_title( string $url ): void {
        $option_key = self::sc_cache_key( $url );
        if ( $option_key === null ) {
            return; // not a recognised SoundCloud track URL
        }

        // Already stored permanently — nothing to do.
        $stored = get_option( $option_key, null );
        if ( $stored !== null && $stored !== '' ) {
            return;
        }

        // Respect the per-URL retry cooldown set on previous failed fetches.
        $cooldown_key = 'greenorb_statistics_scc_' . substr( $option_key, strlen( 'greenorb_statistics_sc_' ) );
        if ( get_transient( $cooldown_key ) !== false ) {
            return;
        }

        // Pass the URL directly to the oEmbed endpoint — works for both
        // api.soundcloud.com/tracks/ID and soundcloud.com/artist/track formats.
        $oembed_url = 'https://soundcloud.com/oembed?' . http_build_query( array(
            'format' => 'json',
            'url'    => $url,
        ) );

        $response = wp_remote_get( $oembed_url, array(
            'timeout' => 8,
            // Explicit: WordPress would otherwise send the site's URL and version.
            'headers' => array( 'User-Agent' => greenorb_statistics_http_user_agent() ),
        ) );

        if ( is_wp_error( $response )
             || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            $err = is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response );
            error_log( 'GreenOrb Statistics: SoundCloud oEmbed failed for ' . $url . ' — ' . $err ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
            set_transient( $cooldown_key, '1', HOUR_IN_SECONDS );
            return;
        }

        $data  = json_decode( wp_remote_retrieve_body( $response ), true );
        $title = isset( $data['title'] ) && is_string( $data['title'] )
                 ? trim( $data['title'] )
                 : '';

        // Optionally append the author name for disambiguation.
        if ( $title !== ''
             && isset( $data['author_name'] )
             && is_string( $data['author_name'] )
             && $data['author_name'] !== ''
             && $data['author_name'] !== $title ) {
            $title .= ' — ' . trim( $data['author_name'] );
        }

        if ( $title !== '' ) {
            update_option( $option_key, $title, false ); // false = don't autoload
            error_log( 'GreenOrb Statistics: Cached SoundCloud title "' . $title . '" for ' . $url ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional GreenOrb Statistics diagnostic log for an error/cache path
        } else {
            set_transient( $cooldown_key, '1', HOUR_IN_SECONDS );
        }
    }

    /**
     * Return the stored SoundCloud track title, or null if not yet resolved.
     * Used by the reports module to display human-readable names.
     *
     * @param  string $url  SoundCloud track URL (api.soundcloud.com or soundcloud.com format)
     * @return string|null  Title string, or null if not yet fetched / non-SC URL.
     */
    public static function get_sc_title( string $url ): ?string {
        $option_key = self::sc_cache_key( $url );
        if ( $option_key === null ) {
            return null;
        }
        $stored = get_option( $option_key, null );
        return ( $stored !== null && $stored !== '' ) ? (string) $stored : null;
    }


    // ── Sanitisation helpers ────────────────────────────────────────────

    /**
     * Sanitise event_target.  URLs go through esc_url_raw; non-URL strings
     * fall through as plain text.  Either way we cap at 500 chars to match
     * the column width.
     */
    public static function sanitize_target( $value ): string {
        $value = (string) $value;
        if ( $value === '' ) return '';
        // Crude URL sniff — good enough to decide which sanitiser to run.
        if ( preg_match( '#^https?://#i', $value ) ) {
            $value = esc_url_raw( $value );
        } else {
            $value = sanitize_text_field( $value );
        }
        if ( strlen( $value ) > 500 ) {
            $value = substr( $value, 0, 500 );
        }
        return $value;
    }
}
