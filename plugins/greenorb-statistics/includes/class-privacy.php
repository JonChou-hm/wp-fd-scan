<?php
/**
 * GreenOrbStatistics_Privacy
 *
 * Compliance workflow features:
 *   - WordPress Privacy API: export / erase personal data tools
 *   - WP Consent API: compatible with Complianz, CookieYes, Cookie Notice, etc.
 *   - Auto-generated suggested privacy policy text
 *   - has_consent() and is_anonymous_mode() helpers used by the AJAX tracker
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Privacy {

    /**
     * Register all WordPress privacy hooks.
     * Call from greenorb_statistics_boot() after modules are loaded.
     */
    public static function init(): void {
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers',   array( __CLASS__, 'register_eraser' ) );
        add_action( 'admin_init', array( __CLASS__, 'register_policy_text' ) );
        self::register_consent_api();
    }

    /**
     * Declare WP Consent API compliance.
     *
     * has_consent() already reads the API, but reading it is invisible: the API
     * (and consent plugins built on it) decide whether a plugin is consent-aware
     * from the `wp_consent_api_registered_{basename}` filter, which defaults to
     * false. Without this, a site running both can present GreenOrb Statistics as
     * NOT consent-compliant while it is in fact fully gated — so this is purely
     * about being seen to comply, not about behaviour.
     *
     * The cookie declaration is registered on the same footing so consent
     * plugins can list our one cookie in generated cookie policies. Its value
     * is a random UUID, but it exists to recognise a returning visitor, and an
     * identifier like that counts as personal data under GDPR — so it is
     * declared as such rather than as "none".
     */
    private static function register_consent_api(): void {
        $basename = plugin_basename( GREENORB_STATISTICS_DIR . 'greenorb-statistics.php' );
        add_filter( "wp_consent_api_registered_{$basename}", '__return_true' );

        // wp_add_cookie_info() only exists once the API plugin has loaded.
        add_action( 'wp_loaded', static function () {
            if ( ! function_exists( 'wp_add_cookie_info' ) ) {
                return;
            }
            // Only advertise the cookie when it can actually be set.
            if ( ! get_option( 'greenorb_statistics_enable_cookies', true ) ) {
                return;
            }
            wp_add_cookie_info(
                GreenOrbStatistics_GDPR::COOKIE_NAME,
                'GreenOrb Statistics',
                'statistics',
                __( '1 year', 'greenorb-statistics' ),
                __( 'Distinguishes returning visitors from new ones so visitor counts are accurate.', 'greenorb-statistics' ),
                __( 'A random ID that recognises a returning visitor', 'greenorb-statistics' ),
                false,   // not a member-only cookie
                false,   // not an administrator cookie
                'HTTP'
            );
        } );
    }

    // ── WordPress Privacy API ────────────────────────────────────────────────

    public static function register_exporter( array $exporters ): array {
        $exporters['greenorb-statistics'] = array(
            'exporter_friendly_name' => __( 'GreenOrb Statistics Analytics', 'greenorb-statistics' ),
            'callback'               => array( __CLASS__, 'export_personal_data' ),
        );
        return $exporters;
    }

    public static function register_eraser( array $erasers ): array {
        $erasers['greenorb-statistics'] = array(
            'eraser_friendly_name' => __( 'GreenOrb Statistics Analytics', 'greenorb-statistics' ),
            'callback'             => array( __CLASS__, 'erase_personal_data' ),
        );
        return $erasers;
    }

    /**
     * WordPress personal data exporter callback.
     *
     * GreenOrbStatistics tracks by daily-rotating IP+UA hash — not by email or account.
     * We cannot locate data by email address, so we explain the privacy design
     * and confirm whether this user was excluded from tracking entirely.
     */
    public static function export_personal_data( string $email, int $page = 1 ): array {
        $data_groups    = array();
        $anonymous_mode = self::is_anonymous_mode();

        // If the email belongs to a user in an excluded role, confirm they were never tracked
        $user = get_user_by( 'email', $email );
        if ( $user && self::is_user_role_excluded( $user ) ) {
            $data_groups[] = array(
                'group_id'    => 'greenorb-statistics',
                'group_label' => __( 'GreenOrb Statistics Analytics', 'greenorb-statistics' ),
                'items'       => array(
                    array(
                        'group_id' => 'greenorb-statistics',
                        'item_id'  => 'greenorb-excluded',
                        'data'     => array(
                            array(
                                'name'  => __( 'Tracking status', 'greenorb-statistics' ),
                                'value' => __( 'Not tracked. This user belongs to a role that is excluded from GreenOrb Statistics analytics.', 'greenorb-statistics' ),
                            ),
                        ),
                    ),
                ),
            );
        } else {
            // Non-admin / anonymous visitor — explain the privacy-by-design
            $data_groups[] = array(
                'group_id'    => 'greenorb-statistics',
                'group_label' => __( 'GreenOrb Statistics Analytics', 'greenorb-statistics' ),
                'items'       => array(
                    array(
                        'group_id' => 'greenorb-statistics',
                        'item_id'  => 'greenorb-design',
                        'data'     => array(
                            array(
                                'name'  => __( 'Tracking method', 'greenorb-statistics' ),
                                'value' => $anonymous_mode
                                    ? __( 'Anonymous mode is active. Only aggregate page view counts are stored — no visitor fingerprint is ever created.', 'greenorb-statistics' )
                                    : __( 'GreenOrb Statistics uses a monthly-rotating privacy hash derived from your IP address and browser string. The hash resets on the 1st of each month; raw IP addresses are never stored. When you give analytics consent, a first-party UUID cookie (greenorb_statistics_visitor) is used instead for more accurate returning-visitor detection.', 'greenorb-statistics' ),
                            ),
                            array(
                                'name'  => __( 'Personally identifiable data stored', 'greenorb-statistics' ),
                                'value' => $anonymous_mode
                                    ? __( 'None. Anonymous mode stores no visitor identifiers.', 'greenorb-statistics' )
                                    : __( 'None directly. The monthly hash is one-way and cannot be reversed to recover an IP address. If you gave consent, a random UUID is stored in a browser cookie — this UUID contains no personal information and is not linked to your identity.', 'greenorb-statistics' ),
                            ),
                            array(
                                'name'  => __( 'Erasure by email address', 'greenorb-statistics' ),
                                'value' => __( 'Not possible — GreenOrb Statistics does not link analytics data to email addresses or user accounts. To request erasure, contact the site administrator and provide either your IP address or the value of your greenorb_statistics_visitor browser cookie.', 'greenorb-statistics' ),
                            ),
                        ),
                    ),
                ),
            );
        }

        return array(
            'data' => $data_groups,
            'done' => true,
        );
    }

    /**
     * WordPress personal data eraser callback.
     *
     * Since data is keyed by IP hash (not email), email-based erasure is not possible.
     * We confirm admin users were never tracked; for others we direct to the IP tool.
     */
    public static function erase_personal_data( string $email, int $page = 1 ): array {
        $messages = array();
        $erased   = false;

        $user = get_user_by( 'email', $email );
        if ( $user && self::is_user_role_excluded( $user ) ) {
            $messages[] = __( 'GreenOrb Statistics: This user was not tracked — their role is excluded from analytics.', 'greenorb-statistics' );
            $erased     = true;
        } else {
            $messages[] = __( 'GreenOrb Statistics: Analytics data is stored using monthly-rotating privacy hashes derived from IP addresses, not email addresses. Data cannot be located or erased using an email address alone. Please use the erasure tools in GreenOrb Statistics → Settings — either "Erase by IP Address" or "Erase by Visitor UUID" (using the value of their greenorb_statistics_visitor browser cookie). Erasing removes the visitor\'s own records. Report totals for the last week are recalculated overnight; totals from before that are anonymous counts and may still include their visits.', 'greenorb-statistics' );
        }

        return array(
            'items_removed'  => $erased,
            'items_retained' => ! $erased,
            'messages'       => $messages,
            'done'           => true,
        );
    }

    // ── Privacy Policy Text ──────────────────────────────────────────────────

    /**
     * Register suggested privacy policy text with WordPress.
     * Shown in Tools → Privacy → Privacy Policy Guide.
     * Adapts to current anonymous mode, retention, and privacy-signal (DNT/GPC) settings.
     * Nothing here may tell visitors a browser signal works when the site has
     * switched signals off — every mention sits behind $respect_dnt.
     */
    public static function register_policy_text(): void {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) return;

        $anonymous_mode = self::is_anonymous_mode();
        $retention      = (int) get_option( 'greenorb_statistics_retention_days', 365 );
        $respect_dnt    = (bool) get_option( 'greenorb_statistics_respect_dnt', true );

        ob_start();
        ?>
        <h2><?php esc_html_e( 'Analytics Data (GreenOrb Statistics)', 'greenorb-statistics' ); ?></h2>

        <?php if ( $anonymous_mode ) : ?>
        <p><?php esc_html_e( 'This website uses GreenOrb Statistics in anonymous mode. Each visit is recorded without any identifier that links it to your other visits, so no profile of you is built. For each visit, the following is recorded:', 'greenorb-statistics' ); ?></p>
        <ul>
            <li><?php esc_html_e( 'Which page was viewed and when', 'greenorb-statistics' ); ?></li>
            <li><?php esc_html_e( 'Device type (mobile or desktop) and browser name', 'greenorb-statistics' ); ?></li>
            <li><?php esc_html_e( 'The website you came from (referrer domain), if any', 'greenorb-statistics' ); ?></li>
            <?php if ( GreenOrbStatistics_Geo_Detector::country_only() ) : ?>
            <li><?php esc_html_e( 'Your approximate country (derived from your IP address — the IP address itself is never stored)', 'greenorb-statistics' ); ?></li>
            <?php else : ?>
            <li><?php esc_html_e( 'Your approximate location: country and, where available, region and town (derived from your IP address — the IP address itself is never stored)', 'greenorb-statistics' ); ?></li>
            <?php endif; ?>
        </ul>
        <?php else : ?>
        <p><?php esc_html_e( 'This website uses GreenOrb Statistics to collect pseudonymous statistics about page views. You are not identified by name, but a rotating identifier is created for you, so this information is still treated as personal data. When you visit a post or page, the following information is recorded:', 'greenorb-statistics' ); ?></p>
        <ul>
            <li><?php esc_html_e( 'Which page was viewed and when', 'greenorb-statistics' ); ?></li>
            <li><?php esc_html_e( 'Device type (mobile or desktop) and browser name', 'greenorb-statistics' ); ?></li>
            <li><?php esc_html_e( 'The website you came from (referrer domain), if any', 'greenorb-statistics' ); ?></li>
            <?php if ( GreenOrbStatistics_Geo_Detector::country_only() ) : ?>
            <li><?php esc_html_e( 'Your approximate country (derived from your IP address — the IP address itself is never stored)', 'greenorb-statistics' ); ?></li>
            <?php else : ?>
            <li><?php esc_html_e( 'Your approximate location: country and, where available, region and town (derived from your IP address — the IP address itself is never stored)', 'greenorb-statistics' ); ?></li>
            <?php endif; ?>
            <li>
                <?php esc_html_e( 'A monthly-rotating privacy hash: a one-way fingerprint derived from your IP address, browser string, and the current year-month. This hash resets on the 1st of each month, so you cannot be tracked indefinitely. Your raw IP address is never stored.', 'greenorb-statistics' ); ?>
            </li>
            <?php if ( self::has_consent() ) : ?>
            <li>
                <?php esc_html_e( 'A first-party browser cookie named "greenorb_statistics_visitor" containing a random UUID. This cookie is set only when you give analytics consent and is used to recognise you as a returning visitor across months. The UUID is a randomly generated code — it contains no personal information and cannot be reversed to identify you.', 'greenorb-statistics' ); ?>
            </li>
            <?php endif; ?>
        </ul>
        <p>
            <strong><?php esc_html_e( 'Legal basis:', 'greenorb-statistics' ); ?></strong>
            <?php if ( $respect_dnt ) : ?>
            <?php esc_html_e( 'Legitimate interests in understanding aggregate site usage. No raw IP addresses are stored, hashes rotate monthly, and visitors can opt out with their browser\'s Do Not Track or Global Privacy Control setting. The UUID cookie is only set with your consent.', 'greenorb-statistics' ); ?>
            <?php else : ?>
            <?php esc_html_e( 'Legitimate interests in understanding aggregate site usage. No raw IP addresses are stored and hashes rotate monthly. The UUID cookie is only set with your consent.', 'greenorb-statistics' ); ?>
            <?php endif; ?>
        </p>
        <?php endif; ?>

        <p>
            <strong><?php esc_html_e( 'Data retention:', 'greenorb-statistics' ); ?></strong>
            <?php
            printf(
                /* translators: %d = number of days */
                esc_html__( 'Detailed visit records are automatically deleted after %d days. Aggregated daily totals (view counts only, no visitor identifiers) are kept indefinitely for historical trend analysis.', 'greenorb-statistics' ),
                (int) $retention
            );
            ?>
        </p>

        <?php if ( $respect_dnt ) : ?>
        <p>
            <strong><?php esc_html_e( 'Browser privacy signals:', 'greenorb-statistics' ); ?></strong>
            <?php esc_html_e( 'This website respects the Do Not Track (DNT) and Global Privacy Control (GPC) signals your browser can send. If either is switched on, no analytics data is collected about your visit.', 'greenorb-statistics' ); ?>
        </p>
        <?php endif; ?>

        <p>
            <strong><?php esc_html_e( 'Opt out:', 'greenorb-statistics' ); ?></strong>
            <?php if ( $respect_dnt ) : ?>
            <?php esc_html_e( 'You can opt out of analytics tracking by switching on Do Not Track or Global Privacy Control in your browser settings, or by using a content-blocking browser extension.', 'greenorb-statistics' ); ?>
            <?php else : ?>
            <?php esc_html_e( 'You can opt out of analytics tracking by using a content-blocking browser extension.', 'greenorb-statistics' ); ?>
            <?php endif; ?>
        </p>

        <?php if ( ! $anonymous_mode ) : ?>
        <p>
            <strong><?php esc_html_e( 'Right to erasure:', 'greenorb-statistics' ); ?></strong>
            <?php esc_html_e( 'To request deletion of your analytics data, contact us and provide either your IP address or the value of your "greenorb_statistics_visitor" browser cookie (if you gave consent). You can also delete the cookie yourself at any time via your browser settings, which will stop future visits being linked to your previous history.', 'greenorb-statistics' ); ?>
        </p>
        <?php endif; ?>
        <?php
        $content = ob_get_clean();
        wp_add_privacy_policy_content( 'GreenOrb Statistics', wp_kses_post( $content ) );
    }

    // ── Consent & Mode Helpers ───────────────────────────────────────────────

    /**
     * Check whether the current visitor has granted analytics consent.
     *
     * Integrates with the WP Consent API (compatible with Complianz, CookieYes,
     * Cookie Notice, and other consent management plugins). Falls back to true
     * (allow tracking) when no consent plugin is active.
     *
     * @return bool  true = may track, false = must not track.
     */
    public static function has_consent(): bool {
        if ( function_exists( 'wp_has_consent' ) ) {
            return (bool) wp_has_consent( 'statistics' );
        }
        return true;
    }

    const CONSENT_MODE_ANON   = 'anonymous';
    const CONSENT_MODE_STRICT = 'strict';

    /**
     * How the plugin behaves when 'statistics' consent has NOT been granted:
     *   'anonymous' (default) — still count visitors cookielessly & anonymously
     *                           (the UUID cookie stays consent-gated separately).
     *   'strict'              — record nothing at all until consent is given.
     */
    public static function consent_mode(): string {
        $mode = (string) get_option( 'greenorb_statistics_consent_mode', self::CONSENT_MODE_ANON );
        return $mode === self::CONSENT_MODE_STRICT ? self::CONSENT_MODE_STRICT : self::CONSENT_MODE_ANON;
    }

    /**
     * Whether the current request may be tracked AT ALL (cookieless or otherwise).
     *
     * Full 'statistics' consent always permits tracking. Without it, the default
     * anonymous mode still allows cookieless, anonymous counting (consent-exempt,
     * privacy-first); strict mode records nothing. The UUID cookie itself stays
     * gated by has_consent() regardless of mode, and Do Not Track is honoured
     * separately upstream.
     */
    public static function may_track(): bool {
        if ( self::has_consent() ) {
            return true;
        }
        return self::consent_mode() === self::CONSENT_MODE_ANON;
    }

    /**
     * @return bool True when anonymous tracking mode is enabled.
     */
    public static function is_anonymous_mode(): bool {
        return (bool) get_option( 'greenorb_statistics_anonymous_mode', false );
    }

    /**
     * Role slugs excluded from tracking. Returns the admin-configured list, or —
     * when never configured — every role that can edit_posts (administrators,
     * editors, authors, contributors, shop managers, and any custom staff role),
     * preserving the plugin's original "don't track staff" default.
     *
     * @return string[]
     */
    public static function get_excluded_roles(): array {
        $opt = get_option( 'greenorb_statistics_excluded_roles', null );
        if ( is_array( $opt ) ) {
            return array_values( array_unique( array_map( 'strval', $opt ) ) );
        }
        $default = array();
        if ( function_exists( 'wp_roles' ) ) {
            foreach ( wp_roles()->roles as $slug => $role ) {
                if ( ! empty( $role['capabilities']['edit_posts'] ) ) {
                    $default[] = (string) $slug;
                }
            }
        }
        return $default;
    }

    /**
     * True when a user holds an excluded role, so their browsing isn't recorded.
     * Pass a WP_User to check a specific person (used by the GDPR export/erase
     * callbacks); pass nothing to check the current logged-in visitor. Logged-out
     * or unknown users are never excluded by role.
     *
     * @param \WP_User|null $user
     */
    public static function is_user_role_excluded( ?WP_User $user = null ): bool {
        if ( null === $user ) {
            if ( ! is_user_logged_in() ) {
                return false;
            }
            $user = wp_get_current_user();
        }
        if ( ! $user->exists() ) {
            return false;
        }
        $excluded = self::get_excluded_roles();
        if ( empty( $excluded ) ) {
            return false;
        }
        return ! empty( array_intersect( (array) $user->roles, $excluded ) );
    }
}
