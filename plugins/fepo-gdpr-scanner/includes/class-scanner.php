<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fepo_Gdpr_Scanner_Engine — Stufe-A scan logic (pure, no WP-Admin dependency).
 *
 * This class is intentionally free of wp-admin hooks so it can be
 * unit-tested in isolation (PHPUnit, no WP bootstrap required for
 * the logic layer itself; WP functions like wp_remote_get() can be
 * stubbed in tests).
 *
 * Bau-Stufen:
 *   Stufe 1 (scaffold)  — placeholder only.
 *   Stufe 3 (current)   — real Stufe-A scan: wp_remote_get() + Tracker/CMP-Match
 *                         + Plugin-Detector + Jurisdiction + Alarm-Flag.
 *   Later / Stufe 8     — Stufe-B opportunistic Headless Chrome via chrome-php/chrome
 *                         (only when Capability-Check positive: binary + exec + RAM).
 *
 * Honest limits of Stufe A:
 *   This is a STATIC HTML scan — it sees only what is present in the raw page
 *   source returned by wp_remote_get(). JS-injected trackers (e.g. tags loaded
 *   via GTM after page load) are NOT visible here. Results are clearly marked
 *   scan_type:'static'. Stufe B / Stufe C (dsgvochecker.de) close this gap.
 *
 * PHP 7.4 compatible.
 */
class Fepo_Gdpr_Scanner_Engine {

    /**
     * Map of CMP script-signature substrings to human-readable names.
     * Used to derive a readable CMP name from which cmp_signatures.scripts
     * entry matched the HTML.
     *
     * @var array<string, string>
     */
    private static $cmp_name_map = array(
        'usercentrics'      => 'Usercentrics',
        'cookiebot'         => 'Cookiebot',
        'onetrust'          => 'OneTrust',
        'cookiefirst'       => 'CookieFirst',
        'cookiehub'         => 'CookieHub',
        'iubenda'           => 'Iubenda',
        'termly'            => 'Termly',
        'quantcast'         => 'Quantcast Choice',
        'didomi'            => 'Didomi',
        'sourcepoint'       => 'SourcePoint',
        'privacy-mgmt.com'  => 'SourcePoint',
        'sp-prod.net'       => 'SourcePoint',
        'wrappermessaging'  => 'SourcePoint (Wrapper)',
        'consentmanager'    => 'Consentmanager',
        'cookieyes'         => 'CookieYes',
        'osano'             => 'Osano',
        'ccm19.de'          => 'CCM19',
        'borlabs-cookie'    => 'Borlabs Cookie',
        'real-cookie-banner' => 'Real Cookie Banner',
        'complianz'         => 'Complianz',
        'cookie-notice'     => 'Cookie Notice (by dFactory)',
        'cookiesjsr'        => 'CookiesJSR',
        'consent_tcfv2'     => 'TCFv2 Consent',
        's.adroll.com/j/consent' => 'AdRoll Consent',
        'cookie-script.com' => 'Cookie-Script',
    );

    /**
     * Compute the traffic-light status level from pure scan facts.
     *
     * Extracted into a static method so it can be unit-tested without WP stubs.
     *
     * Rules:
     *   green  — no trackers found in the static HTML.
     *   yellow — trackers found AND a CMP was detected (can't tell statically if
     *            the CMP actually blocks them before consent — that needs Stufe B/C).
     *   red    — trackers found AND no CMP detected, OR site is DACH jurisdiction
     *            with trackers (DSGVO requires pre-consent blocking — absence of CMP
     *            or DACH context is a likely real pre-consent leak).
     *
     * @param bool        $has_trackers   Whether any trackers were matched.
     * @param bool        $cmp_detected   Whether a CMP signature was found.
     * @param string|null $jurisdiction   'dach' | null.
     * @return string 'green' | 'yellow' | 'red'
     */
    public static function compute_status_level( $has_trackers, $cmp_detected, $jurisdiction ) {
        if ( ! $has_trackers ) {
            return 'green';
        }
        // Trackers found. Red if: no CMP, or DACH site (stricter DSGVO rules).
        if ( ! $cmp_detected || 'dach' === $jurisdiction ) {
            return 'red';
        }
        return 'yellow';
    }

