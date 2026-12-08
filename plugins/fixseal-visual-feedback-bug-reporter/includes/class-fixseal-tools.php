<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * FixSeal Tools — One-Click Fixes, Cache Manager, Fix Report
 */
class FixSeal_Tools {

    public function __construct() {
        add_action( 'wp_ajax_fixseal_one_click_fix', [ $this, 'ajax_one_click_fix' ] );
        add_action( 'wp_ajax_fixseal_cache_purge',   [ $this, 'ajax_cache_purge' ] );
        add_action( 'wp_ajax_fixseal_fix_report',    [ $this, 'ajax_fix_report' ] );
    }

    // ─── One-Click Fixes ──────────────────────────────────────────────────────
    public function ajax_one_click_fix() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'fixseal_tools', 'nonce', false ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $fix = sanitize_key( wp_unslash( $_POST['fix_action'] ?? '' ) );
        switch ( $fix ) {
            case 'clear_elementor_css':
                $msg = $this->fix_clear_elementor_css();
                break;
            case 'flush_rewrite':
                $msg = $this->fix_flush_rewrite();
                break;
            case 'reset_gf_locks':
                $msg = $this->fix_reset_gf_locks();
                break;
            case 'clear_transients':
                $msg = $this->fix_clear_transients();
                break;
            default:
                $msg = null;
        }
        if ( ! $msg ) wp_send_json_error( 'Unknown fix.' );
        wp_send_json_success( [ 'message' => $msg ] );
    }

    private function fix_clear_elementor_css() {
        if ( ! defined( 'ELEMENTOR_VERSION' ) ) return 'Elementor is not active.';
        $css_dir = wp_upload_dir()['basedir'] . '/elementor/css';
        $count = 0;
        if ( is_dir( $css_dir ) ) {
            foreach ( glob( $css_dir . '/*.css' ) ?: [] as $file ) {
                if ( is_file( $file ) ) {
                    wp_delete_file( $file );
                    $count++;
                }
            }
        }
        delete_post_meta_by_key( '_elementor_css' );
        if ( class_exists( '\Elementor\Plugin' ) ) {
            \Elementor\Plugin::instance()->files_manager->clear_cache();
        }
        return "Done — {$count} CSS file(s) deleted. Pages will regenerate on next visit.";
    }

    private function fix_flush_rewrite() {
        flush_rewrite_rules( true );
        return 'Rewrite rules flushed. Permalink structure has been rebuilt.';
    }

    private function fix_reset_gf_locks() {
        if ( ! class_exists( 'GFAPI' ) ) return 'Gravity Forms is not active.';
        global $wpdb;
        $deleted = $wpdb->delete( $wpdb->prefix . 'gf_entry_meta', [ 'meta_key' => 'lock_timestamp' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        return 'Entry locks cleared' . ( $deleted !== false ? " ({$deleted} removed)." : '.' );
    }

    private function fix_clear_transients() {
        global $wpdb;
        $deleted = (int) $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_site_transient_%'"
        );
        return "Cleared {$deleted} transients. Plugin and theme caches have been reset.";
    }

    // ─── Cache Manager ────────────────────────────────────────────────────────
    public function ajax_cache_purge() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'fixseal_tools', 'nonce', false ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $plugin = sanitize_key( wp_unslash( $_POST['cache_plugin'] ?? '' ) );
        switch ( $plugin ) {
            case 'w3tc':
                if ( function_exists( 'w3tc_flush_all' ) ) {
                    w3tc_flush_all();
                    wp_send_json_success( [ 'message' => 'W3 Total Cache flushed.' ] );
                }
                wp_send_json_error( 'W3TC flush function not available.' );
                break;
            case 'wpsupercache':
                if ( function_exists( 'wp_cache_clear_cache' ) ) {
                    wp_cache_clear_cache();
                    wp_send_json_success( [ 'message' => 'WP Super Cache cleared.' ] );
                }
                wp_send_json_error( 'WP Super Cache function not available.' );
                break;
            case 'litespeed':
                do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                wp_send_json_success( [ 'message' => 'LiteSpeed Cache purge triggered.' ] );
                break;
            case 'wprocket':
                if ( function_exists( 'rocket_clean_domain' ) ) {
                    rocket_clean_domain();
                    wp_send_json_success( [ 'message' => 'WP Rocket cache cleared.' ] );
                }
                wp_send_json_error( 'WP Rocket function not available.' );
                break;
            case 'autoptimize':
                if ( class_exists( 'autoptimizeCache' ) ) {
                    autoptimizeCache::clearall();
                    wp_send_json_success( [ 'message' => 'Autoptimize cache cleared.' ] );
                }
                wp_send_json_error( 'Autoptimize function not available.' );
                break;
            default:
                wp_send_json_error( 'Unknown cache plugin.' );
        }
    }

    /**
     * Returns list of detected cache plugins for the Tools UI.
     */
    public static function detected_cache_plugins(): array {
        $plugins = [];
        if ( defined( 'W3TC_VERSION' ) || class_exists( 'W3_Plugin' ) ) {
            $plugins[] = [ 'id' => 'w3tc',        'name' => 'W3 Total Cache',   'color' => '#2563eb' ];
        }
        if ( function_exists( 'wp_cache_clear_cache' ) || defined( 'WPCACHEHOME' ) ) {
            $plugins[] = [ 'id' => 'wpsupercache', 'name' => 'WP Super Cache',  'color' => '#d97706' ];
        }
        if ( defined( 'LSCWP_V' ) || class_exists( '\LiteSpeed\Core' ) ) {
            $plugins[] = [ 'id' => 'litespeed',    'name' => 'LiteSpeed Cache', 'color' => '#16a34a' ];
        }
        if ( defined( 'WP_ROCKET_VERSION' ) ) {
            $plugins[] = [ 'id' => 'wprocket',     'name' => 'WP Rocket',       'color' => '#7c3aed' ];
        }
        if ( class_exists( 'autoptimizeCache' ) ) {
            $plugins[] = [ 'id' => 'autoptimize',  'name' => 'Autoptimize',     'color' => '#0891b2' ];
        }
        return $plugins;
    }

    // ─── Free Fix Report (Lead Capture) ───────────────────────────────────────
    public function ajax_fix_report() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'fixseal_fix_report', 'nonce', false ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $name  = mb_substr( sanitize_text_field( wp_unslash( $_POST['name']  ?? '' ) ), 0, 200 );
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $issue = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['issue'] ?? '' ) ), 0, 5000 );

        if ( ! $name || ! is_email( $email ) || ! $issue ) {
            wp_send_json_error( 'Please fill in all fields.' );
        }

        // Save as a lead post so it appears in Fix Requests
        $post_id = wp_insert_post( [
            'post_type'   => 'fixseal_lead',
            'post_title'  => 'Fix Report — ' . $name,
            'post_status' => 'publish',
            'post_content'=> wp_kses_post( $issue ),
        ] );
        if ( ! is_wp_error( $post_id ) ) {
            update_post_meta( $post_id, '_sd_submitter_name',  $name );
            update_post_meta( $post_id, '_sd_submitter_email', $email );
            update_post_meta( $post_id, '_sd_request_type',    'fix' );
            update_post_meta( $post_id, '_sd_urgency',         'medium' );
            update_post_meta( $post_id, '_sd_page_url',        get_site_url() );
        }

        $opts     = get_option( 'fixseal_settings', [] );
        $dev_name = $opts['developer_name'] ?? get_bloginfo( 'name' );
        $dev_mail = $opts['notification_email'] ?? get_option( 'admin_email' );
        $report   = $this->build_site_snapshot();
        $html     = $this->render_report_html( $name, $email, $issue, $report, $dev_name );
        $headers  = [ 'Content-Type: text/html; charset=UTF-8' ];

        wp_mail( $email, "Your Free Site Report from {$dev_name}", $html, $headers );
        wp_mail( $dev_mail, "[FixSeal] Fix report request from {$name} <{$email}>", $html, $headers );

        wp_send_json_success( [ 'message' => "Report sent to {$email}!" ] );
    }

    private function build_site_snapshot() {
        global $wp_version;
        $theme  = wp_get_theme();
        $counts = wp_get_update_data()['counts'];
        return [
            'site_url'       => get_site_url(),
            'wp_version'     => $wp_version,
            'php_version'    => phpversion(),
            'active_theme'   => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
            'plugin_updates' => (string) ( $counts['plugins'] ?? 0 ),
            'active_plugins' => (string) count( get_option( 'active_plugins', [] ) ),
            'elementor'      => defined( 'ELEMENTOR_VERSION' ) ? 'Yes (' . ELEMENTOR_VERSION . ')' : 'No',
            'woocommerce'    => class_exists( 'WooCommerce' ) ? 'Yes (' . WC_VERSION . ')' : 'No',
            'gravity_forms'  => class_exists( 'GFAPI' ) ? 'Yes' : 'No',
            'ssl'            => is_ssl() ? 'Active' : 'Not detected',
            'debug_mode'     => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'ON' : 'Off',
        ];
    }

    private function render_report_html( $name, $email, $issue, $snap, $dev_name ) {
        $date = wp_date( 'F j, Y' );
        $rows = '';
        $labels = [
            'site_url' => 'Site URL', 'wp_version' => 'WordPress', 'php_version' => 'PHP',
            'active_theme' => 'Theme', 'plugin_updates' => 'Plugin Updates Pending',
            'active_plugins' => 'Active Plugins', 'elementor' => 'Elementor',
            'woocommerce' => 'WooCommerce', 'gravity_forms' => 'Gravity Forms',
            'ssl' => 'SSL', 'debug_mode' => 'Debug Mode',
        ];
        foreach ( $labels as $key => $label ) {
            $val   = esc_html( $snap[ $key ] ?? '—' );
            $rows .= "<tr><td style='padding:6px 14px;font-weight:600;color:#374151;width:180px;border-bottom:1px solid #f3f4f6'>{$label}</td>"
                   . "<td style='padding:6px 14px;color:#111827;border-bottom:1px solid #f3f4f6'>{$val}</td></tr>";
        }
        $issue_safe = esc_html( $issue );
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
             . '<body style="margin:0;padding:0;background:#f9fafb;font-family:system-ui,sans-serif">'
             . '<div style="max-width:600px;margin:40px auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)">'
             .   '<div style="background:#0f0f0f;padding:28px 32px">'
             .     '<div style="color:#fff;font-size:22px;font-weight:800;letter-spacing:-1px">FixSeal</div>'
             .     '<div style="color:rgba(255,255,255,0.5);font-size:13px;margin-top:4px">Free Site Diagnosis Report &middot; ' . $date . '</div>'
             .   '</div>'
             .   '<div style="padding:28px 32px">'
             .     '<p style="margin:0 0 4px;font-size:16px;font-weight:700">Hi ' . esc_html( $name ) . ',</p>'
             .     '<p style="margin:0 0 24px;color:#6b7280;font-size:14px">Here is your free site diagnosis report from <strong>' . esc_html( $dev_name ) . '</strong>.</p>'
             .     '<h3 style="margin:0 0 10px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#9ca3af">Issue You Described</h3>'
             .     '<div style="background:#f9fafb;border-left:4px solid #0f0f0f;padding:12px 16px;border-radius:4px;font-size:14px;color:#374151;margin-bottom:24px">' . $issue_safe . '</div>'
             .     '<h3 style="margin:0 0 10px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#9ca3af">Technical Snapshot</h3>'
             .     '<table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:24px">' . $rows . '</table>'
             .     '<div style="background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;padding:16px 20px;margin-bottom:24px">'
             .       '<p style="margin:0 0 6px;font-weight:700;font-size:14px">What Happens Next</p>'
             .       '<p style="margin:0;color:#374151;font-size:13px">' . esc_html( $dev_name ) . ' will review this report and follow up with specific recommendations.</p>'
             .     '</div>'
             .     '<p style="font-size:11px;color:#9ca3af;margin:0">Report sent to ' . esc_html( $email ) . '. Prepared by ' . esc_html( $dev_name ) . ' via FixSeal.</p>'
             .   '</div>'
             . '</div>'
             . '</body></html>';
    }
}
