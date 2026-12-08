<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fepo_Gdpr_Cmp_Guides — CMP-specific remediation guides.
 *
 * Maps CMP slugs (as used in class-scanner.php $cmp_name_map) to a
 * structured guide: a short actionable principle text (English source,
 * legally careful — no GDPR violation claims, constructive how-to-fix
 * framing) plus a verified vendor documentation link.
 *
 * 13 CMPs have a specific guide and vendor URL. 4 CMPs (CookieFirst,
 * SourcePoint, Termly, CCM19) have no verified link (HTTP 403/404) and
 * fall back to the generic guide. All unknown slugs also get the generic
 * fallback with no invented vendor link.
 *
 * Principle texts and vendor labels are translatable via __() with the
 * 'fepo-gdpr-scanner' textdomain (English source strings). PHP `const`
 * cannot hold __() calls, so generic fallback texts are implemented as
 * private static getter methods.
 *
 * PHP 7.4 compatible.
 *
 * Usage:
 *   $guide = Fepo_Gdpr_Cmp_Guides::get( 'borlabs-cookie' );
 *   // Returns array{ name, principle, vendor_url, vendor_label }
 */
class Fepo_Gdpr_Cmp_Guides {

    /**
     * Generic fallback principle text shown for CMPs without a specific guide.
     *
     * @return string Translatable EN source string.
     */
    private static function generic_principle() {
        return __( 'Check in your cookie banner\'s settings that all trackers load only after consent. Refer to your CMP\'s documentation for the exact configuration.', 'fepo-gdpr-scanner' );
    }

    /**
     * Generic vendor label used in the fallback (no specific link).
     *
     * @return string Translatable EN source string.
     */
    private static function generic_vendor_label() {
        return __( 'Open documentation ↗', 'fepo-gdpr-scanner' );
    }

    /**
     * Retrieve the guide for a given CMP slug.
     *
     * Returns a specific guide for the 13 CMPs with verified vendor URLs,
     * or a generic fallback for everything else (including unknown slugs).
     *
     * @param string $slug  CMP slug (key from $cmp_name_map in class-scanner.php).
     * @return array{
     *   name:         string,
     *   principle:    string,
     *   vendor_url:   string|null,
     *   vendor_label: string
     * }
     */
    public static function get( $slug ) {
        $guides = self::guides_map();

        if ( isset( $guides[ $slug ] ) ) {
            return $guides[ $slug ];
        }

        return self::generic_fallback( $slug );
    }

    // ── Private ──────────────────────────────────────────────────────────────

