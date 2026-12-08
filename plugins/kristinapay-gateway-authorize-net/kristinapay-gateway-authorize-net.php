<?php
/**
 * Plugin Name: KristinaPay Gateway for Authorize.Net
 * Plugin URI:  https://kristina504.gumroad.com/l/obghxl
 * Description: Authorize.net payment gateway for WooCommerce with immediate charge at checkout and a persistent transaction log. Upgrade to Pro for auth-only checkout, manual capture, card vaulting, refunds, subscriptions, and multi-card support.
 * Version: 1.1.1
 * Author: Kristina D. Anderson
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 10.6
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kristinapay-gateway-authorize-net
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'KRISTINAPAY123_IS_PRO', false );
define( 'KRISTINAPAY123_VERSION', '1.1.1' );
define( 'KRISTINAPAY123_PLUGIN_FILE', __FILE__ );
define( 'KRISTINAPAY123_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KRISTINAPAY123_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KRISTINAPAY123_MAX_LOGS', 1000 );
define( 'KRISTINAPAY123_LOG_RETENTION_DAYS', 30 );

// ---------------------------------------------------------------------------
// HPOS + Blocks compatibility
// ---------------------------------------------------------------------------
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KRISTINAPAY123_PLUGIN_FILE, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KRISTINAPAY123_PLUGIN_FILE, true );
    }
} );

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------
add_action( 'plugins_loaded', 'kristinapay123_init', 0 );

function kristinapay123_init() {
    if ( ! class_exists( 'WC_Payment_Gateway_CC' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="error"><p><strong>' . esc_html__( 'Kristina\'s Ultimate Payment Gateway', 'kristinapay-gateway-authorize-net' ) . '</strong> ' . esc_html__( 'requires WooCommerce to be active.', 'kristinapay-gateway-authorize-net' ) . '</p></div>';
        } );
        return;
    }

    // Register gateway
    add_filter( 'woocommerce_payment_gateways', function ( $methods ) {
        $methods[] = 'Kristinapay123_Gateway_Authnet';
        return $methods;
    } );

    require_once KRISTINAPAY123_PLUGIN_DIR . 'includes/class-gateway.php';

    // Lite: immediate-charge gateway + persistent transaction log only.
    // No CIM vault, no auth-only/manual capture, no refunds — those are Pro features.
    new Kristinapay123_Checkout_Data_Capture_Lite();
}

// ---------------------------------------------------------------------------
// Lite orchestrator — logging only. The actual charge happens synchronously
// inside Kristinapay123_Gateway_Authnet::process_payment() (immediate charge mode).
// This class exists purely to power the free Checkout Logs admin page.
// ---------------------------------------------------------------------------
class Kristinapay123_Checkout_Data_Capture_Lite {

    public function __construct() {
        add_action( 'woocommerce_checkout_process',         array( $this, 'capture_checkout_process' ), 1 );
        add_action( 'woocommerce_checkout_order_processed', array( $this, 'capture_order_data' ),       10, 3 );
        add_action( 'woocommerce_payment_complete',         array( $this, 'capture_payment_complete' ), 10, 1 );
        add_action( 'admin_menu',                           array( $this, 'add_admin_menu' ) );
        add_action( 'wp_ajax_kristinapay123_clear_logs',            array( $this, 'ajax_clear_logs' ) );
    }

    public function capture_checkout_process() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only diagnostic logging of the raw checkout POST; no action is taken on this data, and the checkout submission itself is already protected by WooCommerce core's own nonce before this hook fires.
        $this->log( 'checkout_process', array( 'post_data' => $this->sanitize_post_data( $_POST ) ) );
    }

    public function capture_order_data( $order_id, $posted_data, $order ) {
        $this->log( 'order_processed', array(
            'order_id'       => $order_id,
            'order_total'    => $order->get_total(),
            'payment_method' => $order->get_payment_method(),
            'customer_id'    => $order->get_customer_id(),
        ) );
    }

    public function capture_payment_complete( $order_id ) {
        $order = wc_get_order( $order_id );
        $this->log( 'payment_complete', array( 'order_id' => $order_id, 'transaction_id' => $order->get_transaction_id() ) );
    }

    public function add_admin_menu() {
        add_submenu_page( 'woocommerce', __( 'Authorize.net Checkout Logs', 'kristinapay-gateway-authorize-net' ), __( 'Auth.net Logs', 'kristinapay-gateway-authorize-net' ), 'manage_woocommerce', 'kristinapay123-checkout-logs', array( $this, 'display_logs_page' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_logs_page_script' ) );
    }

    // -----------------------------------------------------------------------
    // Enqueue the logs-page JS, only on our own admin page, with the log
    // data passed in via wp_localize_script instead of being echoed inline.
    // -----------------------------------------------------------------------
    public function enqueue_logs_page_script( $hook ) {
        if ( strpos( $hook, 'kristinapay123-checkout-logs' ) === false ) {
            return;
        }

        $logs     = get_option( 'kristinapay123_checkout_logs', array() );
        if ( ! is_array( $logs ) ) $logs = array();
        $filename = 'authnet-logs-' . current_time( 'Y-m-d-His' ) . '.json';

        wp_enqueue_script( 'kristinapay123-admin-logs', KRISTINAPAY123_PLUGIN_URL . 'assets/js/admin-logs.js', array( 'jquery' ), KRISTINAPAY123_VERSION, true );
        wp_localize_script( 'kristinapay123-admin-logs', 'kristinapay123LogsData', array(
            'logs'                => array_reverse( $logs ),
            'filename'            => $filename,
            'clearNonce'          => wp_create_nonce( 'kristinapay123_clear_logs' ),
            'i18nConfirmClear'    => __( 'Clear all logs?', 'kristinapay-gateway-authorize-net' ),
            'i18nDownloadStarted' => __( 'Download started.', 'kristinapay-gateway-authorize-net' ),
            'i18nCleared'         => __( 'Cleared.', 'kristinapay-gateway-authorize-net' ),
            'i18nError'           => __( 'Error.', 'kristinapay-gateway-authorize-net' ),
        ) );
    }

    public function display_logs_page() {
        $logs             = get_option( 'kristinapay123_checkout_logs', array() );
        if ( ! is_array( $logs ) ) $logs = array();
        $logs_for_display = array_reverse( $logs );
        $log_count        = count( $logs );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Authorize.net Checkout Logs', 'kristinapay-gateway-authorize-net' ); ?></h1>
            <p><?php
            /* translators: 1: retention window in days, 2: maximum number of log entries stored, 3: number of entries currently recorded */
            printf( esc_html__( 'Stored for %1$d days | Max %2$d entries | %3$d recorded.', 'kristinapay-gateway-authorize-net' ), (int) KRISTINAPAY123_LOG_RETENTION_DAYS, (int) KRISTINAPAY123_MAX_LOGS, (int) $log_count );
            ?></p>
            <p>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=authnet' ) ); ?>" class="button"><?php esc_html_e( 'Gateway Settings', 'kristinapay-gateway-authorize-net' ); ?></a>
                &nbsp;<button id="kristinapay123-download-logs" class="button button-secondary"<?php echo empty($logs)?' disabled':'';?>>&#8595; <?php esc_html_e( 'Download JSON', 'kristinapay-gateway-authorize-net' ); ?></button>
                &nbsp;<button id="kristinapay123-clear-logs" class="button button-secondary"<?php echo empty($logs)?' disabled':'';?>><?php esc_html_e( 'Clear All Logs', 'kristinapay-gateway-authorize-net' ); ?></button>
                &nbsp;<button id="kristinapay123-refresh-logs" class="button button-secondary"><?php esc_html_e( 'Refresh', 'kristinapay-gateway-authorize-net' ); ?></button>
            </p>
            <div id="kristinapay123-status" style="margin:10px 0;"></div>
            <?php if ( empty( $logs ) ) : ?>
                <div style="margin-top:20px;padding:20px;background:#f0f0f1;border-left:4px solid #72aee6;">
                    <h3><?php esc_html_e( 'No logs yet', 'kristinapay-gateway-authorize-net' ); ?></h3>
                    <p><?php esc_html_e( 'Process a checkout to see data here.', 'kristinapay-gateway-authorize-net' ); ?></p>
                </div>
            <?php else : ?>
                <table class="wp-list-table widefat fixed striped" style="margin-top:20px;">
                    <thead><tr><th style="width:160px;"><?php esc_html_e('Time','kristinapay-gateway-authorize-net');?></th><th style="width:200px;"><?php esc_html_e('Event','kristinapay-gateway-authorize-net');?></th><th><?php esc_html_e('Data','kristinapay-gateway-authorize-net');?></th></tr></thead>
                    <tbody>
                        <?php foreach ( $logs_for_display as $log ) : ?>
                            <tr>
                                <td><?php echo esc_html( $log['timestamp'] ); ?></td>
                                <td><strong><?php echo esc_html( $log['event_type'] ); ?></strong></td>
                                <td><pre style="max-height:300px;overflow:auto;background:#f5f5f5;padding:10px;margin:0;font-size:11px;"><?php echo esc_html( json_encode( $log['data'], JSON_PRETTY_PRINT ) ); ?></pre></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public function ajax_clear_logs() {
        check_ajax_referer( 'kristinapay123_clear_logs', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_send_json_error( 'Insufficient permissions' );
        delete_option( 'kristinapay123_checkout_logs' );
        wp_send_json_success();
    }

    private function sanitize_post_data( $data ) {
        $sensitive = array( 'authnet-card-number', 'card_number', 'cvv', 'cvc', 'card-cvc', 'authnet-card-cvc' );
        foreach ( $sensitive as $field ) {
            if ( isset( $data[$field] ) ) $data[$field] = strlen($data[$field]) > 4 ? '****'.substr($data[$field],-4) : '****';
        }
        return $data;
    }

    private function log( $event_type, $data ) {
        $logs = get_option( 'kristinapay123_checkout_logs', array() );
        if ( ! is_array( $logs ) ) $logs = array();
        $logs[] = array( 'timestamp' => current_time( 'mysql' ), 'event_type' => $event_type, 'data' => $data );

        // Real per-entry age pruning, not a whole-bucket TTL that resets on
        // every write (which is what a transient did here before — on an
        // active store it never actually expired anything).
        $cutoff = strtotime( '-' . KRISTINAPAY123_LOG_RETENTION_DAYS . ' days', current_time( 'timestamp' ) );
        $logs   = array_values( array_filter( $logs, function( $entry ) use ( $cutoff ) {
            $ts = isset( $entry['timestamp'] ) ? strtotime( $entry['timestamp'] ) : false;
            return $ts === false || $ts >= $cutoff;
        } ) );

        if ( count( $logs ) > KRISTINAPAY123_MAX_LOGS ) $logs = array_slice( $logs, -KRISTINAPAY123_MAX_LOGS );
        update_option( 'kristinapay123_checkout_logs', $logs, false );
    }
}
