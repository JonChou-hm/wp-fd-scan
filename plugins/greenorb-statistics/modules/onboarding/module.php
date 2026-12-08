<?php
/**
 * GreenOrbStatistics — Onboarding Wizard Module
 *
 * A short, skippable first-run setup wizard shown once after activation. It
 * walks a new site owner through the handful of decisions that matter up front
 * and writes straight to the plugin's existing options, so the wizard and the
 * Settings screens are always a single source of truth.
 *
 * Flow
 * ────
 *   1. welcome     — what the plugin is, what the wizard covers
 *   2. privacy     — exclude staff, data retention, browser privacy signals
 *   3. email       — scheduled summary email; the traffic-spike alert tick-box is
 *                    shown only when the Spike module is part of this build
 *   4. affiliates  — cloaked affiliate paths (+ optional starter goal);
 *                    CONDITIONAL: only when an affiliate plugin is detected or
 *                    paths are already configured — mainstream users never see it
 *   5. geography   — DB-IP Lite download / Cloudflare / skip, plus the
 *                    data-centre check (DB-IP's network database)
 *   6. done        — where to find the reports
 *
 * Each step POSTs to admin-post.php (save-then-advance); Back and Skip are
 * plain links. Nothing here is required — the user can skip out at any point.
 * It can be re-run anytime from Settings → General → Setup.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Onboarding_Module implements GreenOrbStatistics_Module {

    const PAGE_SLUG    = 'greenorb-onboarding';
    const STEP_ACTION  = 'greenorb_statistics_onboarding_step';
    const FINISH_NONCE = 'greenorb_statistics_onboarding_finish';
    const DONE_OPTION  = 'greenorb_statistics_onboarding_complete';
    const REDIRECT_KEY = 'greenorb_statistics_onboarding_redirect';

    /**
     * Ordered wizard steps: slug => short label shown in the progress bar.
     * The affiliates step is conditional — mainstream users (no affiliate
     * plugin, nothing configured) never see it, so the flow stays universal:
     * Privacy → Email reports → Geography.
     *
     * @return array<string,string>
     */
    public static function steps(): array {
        $steps = array(
            'welcome' => __( 'Welcome', 'greenorb-statistics' ),
            'privacy' => __( 'Privacy & data', 'greenorb-statistics' ),
            'email'   => __( 'Email reports', 'greenorb-statistics' ),
        );
        if ( self::show_affiliates_step() ) {
            $steps['affiliates'] = __( 'Affiliates', 'greenorb-statistics' );
        }
        $steps['geography'] = __( 'Geography', 'greenorb-statistics' );
        $steps['done']      = __( 'All set', 'greenorb-statistics' );
        return $steps;
    }

    /**
     * Whether the affiliates step applies to this site: an affiliate plugin is
     * detected (ThirstyAffiliates, or Pretty Links with at least one link) or
     * cloaked paths are already configured.
     * Filterable so themes/tests can force it either way.
     */
    public static function show_affiliates_step(): bool {
        $show = '' !== trim( (string) get_option( 'greenorb_statistics_affiliate_paths', '' ) )
            || '' !== self::detect_affiliate_prefix()
            || self::pretty_links_count() > 0;
        return (bool) apply_filters( 'greenorb_statistics_show_affiliates_step', $show );
    }

    /**
     * Active Pretty Links whose clicks are tracked automatically: 0 when the
     * plugin is absent or the owner has switched the integration off.
     */
    private static function pretty_links_count(): int {
        if ( ! class_exists( 'GreenOrbStatistics_Pretty_Links' )
            || ! GreenOrbStatistics_Pretty_Links::is_enabled() ) {
            return 0;
        }
        return GreenOrbStatistics_Pretty_Links::count_links();
    }

    // ── Lifecycle ───────────────────────────────────────────────────────────

    public static function activate(): void {
        // Offer the wizard on first activation only. A one-shot transient (rather
        // than a permanent flag) means nothing can trap the user in a redirect loop.
        // Give it a generous window so a delayed (or intercepted) first admin page
        // load still catches it — it is deleted the moment the wizard is offered.
        if ( ! get_option( self::DONE_OPTION ) ) {
            set_transient( self::REDIRECT_KEY, 1, DAY_IN_SECONDS );
        }
    }

    public static function deactivate(): void {}

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
        add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
        add_action( 'admin_init', array( __CLASS__, 'maybe_finish' ) );
        add_action( 'admin_post_' . self::STEP_ACTION, array( __CLASS__, 'handle_step' ) );
        // Keep the guided setup clean: no admin notices mid-wizard (they all
        // reappear on the next normal admin screen). in_admin_header fires
        // after notices are queued but before core prints them.
        add_action( 'in_admin_header', array( __CLASS__, 'suppress_notices' ), 999 );
    }

    /**
     * Remove ALL queued admin notices, but only on the wizard screen itself.
     * The wizard is a one-time, minute-long flow; burying it under geo/cron/
     * third-party notices makes a poor first impression, and nothing is lost —
     * every notice shows again on the next admin page load.
     */
    public static function suppress_notices(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check, no state change.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( $page !== self::PAGE_SLUG ) {
            return;
        }
        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );
        remove_all_actions( 'user_admin_notices' );
        remove_all_actions( 'network_admin_notices' );
    }

    // ── Hidden admin page ─────────────────────────────────────────────────────

    public static function register_page(): void {
        // null parent → reachable by URL but absent from the menu, exactly like
        // the plugin's other drill-down pages (post-detail, visits).
        add_submenu_page(
            null,
            __( 'Welcome to GreenOrb Statistics', 'greenorb-statistics' ),
            '',
            GreenOrbStatistics_Capabilities::MANAGE,
            self::PAGE_SLUG,
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_page' ), 'onboarding:page' )
        );
    }

    // ── First-run redirect ────────────────────────────────────────────────────

    public static function maybe_redirect(): void {
        if ( ! get_transient( self::REDIRECT_KEY ) ) {
            return;
        }
        // Do NOT consume the one-shot on background requests or for users who can't
        // open the wizard — leave it pending so the next real admin page load by a
        // capable user still triggers it. (Deleting it up-front meant an early
        // heartbeat/cron/REST hit, or a low-privilege request, could silently
        // swallow the redirect — the wizard then never ran.)
        if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            return;
        }

        // A genuine, eligible admin page load: consume the one-shot from here on.
        delete_transient( self::REDIRECT_KEY );

        // Don't hijack a bulk "activate selected plugins" action.
        if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, no data used.
            return;
        }
        if ( get_option( self::DONE_OPTION ) ) {
            return;
        }
        wp_safe_redirect( self::step_url( 1 ) );
        exit;
    }

    // ── Finish / skip (mark complete, leave the wizard) ───────────────────────

    public static function maybe_finish(): void {
        if ( ! isset( $_GET['greenorb_ob_finish'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified immediately below.
            return;
        }
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            return;
        }
        check_admin_referer( self::FINISH_NONCE );
        update_option( self::DONE_OPTION, 1, false );
        wp_safe_redirect( admin_url( 'admin.php?page=greenorb-statistics' ) );
        exit;
    }

    // ── Save-then-advance (one POST per step) ─────────────────────────────────

    public static function handle_step(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'greenorb-statistics' ), 403 );
        }
        check_admin_referer( self::STEP_ACTION );

        $keys    = array_keys( self::steps() );
        $index   = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 1;
        $current = $keys[ $index - 1 ] ?? 'welcome';
        $goto    = isset( $_POST['goto'] ) ? sanitize_key( wp_unslash( $_POST['goto'] ) ) : '';

        // Persist whatever this step collected. Stubs for now — filled per step.
        self::save_step( $current, $_POST );

        if ( 'finish' === $goto ) {
            update_option( self::DONE_OPTION, 1, false );
            wp_safe_redirect( admin_url( 'admin.php?page=greenorb-statistics' ) );
            exit;
        }

        $next = absint( $goto ) ?: ( $index + 1 );
        $next = max( 1, min( count( $keys ), $next ) );
        wp_safe_redirect( self::step_url( $next ) );
        exit;
    }

    /**
     * Per-step persistence. Each case writes to the relevant existing options
     * (single source of truth with Settings). Placeholder bodies until each
     * step's fields land.
     *
     * @param string              $step Step slug.
     * @param array<string,mixed> $post Raw $_POST (already nonce/cap checked).
     */
    private static function save_step( string $step, array $post ): void {
        switch ( $step ) {
            case 'privacy':
                // Mirrors the Settings save handler exactly (same options, same
                // clamps) so the wizard and Settings stay a single source of truth.
                $retention = isset( $post['greenorb_statistics_retention_days'] ) ? (int) $post['greenorb_statistics_retention_days'] : 365;
                update_option( 'greenorb_statistics_retention_days', max( 7, min( 1095, $retention ) ) );

                update_option( 'greenorb_statistics_respect_dnt', empty( $post['greenorb_statistics_respect_dnt'] ) ? 0 : 1 );

                // "Exclude logged-in staff" is a friendly single toggle over the
                // per-role list Settings exposes: on → exclude every role that can
                // edit posts (admins, editors, authors…) and set the companion
                // cookie so their logged-out visits are skipped too; off → clear it.
                if ( empty( $post['greenorb_statistics_exclude_staff'] ) ) {
                    update_option( 'greenorb_statistics_excluded_roles', array() );
                    update_option( 'greenorb_statistics_exclude_cookie', 0 );
                } else {
                    update_option( 'greenorb_statistics_excluded_roles', self::staff_roles() );
                    update_option( 'greenorb_statistics_exclude_cookie', 1 );
                }
                break;
            case 'email':
                // Same options the Email Reports / Spike Alerts settings write —
                // single source of truth, nothing wizard-specific stored.
                update_option( 'greenorb_statistics_email_enabled', empty( $post['greenorb_statistics_email_enabled'] ) ? 0 : 1 );

                $freq = isset( $post['greenorb_statistics_email_frequency'] )
                    ? sanitize_key( wp_unslash( $post['greenorb_statistics_email_frequency'] ) )
                    : 'weekly';
                if ( ! in_array( $freq, array( 'daily', 'weekly', 'biweekly', 'monthly' ), true ) ) {
                    $freq = 'weekly';
                }
                update_option( 'greenorb_statistics_email_frequency', $freq );

                $recipients = isset( $post['greenorb_statistics_email_recipients'] )
                    ? sanitize_textarea_field( wp_unslash( $post['greenorb_statistics_email_recipients'] ) )
                    : '';
                if ( '' === trim( $recipients ) ) {
                    $recipients = (string) get_option( 'admin_email' );
                }
                update_option( 'greenorb_statistics_email_recipients', $recipients );

                // Only when this build can actually send them. The tick-box is not
                // rendered otherwise, so an absent value here means "not offered",
                // not "declined" — writing 0 for it would silently opt a Pro site
                // out of spike alerts if it ever ran the wizard on the free build
                // first. Leaving the option untouched keeps that decision with the
                // Spike Alerts settings, which is the one place that owns it.
                if ( GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Spike_Module' ) ) {
                    update_option( 'greenorb_statistics_spike_enabled', ! empty( $post['greenorb_statistics_spike_enabled'] ) );
                }
                break;
            case 'affiliates':
                $raw = isset( $post['greenorb_statistics_affiliate_paths'] )
                    ? sanitize_textarea_field( wp_unslash( $post['greenorb_statistics_affiliate_paths'] ) )
                    : '';
                update_option( 'greenorb_statistics_affiliate_paths', self::sanitize_affiliate_paths( $raw ) );

                // Optionally spin up a ready-made "affiliate click" conversion goal,
                // but only if Goals is on, available, and one doesn't already exist.
                if ( ! empty( $post['greenorb_statistics_create_affiliate_goal'] )
                    && GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Goals_Module' )
                    && class_exists( 'GreenOrbStatistics_Goals' )
                    && ! self::affiliate_goal_exists()
                ) {
                    GreenOrbStatistics_Goals::create( array(
                        'name'        => __( 'Affiliate link clicks', 'greenorb-statistics' ),
                        'goal_type'   => 'event',
                        'match_value' => 'affiliate',
                    ) );
                }
                break;
            case 'geography':
                $choice = isset( $post['greenorb_statistics_geo_choice'] )
                    ? sanitize_key( wp_unslash( $post['greenorb_statistics_geo_choice'] ) )
                    : 'skip';

                if ( 'cloudflare' === $choice ) {
                    update_option( 'greenorb_statistics_geo_source', 'cloudflare' );
                } elseif ( 'dbip' === $choice ) {
                    // Keep the multi-source 'auto' chain (Cloudflare header still wins
                    // when present) and make sure the free DB-IP database is on disk.
                    update_option( 'greenorb_statistics_geo_source', 'auto' );
                    if ( class_exists( 'GreenOrbStatistics_Geo_Detector' )
                        && null === GreenOrbStatistics_Geo_Detector::dbip_db_last_updated() ) {
                        $result = GreenOrbStatistics_Geo_Detector::download_dbip_database();
                        if ( is_wp_error( $result ) ) {
                            // Don't block the wizard — surface it on the final step.
                            set_transient( 'greenorb_statistics_onboarding_geo_error', $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
                        }
                    }
                }
                // 'skip' → leave geo_source as-is and download nothing.

                // Data-centre check: the same option the Settings row writes. Ticked
                // → download DB-IP's network database (if not already there) and
                // switch the check on, keeping whatever Flag/Exclude mode is set.
                if ( GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_DataCentre_Module' ) ) {
                    $dc = 'GreenOrbStatistics_DataCentre_Module';
                    if ( empty( $post['greenorb_statistics_dc_enabled'] ) ) {
                        update_option( $dc::OPT_ENABLED, 0 );
                    } else {
                        $result = null === $dc::db_age_days() ? $dc::download_database() : true;
                        if ( is_wp_error( $result ) ) {
                            set_transient( 'greenorb_statistics_onboarding_dc_error', $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
                        } else {
                            update_option( $dc::OPT_ENABLED, 1 );
                        }
                    }
                }
                break;
        }
    }

    // ── Render ────────────────────────────────────────────────────────────────

    public static function render_page(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'greenorb-statistics' ) );
        }

        $keys  = array_keys( self::steps() );
        $total = count( $keys );
        $index = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only step pointer for display.
        $index = max( 1, min( $total, $index ) );
        $key   = $keys[ $index - 1 ];

        $excluded_roles = (array) get_option( 'greenorb_statistics_excluded_roles', array() );

        // Step 3 — affiliates. Existing config wins; otherwise pre-fill from a
        // detected affiliate plugin (ThirstyAffiliates) so the field isn't blank.
        $aff_current     = trim( (string) get_option( 'greenorb_statistics_affiliate_paths', '' ) );
        $aff_source      = '';
        $aff_detected    = self::detect_affiliate_prefix( $aff_source );
        $aff_prefill     = $aff_current;
        $aff_is_detected = false;
        if ( '' === $aff_current && '' !== $aff_detected ) {
            $aff_prefill     = $aff_detected;
            $aff_is_detected = true;
        }
        $goals_available = GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Goals_Module' )
            && class_exists( 'GreenOrbStatistics_Goals' );

        // Spike alerts are part of the email step, but the module that actually
        // sends them is not in every build. Without this the free wizard offered a
        // working tick-box for a feature whose code is absent: the option was
        // stored, nothing ever read it, and the owner was left waiting for alerts
        // that could not arrive. Same reasoning as $goals_available above.
        $spike_available = GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Spike_Module' );

        // Step 4 — geography. Host-aware default: keep an already-installed DB-IP,
        // otherwise prefer Cloudflare when the request is proxied through it (no
        // download needed), otherwise recommend the free DB-IP download.
        $geo_detector_ok = class_exists( 'GreenOrbStatistics_Geo_Detector' );
        $dbip_installed  = $geo_detector_ok && null !== GreenOrbStatistics_Geo_Detector::dbip_db_last_updated();
        $cf_detected     = $geo_detector_ok && GreenOrbStatistics_Geo_Detector::is_cloudflare_available();
        $cur_geo_source  = (string) get_option( 'greenorb_statistics_geo_source', 'auto' );
        if ( $dbip_installed ) {
            $geo_default = 'dbip';
        } elseif ( $cf_detected || 'cloudflare' === $cur_geo_source ) {
            $geo_default = 'cloudflare';
        } else {
            $geo_default = 'dbip';
        }

        // Data-centre check, on the geography step. Ticked by default when it has
        // never been configured, like the geography download above it.
        $dc_available = GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_DataCentre_Module' );
        $dc_enabled   = $dc_available ? get_option( GreenOrbStatistics_DataCentre_Module::OPT_ENABLED, null ) : null;

        // Surface a failed DB-IP download (from the previous step) on the last step.
        $geo_error = '';
        $dc_error  = '';
        if ( 'done' === $key ) {
            $geo_error = (string) get_transient( 'greenorb_statistics_onboarding_geo_error' );
            if ( '' !== $geo_error ) {
                delete_transient( 'greenorb_statistics_onboarding_geo_error' );
            }
            $dc_error = (string) get_transient( 'greenorb_statistics_onboarding_dc_error' );
            if ( '' !== $dc_error ) {
                delete_transient( 'greenorb_statistics_onboarding_dc_error' );
            }
        }

        GreenOrbStatistics_View::render( 'onboarding/wizard', array(
            'steps'       => self::steps(),
            'step_key'    => $key,
            'index'       => $index,
            'total'       => $total,
            'is_last'     => ( $index === $total ),
            'step_action' => self::STEP_ACTION,
            'step_nonce'  => self::STEP_ACTION,
            'form_action' => admin_url( 'admin-post.php' ),
            'back_url'    => $index > 1 ? self::step_url( $index - 1 ) : '',
            'skip_url'    => self::finish_url(),
            'wc_active'   => GreenOrbStatistics_Module_Loader::woo_analytics_available(),

            // Step 2 — privacy (pre-filled from the live options).
            // Consent keys are only meaningful when a consent plugin is present;
            // the step stays silent otherwise rather than pushing a dependency
            // most sites don't need.
            'consent_plugins'        => class_exists( 'GreenOrbStatistics_Conflict_Detector' )
                ? GreenOrbStatistics_Conflict_Detector::active_consent_plugins() : array(),
            'consent_bridge_missing' => class_exists( 'GreenOrbStatistics_Conflict_Detector' )
                && GreenOrbStatistics_Conflict_Detector::consent_bridge_missing(),
            'priv_exclude_staff' => ! empty( $excluded_roles ),
            'priv_retention'     => (int) get_option( 'greenorb_statistics_retention_days', 365 ),
            'priv_dnt'           => (bool) get_option( 'greenorb_statistics_respect_dnt', true ),
            'staff_list'         => self::staff_role_names_str(),
            'retention_choices'  => array(
                90   => __( '90 days', 'greenorb-statistics' ),
                180  => __( '6 months', 'greenorb-statistics' ),
                365  => __( '1 year (recommended)', 'greenorb-statistics' ),
                730  => __( '2 years', 'greenorb-statistics' ),
                1095 => __( '3 years', 'greenorb-statistics' ),
            ),

            // Step 3 — email reports. Default ON in the wizard when never
            // configured (null sentinel distinguishes "unset" from "opted out").
            'email_enabled'    => null === get_option( 'greenorb_statistics_email_enabled', null )
                ? true : (bool) get_option( 'greenorb_statistics_email_enabled' ),
            'email_frequency'  => (string) get_option( 'greenorb_statistics_email_frequency', 'weekly' ),
            'email_recipients' => trim( (string) get_option( 'greenorb_statistics_email_recipients', '' ) ) !== ''
                ? (string) get_option( 'greenorb_statistics_email_recipients' )
                : (string) get_option( 'admin_email' ),
            'spike_enabled'    => null === get_option( 'greenorb_statistics_spike_enabled', null )
                ? true : (bool) get_option( 'greenorb_statistics_spike_enabled' ),
            'spike_available'  => $spike_available,

            // Conditional step — affiliates.
            'aff_paths'             => $aff_prefill,
            'aff_detected'          => $aff_is_detected,
            'aff_detected_source'   => $aff_source,
            'prli_count'            => self::pretty_links_count(),
            'goals_available'       => $goals_available,
            'affiliate_goal_exists' => $goals_available ? self::affiliate_goal_exists() : false,

            // Step 4 — geography.
            'geo_dbip_installed'    => $dbip_installed,
            'geo_cf_detected'       => $cf_detected,
            'geo_default'           => $geo_default,
            'dc_available'          => $dc_available,
            'dc_checked'            => null === $dc_enabled ? true : (bool) $dc_enabled,
            'dc_db_installed'       => $dc_available && null !== GreenOrbStatistics_DataCentre_Module::db_age_days(),

            // Step 5 — done.
            'geo_error'             => $geo_error,
            'dc_error'              => $dc_error,
        ) );
    }

    /**
     * Roles whose logged-in users should be skipped when "exclude staff" is on:
     * every role that can edit posts (administrator, editor, author, contributor,
     * shop_manager…). Mirrors the natural "my team" definition.
     *
     * @return string[] role slugs
     */
    private static function staff_roles(): array {
        $roles = array();
        foreach ( wp_roles()->roles as $slug => $role ) {
            if ( ! empty( $role['capabilities']['edit_posts'] ) ) {
                $roles[] = (string) $slug;
            }
        }
        return $roles;
    }

    /** Human, comma-separated list of the staff role names, for the toggle's help text. */
    private static function staff_role_names_str(): string {
        $names = array();
        foreach ( wp_roles()->roles as $role ) {
            if ( ! empty( $role['capabilities']['edit_posts'] ) ) {
                $names[] = strtolower( translate_user_role( $role['name'] ) );
            }
        }
        return implode( ', ', $names );
    }

    /**
     * Detect a cloaked-affiliate link prefix from a known affiliate plugin so the
     * wizard can pre-fill it. Currently recognises ThirstyAffiliates (mirrors its
     * own get_thirstylink_link_prefix() resolution).
     *
     * @param string|null $source Set to the detected plugin's display name, by ref.
     * @return string Path prefix like "/recommends/", or '' if none detected.
     */
    private static function detect_affiliate_prefix( ?string &$source = null ): string {
        // ThirstyAffiliates stores its slug in ta_link_prefix ('custom' → ta_link_prefix_custom).
        if ( false !== get_option( 'ta_link_prefix' ) || defined( 'THIRSTY_VERSION' ) ) {
            $slug = get_option( 'ta_link_prefix', 'recommends' );
            if ( 'custom' === $slug ) {
                $slug = get_option( 'ta_link_prefix_custom', 'recommends' );
            }
            $slug   = ( is_string( $slug ) && '' !== $slug ) ? $slug : 'recommends';
            $source = 'ThirstyAffiliates';
            return '/' . strtolower( trim( $slug, '/' ) ) . '/';
        }
        return '';
    }

    /** True when an "event / affiliate" conversion goal already exists. */
    private static function affiliate_goal_exists(): bool {
        if ( ! class_exists( 'GreenOrbStatistics_Goals' ) ) {
            return false;
        }
        foreach ( GreenOrbStatistics_Goals::get_all() as $g ) {
            if ( 'event' === ( $g->goal_type ?? '' )
                && 'affiliate' === strtolower( (string) ( $g->match_value ?? '' ) ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalise a raw affiliate-paths textarea into the stored newline format.
     * Mirrors the Settings save handler (modules/popular-posts/module.php) so both
     * write the option in exactly the same shape.
     */
    private static function sanitize_affiliate_paths( string $raw ): string {
        $clean = array();
        foreach ( ( preg_split( '/[\r\n,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array() ) as $p ) {
            $p = trim( $p );
            if ( '' === $p ) {
                continue;
            }
            if ( preg_match( '#^https?://#i', $p ) ) {
                $p = (string) wp_parse_url( $p, PHP_URL_PATH );
            }
            $p = strtolower( $p );
            if ( '' === $p || '/' !== $p[0] ) {
                $p = '/' . $p;
            }
            if ( '/' !== substr( $p, -1 ) ) {
                $p .= '/';
            }
            if ( preg_match( '#^(/[a-z0-9._/-]+)+/$#', $p ) ) {
                $clean[] = $p;
            }
        }
        return implode( "\n", array_unique( $clean ) );
    }

    // ── URL helpers ───────────────────────────────────────────────────────────

    private static function step_url( int $index ): string {
        return admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&step=' . $index );
    }

    private static function finish_url(): string {
        return wp_nonce_url(
            admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&greenorb_ob_finish=1' ),
            self::FINISH_NONCE
        );
    }
}