    /**
     * Map of CMP slug → specific guide for the 13 CMPs with verified vendor URLs.
     *
     * Vendor URLs: ONLY verified links (HTTP 200 checked 2026-06-21), no invented URLs.
     * Principle texts: EN source strings via __(), constructive, no GDPR-violation claims.
     * No-link CMPs (CookieFirst/SourcePoint/Termly/CCM19) are NOT in this map —
     * they fall through to generic_fallback().
     *
     * @return array<string, array{name: string, principle: string, vendor_url: string, vendor_label: string}>
     */
    private static function guides_map() {
        return array(
            'borlabs-cookie' => array(
                'name'         => 'Borlabs Cookie',
                'principle'    => __( 'For Borlabs Cookie to load trackers only after consent, every tracking script must be registered in the Borlabs Cookie service manager with script blocking active — no trackers hardcoded in the theme or other plugins.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://borlabs.io/kb/setting-up-borlabs-cookie/',
                'vendor_label' => __( 'Open Borlabs guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'complianz' => array(
                'name'         => 'Complianz',
                'principle'    => __( 'For Complianz to load trackers only after consent, every tracking script must be managed via the Complianz service manager — no scripts hardcoded in the theme or loaded via other plugins.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://complianz.io/documentation/configuration/',
                'vendor_label' => __( 'Open Complianz guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'cookieyes' => array(
                'name'         => 'CookieYes',
                'principle'    => __( 'For CookieYes to load trackers only after consent, every tracking script must be categorised in the CookieYes settings with automatic script blocking enabled.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://www.cookieyes.com/documentation/',
                'vendor_label' => __( 'Open CookieYes guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'real-cookie-banner' => array(
                'name'         => 'Real Cookie Banner',
                'principle'    => __( 'For Real Cookie Banner to load trackers only after consent, every service must be configured in Real Cookie Banner with script blocking active — no trackers hardcoded in the theme or via plugins.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://devowl.io/knowledge-base/',
                'vendor_label' => __( 'Open Real Cookie Banner guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'cookiebot' => array(
                'name'         => 'Cookiebot',
                'principle'    => __( 'For Cookiebot to load trackers only after consent, every tracking script must carry the data-cookieconsent attribute or be integrated via Cookiebot Tag Manager — no scripts without this attribute in the HTML source.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://support.cookiebot.com/hc/en-us/',
                'vendor_label' => __( 'Open Cookiebot guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'usercentrics' => array(
                'name'         => 'Usercentrics',
                'principle'    => __( 'For Usercentrics to load trackers only after consent, every tracking script must be managed via Usercentrics with the data processing services configured — no scripts hardcoded in the theme.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://usercentrics.com/knowledge-hub/',
                'vendor_label' => __( 'Open Usercentrics guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'onetrust' => array(
                'name'         => 'OneTrust',
                'principle'    => __( 'For OneTrust to load trackers only after consent, every tracking script must be categorised in OneTrust with auto-blocking enabled — no scripts loaded outside OneTrust control.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://www.onetrust.com/products/cookie-consent/',
                'vendor_label' => __( 'Open OneTrust guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'cookiehub' => array(
                'name'         => 'CookieHub',
                'principle'    => __( 'For CookieHub to load trackers only after consent, every tracking script must be categorised in CookieHub with automatic blocking enabled.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://docs.cookiehub.com/',
                'vendor_label' => __( 'Open CookieHub guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'iubenda' => array(
                'name'         => 'Iubenda',
                'principle'    => __( 'For iubenda to load trackers only after consent, every tracking script must run through iubenda\'s prior-blocking / per-category management — no scripts hardcoded in the theme.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://www.iubenda.com/en/help/',
                'vendor_label' => __( 'Open Iubenda guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'quantcast' => array(
                'name'         => 'Quantcast Choice',
                'principle'    => __( 'For Quantcast Choice to load trackers only after consent, every tracking script must be tied to its consent categories — no scripts loaded outside the consent framework.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://help.quantcast.com/',
                'vendor_label' => __( 'Open Quantcast Choice guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'didomi' => array(
                'name'         => 'Didomi',
                'principle'    => __( 'For Didomi to load trackers only after consent, every tracking script must be gated by Didomi\'s consent state via its SDK or tag manager integration.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://support.didomi.io/',
                'vendor_label' => __( 'Open Didomi guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'consentmanager' => array(
                'name'         => 'Consentmanager',
                'principle'    => __( 'For Consentmanager to load trackers only after consent, every tracking script must be managed via Consentmanager\'s blocking with the correct purposes assigned.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://help.consentmanager.net/',
                'vendor_label' => __( 'Open Consentmanager guide ↗', 'fepo-gdpr-scanner' ),
            ),
            'osano' => array(
                'name'         => 'Osano',
                'principle'    => __( 'For Osano to load trackers only after consent, every tracking script must be classified in Osano with automatic blocking enabled.', 'fepo-gdpr-scanner' ),
                'vendor_url'   => 'https://docs.osano.com/',
                'vendor_label' => __( 'Open Osano guide ↗', 'fepo-gdpr-scanner' ),
            ),
        );
    }

    /**
     * Build the generic fallback guide for a CMP slug that has no specific entry.
     *
     * @param string $slug  The CMP slug (used only to pass the name through).
     * @return array{name: string, principle: string, vendor_url: null, vendor_label: string}
     */
    private static function generic_fallback( $slug ) {
        return array(
            'name'         => $slug,
            'principle'    => self::generic_principle(),
            'vendor_url'   => null,
            'vendor_label' => self::generic_vendor_label(),
        );
    }
}
