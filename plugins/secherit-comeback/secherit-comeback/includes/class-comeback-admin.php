<?php
/**
 * Admin screens: WooCommerce > Comeback, the send screen, settings and the
 * dashboard widget.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Comeback_Admin {
    const SLUG = 'secherit-comeback';
    const CAP = 'manage_woocommerce';

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'admin_post_comeback_send', array( __CLASS__, 'handle_send' ) );
        add_action( 'admin_post_comeback_settings', array( __CLASS__, 'handle_settings' ) );
        add_action( 'admin_post_comeback_rebuild', array( __CLASS__, 'handle_rebuild' ) );
        add_action( 'admin_post_comeback_export', array( __CLASS__, 'handle_export' ) );
        add_action( 'admin_post_comeback_resubscribe', array( __CLASS__, 'handle_resubscribe' ) );
        add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
        add_action( 'wp_ajax_comeback_progress', array( __CLASS__, 'ajax_progress' ) );
        add_action( 'admin_post_comeback_test', array( __CLASS__, 'handle_test' ) );
        add_action( 'admin_post_comeback_welcome_done', array( __CLASS__, 'handle_welcome_done' ) );
        add_action( 'admin_notices', array( __CLASS__, 'activation_notice' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( COMEBACK_FILE ), array( __CLASS__, 'action_links' ) );
    }

    public static function url( $args = array() ) {
        return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
    }

    public static function action_links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open Comeback', 'secherit-comeback' ) . '</a>' );
        return $links;
    }

    public static function menu() {
        add_submenu_page( 'woocommerce', __( 'Comeback', 'secherit-comeback' ), __( 'Comeback', 'secherit-comeback' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
    }

    public static function assets( $hook ) {
        $is_page = false !== strpos( (string) $hook, self::SLUG );
        if ( ! $is_page && 'index.php' !== $hook ) { return; }
        wp_enqueue_style( 'secherit-comeback', COMEBACK_URL . 'assets/admin.css', array(), COMEBACK_VERSION . '.' . (int) filemtime( COMEBACK_DIR . 'assets/admin.css' ) );
        if ( $is_page ) {
            wp_enqueue_script( 'secherit-comeback', COMEBACK_URL . 'assets/admin.js', array(), COMEBACK_VERSION . '.' . (int) filemtime( COMEBACK_DIR . 'assets/admin.js' ), true );
            wp_localize_script( 'secherit-comeback', 'ComebackAdmin', array(
                'ajax' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'comeback_progress' ),
                'sending' => __( 'Sending…', 'secherit-comeback' ),
                /* translators: 1: orders read, 2: total orders. */
                'reading' => __( 'Read %1$s of %2$s orders', 'secherit-comeback' ),
            ) );
        }
    }

    public static function money( $amount ) {
        return wp_strip_all_tags( wc_price( (float) $amount, array( 'decimals' => 0 ) ) );
    }

    /** Removes a doubled full stop when a sentence ends with an amount such as "100 kr.". */
    public static function sentence( $text ) {
        return preg_replace( '/\.\.$/', '.', (string) $text );
    }

    public static function date( $mysql ) {
        return $mysql ? date_i18n( get_option( 'date_format' ), strtotime( $mysql . ' UTC' ) ) : '–';
    }

    public static function segment_label( $segment ) {
        $labels = array(
            'at_risk' => __( 'At risk', 'secherit-comeback' ),
            'lost' => __( 'Lost', 'secherit-comeback' ),
            'active' => __( 'Loyal', 'secherit-comeback' ),
            'one_time' => __( 'New', 'secherit-comeback' ),
            'one_time_lapsed' => __( 'One-time', 'secherit-comeback' ),
        );
        return $labels[ $segment ] ?? $segment;
    }

    public static function render() {
        if ( ! current_user_can( self::CAP ) ) { wp_die( esc_html__( 'You do not have permission to view this page.', 'secherit-comeback' ) ); }
        $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'overview' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $tabs = array(
            'overview' => __( 'Overview', 'secherit-comeback' ),
            'at-risk' => __( 'At risk', 'secherit-comeback' ),
            'customers' => __( 'Customers', 'secherit-comeback' ),
            'settings' => __( 'Email & settings', 'secherit-comeback' ),
        );
        $tabs = apply_filters( 'comeback_admin_tabs', $tabs );
        // Preview of Premium (pictures and sample numbers only). Hidden when Comeback Premium is installed.
        if ( ! isset( $tabs['automations'] ) ) { $tabs['premium'] = __( 'Premium preview', 'secherit-comeback' ); }
        if ( ! isset( $tabs[ $tab ] ) && 'send' !== $tab ) { $tab = 'overview'; }
        if ( ! get_option( 'comeback_welcome_done' ) && 'overview' === $tab ) { $tab = 'welcome'; }
        $state = (array) get_option( 'comeback_index_state', array() );
        $s = Comeback_Store::settings();
        require COMEBACK_DIR . 'includes/views/page.php';
    }

    private static function check() {
        if ( ! current_user_can( self::CAP ) ) { wp_die( esc_html__( 'You do not have permission to do this.', 'secherit-comeback' ), '', array( 'response' => 403 ) ); }
    }

    private static function back( $args ) {
        wp_safe_redirect( self::url( $args ) );
        exit;
    }

    public static function handle_send() {
        self::check();
        check_admin_referer( 'comeback_send' );
        $row = Comeback_Store::get_customer_by_id( absint( $_POST['customer'] ?? 0 ) );
        $result = Comeback_Mailer::send( $row );
        if ( is_wp_error( $result ) ) {
            self::back( array( 'tab' => 'send', 'customer' => $row ? (int) $row->id : 0, 'error' => rawurlencode( $result->get_error_message() ) ) );
        }
        self::back( array( 'tab' => sanitize_key( wp_unslash( $_POST['return'] ?? 'at-risk' ) ), 'notice' => 'sent' ) );
    }

    public static function handle_rebuild() {
        self::check();
        check_admin_referer( 'comeback_rebuild' );
        Comeback_Store::rebuild_now();
        Comeback_Store::flush_summary();
        self::back( array( 'notice' => 'rebuilt' ) );
    }

    public static function handle_resubscribe() {
        self::check();
        check_admin_referer( 'comeback_resubscribe' );
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->update( Comeback_Store::table(), array( 'unsubscribed' => 0 ), array( 'id' => absint( $_POST['customer'] ?? 0 ) ) );
        Comeback_Store::flush_summary();
        self::back( array( 'tab' => 'customers', 'notice' => 'resubscribed' ) );
    }

    public static function handle_settings() {
        self::check();
        check_admin_referer( 'comeback_settings' );
        $d = Comeback_Store::defaults();
        $in = wp_unslash( $_POST );
        $s = array(
            'risk_factor'    => min( 5, max( 1.1, (float) ( $in['risk_factor'] ?? $d['risk_factor'] ) ) ),
            'min_days'       => min( 365, max( 7, absint( $in['min_days'] ?? $d['min_days'] ) ) ),
            'lost_factor'    => min( 20, max( 2, (float) ( $in['lost_factor'] ?? $d['lost_factor'] ) ) ),
            'lost_days'      => min( 1095, max( 60, absint( $in['lost_days'] ?? $d['lost_days'] ) ) ),
            'vip_share'      => min( 50, max( 1, absint( $in['vip_share'] ?? $d['vip_share'] ) ) ),
            'subject'        => sanitize_text_field( $in['subject'] ?? $d['subject'] ),
            'heading'        => sanitize_text_field( $in['heading'] ?? $d['heading'] ),
            'body'           => sanitize_textarea_field( $in['body'] ?? $d['body'] ),
            'coupon_enabled' => empty( $in['coupon_enabled'] ) ? 0 : 1,
            'coupon_type'    => 'fixed' === ( $in['coupon_type'] ?? '' ) ? 'fixed' : 'percent',
            'coupon_amount'  => max( 0, (float) wc_format_decimal( $in['coupon_amount'] ?? $d['coupon_amount'] ) ),
            'coupon_days'    => min( 365, max( 1, absint( $in['coupon_days'] ?? $d['coupon_days'] ) ) ),
        );
        if ( 'percent' === $s['coupon_type'] ) { $s['coupon_amount'] = min( 100, $s['coupon_amount'] ); }
        foreach ( array( 'subject', 'heading', 'body' ) as $key ) { if ( '' === trim( $s[ $key ] ) ) { $s[ $key ] = $d[ $key ]; } }
        update_option( 'comeback_settings', $s, false );
        Comeback_Store::flush_summary();
        self::back( array( 'tab' => 'settings', 'notice' => 'saved' ) );
    }

    public static function handle_export() {
        self::check();
        check_admin_referer( 'comeback_export' );
        $segment = sanitize_key( wp_unslash( $_POST['segment'] ?? 'at_risk' ) );
        $rows = 'all' === $segment ? Comeback_Store::all( 100000 ) : Comeback_Store::in_segment( $segment, 100000 );
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=comeback-' . $segment . '-' . gmdate( 'Y-m-d' ) . '.csv' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'Name', 'Email', 'Segment', 'Orders', 'Total spent', 'First order', 'Last order', 'Usual days between orders', 'Days since last order', 'Last win-back email', 'Unsubscribed' ) );
        $s = Comeback_Store::settings();
        foreach ( $rows as $row ) {
            $gap = Comeback_Store::usual_gap( $row );
            $line = array( $row->name, $row->email, self::segment_label( Comeback_Store::segment( $row, $s ) ), (int) $row->orders_count, wc_format_decimal( $row->total_spent, 2 ), $row->first_order, $row->last_order, null === $gap ? '' : (int) round( $gap ), Comeback_Store::days_since( $row ), (string) $row->emailed_at, $row->unsubscribed ? 'yes' : 'no' );
            // Neutralise spreadsheet formulas.
            foreach ( $line as &$cell ) { if ( is_string( $cell ) && preg_match( '/^[=+\-@\t\r]/', $cell ) ) { $cell = "'" . $cell; } }
            unset( $cell );
            fputcsv( $out, $line );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    /** Total paid orders, for the progress bar. */
    public static function total_orders() {
        $result = wc_get_orders( array( 'status' => Comeback_Store::paid_statuses(), 'type' => 'shop_order', 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
        return is_object( $result ) ? (int) $result->total : 0;
    }

    /** Progress of reading orders. Also moves the work forward, so it never depends on WP-Cron. */
    public static function ajax_progress() {
        check_ajax_referer( 'comeback_progress' );
        if ( ! current_user_can( self::CAP ) ) { wp_send_json_error( null, 403 ); }
        $state = (array) get_option( 'comeback_index_state', array() );
        if ( 'running' === ( $state['status'] ?? '' ) ) {
            Comeback_Store::rebuild_batch( 8 );
            $state = (array) get_option( 'comeback_index_state', array() );
        }
        $done = 'running' !== ( $state['status'] ?? '' );
        $sum = $done ? Comeback_Store::summary( true ) : null;
        wp_send_json_success( array(
            'done' => $done,
            'read' => (int) ( $state['done'] ?? 0 ),
            'total' => self::total_orders(),
            'summary' => $sum ? array(
                'customers' => number_format_i18n( $sum['customers'] ),
                'repeat_rate' => $sum['repeat_rate'] . '%',
                'at_risk' => number_format_i18n( $sum['at_risk'] ),
                'at_risk_raw' => (int) $sum['at_risk'],
                'at_risk_value' => self::money( $sum['at_risk_value'] ),
            ) : null,
        ) );
    }

    /** Sends the email to the logged-in user, without creating a real coupon. */
    public static function handle_test() {
        self::check();
        check_admin_referer( 'comeback_test' );
        $row = Comeback_Store::get_customer_by_id( absint( $_POST['customer'] ?? 0 ) );
        $user = wp_get_current_user();
        $args = array( 'tab' => 'send', 'customer' => $row ? (int) $row->id : 0, 'return' => sanitize_key( wp_unslash( $_POST['return'] ?? 'at-risk' ) ) );
        if ( ! $row ) {
            $row = (object) array( 'id' => 0, 'email' => $user->user_email, 'name' => $user->display_name, 'email_count' => 0 );
            $args = array( 'tab' => 'settings' );
        }
        $result = Comeback_Mailer::send_test( $row, $user->user_email );
        if ( is_wp_error( $result ) ) { $args['error'] = rawurlencode( $result->get_error_message() ); }
        else { $args['notice'] = 'test'; }
        self::back( $args );
    }

    public static function handle_welcome_done() {
        self::check();
        check_admin_referer( 'comeback_welcome_done' );
        update_option( 'comeback_welcome_done', 1, false );
        $to = sanitize_key( wp_unslash( $_POST['to'] ?? 'overview' ) );
        $args = array( 'tab' => in_array( $to, array( 'overview', 'at-risk', 'send', 'settings' ), true ) ? $to : 'overview' );
        if ( 'send' === $to ) { $args['customer'] = absint( $_POST['customer'] ?? 0 ); $args['return'] = 'at-risk'; }
        self::back( $args );
    }

    /** One-time pointer on the Plugins screen right after activation. */
    public static function activation_notice() {
        if ( get_option( 'comeback_welcome_done' ) || ! current_user_can( self::CAP ) ) { return; }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'plugins' !== $screen->id ) { return; }
        echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Comeback is ready.', 'secherit-comeback' ) . '</strong> ' . esc_html__( 'See which customers are about to stop buying in under a minute.', 'secherit-comeback' ) . ' <a class="button button-primary" style="margin-left:8px" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Get started', 'secherit-comeback' ) . '</a></p></div>';
    }

    /** True when a known SMTP plugin is active. */
    public static function has_smtp_plugin() {
        foreach ( array( 'WPMailSMTP\Core', 'PostmanOptions', 'FluentMail\App\Models\Settings', 'EasyWPSMTP', 'SendLayer\Plugin' ) as $class ) {
            if ( class_exists( $class ) ) { return true; }
        }
        return defined( 'WPMS_ON' ) || function_exists( 'fluentSmtpInit' ) || class_exists( 'Post_SMTP' );
    }

    public static function dashboard_widget() {
        if ( ! current_user_can( self::CAP ) ) { return; }
        wp_add_dashboard_widget( 'comeback_dashboard_widget', __( 'Comeback: customers to win back', 'secherit-comeback' ), array( __CLASS__, 'render_widget' ) );
    }

    public static function render_widget() {
        $sum = Comeback_Store::summary();
        require COMEBACK_DIR . 'includes/views/widget.php';
    }
}
