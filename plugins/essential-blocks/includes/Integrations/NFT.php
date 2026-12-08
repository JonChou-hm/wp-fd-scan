<?php
namespace EssentialBlocks\Integrations;

use EssentialBlocks\Utils\Helper;
use EssentialBlocks\Utils\HttpRequest;

class NFT extends ThirdPartyIntegration {
    /**
     * Base URL for Openverse API
     *
     * @var string
     */
    const URL = 'https://api.opensea.io/api/';

    public function __construct() {
        $this->add_ajax(
            [
                'opensea_nft_collections' => [
                    'callback' => 'collections',
                    'public'   => true
                ],
                'opensea_api_key'         => [
                    'callback' => 'get_api',
                    'public'   => true
                ],
                'opensea_api_key_save'    => [
                    'callback' => 'save_api',
                    'public'   => false
                ]
            ]
        );
    }

    /**
     * API Call to Get NFT Data
     */
    public function collections() {
        if ( ! isset( $_POST['nft_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nft_nonce'] ), 'eb-nft-nonce' ) ) {
            die( esc_html__( 'Nonce did not match', 'essential-blocks' ) );
        }

        $limit = 6;

        if ( isset( $_POST['nft_source'] ) && sanitize_text_field( $_POST['nft_source'] ) === 'opensea' ) {
            $opensea_api = '';
            $settings    = get_option( 'eb_settings' );

            // A key sent with the request is only accepted from editors (block preview).
            if ( isset( $_POST['openseaApiKey'] ) && current_user_can( 'edit_posts' ) ) {
                $opensea_api = sanitize_text_field( $_POST['openseaApiKey'] );
            } elseif ( is_array( $settings ) && isset( $settings['openseaApi'] ) ) {
                $opensea_api = sanitize_text_field( $settings['openseaApi'] );
            }

            $param = [];
            $type  = isset( $_POST['openseaType'] ) ? sanitize_key( wp_unslash( $_POST['openseaType'] ) ) : '';

            // To retrieve Collections
            if ( $type === 'collections' ) {
                $creator = Helper::is_isset( 'openseaCollectionmWalletId' );
                if ( $creator !== '' && ! preg_match( '/^(0x[a-fA-F0-9]{40}|[A-Za-z0-9_.\-]{1,64})$/', $creator ) ) {
                    wp_send_json_error( __( 'Invalid wallet or username.', 'essential-blocks' ) );
                }
                $url   = $this->url( 'collections', 'v2/' );
                $param = [
                    'creator_username' => $creator,
                    'offset'           => absint( Helper::is_isset( 'offset', 0 ) ),
                    'limit'            => $this->clamp_limit( Helper::is_isset( 'openseaCollectionLimit', $limit ) ),
                ];
            }
            // To retrieve Assets
            elseif ( $type === 'items' ) {
                $collection_slug = Helper::is_isset( 'openseaCollectionSlug' );
                if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,128}$/', $collection_slug ) ) {
                    wp_send_json_error( __( 'Invalid collection slug.', 'essential-blocks' ) );
                }
                $url   = $this->url( 'collection/' . rawurlencode( $collection_slug ) . '/nfts', 'v2/' );
                $param = [
                    'limit' => $this->clamp_limit( Helper::is_isset( 'openseaItemLimit', $limit ) ),
                ];
            } else {
                wp_send_json_error( __( 'Invalid request.', 'essential-blocks' ) );
            }

            // Visitors share one cached response per query, so page views
            // don't each spend the site's OpenSea quota. Same response shape
            // as before: the raw Graph body as the success payload.
            $cache_key = 'eb_nft_' . md5( $url . '|' . wp_json_encode( $param ) . '|' . md5( (string) $opensea_api ) );
            $body      = get_transient( $cache_key );

            if ( false === $body ) {
                $response = wp_remote_get(
                    Helper::build_url( $url, $param ),
                    [
                        'headers' => [
                            'Content-Type' => 'application/json',
                            'X-API-KEY'    => $opensea_api
                        ],
                        'timeout' => 15,
                    ]
                );
                if ( is_wp_error( $response ) ) {
                    wp_send_json_error( 'Something went wrong!' );
                }
                $body = wp_remote_retrieve_body( $response );
                if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
                    wp_send_json_error( $body );
                }
                set_transient( $cache_key, $body, 10 * MINUTE_IN_SECONDS );
            }

            wp_send_json_success( $body );
        }

        wp_send_json_error( __( 'Something went wrong.', 'essential-blocks' ) );
    }

    /**
     * Keep a requested result count within the range the block offers.
     *
     * @param mixed $value
     * @return int
     */
    private function clamp_limit( $value ) {
        return min( 100, max( 1, absint( $value ) ) );
    }

    /**
     * Get OpenSea API Key
     * Only admins get real API key, editors get dummy data for preview
     */
    public function get_api() {
        if ( ! isset( $_POST['admin_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['admin_nonce'] ), 'admin-nonce' ) ) {
            die( esc_html__( 'Nonce did not match', 'essential-blocks' ) );
        }

        // Check if user has at least edit_posts capability
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( __( 'You are not authorized!', 'essential-blocks' ) );
        }

        // Only admins get the real API key
        if ( current_user_can( 'manage_options' ) ) {
            $settings = get_option( 'eb_settings' );

            if ( is_array( $settings ) && isset( $settings['openseaApi'] ) ) {
                wp_send_json_success( $settings['openseaApi'] );
            } else {
                wp_send_json_error( "Couldn't found data" );
            }
        } else {
            // Non-admin users with edit_posts capability get dummy API key for editor preview
            wp_send_json_success( 'dummy_opensea_api_key_for_editor_preview' );
        }
    }
    public function save_api() {
        if ( ! isset( $_POST['admin_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['admin_nonce'] ), 'admin-nonce' ) ) {
            die( esc_html__( 'Nonce did not match', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized!', 'essential-blocks' ) );
        }

        $api = '';
        if ( isset( $_POST['openseaApi'] ) ) {
            $api = trim( sanitize_text_field( $_POST['openseaApi'] ) );
        }

        $settings = is_array( get_option( 'eb_settings' ) ) ? get_option( 'eb_settings' ) : [];
        if ( strlen( $api ) === 0 ) {
            unset( $settings['openseaApi'] );
        } else {
            $settings['openseaApi'] = $api;
        }

        if ( is_array( $settings ) > 0 ) {
            $output = update_option( 'eb_settings', $settings );
            wp_send_json_success( $output );
        } else {
            wp_send_json_error( "Couldn't save data" );
        }

        exit;
    }
}