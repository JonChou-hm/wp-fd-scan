<?php
/**
 * Lesuto Chameleon Commerce — Hub Integration Bridge
 *
 * AJAX endpoints for the Hub store-follow feature. All other interactive
 * commerce features (login, register, account, checkout, wishlist, etc.)
 * are handled by the Chameleon SDK.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Auth {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Hub store follow integration
        add_action( 'wp_ajax_nopriv_lesuto_follow_store', [ $this, 'ajax_follow_store' ] );
        add_action( 'wp_ajax_lesuto_follow_store', [ $this, 'ajax_follow_store' ] );

        add_action( 'wp_ajax_nopriv_lesuto_unfollow_store', [ $this, 'ajax_unfollow_store' ] );
        add_action( 'wp_ajax_lesuto_unfollow_store', [ $this, 'ajax_unfollow_store' ] );

        add_action( 'wp_ajax_nopriv_lesuto_check_follow', [ $this, 'ajax_check_follow' ] );
        add_action( 'wp_ajax_lesuto_check_follow', [ $this, 'ajax_check_follow' ] );

        add_action( 'wp_ajax_nopriv_lesuto_get_store_info', [ $this, 'ajax_get_store_info' ] );
        add_action( 'wp_ajax_lesuto_get_store_info', [ $this, 'ajax_get_store_info' ] );

        add_action( 'wp_ajax_nopriv_lesuto_logout', [ $this, 'ajax_logout' ] );
        add_action( 'wp_ajax_lesuto_logout', [ $this, 'ajax_logout' ] );
    }

    /** Cookies this plugin may have set for a shopper session (current and legacy names). */
    public const SESSION_COOKIES = [ 'lesuto_auth_token', 'lcc_auth_token', 'lesuto_logged_in', 'lcc_logged_in' ];

    /**
     * Expire every shopper session cookie. The SDK calls this after it signs the shopper out,
     * so a stale server-side token cannot outlive the browser session.
     */
    public function ajax_logout(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );
        self::expire_session_cookies();
        wp_send_json_success( [ 'cleared' => self::SESSION_COOKIES ] );
    }

    public static function expire_session_cookies(): void {
        foreach ( self::SESSION_COOKIES as $name ) {
            setcookie( $name, '', [
                'expires'  => time() - DAY_IN_SECONDS,
                'path'     => '/',
                'secure'   => is_ssl(),
                'httponly' => false !== strpos( $name, 'auth_token' ),
                'samesite' => 'Lax',
            ] );
            unset( $_COOKIE[ $name ] );
        }
    }

    /**
     * Make an authenticated GraphQL request using the customer's auth token.
     */
    private function authed_graphql( string $query, array $variables = [] ): ?array {
        $auth_token = $this->get_auth_token();

        $url   = Lesuto_API::get_api_url();
        $token = Lesuto_API::get_channel_token();

        if ( empty( $token ) ) {
            return null;
        }

        $headers = [
            'Content-Type'  => 'application/json',
            'vendure-token' => $token,
        ];

        if ( $auth_token ) {
            $headers['Authorization'] = 'Bearer ' . $auth_token;
        }

        $response = wp_remote_post( $url, [
            'headers' => $headers,
            'body'    => wp_json_encode( [
                'query'     => $query,
                'variables' => $variables,
            ] ),
            'timeout' => 15,
        ] );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        $new_token = wp_remote_retrieve_header( $response, 'vendure-auth-token' );
        if ( $new_token ) {
            $this->set_auth_token( $new_token );
        }

        return $body['data'] ?? null;
    }

    private function get_auth_token(): string {
        $token = sanitize_text_field( wp_unslash( $_COOKIE['lesuto_auth_token'] ?? '' ) );
        if ( $token === '' ) {
            $token = sanitize_text_field( wp_unslash( $_COOKIE['lcc_auth_token'] ?? '' ) );
        }
        return $token;
    }

    private function set_auth_token( string $token ): void {
        setcookie( 'lesuto_auth_token', $token, [
            'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly'  => true,
            'samesite' => 'Lax',
        ] );
        // No `lesuto_logged_in` flag here: this token comes from an anonymous session, and a
        // signed-in flag must come only from the SDK's confirmed /auth/me.
    }

    // ── Hub Store Follow Handlers ──

    public function ajax_get_store_info(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        $data = $this->authed_graphql(
            '{ activeChannel { id token } }'
        );

        $channel = $data['activeChannel'] ?? null;

        if ( ! $channel ) {
            wp_send_json_error( [ 'message' => __( 'Unable to get store info.', 'lesuto-chameleon-commerce' ) ] );
        }

        $channel_id = $channel['id'];
        $count_data = $this->authed_graphql(
            'query($id: ID!) { storeFollowerCount(channelId: $id) }',
            [ 'id' => $channel_id ]
        );

        wp_send_json_success( [
            'channelId'     => $channel_id,
            'followerCount' => $count_data['storeFollowerCount'] ?? 0,
        ] );
    }

    public function ajax_follow_store(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        $channel_id = sanitize_text_field( wp_unslash( $_POST['channelId'] ?? '' ) );
        if ( empty( $channel_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Channel ID is required.', 'lesuto-chameleon-commerce' ) ] );
        }

        $data = $this->authed_graphql(
            'mutation($id: ID!) { followStore(channelId: $id) }',
            [ 'id' => $channel_id ]
        );

        if ( ! $data || ! ( $data['followStore'] ?? false ) ) {
            wp_send_json_error( [ 'message' => __( 'Please sign in to follow this store.', 'lesuto-chameleon-commerce' ) ] );
        }

        wp_send_json_success( [
            'following' => true,
            'message'   => __( 'You are now following this store!', 'lesuto-chameleon-commerce' ),
        ] );
    }

    public function ajax_unfollow_store(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        $channel_id = sanitize_text_field( wp_unslash( $_POST['channelId'] ?? '' ) );
        if ( empty( $channel_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Channel ID is required.', 'lesuto-chameleon-commerce' ) ] );
        }

        $this->authed_graphql(
            'mutation($id: ID!) { unfollowStore(channelId: $id) }',
            [ 'id' => $channel_id ]
        );

        wp_send_json_success( [
            'following' => false,
            'message'   => __( 'Unfollowed this store.', 'lesuto-chameleon-commerce' ),
        ] );
    }

    public function ajax_check_follow(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        $channel_id = sanitize_text_field( wp_unslash( $_POST['channelId'] ?? '' ) );
        if ( empty( $channel_id ) ) {
            wp_send_json_success( [ 'following' => false ] );
            return;
        }

        $data = $this->authed_graphql(
            'query($id: ID!) { isFollowingStore(channelId: $id) }',
            [ 'id' => $channel_id ]
        );

        wp_send_json_success( [
            'following' => $data['isFollowingStore'] ?? false,
        ] );
    }
}
