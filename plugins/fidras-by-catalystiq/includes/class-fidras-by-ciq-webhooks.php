<?php
/**
 * Fidras by CatalystIQ Webhooks - Register and manage WooCommerce webhooks
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Fidras_By_CIQ_Webhooks {

    private $webhook_topics = array(
        'customer.created',
        'customer.updated',
        'order.created',
        'order.updated',
    );

    public function __construct() {
        add_action( 'fidras_by_ciq_register_webhooks', array( $this, 'register_webhooks' ) );
        add_action( 'fidras_by_ciq_cleanup_webhooks', array( $this, 'cleanup_webhooks' ) );

        // Register webhooks when connection is established
        add_action( 'update_option_fidras_by_ciq_auth_token', array( $this, 'on_connection_change' ), 10, 2 );
        add_action( 'add_option_fidras_by_ciq_auth_token', array( $this, 'on_new_connection' ), 10, 2 );
        // Clean up webhooks when connection is removed
        add_action( 'delete_option_fidras_by_ciq_auth_token', array( $this, 'cleanup_webhooks' ) );
    }

    /**
     * When connection status changes, register/cleanup webhooks
     */
    public function on_connection_change( $old_value, $new_value ) {
        if ( ! empty( $new_value ) ) {
            $this->register_webhooks();
        } else {
            $this->cleanup_webhooks();
        }
    }

    /**
     * When auth token is created for the first time (add_option hook)
     */
    public function on_new_connection( $option_name, $value ) {
        if ( ! empty( $value ) ) {
            $this->register_webhooks();
        }
    }

    /**
     * Register WooCommerce webhooks pointing to Fidras server
     */
    public function register_webhooks() {
        $webhook_secret = get_option( 'fidras_by_ciq_webhook_secret', '' );

        if ( empty( $webhook_secret ) ) {
            return;
        }

        $server_url = FIDRAS_BY_CIQ_SERVER_URL;

        // Map topics to Fidras webhook endpoints
        $topic_endpoints = array(
            'customer.created' => '/webhooks/wc/customer/created',
            'customer.updated' => '/webhooks/wc/customer/updated',
            'order.created'    => '/webhooks/wc/order/created',
            'order.updated'    => '/webhooks/wc/order/updated',
        );

        foreach ( $topic_endpoints as $topic => $endpoint ) {
            $delivery_url = rtrim( $server_url, '/' ) . $endpoint;

            // Check if webhook already exists
            $existing = $this->find_webhook( $topic, $delivery_url );
            if ( $existing ) {
                // Update secret to ensure it matches the current one
                $existing->set_secret( $webhook_secret );
                $existing->save();
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "Fidras by CatalystIQ: Updated webhook secret for {$topic} (ID: {$existing->get_id()})" );
                }
                continue;
            }

            // Create webhook via WooCommerce API
            $webhook = new WC_Webhook();
            $webhook->set_name( 'Fidras by CatalystIQ - ' . $topic );
            $webhook->set_topic( $topic );
            $webhook->set_delivery_url( $delivery_url );
            $webhook->set_secret( $webhook_secret );
            $webhook->set_status( 'active' );
            $webhook->set_user_id( get_current_user_id() );
            $webhook->save();

            if ( $webhook->get_id() ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "Fidras by CatalystIQ: Registered webhook for {$topic} (ID: {$webhook->get_id()})" );
                }
            } else {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "Fidras by CatalystIQ: Failed to register webhook for {$topic}" );
                }
            }
        }
    }

    /**
     * Find existing webhook by topic and delivery URL
     */
    private function find_webhook( $topic, $delivery_url ) {
        $data_store  = WC_Data_Store::load( 'webhook' );
        $webhook_ids = $data_store->search_webhooks( array(
            'status' => 'active',
            'limit'  => 100,
        ) );

        foreach ( $webhook_ids as $webhook_id ) {
            $webhook = wc_get_webhook( $webhook_id );
            if ( $webhook &&
                $webhook->get_topic() === $topic &&
                $webhook->get_delivery_url() === $delivery_url ) {
                return $webhook;
            }
        }

        return null;
    }

    /**
     * Remove all Fidras by CatalystIQ webhooks
     */
    public function cleanup_webhooks() {
        $data_store  = WC_Data_Store::load( 'webhook' );
        $webhook_ids = $data_store->search_webhooks( array(
            'status' => 'active',
            'limit'  => 100,
        ) );

        foreach ( $webhook_ids as $webhook_id ) {
            $webhook = wc_get_webhook( $webhook_id );
            if ( $webhook && 0 === strpos( $webhook->get_name(), 'Fidras by CatalystIQ - ' ) ) {
                $webhook->delete( true );
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "Fidras by CatalystIQ: Removed webhook {$webhook_id}" );
                }
            }
        }
    }
}