    /**
     * Run a cookie-banner effectiveness scan for the given URL.
     *
     * Steps:
     *   1. Fetch known-trackers list (Transient-cached, fallback offline list).
     *   2. Fetch raw HTML + headers of the target URL via wp_remote_get().
     *   3. Match each tracker against the HTML (domain-suffix or url_patterns).
     *   4. Detect CMP from cmp_signatures (script srcs + html_attributes).
     *   5. Detect active tracker plugins (probable source).
     *   6. Detect DACH jurisdiction (rough heuristic).
     *   7. Build and return structured result.
     *
     * @param string $url The public URL to scan (the site's front page).
     * @return array {
     *   status       : 'ok' | 'error',
     *   url          : string,
     *   cmp          : array{ detected: bool, name: string|null } | null,
     *   trackers     : array<array{ domain?: string, label: string, category: string, severity: string }>,
     *   plugin_source: string[],
     *   jurisdiction : 'dach' | null,
     *   status_level : 'green' | 'yellow' | 'red',
     *   alarm        : bool   (true when status_level !== 'green'; kept for backwards-compat),
     *   scan_type    : 'static',
     *   note         : string  (always present — explains scope)
     * }
     */
    public function scan( $url ) {
        // ── Step 1: tracker list ─────────────────────────────────────────
        $tracker_data = Fepo_Gdpr_Tracker_List::get();
        $trackers     = isset( $tracker_data['trackers'] )     ? $tracker_data['trackers']     : array();
        $cmp_sigs     = isset( $tracker_data['cmp_signatures'] ) ? $tracker_data['cmp_signatures'] : array();

        // ── Step 2: fetch raw HTML ───────────────────────────────────────
        $safe_url = esc_url_raw( $url );

        $response = wp_remote_get(
            $safe_url,
            array(
                'timeout'    => 20,
                'user-agent' => 'fepo-gdpr-scanner/' . FEPO_GDPR_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
                // Follow redirects so we see the final rendered HTML.
                'redirection' => 5,
            )
        );

        if ( is_wp_error( $response ) ) {
            return array(
                'status'    => 'error',
                'url'       => $safe_url,
                'cmp'       => null,
                'trackers'  => array(),
                'plugin_source' => array(),
                'jurisdiction'  => null,
                'alarm'     => false,
                'scan_type' => 'static',
                'note'      => __( 'Could not fetch URL: ', 'fepo-gdpr-scanner' ) . sanitize_text_field( $response->get_error_message() ),
            );
        }

        $html    = wp_remote_retrieve_body( $response );
        $headers = wp_remote_retrieve_headers( $response );

        // ── Step 3: tracker matching ─────────────────────────────────────
        $found_trackers = array();

        foreach ( $trackers as $tracker ) {
            if ( Fepo_Gdpr_Tracker_List::html_contains_tracker( $html, $tracker ) ) {
                $entry = array(
                    'label'    => isset( $tracker['label'] )    ? $tracker['label']    : 'Unknown',
                    'category' => isset( $tracker['category'] ) ? $tracker['category'] : 'unknown',
                    'severity' => isset( $tracker['severity'] ) ? $tracker['severity'] : 'medium',
                );
                if ( ! empty( $tracker['domain'] ) ) {
                    $entry['domain'] = $tracker['domain'];
                }
                $found_trackers[] = $entry;
            }
        }

        // ── Step 4: CMP detection ────────────────────────────────────────
        $cmp_detected = false;
        $cmp_name     = null;
        $cmp_slug     = null;

        // 4a. Check cmp_signatures.scripts (script src substrings in HTML).
        $sig_scripts = isset( $cmp_sigs['scripts'] ) ? $cmp_sigs['scripts'] : array();
        foreach ( $sig_scripts as $sig ) {
            if ( strpos( $html, $sig ) !== false ) {
                $cmp_detected = true;
                $cmp_slug     = $sig;
                $cmp_name     = isset( self::$cmp_name_map[ $sig ] ) ? self::$cmp_name_map[ $sig ] : ucfirst( $sig );
                break;
            }
        }

        // 4b. Check cmp_signatures.html_attributes (data-* attrs / id/class patterns).
        // Only run if we haven't matched yet.
        if ( ! $cmp_detected ) {
            $sig_attrs = isset( $cmp_sigs['html_attributes'] ) ? $cmp_sigs['html_attributes'] : array();
            foreach ( $sig_attrs as $attr ) {
                if ( strpos( $html, $attr ) !== false ) {
                    $cmp_detected = true;
                    $cmp_slug     = $attr;
                    // Derive a readable name from the attribute string.
                    $cmp_name = self::cmp_name_from_attribute( $attr );
                    break;
                }
            }
        }

        // 4c. cmp_signatures.cookie_names — not reliable in static HTML
        // (cookies are not in the page source). Intentionally skipped for
        // Stufe A. The cookie check is covered by Stufe B/C.

        // 4d. CMP-specific remediation guide (looked up server-side so JS
        // just renders the pre-built guide object — no slug mapping in JS).
        $cmp_guide = null;
        if ( $cmp_detected && $cmp_slug !== null ) {
            $cmp_guide = Fepo_Gdpr_Cmp_Guides::get( $cmp_slug );
        }

        $cmp = array(
            'detected' => $cmp_detected,
            'name'     => $cmp_name,
            'slug'     => $cmp_slug,
            'guide'    => $cmp_guide,
        );

        // ── Step 5: plugin detector ──────────────────────────────────────
        $plugin_source = Fepo_Gdpr_Plugin_Detector::detect_tracker_plugins();

        // ── Step 6: jurisdiction (rough heuristic) ───────────────────────
        $jurisdiction = self::detect_jurisdiction( $safe_url, $html, $headers );

        // ── Step 7: status_level + alarm flag ───────────────────────────
        // status_level is the canonical 3-state result (green/yellow/red).
        // alarm = true when status_level !== 'green' (kept for backwards-compat).
        $status_level = self::compute_status_level(
            ! empty( $found_trackers ),
            $cmp_detected,
            $jurisdiction
        );
        $alarm = ( 'green' !== $status_level );

        return array(
            'status'        => 'ok',
            'url'           => $safe_url,
            'cmp'           => $cmp,
            'trackers'      => $found_trackers,
            'plugin_source' => $plugin_source,
            'jurisdiction'  => $jurisdiction,
            'status_level'  => $status_level,
            'alarm'         => $alarm,
            'scan_type'     => 'static',
            'note'          => __( 'Quick check (static) — scans the raw HTML source, no JS-injected trackers. Run the full scan for JS trackers + reject-path analysis.', 'fepo-gdpr-scanner' ),
        );
    }

