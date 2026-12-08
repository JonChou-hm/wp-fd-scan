<?php
/**
 * Review request and contextual Premium messages for the Free dashboard.
 *
 * Shown only on Site Health Monitor's own screens, never elsewhere in admin,
 * and always dismissible per user.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Secherit_SitePilot_Growth {
    const REVIEW_URL = 'https://wordpress.org/support/plugin/secherit-site-health-monitor/reviews/#new-post';
    const REVIEW_META = 'sitepilot_review_state';
    const UPSELL_META = 'sitepilot_upsell_dismissed';
    const SNOOZE = 30 * DAY_IN_SECONDS;
    const TRIAL_META = 'sitepilot_trial_bar_until';
    const NOTICE_META = 'sitepilot_trial_notice_done';

    public static function init() {
        add_action( 'sitepilot_dashboard_notices', array( __CLASS__, 'render' ) );
        add_action( 'admin_post_sitepilot_growth_dismiss', array( __CLASS__, 'dismiss' ) );
        add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
        add_action( 'admin_notices', array( __CLASS__, 'global_notice' ) );
    }

    /** Called after every completed scan that saved its results. */
    public static function record_scan() {
        update_option( 'sitepilot_scan_count', (int) get_option( 'sitepilot_scan_count', 0 ) + 1, false );
        if ( false === get_option( 'sitepilot_first_scan_at', false ) ) {
            add_option( 'sitepilot_first_scan_at', time(), '', false );
        }
    }

    public static function row_meta( $links, $file ) {
        if ( defined( 'SITEPILOT_FILE' ) && plugin_basename( SITEPILOT_FILE ) === $file ) {
            $links[] = '<a href="' . esc_url( self::REVIEW_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Rate us', 'secherit-site-health-monitor' ) . '</a>';
        }
        return $links;
    }

    private static function review_due() {
        $state = (array) get_user_meta( get_current_user_id(), self::REVIEW_META, true );
        if ( ! empty( $state['done'] ) || (int) ( $state['until'] ?? 0 ) > time() ) { return false; }
        $first = (int) get_option( 'sitepilot_first_scan_at', 0 );
        return (int) get_option( 'sitepilot_scan_count', 0 ) >= 2 && $first && time() - $first >= 3 * DAY_IN_SECONDS
            && ! get_option( 'sitepilot_scan_error' ) && ! get_option( 'sitepilot_history_error' );
    }

    private static function upgrade_url( $campaign ) {
        return add_query_arg( array( 'utm_source' => 'plugin', 'utm_medium' => 'free', 'utm_campaign' => $campaign ), Secherit_SitePilot::UPGRADE_URL );
    }

    /** The single most relevant Premium message for the latest scan, or null. */
    private static function upsell( Secherit_SitePilot $sp ) {
        $last = (array) get_option( 'sitepilot_last_scan', array() );
        if ( empty( $last['at'] ) ) { return null; }
        $results = (array) ( $last['results'] ?? array() );
        $dismissed = (array) get_user_meta( get_current_user_id(), self::UPSELL_META, true );
        $candidates = array();
        if ( ! empty( $results['broken'] ) ) {
            $candidates['broken-links'] = __( 'Broken links were found. Premium checks your pages on a schedule and emails you as soon as a link breaks.', 'secherit-site-health-monitor' );
        }
        $pages_ok = true;
        foreach ( $sp->current_checks( 50, 'page' ) as $row ) {
            if ( 'pass' !== $row->status ) { $pages_ok = false; break; }
        }
        // Only suggest form monitoring when the pages themselves loaded; otherwise the form result says nothing.
        foreach ( $pages_ok ? $sp->current_checks( 50, 'form' ) : array() as $row ) {
            if ( 'warning' === $row->status ) {
                $candidates['forms'] = __( 'A form could not be verified. Premium watches specific forms and buttons and alerts you when they disappear.', 'secherit-site-health-monitor' );
                break;
            }
        }
        if ( count( (array) $sp->get_settings()['watch_urls'] ) >= $sp->page_limit() ) {
            $candidates['page-limit'] = __( 'You are monitoring the 5 pages included in Free. Premium monitors up to 20 pages.', 'secherit-site-health-monitor' );
        }
        foreach ( $sp->current_checks( 50, 'health' ) as $row ) {
            $details = (array) json_decode( $row->details ?? '', true );
            if ( 'plugin_updates' === ( $details['check'] ?? '' ) && 'warning' === $row->status ) {
                $candidates['updates'] = __( 'Plugin updates are waiting. Premium can back up plugin files before updates and check your pages afterwards.', 'secherit-site-health-monitor' );
                break;
            }
        }
        foreach ( $candidates as $key => $message ) {
            if ( (int) ( $dismissed[ $key ] ?? 0 ) <= time() ) { return array( $key, $message ); }
        }
        return null;
    }

    private static function dismiss_url( $kind, $value ) {
        return wp_nonce_url( add_query_arg( array( 'action' => 'sitepilot_growth_dismiss', 'kind' => $kind, 'value' => $value ), admin_url( 'admin-post.php' ) ), 'sitepilot_growth_dismiss' );
    }

    public static function render( $tab ) {
        $sp = Secherit_SitePilot::instance();
        if ( ! current_user_can( 'manage_options' ) || $sp->has_pro_addon() ) { return; }
        if ( self::review_due() ) {
            ?>
            <div class="sp-growth sp-growth--review" role="region" aria-label="<?php esc_attr_e( 'Review request', 'secherit-site-health-monitor' ); ?>">
                <p><strong><?php esc_html_e( 'Is Site Health Monitor helping you?', 'secherit-site-health-monitor' ); ?></strong> <?php esc_html_e( 'A short review on WordPress.org helps other site owners find it.', 'secherit-site-health-monitor' ); ?></p>
                <div class="sp-growth__actions">
                    <a class="sp-btn sp-btn--primary" href="<?php echo esc_url( self::dismiss_url( 'review', 'done-go' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'secherit-site-health-monitor' ); ?></a>
                    <a class="sp-growth__link" href="<?php echo esc_url( self::dismiss_url( 'review', 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'secherit-site-health-monitor' ); ?></a>
                    <a class="sp-growth__link" href="<?php echo esc_url( self::dismiss_url( 'review', 'done' ) ); ?>"><?php esc_html_e( 'I already did', 'secherit-site-health-monitor' ); ?></a>
                </div>
            </div>
            <?php
            return; // One message at a time.
        }
        self::trial_bar( $sp );
    }

    /** Slim trial bar shown at the top of the plugin's own screens. Hidden for 30 days when closed. */
    private static function trial_bar( Secherit_SitePilot $sp ) {
        if ( (int) get_user_meta( get_current_user_id(), self::TRIAL_META, true ) > time() ) { return; }
        $upsell = self::upsell( $sp );
        $text = $upsell ? $upsell[1] : __( 'Automatic checks, email alerts and one-click fixes.', 'secherit-site-health-monitor' );
        $campaign = $upsell ? $upsell[0] : 'trial-bar';
        ?>
        <div class="sp-growth sp-trialbar" role="region" aria-label="<?php esc_attr_e( 'Premium trial', 'secherit-site-health-monitor' ); ?>">
            <div class="sp-trialbar__text">
                <p class="sp-trialbar__title"><span class="sp-tier sp-tier--pro"><?php esc_html_e( 'Premium', 'secherit-site-health-monitor' ); ?></span> <strong><?php esc_html_e( 'Try Premium free for 14 days', 'secherit-site-health-monitor' ); ?></strong></p>
                <p class="sp-trialbar__sub"><?php echo esc_html( $text ); ?> <?php esc_html_e( 'Cancel anytime.', 'secherit-site-health-monitor' ); ?></p>
            </div>
            <div class="sp-growth__actions">
                <a class="sp-btn sp-btn--primary" href="<?php echo esc_url( self::upgrade_url( $campaign ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start free trial', 'secherit-site-health-monitor' ); ?></a>
                <a class="sp-trialbar__close" href="<?php echo esc_url( self::dismiss_url( 'trialbar', 'hide' ) ); ?>" aria-label="<?php esc_attr_e( 'Hide for 30 days', 'secherit-site-health-monitor' ); ?>" title="<?php esc_attr_e( 'Hide for 30 days', 'secherit-site-health-monitor' ); ?>">&times;</a>
            </div>
        </div>
        <?php
    }

    /** One-time, dismissible notice elsewhere in admin, 3 days after the first scan. */
    public static function global_notice() {
        if ( ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::NOTICE_META, true ) ) { return; }
        $sp = Secherit_SitePilot::instance();
        if ( $sp->has_pro_addon() ) { return; }
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
        if ( 0 === strpos( $page, 'sitepilot' ) ) { return; } // The plugin's own screens have the trial bar.
        $first = (int) get_option( 'sitepilot_first_scan_at', 0 );
        if ( ! $first || time() - $first < 3 * DAY_IN_SECONDS ) { return; }
        ?>
        <div class="notice notice-info">
            <p><strong><?php esc_html_e( 'Site Health Monitor:', 'secherit-site-health-monitor' ); ?></strong> <?php esc_html_e( 'Try Premium free for 14 days. Automatic checks and email alerts when something breaks. Cancel anytime.', 'secherit-site-health-monitor' ); ?>
            <a class="button button-primary" style="margin-left:8px" href="<?php echo esc_url( self::upgrade_url( 'admin-notice' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start free trial', 'secherit-site-health-monitor' ); ?></a>
            <a style="margin-left:8px" href="<?php echo esc_url( self::dismiss_url( 'notice', 'done' ) ); ?>"><?php esc_html_e( 'Dismiss', 'secherit-site-health-monitor' ); ?></a></p>
        </div>
        <?php
    }

    public static function dismiss() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'sitepilot_growth_dismiss' );
        $kind = sanitize_key( wp_unslash( $_GET['kind'] ?? '' ) );
        $value = sanitize_key( wp_unslash( $_GET['value'] ?? '' ) );
        $user = get_current_user_id();
        if ( 'review' === $kind ) {
            $state = in_array( $value, array( 'done', 'done-go' ), true ) ? array( 'done' => 1 ) : array( 'until' => time() + self::SNOOZE );
            update_user_meta( $user, self::REVIEW_META, $state );
            if ( 'done-go' === $value ) { wp_redirect( self::REVIEW_URL ); exit; } // phpcs:ignore WordPress.Security.SafeRedirect -- Fixed WordPress.org URL.
        } elseif ( 'trialbar' === $kind ) {
            update_user_meta( $user, self::TRIAL_META, time() + self::SNOOZE );
        } elseif ( 'notice' === $kind ) {
            update_user_meta( $user, self::NOTICE_META, 1 );
        } elseif ( 'upsell' === $kind && in_array( $value, array( 'broken-links', 'forms', 'page-limit', 'updates' ), true ) ) {
            $dismissed = (array) get_user_meta( $user, self::UPSELL_META, true );
            $dismissed[ $value ] = time() + self::SNOOZE;
            update_user_meta( $user, self::UPSELL_META, $dismissed );
        }
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=sitepilot' ) );
        exit;
    }
}
