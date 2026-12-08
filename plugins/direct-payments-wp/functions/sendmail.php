<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// Register custom endpoint to handle payment status update
class Digages_Email_Payment_Status_Update_URL {

    public function __construct() {
        add_action( 'init', [ $this, 'add_custom_rewrite_rules' ] );
        add_action( 'template_redirect', [ $this, 'process_payment_status_update' ] );
        add_filter( 'query_vars', [ $this, 'add_query_vars' ] );
    }

    // Add custom rewrite rules - use transaction_id (alphanumeric) in URLs
    public function add_custom_rewrite_rules() {
        add_rewrite_rule( '^digages-email-dp-confirm-payment/([a-zA-Z0-9]+)/?$', 'index.php?digages_transaction_id=$matches[1]&payment_action=confirm', 'top' );
        add_rewrite_rule( '^digages-email-dp-cancel-payment/([a-zA-Z0-9]+)/?$', 'index.php?digages_transaction_id=$matches[1]&payment_action=cancel', 'top' );
        flush_rewrite_rules(); // Flush rewrite rules to apply the new ones
    }

    // Register custom query vars
    public function add_query_vars( $vars ) {
        $vars[] = 'digages_transaction_id';
        $vars[] = 'payment_action';
        return $vars;
    }

    // Process the payment status update
    public function process_payment_status_update() {
        global $wpdb;

        $transaction_id = sanitize_text_field( get_query_var( 'digages_transaction_id' ) );
        $payment_action = sanitize_text_field( get_query_var( 'payment_action' ) );

        if ( $transaction_id && $payment_action ) {
            // Restrict access to logged-in users for these actions
            if ( ! is_user_logged_in() ) {
                wp_die( 'You must be logged in to perform this action.' );
            }

            // Check if the payment exists in the database using transaction_id
            $table_name = $wpdb->prefix . 'digages_direct_payment';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $payment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE transaction_id = %s", $transaction_id ) );

            if ( $payment ) {
                if ( $payment_action === 'confirm' ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    $wpdb->update(
                        $table_name,
                        [ 'status' => 'Confirmed' ],
                        [ 'transaction_id' => $transaction_id ],
                        [ '%s' ],
                        [ '%s' ]
                    );

                    wp_redirect( home_url( '/wp-admin/admin.php?page=direct-payment' ) );
                    exit;
                } elseif ( $payment_action === 'cancel' ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    $wpdb->update(
                        $table_name,
                        [ 'status' => 'Cancelled' ],
                        [ 'transaction_id' => $transaction_id ],
                        [ '%s' ],
                        [ '%s' ]
                    );

                    wp_redirect( home_url( '/wp-admin/admin.php?page=direct-payment' ) );
                    exit;
                }
            } else {
                wp_die( 'Invalid Payment ID.' );
            }
        }
    }
}

new Digages_Email_Payment_Status_Update_URL();
?>
