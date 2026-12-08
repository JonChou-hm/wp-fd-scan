<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fepo_Gdpr_Tracker_List — Provides the bundled known-trackers list.
 *
 * Responsibilities:
 *   - Read the tracker list from the bundled data/known-trackers.json.
 *     (NO external request — the list ships with the plugin. Avoids any
 *     "phoning home", keeps the scan fully local + offline-capable, and is
 *     faster. Updated tracker definitions ship with each plugin update.)
 *   - Return a small built-in fallback list if the bundled JSON is missing
 *     or unreadable (defensive only — should never happen in a normal install).
 *   - Provide two pure (WP-free) static helpers for matching logic:
 *       host_matches()          — Domain-suffix match (no substring FPs).
 *       html_contains_tracker() — HTML presence check for a tracker entry
 *                                 (domain branch + url_patterns branch for
 *                                 self-hosted tools like Matomo).
 *
 * PHP 7.4 compatible — no str_ends_with, no match-expression, no named args.
 */
class Fepo_Gdpr_Tracker_List {

    /** In-process cache so the JSON is read+decoded at most once per request. */
    private static $cache = null;

    /**
     * Return the bundled tracker list.
     *
     * Reads data/known-trackers.json that ships with the plugin — no network
     * access, no external service. Falls back to a small built-in list only
     * if the bundled file is missing/corrupt.
     *
     * @return array { version, trackers[], cmp_signatures }
     */
    public static function get() {
        if ( null !== self::$cache ) {
            return self::$cache;
        }

        $path = FEPO_GDPR_PLUGIN_DIR . 'data/known-trackers.json';
        if ( is_readable( $path ) ) {
            $body = file_get_contents( $path );
            $data = json_decode( (string) $body, true );
            if ( is_array( $data ) && isset( $data['trackers'] ) && is_array( $data['trackers'] ) ) {
                self::$cache = $data;
                return $data;
            }
        }

        self::$cache = self::fallback_list();
        return self::$cache;
    }

    // ── Pure matching helpers (no WP dependencies — PHP 7.4 safe) ────────

    /**
     * Domain-suffix match — mirrors cookies.mjs:110.
     *
     * Returns true iff:
     *   $host === $domain          (exact match)
     *   $host ends with '.'.$domain (subdomain match)
     *
     * Does NOT do substring matching, so 'not-googletagmanager.evil.com'
     * will NOT match 'googletagmanager.com'.
     *
     * PHP 7.4 compatible: uses substr() instead of str_ends_with (PHP 8.0+).
     *
     * @param string $host   The host extracted from the HTML (e.g. 'www.googletagmanager.com').
     * @param string $domain The tracker domain to test against (e.g. 'googletagmanager.com').
     * @return bool
     */
    public static function host_matches( $host, $domain ) {
        if ( $host === $domain ) {
            return true;
        }
        $needle = '.' . $domain;
        $needle_len = strlen( $needle );
        if ( $needle_len === 0 ) {
            return false;
        }
        return substr( $host, -$needle_len ) === $needle;
    }

