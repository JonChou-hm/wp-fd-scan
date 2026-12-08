<?php
/**
 * First automatic check after activation, and a dismissible reminder to run
 * checks after plugins, themes or WordPress were updated.
 *
 * Both only request public pages on this site. Nothing is sent to Secherit.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Secherit_SitePilot_Onboarding {
    const FIRST_EVENT = 'sitepilot_first_scan_event';
    const PENDING = 'sitepilot_update_check_pending';
    const PENDING_TTL = 2 * DAY_IN_SECONDS;

    public static function init() {
        add_action( self::FIRST_EVENT, array( __CLASS__, 'run_first_scan' ) );
        add_action( 'upgrader_process_complete', array( __CLASS__, 'record_update' ), 10, 2 );
        add_action( 'admin_notices', array( __CLASS__, 'update_notice' ) );
        add_action( 'admin_post_sitepilot_update_check', array( __CLASS__, 'handle_notice' ) );
        add_action( 'wp_dashboard_setup', array( __CLASS__, 'add_widget' ) );
    }

    public static function add_widget() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        wp_add_dashboard_widget( 'sitepilot_dashboard_widget', __( 'Site Health Monitor', 'secherit-site-health-monitor' ), array( __CLASS__, 'render_widget' ) );
    }

    public static function render_widget() {
        $sp = Secherit_SitePilot::instance();
        $last = (array) get_option( 'sitepilot_last_scan', array() );
        $run = wp_nonce_url( add_query_arg( array( 'action' => 'sitepilot_update_check', 'do' => 'run' ), admin_url( 'admin-post.php' ) ), 'sitepilot_update_check' );
        $open = admin_url( 'admin.php?page=sitepilot' );
        echo '<div class="sitepilot-widget">';
        if ( empty( $last['at'] ) ) {
            echo '<p>' . esc_html__( 'No checks yet. Find broken links, failing pages and missing forms on your important pages in under a minute.', 'secherit-site-health-monitor' ) . '</p>';
        } else {
            $stats = $sp->current_stats();
            $issues = (int) $stats['issues'] + (int) $stats['warnings'];
            /* translators: %s: time since the last check, for example "3 days". */
            $ago = sprintf( __( '%s ago', 'secherit-site-health-monitor' ), human_time_diff( (int) $last['at'] ) );
            echo '<p style="display:flex;gap:24px;margin:4px 0 12px">';
            echo '<span><strong style="display:block;font-size:22px">' . esc_html( null === $stats['score'] ? '–' : $stats['score'] . '%' ) . '</strong>' . esc_html__( 'Health score', 'secherit-site-health-monitor' ) . '</span>';
            echo '<span><strong style="display:block;font-size:22px">' . esc_html( number_format_i18n( $issues ) ) . '</strong>' . esc_html( _n( 'Issue to review', 'Issues to review', $issues, 'secherit-site-health-monitor' ) ) . '</span>';
            echo '<span><strong style="display:block;font-size:22px">' . esc_html( $ago ) . '</strong>' . esc_html__( 'Last check', 'secherit-site-health-monitor' ) . '</span>';
            echo '</p>';
            if ( time() - (int) $last['at'] > 7 * DAY_IN_SECONDS ) {
                echo '<p>' . esc_html__( 'Your last check is more than a week old. Run checks again to make sure nothing has broken.', 'secherit-site-health-monitor' ) . '</p>';
            }
        }
        echo '<p><a class="button button-primary" href="' . esc_url( $run ) . '">' . esc_html__( 'Run checks', 'secherit-site-health-monitor' ) . '</a> ';
        echo '<a class="button" href="' . esc_url( $open ) . '">' . esc_html__( 'Open dashboard', 'secherit-site-health-monitor' ) . '</a></p>';
        echo '</div>';
    }

    /** Activation: queue one background check of the suggested pages. */
    public static function activate() {
        Secherit_SitePilot::activate();
        $last = (array) get_option( 'sitepilot_last_scan', array() );
        if ( empty( $last['at'] ) && ! wp_next_scheduled( self::FIRST_EVENT ) ) {
            wp_schedule_single_event( time() + 30, self::FIRST_EVENT );
        }
    }

    public static function deactivate() {
        Secherit_SitePilot::deactivate();
        wp_unschedule_hook( self::FIRST_EVENT );
        delete_option( self::PENDING );
    }

    public static function run_first_scan() {
        $last = (array) get_option( 'sitepilot_last_scan', array() );
        if ( ! empty( $last['at'] ) ) { return; } // The user already ran checks.
        $sp = Secherit_SitePilot::instance();
        $watch = $sp->suggested_watch();
        if ( $watch ) { $sp->run_background_scan( $watch ); }
    }

    /** Remembers that something was updated so the next admin page can suggest a check. */
    public static function record_update( $upgrader, $extra ) {
        if ( ! is_array( $extra ) || 'update' !== ( $extra['action'] ?? '' ) ) { return; }
        $type = (string) ( $extra['type'] ?? '' );
        if ( ! in_array( $type, array( 'plugin', 'theme', 'core' ), true ) ) { return; }
        $count = 1;
        if ( 'plugin' === $type ) {
            $items = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
            // Updating only this plugin is not a reason to check the site.
            $items = array_diff( $items, array( plugin_basename( SITEPILOT_FILE ) ) );
            if ( ! $items ) { return; }
            $count = count( $items );
        } elseif ( 'theme' === $type ) {
            $count = max( 1, count( (array) ( $extra['themes'] ?? array( 1 ) ) ) );
        }
        $pending = (array) get_option( self::PENDING, array() );
        if ( empty( $pending['at'] ) || time() - (int) $pending['at'] > self::PENDING_TTL ) {
            $pending = array( 'plugin' => 0, 'theme' => 0, 'core' => 0 );
        }
        $pending[ $type ] = (int) ( $pending[ $type ] ?? 0 ) + $count;
        $pending['at'] = time();
        update_option( self::PENDING, $pending, false );
    }

    private static function pending() {
        $pending = (array) get_option( self::PENDING, array() );
        if ( empty( $pending['at'] ) ) { return null; }
        if ( time() - (int) $pending['at'] > self::PENDING_TTL ) {
            delete_option( self::PENDING );
            return null;
        }
        return $pending;
    }

    private static function describe( array $pending ) {
        $parts = array();
        if ( ! empty( $pending['plugin'] ) ) {
            /* translators: %d: number of plugins. */
            $parts[] = sprintf( _n( '%d plugin', '%d plugins', (int) $pending['plugin'], 'secherit-site-health-monitor' ), (int) $pending['plugin'] );
        }
        if ( ! empty( $pending['theme'] ) ) {
            $parts[] = _n( 'a theme', 'themes', (int) $pending['theme'], 'secherit-site-health-monitor' );
        }
        if ( ! empty( $pending['core'] ) ) {
            $parts[] = __( 'WordPress', 'secherit-site-health-monitor' );
        }
        return implode( ' ' . __( 'and', 'secherit-site-health-monitor' ) . ' ', $parts );
    }

    public static function update_notice() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $sp = Secherit_SitePilot::instance();
        if ( $sp->has_pro_addon() ) { return; } // Premium runs its own after-update checks.
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $screens = array( 'dashboard', 'plugins', 'update-core', 'themes', 'toplevel_page_sitepilot' );
        if ( ! $screen || ! in_array( $screen->id, $screens, true ) ) { return; }
        $pending = self::pending();
        if ( ! $pending ) { return; }
        $what = self::describe( $pending );
        if ( '' === $what ) { return; }
        $base = array( 'action' => 'sitepilot_update_check' );
        $run = wp_nonce_url( add_query_arg( $base + array( 'do' => 'run' ), admin_url( 'admin-post.php' ) ), 'sitepilot_update_check' );
        $hide = wp_nonce_url( add_query_arg( $base + array( 'do' => 'dismiss' ), admin_url( 'admin-post.php' ) ), 'sitepilot_update_check' );
        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php esc_html_e( 'Site Health Monitor:', 'secherit-site-health-monitor' ); ?></strong>
                <?php
                echo esc_html( sprintf(
                    /* translators: %s: what was updated, for example "2 plugins and WordPress". */
                    __( 'You just updated %s. Check that your important pages, links and forms still work?', 'secherit-site-health-monitor' ),
                    $what
                ) );
                ?>
                <a class="button button-primary" style="margin-left:8px" href="<?php echo esc_url( $run ); ?>"><?php esc_html_e( 'Run checks', 'secherit-site-health-monitor' ); ?></a>
                <a style="margin-left:8px" href="<?php echo esc_url( $hide ); ?>"><?php esc_html_e( 'Dismiss', 'secherit-site-health-monitor' ); ?></a>
            </p>
        </div>
        <?php
    }

    public static function handle_notice() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not permitted.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'sitepilot_update_check' );
        delete_option( self::PENDING );
        $do = sanitize_key( wp_unslash( $_GET['do'] ?? '' ) );
        if ( 'run' === $do ) {
            $sp = Secherit_SitePilot::instance();
            $last = (array) get_option( 'sitepilot_last_scan', array() );
            $result = $sp->run_background_scan( empty( $last['at'] ) ? $sp->suggested_watch() : null );
            $notice = is_wp_error( $result ) ? 'update_check_failed' : 'update_check_done';
            wp_safe_redirect( add_query_arg( array( 'page' => 'sitepilot', 'notice' => $notice ), admin_url( 'admin.php' ) ) );
            exit;
        }
        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }
}