    // ── Private helpers ───────────────────────────────────────────────────

    /**
     * Derive a human-readable CMP name from an HTML attribute signature string.
     *
     * @param string $attr E.g. 'data-usercentrics', 'id="ccm19"'.
     * @return string
     */
    private static function cmp_name_from_attribute( $attr ) {
        // Specific matches for known attributes.
        $map = array(
            'data-usercentrics' => 'Usercentrics',
            'data-cookieconsent' => 'Cookiebot',
            'data-ccm19'         => 'CCM19',
            'id="ccm19"'         => 'CCM19',
            'class="ccm19'       => 'CCM19',
            'class="gdpr-cookie-notice' => 'GDPR Cookie Notice',
            'gdpr-cookie-notice-nav'    => 'GDPR Cookie Notice',
            '__framer-cookie-banner-container' => 'Framer Cookie Banner',
            '__framer-cookie-component-button' => 'Framer Cookie Banner',
            'id="cookiesjsr"'    => 'CookiesJSR',
            'class="cookiesjsr'  => 'CookiesJSR',
            'id="cookiescript_injected"' => 'Cookie-Script',
            'data-consent'       => 'Cookie Consent Tool',
        );

        return isset( $map[ $attr ] ) ? $map[ $attr ] : 'Cookie Consent Tool';
    }

    /**
     * Rough DACH jurisdiction detection.
     *
     * Checks (in order):
     *   1. URL TLD is .de, .at, or .ch.
     *   2. HTML lang attribute is 'de' or starts with 'de-'.
     *   3. The word "Impressum" appears in the HTML (legal requirement unique to DACH).
     *
     * Returns 'dach' on match, null otherwise.
     *
     * @param string $url     The scanned URL.
     * @param string $html    Raw page HTML.
     * @param mixed  $headers Response headers (WP_HTTP_Requests_Response_Cookie or array).
     * @return string|null 'dach' | null
     */
    private static function detect_jurisdiction( $url, $html, $headers ) {
        // 1. TLD check.
        $parsed_host = wp_parse_url( $url, PHP_URL_HOST );
        if ( $parsed_host ) {
            $tld_pattern = '#\.(de|at|ch)(?::\d+)?$#i';
            if ( preg_match( $tld_pattern, $parsed_host ) ) {
                return 'dach';
            }
        }

        // 2. lang="de" in HTML.
        if ( preg_match( '#<html[^>]+lang=["\']de(?:-[A-Za-z]+)?["\']#i', $html ) ) {
            return 'dach';
        }

        // 3. "Impressum" keyword (DACH legal obligation, rare elsewhere).
        if ( strpos( $html, 'Impressum' ) !== false ) {
            return 'dach';
        }

        return null;
    }
}