    /**
     * Check whether a tracker is present in a page's HTML source.
     *
     * Two branches:
     *
     * Branch A — $tracker has a 'domain' key:
     *   Looks for URL fragments in the HTML that contain the tracker domain
     *   as a host (not a substring). Checks two URL forms:
     *     - Protocol-relative: //domain (e.g. //googletagmanager.com/…)
     *     - Subdomain ref:     .domain  (e.g. www.googletagmanager.com)
     *   Then extracts the host from any match and validates with host_matches()
     *   to avoid false positives like 'analytics-disabled.example.com' matching
     *   'analytics.com'.
     *
     *   Implementation shortcut: we search for the domain string prefixed by
     *   '//' (protocol-relative URL) or preceded by '.' (subdomain dot).
     *   This is sufficient for static HTML — JS-injected trackers are out of
     *   scope for Stufe A (scan_type: 'static').
     *
     * Branch B — $tracker has NO 'domain' but HAS 'url_patterns' (e.g. Matomo
     *   Self-Hosted, where the hostname is the customer's own domain):
     *   Returns true if any url_pattern string is found as a substring of the
     *   HTML. Patterns like '/matomo.js' are specific enough to avoid FPs in
     *   practice (a plain path segment, not a generic word).
     *
     * @param string $html    Raw HTML source of the scanned page.
     * @param array  $tracker A single tracker entry from the known-trackers list.
     * @return bool
     */
    public static function html_contains_tracker( $html, $tracker ) {
        // Branch A: domain-based match.
        if ( ! empty( $tracker['domain'] ) ) {
            $domain = $tracker['domain'];

            // Fast pre-check: is the domain string even present in the HTML?
            // This avoids expensive host extraction on misses.
            $has_domain_ref = (
                strpos( $html, '//' . $domain ) !== false
                || strpos( $html, '.' . $domain ) !== false
            );

            if ( ! $has_domain_ref ) {
                return false;
            }

            // Secondary validation: extract candidate hosts from URL forms and
            // validate with host_matches() to prevent substring false positives.
            // We scan for '//' + potential-host + '/' (or end-of-token).
            // Regex: match a protocol-relative or absolute URL host segment.
            $pattern = '#(?:https?:)?//([A-Za-z0-9._-]+)#';
            if ( preg_match_all( $pattern, $html, $matches ) ) {
                foreach ( $matches[1] as $host ) {
                    if ( self::host_matches( $host, $domain ) ) {
                        return true;
                    }
                }
            }

            // Also catch subdomain references without '//' (e.g. inline JS strings).
            // Pattern: .domain preceded by a non-alphanumeric/dot char.
            $dot_pattern = '#(?<![A-Za-z0-9-])([A-Za-z0-9-]+\.' . preg_quote( $domain, '#' ) . ')#';
            if ( preg_match_all( $dot_pattern, $html, $matches2 ) ) {
                foreach ( $matches2[1] as $host2 ) {
                    if ( self::host_matches( $host2, $domain ) ) {
                        return true;
                    }
                }
            }

            return false;
        }

        // Branch B: no 'domain' — match against url_patterns instead.
        // Used for self-hosted tools (e.g. Matomo) where the host varies per
        // installation. A pattern like '/matomo.js' uniquely identifies the tool.
        if ( ! empty( $tracker['url_patterns'] ) && is_array( $tracker['url_patterns'] ) ) {
            foreach ( $tracker['url_patterns'] as $pattern ) {
                if ( strpos( $html, $pattern ) !== false ) {
                    return true;
                }
            }
        }

        return false;
    }

    // ── Offline fallback ──────────────────────────────────────────────────

    /**
     * Bundled minimal tracker list used when the fepo API is unreachable.
     *
     * Covers the most critical trackers and a minimal set of CMP signatures
     * so the plugin remains functional without internet access.
     *
     * @return array
     */
    private static function fallback_list() {
        return array(
            'version'        => 'offline-fallback',
            'trackers'       => array(
                array(
                    'domain'   => 'googletagmanager.com',
                    'label'    => 'Google Tag Manager',
                    'category' => 'tag_manager',
                    'severity' => 'critical',
                ),
                array(
                    'domain'   => 'google-analytics.com',
                    'label'    => 'Google Analytics',
                    'category' => 'analytics',
                    'severity' => 'high',
                ),
                array(
                    'domain'   => 'connect.facebook.net',
                    'label'    => 'Facebook Pixel',
                    'category' => 'advertising',
                    'severity' => 'critical',
                ),
                array(
                    'domain'   => 'doubleclick.net',
                    'label'    => 'Google DoubleClick',
                    'category' => 'advertising',
                    'severity' => 'critical',
                ),
                array(
                    'domain'   => 'hotjar.com',
                    'label'    => 'Hotjar',
                    'category' => 'heatmap',
                    'severity' => 'high',
                ),
                array(
                    'url_patterns' => array( '/matomo.js', '/matomo.php', '/piwik.js', '/piwik.php' ),
                    'label'        => 'Matomo (Self-Hosted)',
                    'category'     => 'analytics',
                    'severity'     => 'high',
                ),
            ),
            'cmp_signatures' => array(
                'scripts'         => array(
                    'cookiebot',
                    'usercentrics',
                    'onetrust',
                    'borlabs-cookie',
                    'complianz',
                    'cookieyes',
                ),
                'cookie_names'    => array(
                    'CookieConsent',
                    'OptanonConsent',
                    'uc_consent',
                ),
                'html_attributes' => array(
                    'data-cookieconsent',
                    'data-usercentrics',
                    'data-consent',
                ),
            ),
        );
    }
}
