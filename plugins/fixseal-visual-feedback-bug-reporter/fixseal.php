<?php
/**
 * Plugin Name: FixSeal – Visual Feedback & Bug Reporter
 * Plugin URI:  https://fixseal.dmitru.com
 * Description: Visual user feedback and bug reporting for WordPress. Let clients draw on any page to report issues, track fix requests, monitor site health, and manage broken links — all from one dashboard.
 * Version:     1.0.0
 * Author:      Dmitru.com
 * Author URI:  https://dmitru.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: fixseal-visual-feedback-bug-reporter
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'FIXSEAL_VERSION',    '1.0.0' );
define( 'FIXSEAL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FIXSEAL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );


// ── Freemius SDK ───────────────────────────────────────────────────────────────
if ( ! function_exists( 'fixseal_fs' ) ) {
    function fixseal_fs() {
        global $fixseal_fs;

        if ( ! isset( $fixseal_fs ) ) {
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';

            $fixseal_fs = fs_dynamic_init( array(
                'id'                  => '25763',
                'slug'                => 'fixseal',
                'type'                => 'plugin',
                'public_key'          => 'pk_36cdc9c6dcfdadb2b2e32df8a419e',
                'is_premium'          => false,
                // If your plugin is a serviceware, set this option to false.
                'has_premium_version' => false,
                'has_addons'          => false,
                'has_paid_plans'      => false,
                'is_org_compliant'    => true,
                'menu'                => array(
                    'support' => false,
                ),
            ) );
        }

        return $fixseal_fs;
    }

    // Init Freemius.
    fixseal_fs();
    // Signal that SDK was initiated.
    do_action( 'fixseal_fs_loaded' );
}


// ── Includes ──────────────────────────────────────────────────────────────────
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-mailer.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-admin.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-api.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-setup.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-monitor.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-cron.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-tools.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/class-fixseal-deactivation.php';
require_once FIXSEAL_PLUGIN_DIR . 'includes/checks/check-404s.php';

// ── Activation ────────────────────────────────────────────────────────────────
register_activation_hook( __FILE__, function () {
    // Enable monitoring by default so the first cron run (60s after activation) works
    $opts = get_option( 'fixseal_settings', [] );
    if ( empty( $opts['monitoring_opt_in'] ) ) {
        $opts['monitoring_opt_in'] = '1';
        update_option( 'fixseal_settings', $opts );
    }
    // Always re-show the wizard on activation (covers re-installs)
    delete_option( 'fixseal_setup_completed' );
    delete_option( 'fixseal_wizard_done' );
    set_transient( 'fixseal_do_setup_redirect', true, 30 );
} );

register_activation_hook( __FILE__, function () {
    FixSeal_Check_404s::create_table();
    FixSeal_Cron::schedule();
} );

// ── Deactivation ──────────────────────────────────────────────────────────────
register_deactivation_hook( __FILE__, function () {
    FixSeal_Cron::unschedule();
} );

// ── Main Plugin Class ─────────────────────────────────────────────────────────
class FixSeal {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init',               [ $this, 'register_post_type' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend' ] );
        add_action( 'wp_footer',          [ $this, 'render_trigger_button' ] );
        add_action( 'template_redirect',  [ 'FixSeal_Check_404s', 'log_404' ] );
        add_action( 'template_redirect',  [ $this, 'apply_redirects' ], 1 );

        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'plugin_action_links' ] );

        // Form plugin submission timestamps for form health checks
        add_action( 'wpcf7_mail_sent', function () {
            $h = get_option( 'fixseal_form_health', [] );
            $h['cf7_last'] = time();
            update_option( 'fixseal_form_health', $h, false );
        } );
        add_action( 'wpforms_process_complete', function () {
            $h = get_option( 'fixseal_form_health', [] );
            $h['wpf_last'] = time();
            update_option( 'fixseal_form_health', $h, false );
        } );

        new FixSeal_Admin();
        new FixSeal_API();
        new FixSeal_Setup();
        new FixSeal_Tools();
        new FixSeal_Cron();
        new FixSeal_Deactivation();
    }

    /** Holds redirect debug info for the current request. */
    private $sd_redirect_debug = null;

    /**
     * Apply stored 301 redirects before WordPress renders a 404.
     * Priority 1 — fires before 404 logging.
     * For logged-in admins: shows a debug bar instead of redirecting.
     */
    public function apply_redirects() {
        if ( ! is_404() ) {
            return;
        }

        $request = wp_parse_url( add_query_arg( null, null ), PHP_URL_PATH );
        if ( ! $request ) {
            return;
        }

        $redirects = get_option( 'fixseal_redirects', [] );
        $matched   = null;

        foreach ( $redirects as $r ) {
            $from = $r['from'] ?? '';
            $to   = $r['to']   ?? '';
            if ( ! $from || ! $to ) {
                continue;
            }
            if ( rtrim( $from, '/' ) === rtrim( $request, '/' ) ) {
                $matched = [ 'from' => $from, 'to' => $to ];
                break;
            }
        }

        if ( current_user_can( 'manage_options' ) ) {
            $this->sd_redirect_debug = [
                'url'     => $request,
                'matched' => $matched,
            ];
            add_action( 'wp_footer', [ $this, 'render_redirect_debug_bar' ] );
            if ( $matched ) {
                remove_action( 'template_redirect', [ 'FixSeal_Check_404s', 'log_404' ] );
            }
            return;
        }

        if ( $matched ) {
            wp_safe_redirect( esc_url_raw( $matched['to'] ), 301 );
            exit;
        }
    }

    /**
     * Floating debug bar on 404 pages (admins only).
     */
    public function render_redirect_debug_bar() {
        $info    = $this->sd_redirect_debug;
        $matched = $info['matched'] ?? null;
        $raw_url = $info['url'] ?? '';
        $tools_url = admin_url( 'admin.php?page=fixseal-tools#sd-404-log' );

        if ( $matched ) {
            $dest_to = $matched['to'];
            echo '<div id="sd-redir-debug-bar" style="position:fixed;bottom:0;left:0;right:0;z-index:999999;background:#0f0f0f;color:#fff;font-family:system-ui,sans-serif;font-size:13px;padding:12px 20px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;box-shadow:0 -2px 12px rgba(0,0,0,.4)">';
            echo '<span style="background:#f59e0b;color:#000;font-size:10px;font-weight:800;padding:3px 8px;border-radius:4px;text-transform:uppercase;letter-spacing:.5px;white-space:nowrap">FixSeal Debug</span>';
            echo '<span style="flex:1;min-width:200px"><strong style="color:#fbbf24">&#8618; Redirect configured:</strong> <code style="background:rgba(255,255,255,.1);padding:2px 6px;border-radius:3px;font-size:12px">' . esc_html( $raw_url ) . '</code> &rarr; <a href="' . esc_url( $dest_to ) . '" style="color:#34d399;font-size:12px">' . esc_html( $dest_to ) . '</a></span>';
            echo '<span style="font-size:11px;color:rgba(255,255,255,.45)">Visitors are 301-redirected. You see this page as admin.</span>';
            echo '<a href="' . esc_url( $tools_url ) . '" style="color:#fff;font-size:12px;background:rgba(255,255,255,.12);padding:5px 12px;border-radius:5px;text-decoration:none;white-space:nowrap">Manage Redirects &rarr;</a>';
            echo '<button type="button" class="sd-redir-debug-close" style="background:transparent;border:none;color:rgba(255,255,255,.4);font-size:18px;cursor:pointer;line-height:1;padding:0">&times;</button>';
            echo '</div>';
        } else {
            echo '<div id="sd-redir-debug-bar" style="position:fixed;bottom:0;left:0;right:0;z-index:999999;background:#0f0f0f;color:#fff;font-family:system-ui,sans-serif;font-size:13px;padding:12px 20px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;box-shadow:0 -2px 12px rgba(0,0,0,.4)">';
            echo '<span style="background:#ef4444;color:#fff;font-size:10px;font-weight:800;padding:3px 8px;border-radius:4px;text-transform:uppercase;letter-spacing:.5px;white-space:nowrap">FixSeal Debug</span>';
            echo '<span style="flex:1;min-width:200px"><strong style="color:#f87171">404 &mdash; No redirect set:</strong> <code style="background:rgba(255,255,255,.1);padding:2px 6px;border-radius:3px;font-size:12px">' . esc_html( $raw_url ) . '</code></span>';
            echo '<span style="font-size:11px;color:rgba(255,255,255,.45)">Visitors see a 404 error. Set a redirect to fix it.</span>';
            echo '<a href="' . esc_url( $tools_url ) . '" style="color:#fff;font-size:12px;background:#ef4444;padding:5px 12px;border-radius:5px;text-decoration:none;white-space:nowrap">Set a Redirect &rarr;</a>';
            echo '<button type="button" class="sd-redir-debug-close" style="background:transparent;border:none;color:rgba(255,255,255,.4);font-size:18px;cursor:pointer;line-height:1;padding:0">&times;</button>';
            echo '</div>';
        }
    }

    public function register_post_type() {
        register_post_type( 'fixseal_lead', [
            'labels' => [
                'name'          => __( 'Fix Requests', 'fixseal-visual-feedback-bug-reporter' ),
                'singular_name' => __( 'Fix Request', 'fixseal-visual-feedback-bug-reporter' ),
            ],
            'public'          => false,
            'show_ui'         => true,
            'show_in_menu'    => false,
            'supports'        => [ 'title', 'editor', 'custom-fields' ],
            'capability_type' => 'post',
            'capabilities'    => [ 'create_posts' => 'do_not_allow' ],
            'map_meta_cap'    => true,
        ] );
    }

    public function enqueue_frontend() {
        $options = get_option( 'fixseal_settings', [] );

        // Hide button if explicitly disabled
        if ( ! empty( $options['hide_frontend_button'] ) && '1' === $options['hide_frontend_button'] ) {
            return;
        }

        // Access control
        $show_to = $options['show_to'] ?? 'everyone';
        if ( 'loggedin' === $show_to && ! is_user_logged_in() ) {
            return;
        }
        if ( 'roles' === $show_to ) {
            $allowed_roles = array_map( 'trim', explode( ',', $options['allowed_roles'] ?? '' ) );
            $user          = wp_get_current_user();
            if ( ! array_intersect( $allowed_roles, (array) $user->roles ) ) {
                return;
            }
        }

        wp_enqueue_style(
            'fixseal-overlay',
            FIXSEAL_PLUGIN_URL . 'assets/css/overlay.css',
            [],
            FIXSEAL_VERSION
        );

        wp_enqueue_script(
            'fixseal-overlay',
            FIXSEAL_PLUGIN_URL . 'assets/js/overlay.js',
            [],
            FIXSEAL_VERSION,
            true
        );

        $active_plugins = [];
        foreach ( get_option( 'active_plugins', [] ) as $plugin ) {
            $data             = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
            $active_plugins[] = $data['Name'] ?? $plugin;
        }

        $monitoring_enabled = ! empty( $options['monitoring_opt_in'] ) && '1' === $options['monitoring_opt_in'];

        // Pre-compute monitoring status so the popup renders instantly without an extra HTTP round-trip.
        $snapshot        = get_option( 'fixseal_last_snapshot', [] );
        $check_map_raw   = [];
        if ( ! empty( $snapshot['checks'] ) && is_array( $snapshot['checks'] ) ) {
            foreach ( $snapshot['checks'] as $c ) {
                $check_map_raw[ $c['check'] ] = $c['status'];
            }
        }
        $overall = $snapshot['overall_status'] ?? 'unknown';
        $status_labels = [ 'ok' => 'All systems healthy', 'warning' => 'Minor issue detected', 'critical' => 'Issue under review' ];
        $monitoring_status = $monitoring_enabled ? [
            'monitoring'   => true,
            'status'       => $overall,
            'status_label' => $status_labels[ $overall ] ?? 'Monitoring active',
            'last_checked' => $snapshot['timestamp'] ?? null,
            'checks'       => [
                'ssl'     => $check_map_raw['ssl']     ?? 'unknown',
                'forms'   => $check_map_raw['forms']   ?? 'unknown',
                'speed'   => $check_map_raw['speed']   ?? 'unknown',
                'updates' => $check_map_raw['updates'] ?? 'unknown',
            ],
        ] : [ 'monitoring' => false ];

        $frontend_data = [
            'pluginUrl'         => FIXSEAL_PLUGIN_URL,
            'nonce'             => wp_create_nonce( 'wp_rest' ),
            'apiUrl'            => rest_url( 'fixseal/v1/submit' ),
            'alertsUrl'         => rest_url( 'fixseal/v1/check-alerts' ),
            'dismissUrl'        => rest_url( 'fixseal/v1/dismiss-alert' ),
            'developerName'     => $options['developer_name']  ?? 'FixSeal',
            'buttonLabel'       => $options['button_label']    ?? 'FixSeal',
            'buttonColor'       => $options['button_color']    ?? '#0f0f0f',
            'buttonPosition'    => $options['button_position'] ?? 'bottom-right',
            'sealEmoji'         => $options['seal_emoji']      ?? '🦭',
            'showButtonEmoji'   => $options['show_button_emoji'] ?? '1',
            'showButtonLabel'   => $options['show_button_label'] ?? '1',
            'buttonGradient'    => $options['button_gradient'] ?? 'dark',
            'buttonSize'        => $options['button_size']     ?? 56,
            'wp_version'        => get_bloginfo( 'version' ),
            'active_theme'      => wp_get_theme()->get( 'Name' ),
            'active_plugins'    => $active_plugins,
            'php_version'       => PHP_VERSION,
            'monitoringEnabled' => $monitoring_enabled,
            'agencyName'        => $options['developer_name']  ?? 'FixSeal',
            'showFixSealBadge' => ! empty( $options['show_fixseal_badge'] ) && '1' === $options['show_fixseal_badge'],
            'badgeColor'        => $options['button_color']    ?? '#0f0f0f',
            'monitoringStatus'  => $monitoring_status,
            'statusEndpoint'    => rest_url( 'fixseal/v1/status' ),
            'isSiteAdmin'       => current_user_can( 'manage_options' ),
            'isAdmin'           => current_user_can( 'manage_options' ),
            'is404'             => is_404(),
        ];

        wp_localize_script(
            'fixseal-overlay',
            'fixsealData',
            apply_filters( 'fixseal_frontend_data', $frontend_data, $options )
        );
    }

    public function render_trigger_button() {
        $options = get_option( 'fixseal_settings', [] );

        if ( ! empty( $options['hide_frontend_button'] ) && '1' === $options['hide_frontend_button'] ) {
            return;
        }

        $show_to = $options['show_to'] ?? 'everyone';
        if ( 'loggedin' === $show_to && ! is_user_logged_in() ) {
            return;
        }

        echo '<div id="fixseal-root" aria-hidden="true"></div>' . "\n";
    }

    public function plugin_action_links( $links ) {
        $action_links = [
            '<a href="' . admin_url( 'admin.php?page=fixseal-settings' ) . '">Settings</a>',
            '<a href="' . admin_url( 'admin.php?page=fixseal' ) . '">Dashboard</a>',
        ];
        return array_merge( $action_links, $links );
    }
}

FixSeal::instance();
