<?php
/**
 * Plugin Name: Merchant Transaction Portal
 * Description: Monitor payment balance transactions and monthly reporting in WordPress using restricted keys.
 * Version:     1.1.2
 * Author:      Small Valley Media, LLC
 * License:     GPL-2.0-or-later
 * Text Domain: merchant-transaction-portal
 * Requires PHP: 8.0
 * Requires at least: 6.5
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'Merchant_Transaction_Portal' ) ) {
class Merchant_Transaction_Portal {
    private $version    = '1.1.0';
    private $user_agent = '';

    public function __construct() {
        $this->user_agent = 'Merchant-Transaction-Portal/' . $this->version;
        
        // Hooks with unique mtp_ prefixes
        add_action( 'admin_menu', [ $this, 'mtp_register_menus' ] );
        add_action( 'admin_init', [ $this, 'mtp_register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'mtp_enqueue_admin_scripts' ] );
        
        // AJAX and Action handlers
        add_action( 'wp_ajax_mtp_test_connection', [ $this, 'mtp_ajax_test_connection' ] );
        add_action( 'admin_post_mtp_remove_key', [ $this, 'mtp_handle_remove_key' ] );
    }

    public function mtp_register_menus() {
        add_menu_page(
            __( 'Transactions', 'merchant-transaction-portal' ),
            __( 'Transactions', 'merchant-transaction-portal' ),
            'manage_options',
            'merchant-transaction-portal',
            [ $this, 'mtp_render_transactions_page' ],
            'dashicons-chart-line',
            80
        );

        add_submenu_page(
            'merchant-transaction-portal',
            __( 'Settings', 'merchant-transaction-portal' ),
            __( 'Settings', 'merchant-transaction-portal' ),
            'manage_options',
            'merchant-transaction-portal-settings',
            [ $this, 'mtp_render_settings_page' ]
        );
    }

    public function mtp_register_settings() {
        register_setting( 'mtp_settings_group', 'mtp_api_settings', [ $this, 'mtp_sanitize_settings' ] );
        add_settings_section( 'mtp_section_main', __( 'API Credentials', 'merchant-transaction-portal' ), null, 'mtp_settings_page' );
        add_settings_field( 'mtp_field_api_key', __( 'Restricted API Key', 'merchant-transaction-portal' ), [ $this, 'mtp_render_api_key_field' ], 'mtp_settings_page', 'mtp_section_main' );
    }

    public function mtp_render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'merchant-transaction-portal' ) );
        }
        
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__( 'Connection Settings', 'merchant-transaction-portal' ) . '</h1>';
        settings_errors( 'mtp_settings_group' );

        echo '<h2>' . esc_html__( 'Setup Instructions', 'merchant-transaction-portal' ) . '</h2>';
        echo '<p>' . sprintf( esc_html__( 'Use a Restricted Key from your %s with Read access to: Balance, Charges, Customers, and Payouts.', 'merchant-transaction-portal' ), '<a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener">' . esc_html__( 'Stripe Dashboard', 'merchant-transaction-portal' ) . '</a>' ) . '</p>';

        echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '" style="margin-bottom:10px">';
        settings_fields( 'mtp_settings_group' );
        do_settings_sections( 'mtp_settings_page' );
        submit_button( esc_html__( 'Save API Key', 'merchant-transaction-portal' ) );
        echo '</form>';

        $remove_url = wp_nonce_url( admin_url( 'admin-post.php?action=mtp_remove_key' ), 'mtp_remove_key_nonce' );
        echo '<p><a class="button button-link-delete" href="' . esc_url( $remove_url ) . '">' . esc_html__( 'Remove Key', 'merchant-transaction-portal' ) . '</a></p>';

        echo '<h3>' . esc_html__( 'Connection Test', 'merchant-transaction-portal' ) . '</h3>';
        echo '<p><button id="mtp-test-conn" class="button button-secondary">' . esc_html__( 'Test Connection', 'merchant-transaction-portal' ) . '</button></p>';
        echo '</div>';
        echo '<br><br><br><br>';
        echo '<div class="wrap">';
        $plugin_data = get_plugin_data( __FILE__ );
        $plugin_version = $plugin_data['Version'];
        echo '<h4>Merchant Transaction Portal</h4>';
        echo '<p>Current Plugin Version: <strong>' . esc_html( $plugin_version ) . '</strong></p>';
        echo '</div>';
    }

    public function mtp_render_transactions_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'merchant-transaction-portal' ) );
        }
        
        $options = get_option( 'mtp_api_settings' );
        $api_key = isset( $options['api_key'] ) ? $options['api_key'] : '';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__( 'Monthly Transaction Records', 'merchant-transaction-portal' ) . '</h1>';

        if ( empty( $api_key ) ) {
            $settings_url = admin_url( 'admin.php?page=merchant-transaction-portal-settings' );
            echo '<div class="notice notice-warning"><p>' . sprintf( esc_html__( 'No API key configured. Please %s to add your restricted key.', 'merchant-transaction-portal' ), '<a href="' . esc_url( $settings_url ) . '" class="button button">' . esc_html__( 'open Settings', 'merchant-transaction-portal' ) . '</a>' ) . '</p></div>';
            echo '</div>'; return;
        }

        $balance = $this->mtp_fetch_balance( $api_key );
        $payout_data = $this->mtp_fetch_payouts( $api_key );

        if ( $balance ) {
            echo '<div class="mtp-stats-container" style="display: flex; gap: 20px; margin-bottom: 20px; align-items: stretch;">';
            
            echo '<div class="mtp-stats-card" style="flex: 1; padding: 15px; background: #fff; border: 1px solid #ccd0d4;">';
            echo '<h2 style="margin-top:0">' . esc_html__( 'Account Balance', 'merchant-transaction-portal' ) . '</h2>';
            if ( ! empty( $balance['available'] ) ) {
                foreach ( $balance['available'] as $row ) {
                    echo '<p><strong>' . esc_html__( 'Available:', 'merchant-transaction-portal' ) . '</strong> ' . esc_html( strtoupper($row['currency']) . ' ' . number_format_i18n($row['amount']/100, 2) ) . '</p>';
                }
            }
            echo '</div>';

            echo '<div class="mtp-stats-card" style="flex: 1; padding: 15px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #f0ad4e;">';
            echo '<h2 style="margin-top:0; color: #8a6d3b;">' . esc_html__( 'Upcoming Payout', 'merchant-transaction-portal' ) . '</h2>';
            if ( $payout_data['upcoming'] ) {
                $p = $payout_data['upcoming'];
                echo '<p style="font-size: 1.4em; margin: 5px 0;"><strong>' . esc_html( strtoupper($p['currency']) . ' ' . number_format_i18n($p['amount']/100, 2) ) . '</strong></p>';
                echo '<p><strong>' . esc_html__( 'Arrival:', 'merchant-transaction-portal' ) . '</strong> ' . esc_html( wp_date('M j, Y', $p['arrival_date']) ) . '</p>';
            } else {
                echo '<p style="color: #999;">' . esc_html__( 'No upcoming payouts.', 'merchant-transaction-portal' ) . '</p>';
            }
            echo '</div>';

            echo '<div class="mtp-stats-card" style="flex: 1; padding: 15px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #2271b1;">';
            echo '<h2 style="margin-top:0; color: #2271b1;">' . esc_html__( 'Last Payout', 'merchant-transaction-portal' ) . '</h2>';
            if ( $payout_data['latest'] ) {
                $p = $payout_data['latest'];
                echo '<p style="font-size: 1.4em; margin: 5px 0;"><strong>' . esc_html( strtoupper($p['currency']) . ' ' . number_format_i18n($p['amount']/100, 2) ) . '</strong></p>';
                echo '<p><strong>' . esc_html__( 'Paid:', 'merchant-transaction-portal' ) . '</strong> ' . esc_html( wp_date('M j, Y', $p['arrival_date']) ) . '</p>';
            } else {
                echo '<p style="color: #999;">' . esc_html__( 'No payout history found.', 'merchant-transaction-portal' ) . '</p>';
            }
            echo '</div>';

            echo '</div>';
        }

        $this->mtp_render_data_table($api_key);
        echo '</div>';
    }

    private function mtp_render_data_table($api_key) {
        $start_date = isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : wp_date( 'Y-m-01' );
        $end_date   = isset( $_GET['end_date'] )   ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) )   : wp_date( 'Y-m-t' );
        $include_payouts = isset( $_GET['include_payouts'] ) ? ( $_GET['include_payouts'] === '1' ) : false;

        $data = $this->mtp_get_transactions_data( $start_date, $end_date, $include_payouts );
        $txs  = isset( $data['transactions'] ) ? $data['transactions'] : [];

        // --- CSV EXPORT LOGIC ---
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'mtp_download_csv' ) {
            check_admin_referer( 'mtp_csv_nonce' );
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=transactions-' . $start_date . '-to-' . $end_date . '.csv');
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'Type', 'Description', 'Gross', 'Fee', 'Net']);
            foreach ($txs as $tx) {
                fputcsv($output, [
                    wp_date('Y-m-d H:i', $tx['created']),
                    $tx['type'],
                    $tx['description'],
                    number_format($tx['amount']/100, 2, '.', ''),
                    number_format($tx['fee']/100, 2, '.', ''),
                    number_format(($tx['amount'] - $tx['fee'])/100, 2, '.', '')
                ]);
            }
            fclose($output);
            exit;
        }

        echo '<div class="mtp-filter-row" style="margin-bottom:20px; display:flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">';
        echo '<div>';
        for ( $i = 0; $i < 12; $i++ ) {
            $ts = strtotime( '-' . $i . ' months', strtotime( wp_date( 'Y-m-01' ) ) );
            $url = add_query_arg( [ 'page' => 'merchant-transaction-portal', 'start_date' => wp_date( 'Y-m-01', $ts ), 'end_date' => wp_date( 'Y-m-t', $ts ) ], admin_url( 'admin.php' ) );
            printf( '<a class="button" href="%s">%s</a> ', esc_url( $url ), esc_html( wp_date( 'M Y', $ts ) ) );
        }
        echo '</div>';

        if ( ! empty( $txs ) ) {
            $csv_url = wp_nonce_url( add_query_arg( [ 'action' => 'mtp_download_csv' ] ), 'mtp_csv_nonce' );
            echo '<a href="' . esc_url( $csv_url ) . '" class="button button-primary">' . esc_html__( 'Download CSV', 'merchant-transaction-portal' ) . '</a>';
        }
        echo '</div>';

        $total_gross = 0;
        $total_fee   = 0;
        $total_net   = 0;

        echo '<table class="widefat striped"><thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Gross</th><th>Fee</th><th>Net</th></tr></thead><tbody>';
        
        if ( empty( $txs ) ) {
            echo '<tr><td colspan="6">' . esc_html__( 'No data found.', 'merchant-transaction-portal' ) . '</td></tr>';
        } else {
            foreach ( array_slice($txs, 0, 100) as $tx ) {
                $gross_val = $tx['amount'] / 100;
                $fee_val   = $tx['fee'] / 100;
                $net_val   = ($tx['amount'] - $tx['fee']) / 100;
                $total_gross += $gross_val;
                $total_fee   += $fee_val;
                $total_net   += $net_val;

                echo '<tr>';
                echo '<td>' . esc_html( wp_date('Y-m-d H:i', $tx['created']) ) . '</td>';
                echo '<td>' . esc_html( $tx['type'] ) . '</td>';
                echo '<td>' . esc_html( $tx['description'] ) . '</td>';
                echo '<td>' . esc_html( number_format_i18n($gross_val, 2) ) . '</td>';
                echo '<td style="color:#b32d2e">' . esc_html( number_format_i18n($fee_val, 2) ) . '</td>';
                echo '<td>' . esc_html( number_format_i18n($net_val, 2) ) . '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody>';

        if ( ! empty( $txs ) ) {
            echo '<tfoot>';
            echo '<tr style="font-weight:bold; background-color: #f6f7f7;">';
            echo '<td colspan="3" style="text-align:right;">' . esc_html__( 'Totals (Current View):', 'merchant-transaction-portal' ) . '</td>';
            echo '<td>' . esc_html( number_format_i18n($total_gross, 2) ) . '</td>';
            echo '<td style="color:#b32d2e">' . esc_html( number_format_i18n($total_fee, 2) ) . '</td>';
            echo '<td>' . esc_html( number_format_i18n($total_net, 2) ) . '</td>';
            echo '</tr>';
            echo '</tfoot>';
        }
        echo '</table>';
    }

    public function mtp_sanitize_settings( $input ) {
        if ( ! current_user_can( 'manage_options' ) ) { return get_option( 'mtp_api_settings', [] ); }
        $this->mtp_clear_plugin_cache();
        add_settings_error( 'mtp_settings_group', 'mtp_saved', __( 'Settings saved.', 'merchant-transaction-portal' ), 'updated' );
        return [ 'api_key' => sanitize_text_field( $input['api_key'] ), 'last_updated' => current_time( 'mysql' ) ];
    }

    public function mtp_render_api_key_field() {
        $options = get_option( 'mtp_api_settings' );
        $stored  = isset( $options['api_key'] ) ? $options['api_key'] : '';
        $masked  = $stored ? substr( $stored, 0, 8 ) . '••••••••••••' : '';
        printf( '<input type="password" name="mtp_api_settings[api_key]" placeholder="%s" style="width:380px" />', esc_attr( $masked ) );
    }

    public function mtp_handle_remove_key() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Unauthorized.' ); }
        check_admin_referer( 'mtp_remove_key_nonce' );
        delete_option( 'mtp_api_settings' );
        $this->mtp_clear_plugin_cache();
        wp_safe_redirect( admin_url( 'admin.php?page=merchant-transaction-portal-settings' ) );
        exit;
    }

    public function mtp_enqueue_admin_scripts( $hook ) {
        if ( strpos( $hook, 'merchant-transaction-portal' ) === false ) { return; }
        
        wp_enqueue_style( 'mtp-admin-css', plugins_url( 'assets/admin.css', __FILE__ ), [], $this->version );
        wp_enqueue_script( 'mtp-admin-js', plugins_url( 'assets/admin.js', __FILE__ ), [ 'jquery' ], $this->version, true );
        
        wp_localize_script( 'mtp-admin-js', 'MTP_Admin', [
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'nonce'        => wp_create_nonce( 'mtp_test_conn_nonce' ),
            'text_testing' => __( 'Testing...', 'merchant-transaction-portal' ),
            'text_button'  => __( 'Test Connection', 'merchant-transaction-portal' ),
            'text_success' => __( 'Success!', 'merchant-transaction-portal' ),
            'text_error'   => __( 'Error', 'merchant-transaction-portal' ),
            'text_failed'  => __( 'Connection test failed.', 'merchant-transaction-portal' ),
        ] );
    }

    public function mtp_ajax_test_connection() {
        check_ajax_referer( 'mtp_test_conn_nonce' );
        $options = get_option( 'mtp_api_settings' );
        $api_key = isset( $options['api_key'] ) ? $options['api_key'] : '';
        $args = [ 'headers' => [ 'Authorization' => 'Bearer ' . $api_key ], 'timeout' => 15 ];
        $resp = wp_remote_get( 'https://api.stripe.com/v1/balance', $args );
        if ( 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
            wp_send_json_success( [ 'message' => __( 'Success!', 'merchant-transaction-portal' ) ] );
        }
        wp_send_json_error( [ 'message' => __( 'Connection failed.', 'merchant-transaction-portal' ) ] );
    }

    private function mtp_fetch_balance( $api_key ) {
        $args = [ 'headers' => [ 'Authorization' => 'Bearer ' . $api_key ], 'timeout' => 15 ];
        $resp = wp_remote_get( 'https://api.stripe.com/v1/balance', $args );
        return ( 200 === (int) wp_remote_retrieve_response_code( $resp ) ) ? json_decode( wp_remote_retrieve_body( $resp ), true ) : null;
    }

    private function mtp_fetch_payouts( $api_key ) {
        $args = [ 'headers' => [ 'Authorization' => 'Bearer ' . $api_key, 'User-Agent' => $this->user_agent ], 'timeout' => 15 ];
        $resp = wp_remote_get( 'https://api.stripe.com/v1/payouts?limit=2', $args );
        if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) { return [ 'upcoming' => null, 'latest' => null ]; }
        $body = json_decode( wp_remote_retrieve_body( $resp ), true );
        $data = ( ! empty( $body['data'] ) ) ? $body['data'] : [];
        $payouts = [ 'upcoming' => null, 'latest' => null ];
        if ( ! empty( $data ) ) {
            if ( isset($data[0]) && $data[0]['status'] !== 'paid' ) {
                $payouts['upcoming'] = $data[0];
                $payouts['latest']   = isset($data[1]) ? $data[1] : null;
            } else {
                $payouts['latest']   = $data[0];
                $payouts['upcoming'] = null;
            }
        }
        return $payouts;
    }

    private function mtp_get_transactions_data( $start, $end, $include_payouts ) {
        $key = 'mtp_cache_' . md5( $start . $end . $include_payouts );
        $cached = get_transient( $key );
        if ( false !== $cached ) { return $cached; }
        $options = get_option( 'mtp_api_settings' );
        $api_key = isset( $options['api_key'] ) ? $options['api_key'] : '';
        $ts_start = strtotime( $start . ' 00:00:00' );
        $ts_end   = strtotime( $end . ' 23:59:59' );
        $url = "https://api.stripe.com/v1/balance_transactions?created[gte]={$ts_start}&created[lte]={$ts_end}&limit=100";
        $args = [ 'headers' => [ 'Authorization' => 'Bearer ' . $api_key ], 'timeout' => 15 ];
        $resp = wp_remote_get( $url, $args );
        $body = json_decode( wp_remote_retrieve_body( $resp ), true );
        $data = [ 'transactions' => isset($body['data']) ? $body['data'] : [] ];
        set_transient( $key, $data, HOUR_IN_SECONDS );
        return $data;
    }

    private function mtp_clear_plugin_cache() {
        global $wpdb;
        $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_mtp_cache_%'" );
    }
}
}

new Merchant_Transaction_Portal();