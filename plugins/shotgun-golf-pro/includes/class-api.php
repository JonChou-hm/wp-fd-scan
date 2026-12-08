<?php

/**
 * REST API Endpoints & Payment Processing
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class WP_Charity_Golf_API {
    public static function init() : void {
        add_action( 'rest_api_init', [__CLASS__, 'register_rest_routes'] );
    }

    public static function register_rest_routes() : void {
        register_rest_route( 'golf/v1', '/create-payment-intent', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_create_payment_intent'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ] );
        register_rest_route( 'golf/v1', '/create-paypal-order', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_create_paypal_order'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ] );
        register_rest_route( 'golf/v1', '/capture-paypal-order', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_capture_paypal_order'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ] );
        register_rest_route( 'golf/v1', '/confirm-registration', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_confirm_registration'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ] );
        register_rest_route( 'golf/v1', '/upload-logo', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_upload_logo'],
            'permission_callback' => [__CLASS__, 'permission_admin'],
        ] );
        register_rest_route( 'golf/v1', '/stripe-webhook', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_stripe_webhook'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ] );
        register_rest_route( 'golf/v1', '/waitlist', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_waitlist_submission'],
            'permission_callback' => [__CLASS__, 'permission_public'],
        ] );
    }

    /**
     * Resolve the client IP address with reverse proxy / Cloudflare header awareness and strict IP validation
     */
    public static function get_client_ip() : string {
        $raw_remote = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1' ) );
        $ip = ( filter_var( $raw_remote, FILTER_VALIDATE_IP ) ? $raw_remote : '127.0.0.1' );
        if ( !empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
            $candidate = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
            if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
                $ip = $candidate;
            }
        } elseif ( !empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $raw_forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
            $parts = explode( ',', $raw_forwarded );
            $candidate = trim( $parts[0] );
            if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
                $ip = $candidate;
            }
        }
        return ( filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '127.0.0.1' );
    }

    /**
     * Public permission callback for REST API routes.
     * Allows all users (including unauthenticated) to access the endpoint.
     * If a REST nonce is supplied, it must be valid.
     */
    public static function permission_public( WP_REST_Request $request ) : bool {
        $nonce = $request->get_header( 'X-WP-Nonce' );
        // If a nonce is provided, verify it. Absence is allowed for public endpoints.
        if ( $nonce && !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return false;
        }
        return true;
    }

    /**
     * Admin permission callback for REST API routes.
     * Restricts access to users with the 'manage_options' capability (typically admins).
     * Requires a valid REST nonce for added CSRF protection.
     */
    public static function permission_admin( WP_REST_Request $request ) : bool {
        if ( !current_user_can( 'manage_options' ) ) {
            return false;
        }
        $nonce = $request->get_header( 'X-WP-Nonce' );
        return $nonce && wp_verify_nonce( $nonce, 'wp_rest' );
    }

    /**
     * Check IP-based sliding rate limit using WordPress transients
     * Returns a 429 WP_REST_Response if limit reached, or null if allowed.
     */
    public static function check_rate_limit( string $action, int $default_max = 10, int $default_window = 600 ) : ?WP_REST_Response {
        // Logged-in administrators bypass rate limits for testing & operational convenience
        if ( current_user_can( 'manage_options' ) ) {
            return null;
        }
        $ip = self::get_client_ip();
        $params = apply_filters(
            'shotgun_golf_rate_limit_params',
            [
                'max'    => $default_max,
                'window' => $default_window,
            ],
            $action,
            $ip
        );
        $max = max( 1, absint( $params['max'] ?? $default_max ) );
        $window = max( 10, absint( $params['window'] ?? $default_window ) );
        $transient_key = 'shotgun_rl_' . sanitize_key( $action ) . '_' . md5( $ip );
        $attempts = (int) get_transient( $transient_key );
        if ( $attempts >= $max ) {
            $minutes_wait = max( 1, ceil( $window / 60 ) );
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( sprintf(
                    '[Shotgun Golf Pro Security] Rate limit exceeded on route "%s" by IP %s (%d attempts in %ds window). HTTP 429 returned.',
                    $action,
                    $ip,
                    $attempts,
                    $window
                ) );
            }
            $response = new WP_REST_Response([
                'success'     => false,
                'error'       => sprintf( 
                    /* translators: 1: number of minutes to wait, 2: plural suffix 's' or empty */
                    esc_html__( 'Too many requests. Please wait %1$d minute%2$s before trying again.', 'shotgun-golf-pro' ),
                    (int) $minutes_wait,
                    ( $minutes_wait > 1 ? 's' : '' )
                 ),
                'retry_after' => $window,
            ], 429);
            $response->header( 'Retry-After', (string) $window );
            return $response;
        }
        set_transient( $transient_key, $attempts + 1, $window );
        return null;
    }

    /**
     * Anti-bot honeypot evaluation
     * Returns true if bot detected, false if human
     */
    public static function is_honeypot_triggered( array $params ) : bool {
        if ( !empty( $params['golf_verification_hp'] ) ) {
            $ip = self::get_client_ip();
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( sprintf( '[Shotgun Golf Pro Security] Spam bot honeypot trap triggered by IP %s.', $ip ) );
            }
            return true;
        }
        return false;
    }

    /**
     * Native lightweight Stripe API client using WordPress HTTP API
     */
    public static function call_stripe_api(
        string $endpoint,
        array $data = [],
        string $method = 'POST',
        string $secret_key = ''
    ) : array {
        if ( empty( $secret_key ) ) {
            $settings = get_option( 'shotgun_pro_golf_settings', [] );
            $is_test = !empty( $settings['test_mode'] );
            $secret_key = ( $is_test ? $settings['stripe_test_sk'] ?? '' : $settings['stripe_live_sk'] ?? '' );
        }
        if ( empty( $secret_key ) ) {
            return [
                'error' => 'Stripe secret key is not configured.',
            ];
        }
        $url = 'https://api.stripe.com/v1/' . ltrim( $endpoint, '/' );
        $args = [
            'method'  => $method,
            'headers' => [
                'Authorization' => 'Bearer ' . $secret_key,
            ],
            'timeout' => 15,
        ];
        if ( $method === 'POST' ) {
            $args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            $args['body'] = http_build_query( $data );
        }
        $response = wp_remote_request( $url, $args );
        if ( is_wp_error( $response ) ) {
            return [
                'error' => $response->get_error_message(),
            ];
        }
        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( $code < 200 || $code >= 300 ) {
            $msg = $body['error']['message'] ?? 'Stripe API error HTTP ' . $code;
            return [
                'error' => $msg,
            ];
        }
        return ( $body ?: [] );
    }

    /**
     * Native Stripe webhook signature verification (HMAC-SHA256 with replay tolerance)
     */
    public static function verify_stripe_signature( string $payload, string $sig_header, string $secret ) : bool {
        if ( empty( $sig_header ) || empty( $secret ) ) {
            return false;
        }
        $items = explode( ',', $sig_header );
        $timestamp = null;
        $signatures = [];
        foreach ( $items as $item ) {
            $parts = explode( '=', trim( $item ), 2 );
            if ( count( $parts ) === 2 ) {
                if ( $parts[0] === 't' ) {
                    $timestamp = $parts[1];
                } elseif ( $parts[0] === 'v1' ) {
                    $signatures[] = $parts[1];
                }
            }
        }
        if ( !$timestamp || empty( $signatures ) ) {
            return false;
        }
        // Replay attack prevention: Allow up to 5 minutes clock skew
        if ( abs( time() - (int) $timestamp ) > 300 ) {
            return false;
        }
        $signed_payload = $timestamp . '.' . $payload;
        $expected_sig = hash_hmac( 'sha256', $signed_payload, $secret );
        foreach ( $signatures as $sig ) {
            if ( hash_equals( $expected_sig, $sig ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Endpoint: Create Stripe Payment Intent or Sandbox Intent
     */
    public static function handle_create_payment_intent( WP_REST_Request $request ) : WP_REST_Response {
        $raw_nonce = $request->get_header( 'x_wp_nonce' );
        $nonce = ( $raw_nonce ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '' );
        if ( $nonce && !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_REST_Response([
                'error' => 'Security check failed. Please refresh the page.',
            ], 403);
        }
        if ( !Shotgun_Pro_Gate::can_accept_online_payments() ) {
            return new WP_REST_Response([
                'error'       => __( 'Online credit card processing requires an active Shotgun Golf Pro license.', 'shotgun-golf-pro' ),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }
        return new WP_REST_Response([
            'error' => 'Stripe secret key not configured in settings.',
        ], 500);
    }

    /**
     * Endpoint: Create PayPal Order (Pro Only)
     */
    public static function handle_create_paypal_order( WP_REST_Request $request ) : WP_REST_Response {
        $raw_nonce = $request->get_header( 'x_wp_nonce' );
        $nonce = ( $raw_nonce ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '' );
        if ( $nonce && !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_REST_Response([
                'error' => 'Security check failed. Please refresh the page.',
            ], 403);
        }
        if ( !Shotgun_Pro_Gate::can_accept_online_payments() ) {
            return new WP_REST_Response([
                'error'       => __( 'Online PayPal processing requires an active Shotgun Golf Pro license.', 'shotgun-golf-pro' ),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }
        return new WP_REST_Response([
            'error' => __( 'Online PayPal processing requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
        ], 403);
    }

    /**
     * Endpoint: Capture PayPal Order (Pro Only)
     */
    public static function handle_capture_paypal_order( WP_REST_Request $request ) : WP_REST_Response {
        $raw_nonce = $request->get_header( 'x_wp_nonce' );
        $nonce = ( $raw_nonce ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '' );
        if ( $nonce && !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_REST_Response([
                'error' => 'Security check failed. Please refresh the page.',
            ], 403);
        }
        if ( !Shotgun_Pro_Gate::can_accept_online_payments() ) {
            return new WP_REST_Response([
                'error'       => __( 'Online PayPal processing requires an active Shotgun Golf Pro license.', 'shotgun-golf-pro' ),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }
        return new WP_REST_Response([
            'error' => __( 'Online PayPal processing requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
        ], 403);
    }

    /**
     * Endpoint: Confirm Registration & Store Roster / Sponsor
     */
    public static function handle_confirm_registration( WP_REST_Request $request ) : WP_REST_Response {
        $raw_nonce = $request->get_header( 'x_wp_nonce' );
        $nonce = ( $raw_nonce ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '' );
        if ( $nonce && !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_REST_Response([
                'error' => 'Security check failed. Please refresh the page.',
            ], 403);
        }
        $data = ( $request->get_json_params() ?: $request->get_params() );
        if ( self::is_honeypot_triggered( $data ) ) {
            return new WP_REST_Response([
                'error' => __( 'Verification check failed.', 'shotgun-golf-pro' ),
            ], 400);
        }
        $rate_limit = self::check_rate_limit( 'confirm_registration', 10, 600 );
        if ( $rate_limit !== null ) {
            return $rate_limit;
        }
        $event_id = absint( $data['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id() );
        $pkg_id = sanitize_key( $data['package_id'] ?? '' );
        $packages = WP_Charity_Golf_CPT::get_event_packages( $event_id );
        if ( !isset( $packages[$pkg_id] ) ) {
            return new WP_REST_Response([
                'error' => 'Invalid package',
            ], 400);
        }
        $package = $packages[$pkg_id];
        $reg_closed = WP_Charity_Golf_CPT::is_registration_closed( $event_id );
        if ( !empty( $reg_closed['closed'] ) ) {
            return new WP_REST_Response([
                'error' => $reg_closed['reason'],
            ], 400);
        }
        // Capacity & Tier Inventory check
        $stats = WP_Charity_Golf_CPT::get_event_stats( $event_id );
        $pkg_max = absint( $package['max_qty'] ?? 0 );
        $pkg_taken = absint( $stats['package_counts'][$pkg_id] ?? 0 );
        if ( $pkg_max > 0 && $pkg_taken >= $pkg_max ) {
            return new WP_REST_Response([
                'error' => sprintf( 
                    /* translators: %s: package or sponsorship tier name */
                    esc_html__( 'Sorry, all available spots for %s have been claimed.', 'shotgun-golf-pro' ),
                    $package['name']
                 ),
            ], 400);
        }
        $pkg_players = (int) ($package['players'] ?? 0);
        if ( $pkg_players > 0 ) {
            $avail = (int) $stats['available_slots'];
            if ( $avail <= 0 || $pkg_players > $avail ) {
                return new WP_REST_Response([
                    'error' => sprintf( 
                        /* translators: %d: number of open golfer spots remaining */
                        esc_html__( 'Tournament player capacity is full! Only %d golfer spot(s) remain open for this event.', 'shotgun-golf-pro' ),
                        max( 0, $avail )
                     ),
                ], 400);
            }
        }
        $purchaser_name = sanitize_text_field( $data['purchaser_name'] ?? '' );
        $purchaser_email = strtolower( sanitize_email( $data['purchaser_email'] ?? '' ) );
        $purchaser_phone = sanitize_text_field( $data['purchaser_phone'] ?? '' );
        $company_name = sanitize_text_field( $data['company_name'] ?? '' );
        $website_url = esc_url_raw( $data['website_url'] ?? '' );
        $logo_id = absint( $data['logo_attachment_id'] ?? 0 );
        $payment_method = sanitize_key( $data['payment_method'] ?? 'stripe' );
        $stripe_intent_id = sanitize_text_field( $data['stripe_intent_id'] ?? '' );
        $paypal_order_id = sanitize_text_field( $data['paypal_order_id'] ?? '' );
        $addons_summary = WP_Charity_Golf_CPT::calculate_addons_summary( $event_id, $data );
        $extra_mulligans = $addons_summary['extra_mulligans'];
        $extra_raffles = $addons_summary['extra_raffles'];
        $addons_total = $addons_summary['total_cost'];
        $purchased_addons = $addons_summary['items'];
        // Liability Waiver verification
        $waiver_config = WP_Charity_Golf_CPT::get_event_waiver_config( $event_id );
        if ( !empty( $waiver_config['required'] ) && empty( $data['liability_waiver'] ) ) {
            return new WP_REST_Response([
                'error' => __( 'You must review and agree to the tournament liability and player participation waiver before registering.', 'shotgun-golf-pro' ),
            ], 400);
        }
        // Super Ticket Upsell check
        $upsell_config = WP_Charity_Golf_CPT::get_event_upsell_config( $event_id );
        $has_upsell = !empty( $data['super_ticket_upsell'] ) && !empty( $upsell_config['enabled'] );
        $upsell_price = ( $has_upsell ? floatval( $upsell_config['price'] ) : 0.0 );
        $upsell_mulligans = ( $has_upsell ? intval( $upsell_config['mulligans'] ) : 0 );
        $upsell_raffles = ( $has_upsell ? intval( $upsell_config['raffles'] ) : 0 );
        $total_mulligans = $package['mulligans'] + $extra_mulligans + $upsell_mulligans;
        $total_raffles = $package['raffle_tickets'] + $extra_raffles + $upsell_raffles;
        // Apparel Add-On calculation
        $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config( $event_id );
        $paid_shirts = 0;
        if ( $apparel_config['mode'] === 'addon' ) {
            if ( !empty( $data['players'] ) && is_array( $data['players'] ) ) {
                foreach ( $data['players'] as $p ) {
                    if ( !empty( $p['buy_shirt'] ) ) {
                        $paid_shirts++;
                    }
                }
            } elseif ( isset( $data['apparel_count'] ) ) {
                $paid_shirts = max( 0, absint( $data['apparel_count'] ) );
            }
        }
        $apparel_total = $paid_shirts * floatval( $apparel_config['price'] );
        // Calculate amount paid or due with optional donor fee offset
        $base_total = (float) $package['price'] + $upsell_price + $apparel_total + $addons_total;
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $fee_offset_enabled = !isset( $settings['enable_fee_offset'] ) || !empty( $settings['enable_fee_offset'] );
        $is_online_payment = in_array( $payment_method, ['stripe', 'paypal'], true );
        $fee_covered = !empty( $data['fee_covered'] ) && $fee_offset_enabled && $is_online_payment;
        $fee_percent = floatval( $settings['fee_offset_percent'] ?? 3.0 );
        $fee_amount = ( $fee_covered ? round( $base_total * ($fee_percent / 100), 2 ) : 0.0 );
        $amount_paid = $base_total + $fee_amount;
        $is_test = !empty( $settings['test_mode'] );
        $secret_key = ( $is_test ? $settings['stripe_test_sk'] ?? '' : $settings['stripe_live_sk'] ?? '' );
        // 1. Check / Offline RSVP
        if ( $payment_method === 'check' || $payment_method === 'offline' ) {
            $payment_status = 'pending_check';
            $transaction_id = 'CHECK_' . strtoupper( wp_generate_password( 8, false ) );
        } elseif ( $payment_method === 'paypal' ) {
            // 2. PayPal Online Checkout
            if ( !Shotgun_Pro_Gate::can_accept_online_payments() ) {
                return new WP_REST_Response([
                    'error' => __( 'Online PayPal processing requires an active Shotgun Golf Pro license.', 'shotgun-golf-pro' ),
                ], 403);
            }
            if ( empty( $paypal_order_id ) ) {
                return new WP_REST_Response([
                    'error' => __( 'PayPal order ID is missing.', 'shotgun-golf-pro' ),
                ], 400);
            }
            $is_sandbox_paypal = strpos( $paypal_order_id, 'mock_' ) === 0 || strpos( $paypal_order_id, 'SANDBOX_' ) === 0;
            if ( $is_sandbox_paypal ) {
                if ( !$is_test ) {
                    return new WP_REST_Response([
                        'error' => 'Sandbox PayPal orders are not allowed when live mode is active.',
                    ], 403);
                }
                $payment_status = 'paid';
                $transaction_id = $paypal_order_id;
            } else {
                $capture_check = WP_Charity_Golf_PayPal::capture_order( $paypal_order_id );
                // If it was already captured earlier on client-side onApprove, continue, otherwise check error
                if ( !empty( $capture_check['error'] ) && strpos( $capture_check['error'], 'ORDER_ALREADY_CAPTURED' ) === false ) {
                    return new WP_REST_Response([
                        'error' => 'PayPal verification error: ' . $capture_check['error'],
                    ], 400);
                }
                $payment_status = 'paid';
                $transaction_id = $paypal_order_id;
            }
        } else {
            // 3. Stripe Credit Card
            if ( !Shotgun_Pro_Gate::can_accept_online_payments() ) {
                return new WP_REST_Response([
                    'error' => __( 'Online credit card processing requires an active Shotgun Golf Pro license.', 'shotgun-golf-pro' ),
                ], 403);
            }
            $is_sandbox_intent = empty( $stripe_intent_id ) || strpos( $stripe_intent_id, 'mock_' ) === 0 || strpos( $stripe_intent_id, 'SANDBOX_' ) === 0;
            if ( $is_sandbox_intent ) {
                if ( !$is_test ) {
                    return new WP_REST_Response([
                        'error' => 'Sandbox payments are not allowed when live mode is active.',
                    ], 403);
                }
                $payment_status = 'paid';
                $stripe_intent_id = ( $stripe_intent_id ?: 'SANDBOX_' . uniqid() );
                $transaction_id = $stripe_intent_id;
            } else {
                if ( empty( $secret_key ) ) {
                    return new WP_REST_Response([
                        'error' => 'Payment processor configuration missing.',
                    ], 500);
                }
                $intent_check = self::call_stripe_api(
                    'payment_intents/' . urlencode( $stripe_intent_id ),
                    [],
                    'GET',
                    $secret_key
                );
                if ( !empty( $intent_check['error'] ) ) {
                    return new WP_REST_Response([
                        'error' => 'Unable to verify payment with Stripe: ' . $intent_check['error'],
                    ], 400);
                }
                $intent_status = $intent_check['status'] ?? '';
                $intent_amount = (int) ($intent_check['amount'] ?? 0);
                $expected_amount = (int) round( $amount_paid * 100 );
                if ( !in_array( $intent_status, ['succeeded', 'processing'], true ) ) {
                    return new WP_REST_Response([
                        'error' => 'Payment has not been completed. Status: ' . $intent_status,
                    ], 400);
                }
                if ( $intent_amount < $expected_amount ) {
                    return new WP_REST_Response([
                        'error' => sprintf( 'Payment amount mismatch. Expected $%s, received $%s.', number_format( $amount_paid, 2 ), number_format( $intent_amount / 100, 2 ) ),
                    ], 400);
                }
                $payment_status = ( $intent_status === 'succeeded' ? 'paid' : 'pending' );
                $transaction_id = $stripe_intent_id;
            }
        }
        // Sanitize player roster with dietary preferences and notes
        $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config( $event_id );
        $raw_players = $data['players'] ?? [];
        $players = [];
        if ( is_array( $raw_players ) ) {
            foreach ( $raw_players as $p ) {
                if ( !empty( $p['name'] ) ) {
                    $players[] = [
                        'name'      => sanitize_text_field( $p['name'] ),
                        'email'     => sanitize_email( $p['email'] ?? '' ),
                        'handicap'  => sanitize_text_field( $p['handicap'] ?? '' ),
                        'shirt'     => ( $apparel_config['mode'] === 'none' ? '' : sanitize_text_field( $p['shirt'] ?? '' ) ),
                        'buy_shirt' => ( !empty( $p['buy_shirt'] ) ? 1 : 0 ),
                        'dietary'   => ( $dietary_config['enabled'] ? sanitize_text_field( $p['dietary'] ?? 'standard' ) : 'standard' ),
                        'notes'     => sanitize_text_field( $p['notes'] ?? '' ),
                    ];
                }
            }
        }
        $reg_title = sprintf(
            '%s - %s (%s)',
            ( $company_name ?: $purchaser_name ),
            $package['name'],
            gmdate( 'M j, Y' )
        );
        // 1. Insert golf_registration post
        $reg_id = wp_insert_post( [
            'post_title'  => $reg_title,
            'post_status' => 'publish',
            'post_type'   => 'golf_registration',
        ] );
        if ( is_wp_error( $reg_id ) || !$reg_id ) {
            return new WP_REST_Response([
                'error' => 'Failed to record registration.',
            ], 500);
        }
        // Save registration meta
        update_post_meta( $reg_id, '_golf_event_id', $event_id );
        update_post_meta( $reg_id, '_golf_package_id', $pkg_id );
        update_post_meta( $reg_id, '_golf_is_sponsor', !empty( $package['is_sponsor'] ) );
        update_post_meta( $reg_id, '_golf_amount_paid', $amount_paid );
        update_post_meta( $reg_id, '_golf_net_amount', $base_total );
        update_post_meta( $reg_id, '_golf_fee_covered', ( $fee_covered ? 1 : 0 ) );
        update_post_meta( $reg_id, '_golf_fee_amount', $fee_amount );
        update_post_meta( $reg_id, '_golf_payment_status', $payment_status );
        update_post_meta( $reg_id, '_golf_payment_method', $payment_method );
        update_post_meta( $reg_id, '_golf_transaction_id', $transaction_id );
        update_post_meta( $reg_id, '_golf_stripe_intent_id', ( $stripe_intent_id ?: $transaction_id ) );
        update_post_meta( $reg_id, '_golf_paypal_order_id', $paypal_order_id );
        update_post_meta( $reg_id, '_golf_purchaser_name', $purchaser_name );
        update_post_meta( $reg_id, '_golf_purchaser_email', $purchaser_email );
        update_post_meta( $reg_id, '_golf_purchaser_phone', $purchaser_phone );
        update_post_meta( $reg_id, '_golf_purchaser_company', $company_name );
        if ( $logo_id ) {
            update_post_meta( $reg_id, '_golf_logo_attachment_id', $logo_id );
        }
        update_post_meta( $reg_id, '_golf_mulligans', $total_mulligans );
        update_post_meta( $reg_id, '_golf_mulligans_count', $total_mulligans );
        update_post_meta( $reg_id, '_golf_raffle_tickets', $total_raffles );
        update_post_meta( $reg_id, '_golf_raffle_count', $total_raffles );
        update_post_meta( $reg_id, '_golf_upsell_purchased', ( $has_upsell ? 1 : 0 ) );
        update_post_meta( $reg_id, '_golf_upsell_price', $upsell_price );
        update_post_meta( $reg_id, '_golf_apparel_purchased', $paid_shirts );
        update_post_meta( $reg_id, '_golf_apparel_total', $apparel_total );
        update_post_meta( $reg_id, '_golf_addons_purchased', $purchased_addons );
        update_post_meta( $reg_id, '_golf_waiver_agreed', ( !empty( $data['liability_waiver'] ) ? 1 : 0 ) );
        if ( !empty( $data['liability_waiver'] ) ) {
            update_post_meta( $reg_id, '_golf_waiver_timestamp', current_time( 'mysql' ) );
        }
        update_post_meta( $reg_id, '_golf_checked_in', 0 );
        update_post_meta( $reg_id, '_golf_roster_data', [
            'team_name' => ( $company_name ?: $purchaser_name . ' Team' ),
            'players'   => $players,
        ] );
        // 2. If Sponsorship, create or update golf_sponsor post
        $sponsor_id = 0;
        if ( !empty( $package['is_sponsor'] ) && ($company_name || $purchaser_name) ) {
            $sponsor_name = ( $company_name ?: $purchaser_name );
            $sponsor_id = wp_insert_post( [
                'post_title'  => $sponsor_name,
                'post_status' => 'publish',
                'post_type'   => 'golf_sponsor',
            ] );
            if ( $sponsor_id && !is_wp_error( $sponsor_id ) ) {
                update_post_meta( $sponsor_id, '_golf_event_id', $event_id );
                update_post_meta( $sponsor_id, '_golf_sponsor_tier', $pkg_id );
                update_post_meta( $sponsor_id, '_golf_sponsor_website', $website_url );
                update_post_meta( $sponsor_id, '_golf_sponsor_priority', 10 );
                update_post_meta( $sponsor_id, '_golf_registration_id', $reg_id );
                if ( $logo_id ) {
                    set_post_thumbnail( $sponsor_id, $logo_id );
                }
            }
        }
        // Generate Token & Magic Link
        $token = WP_Charity_Golf_Foursome_Portal::get_edit_token( $reg_id );
        $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link( $reg_id );
        $slot_count = ( !empty( $package['players'] ) ? (int) $package['players'] : 4 );
        $tax = WP_Charity_Golf_CPT::get_tax_substantiation( $amount_paid, $slot_count );
        // Invalidate event stats cache so capacity immediately reflects new registration
        WP_Charity_Golf_CPT::invalidate_event_stats_cache( $event_id );
        // Send confirmation email
        self::send_confirmation_emails(
            $reg_id,
            $event_id,
            $package,
            $purchaser_name,
            $purchaser_email,
            $amount_paid,
            $players,
            $magic_link,
            $tax,
            $payment_method,
            $payment_status,
            $fee_amount,
            $has_upsell,
            $upsell_config
        );
        return new WP_REST_Response([
            'success'            => true,
            'registration_id'    => $reg_id,
            'sponsor_id'         => $sponsor_id,
            'token'              => $token,
            'magic_link'         => $magic_link,
            'pdf_receipt_url'    => ( class_exists( 'WP_Charity_Golf_PDF_Receipt' ) && Shotgun_Pro_Gate::can_use_pdf_receipts() ? WP_Charity_Golf_PDF_Receipt::get_pdf_download_url( $reg_id, $token ) : '' ),
            'tax_substantiation' => $tax,
            'payment_status'     => $payment_status,
            'payment_method'     => $payment_method,
            'message'            => ( $payment_status === 'pending_check' ? __( 'Registration reserved! Please remit check payment per instructions.', 'shotgun-golf-pro' ) : __( 'Registration successfully confirmed! See you on the green.', 'shotgun-golf-pro' ) ),
        ], 200);
    }

    /**
     * Endpoint: Handle Logo Upload (Secured & Validated)
     */
    public static function handle_upload_logo( WP_REST_Request $request ) : WP_REST_Response {
        $raw_nonce = $request->get_header( 'x_wp_nonce' );
        $nonce = ( $raw_nonce ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '' );
        if ( $nonce && !wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_REST_Response([
                'error' => 'Security check failed. Please refresh the page.',
            ], 403);
        }
        // IP Rate Limiting: Max 15 uploads per hour
        $rate_limit = self::check_rate_limit( 'upload_logo', 15, 3600 );
        if ( $rate_limit !== null ) {
            return $rate_limit;
        }
        if ( empty( $_FILES['logo'] ) || empty( $_FILES['logo']['tmp_name'] ) ) {
            return new WP_REST_Response([
                'error' => 'No logo file uploaded.',
            ], 400);
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via size check and wp_check_filetype below.
        $file = $_FILES['logo'];
        // Maximum 5MB
        if ( $file['size'] > 5 * 1024 * 1024 ) {
            return new WP_REST_Response([
                'error' => 'Logo file exceeds the 5MB size limit.',
            ], 400);
        }
        // Extension validation
        $file_info = wp_check_filetype( basename( $file['name'] ) );
        $ext = strtolower( $file_info['ext'] ?? '' );
        $allowed_exts = [
            'jpg',
            'jpeg',
            'png',
            'webp'
        ];
        // Only allow SVG for authenticated users with upload_files capability to prevent Stored XSS/XXE
        if ( $ext === 'svg' && current_user_can( 'upload_files' ) ) {
            $allowed_exts[] = 'svg';
        }
        if ( !in_array( $ext, $allowed_exts, true ) ) {
            return new WP_REST_Response([
                'error' => __( 'Invalid file format. Please upload JPG, PNG, or WebP.', 'shotgun-golf-pro' ),
            ], 400);
        }
        // Real MIME type validation
        if ( function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime = ( $finfo ? finfo_file( $finfo, $file['tmp_name'] ) : $file_info['type'] );
        } elseif ( function_exists( 'mime_content_type' ) ) {
            $mime = mime_content_type( $file['tmp_name'] );
        } else {
            $mime = $file_info['type'];
        }
        $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
        if ( $ext === 'svg' ) {
            $allowed_mimes[] = 'image/svg+xml';
        }
        if ( !in_array( $mime, $allowed_mimes, true ) ) {
            return new WP_REST_Response([
                'error' => 'File content does not match allowed image formats.',
            ], 400);
        }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $attachment_id = media_handle_upload( 'logo', 0 );
        if ( is_wp_error( $attachment_id ) ) {
            return new WP_REST_Response([
                'error' => $attachment_id->get_error_message(),
            ], 500);
        }
        $image_url = ( wp_get_attachment_image_url( $attachment_id, 'medium_large' ) ?: wp_get_attachment_url( $attachment_id ) );
        return new WP_REST_Response([
            'success'       => true,
            'attachment_id' => $attachment_id,
            'image_url'     => $image_url,
        ], 200);
    }

    /**
     * Endpoint: Stripe Webhook Listener (Native Signature Verification)
     */
    public static function handle_stripe_webhook( WP_REST_Request $request ) : WP_REST_Response {
        $payload = $request->get_body();
        $sig_header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '' ) );
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $secret = $settings['stripe_webhook_secret'] ?? '';
        if ( !empty( $secret ) ) {
            if ( !self::verify_stripe_signature( $payload, $sig_header, $secret ) ) {
                return new WP_REST_Response([
                    'error' => 'Invalid webhook signature.',
                ], 400);
            }
            $event = json_decode( $payload, true );
            if ( !empty( $event['type'] ) && $event['type'] === 'payment_intent.succeeded' ) {
                $intent = $event['data']['object'] ?? [];
                $intent_id = $intent['id'] ?? '';
                if ( $intent_id ) {
                    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                    $existing = get_posts( [
                        'post_type'      => 'golf_registration',
                        'meta_key'       => '_golf_stripe_intent_id',
                        'meta_value'     => $intent_id,
                        'posts_per_page' => 1,
                    ] );
                    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                    if ( !empty( $existing ) ) {
                        update_post_meta( $existing[0]->ID, '_golf_payment_status', 'paid' );
                    }
                }
            }
        }
        return new WP_REST_Response([
            'received' => true,
        ], 200);
    }

    /**
     * Branded Responsive Confirmation Email & 501(c)(3) Tax Receipt Dispatcher
     */
    private static function send_confirmation_emails(
        int $reg_id,
        int $event_id,
        array $package,
        string $name,
        string $email,
        float $amount,
        array $players,
        string $magic_link = '',
        array $tax = [],
        string $payment_method = 'stripe',
        string $payment_status = 'paid',
        float $fee_amount = 0.0,
        bool $has_upsell = false,
        array $upsell_config = []
    ) : void {
        if ( empty( $email ) ) {
            return;
        }
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $event_date = get_post_meta( $event_id, '_golf_event_date', true );
        $course = ( get_post_meta( $event_id, '_golf_course_name', true ) ?: __( 'Tournament Course', 'shotgun-golf-pro' ) );
        $address = get_post_meta( $event_id, '_golf_course_address', true );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $subject = ( $payment_status === 'pending_check' ? sprintf( 
            /* translators: %s: event title */
            __( 'Registration Reserved (Check Payment Due): %s', 'shotgun-golf-pro' ),
            $event_title
         ) : sprintf( 
            /* translators: %s: event title */
            __( 'Registration Confirmed & 501(c)(3) Receipt: %s', 'shotgun-golf-pro' ),
            $event_title
         ) );
        $calendar_html = ( class_exists( 'WP_Charity_Golf_Calendar' ) ? WP_Charity_Golf_Calendar::render_email_calendar_block(
            $event_id,
            $reg_id,
            $primary,
            $accent
        ) : '' );
        // Line Items Calculation
        $pkg_price = (float) ($package['price'] ?? 0);
        $upsell_price = ( $has_upsell && !empty( $upsell_config['price'] ) ? floatval( $upsell_config['price'] ) : 0.0 );
        $total_base = $amount - $fee_amount;
        $spots_label = ( !empty( $package['players'] ) ? sprintf( 
            /* translators: %d: number of golfer spots */
            esc_html__( '%d Golfer Spots Included', 'shotgun-golf-pro' ),
            (int) $package['players']
         ) : esc_html__( 'Non-Playing Sponsorship Tier', 'shotgun-golf-pro' ) );
        $items = [[
            'title'     => $package['name'] ?? __( 'Tournament Package', 'shotgun-golf-pro' ),
            'subtitle'  => $spots_label,
            'amount'    => $pkg_price,
            'highlight' => false,
        ]];
        if ( $has_upsell && $upsell_price > 0 ) {
            $u_title = ( !empty( $upsell_config['title'] ) ? $upsell_config['title'] : __( 'Super Ticket Player Bundle', 'shotgun-golf-pro' ) );
            $u_mull = (int) ($upsell_config['mulligans'] ?? 2);
            $u_raf = (int) ($upsell_config['raffles'] ?? 5);
            $items[] = [
                'title'     => '★ ' . $u_title,
                'subtitle'  => sprintf( 
                    /* translators: 1: mulligan count, 2: raffle ticket count */
                    __( 'Includes %1$d Mulligans & %2$d Raffle Tickets', 'shotgun-golf-pro' ),
                    $u_mull,
                    $u_raf
                 ),
                'amount'    => $upsell_price,
                'highlight' => true,
            ];
        }
        $purchased_addons = get_post_meta( $reg_id, '_golf_addons_purchased', true );
        if ( !empty( $purchased_addons ) && is_array( $purchased_addons ) ) {
            foreach ( $purchased_addons as $pa ) {
                $pa_qty = max( 1, absint( $pa['qty'] ?? 1 ) );
                $pa_title = sanitize_text_field( $pa['title'] ?? '' );
                $pa_sub = floatval( $pa['subtotal'] ?? 0 );
                if ( $pa_title && $pa_sub > 0 ) {
                    $items[] = [
                        'title'     => $pa_qty . 'x ' . $pa_title,
                        'subtitle'  => __( 'Tournament Perk / Add-On', 'shotgun-golf-pro' ),
                        'amount'    => $pa_sub,
                        'highlight' => false,
                    ];
                }
            }
        }
        $apparel_qty = absint( get_post_meta( $reg_id, '_golf_apparel_purchased', true ) );
        $apparel_total = floatval( get_post_meta( $reg_id, '_golf_apparel_total', true ) );
        if ( $apparel_qty > 0 && $apparel_total > 0 ) {
            $apparel_cfg = WP_Charity_Golf_CPT::get_event_apparel_config( $event_id );
            $items[] = [
                'title'     => $apparel_qty . 'x ' . ($apparel_cfg['title'] ?? __( 'Official Tournament Polo', 'shotgun-golf-pro' )),
                'subtitle'  => __( 'Tournament Apparel Add-On', 'shotgun-golf-pro' ),
                'amount'    => $apparel_total,
                'highlight' => false,
            ];
        }
        if ( $fee_amount > 0 ) {
            $items[] = [
                'title'     => __( 'Donor Fee Offset Contribution', 'shotgun-golf-pro' ),
                'subtitle'  => __( 'Thank you for covering transaction fees so 100% of your gift goes to our cause!', 'shotgun-golf-pro' ),
                'amount'    => $fee_amount,
                'highlight' => true,
            ];
        }
        $total_label = ( $payment_status === 'pending_check' ? __( 'Total Due (Check Remittance)', 'shotgun-golf-pro' ) : __( 'Total Paid in Full', 'shotgun-golf-pro' ) );
        $line_items_html = WP_Charity_Golf_Email::line_items(
            $items,
            $amount,
            $total_label,
            $primary
        );
        // Status badge
        $status_badge = ( $payment_status === 'pending_check' ? WP_Charity_Golf_Email::badge( __( 'Pending Check Payment', 'shotgun-golf-pro' ), 'warning' ) : WP_Charity_Golf_Email::badge( __( 'Paid in Full • Confirmed', 'shotgun-golf-pro' ), 'success' ) );
        // Reference row (table-based for Outlook)
        $ref_card_html = "\n        <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>\n            <tr>\n                <td align='left' valign='middle'>\n                    <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __( 'Registration Reference', 'shotgun-golf-pro' ) . "</div>\n                    <div style='font-size:18px; font-weight:800; color:#0f172a;'>Order #{$reg_id}</div>\n                </td>\n                <td align='right' valign='middle'>\n                    {$status_badge}\n                </td>\n            </tr>\n        </table>";
        // Greeting
        $greeting_msg = sprintf( 
            /* translators: %s: recipient name */
            esc_html__( 'Dear %s,', 'shotgun-golf-pro' ),
            esc_html( $name )
         );
        $thank_you_msg = sprintf( 
            /* translators: %s: event title */
            esc_html__( 'Thank you for registering for the <strong>%s</strong>. We are thrilled to welcome you to the green!', 'shotgun-golf-pro' ),
            esc_html( $event_title )
         );
        // Check instructions box if pending check
        $check_instructions_html = '';
        if ( $payment_status === 'pending_check' ) {
            $settings = get_option( 'shotgun_pro_golf_settings', [] );
            $payable_to = esc_html( $settings['check_payable_to'] ?? get_bloginfo( 'name' ) );
            $mail_address = nl2br( esc_html( $settings['check_mailing_address'] ?? '' ) );
            $due_notes = esc_html( $settings['check_due_notes'] ?? __( 'Please remit check within 14 days or before tournament morning.', 'shotgun-golf-pro' ) );
            $check_box_content = "\n                <h3 style='margin:0 0 8px; color:#92400e; font-size:16px; font-weight:700;'>" . __( 'Action Required: Check Payment Instructions', 'shotgun-golf-pro' ) . "</h3>\n                <p style='margin:0 0 12px; font-size:14px; color:#78350f; line-height:1.5;'>" . __( 'Your registration spot is held. Please remit payment by check to finalize your reservation:', 'shotgun-golf-pro' ) . "</p>\n                <div style='background:#ffffff; padding:14px; border-radius:6px; border:1px solid #fcd34d; font-size:13px; color:#1f2937; margin-bottom:10px;'>\n                    <p style='margin:0 0 6px;'><strong>" . __( 'Make Check Payable To:', 'shotgun-golf-pro' ) . "</strong> {$payable_to}</p>\n                    " . (( $mail_address ? "<p style='margin:0 0 6px;'><strong>" . __( 'Mailing Address:', 'shotgun-golf-pro' ) . "</strong><br>{$mail_address}</p>" : "" )) . "\n                    <p style='margin:0;'><strong>" . __( 'Memo Line:', 'shotgun-golf-pro' ) . "</strong> Order #{$reg_id} - " . esc_html( $name ) . "</p>\n                </div>\n                <p style='margin:0; font-size:12px; color:#92400e;'><em>{$due_notes}</em></p>";
            $check_instructions_html = WP_Charity_Golf_Email::callout( $check_box_content, 'warning' );
        }
        // Magic Link CTA Box
        $magic_link_html = '';
        if ( !empty( $magic_link ) ) {
            $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config( $event_id );
            $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config( $event_id );
            $show_shirt_col = $apparel_config['mode'] !== 'none';
            $show_diet_col = !empty( $dietary_config['enabled'] );
            $portal_prompt_items = [__( 'player names', 'shotgun-golf-pro' ), __( 'emails', 'shotgun-golf-pro' )];
            if ( $show_shirt_col ) {
                $portal_prompt_items[] = __( 'polo shirt sizes', 'shotgun-golf-pro' );
            }
            if ( $show_diet_col ) {
                $portal_prompt_items[] = __( 'dietary restrictions', 'shotgun-golf-pro' );
            }
            $portal_prompt_text = sprintf( 
                /* translators: %s: list of editable items */
                __( 'Need to update %s? Click below to access your secure Captain Portal without needing a password:', 'shotgun-golf-pro' ),
                implode( ', ', $portal_prompt_items )
             );
            $button_markup = WP_Charity_Golf_Email::button( __( 'Manage Roster & View Mobile FastPass →', 'shotgun-golf-pro' ), $magic_link, [
                'color'        => $primary,
                'border_color' => $accent,
                'text_color'   => '#ffffff',
                'align'        => 'center',
            ] );
            $magic_link_html = "\n            <div style='background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:20px; margin:24px 0; text-align:center;'>\n                <h3 style='margin:0 0 8px; color:{$primary}; font-size:17px; font-weight:700;'>\n                    " . __( 'Manage Your Foursome Roster Anytime', 'shotgun-golf-pro' ) . "\n                </h3>\n                <p style='margin:0 0 16px; font-size:14px; color:#374151; line-height:1.5;'>\n                    {$portal_prompt_text}\n                </p>\n                {$button_markup}\n                <p style='margin:12px 0 0; font-size:12px; color:#6b7280;'>\n                    " . __( 'Changes can be made anytime up to 48 hours before tournament morning.', 'shotgun-golf-pro' ) . "\n                </p>\n            </div>";
        }
        // Roster Preview Table
        $roster_html = '';
        if ( !empty( $players ) && is_array( $players ) ) {
            $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config( $event_id );
            $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config( $event_id );
            $show_shirt_col = $apparel_config['mode'] !== 'none';
            $show_diet_col = !empty( $dietary_config['enabled'] );
            $dietary_labels = [
                'standard'    => __( 'Standard', 'shotgun-golf-pro' ),
                'vegetarian'  => __( 'Vegetarian', 'shotgun-golf-pro' ),
                'vegan'       => __( 'Vegan', 'shotgun-golf-pro' ),
                'gluten_free' => __( 'Gluten-Free', 'shotgun-golf-pro' ),
                'other'       => __( 'Special/Allergy', 'shotgun-golf-pro' ),
            ];
            $roster_rows = '';
            foreach ( $players as $idx => $p ) {
                $p_name = ( !empty( $p['name'] ) ? esc_html( $p['name'] ) : __( 'Golfer TBD', 'shotgun-golf-pro' ) );
                $p_shirt = ( !empty( $p['shirt'] ) ? esc_html( $p['shirt'] ) : (( $apparel_config['mode'] === 'addon' ? __( 'None', 'shotgun-golf-pro' ) : "Men's L" )) );
                $p_diet = ( !empty( $p['dietary'] ) && isset( $dietary_labels[$p['dietary']] ) ? $dietary_labels[$p['dietary']] : __( 'Standard', 'shotgun-golf-pro' ) );
                $p_notes = ( !empty( $p['notes'] ) ? esc_html( $p['notes'] ) : '&mdash;' );
                $shirt_cell = ( $show_shirt_col ? "<td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>{$p_shirt}</td>" : "" );
                $diet_cell = ( $show_diet_col ? "<td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>{$p_diet}</td>" : "" );
                $roster_rows .= "\n                <tr>\n                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>#" . ($idx + 1) . " <strong>{$p_name}</strong></td>\n                    {$shirt_cell}\n                    {$diet_cell}\n                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#64748b; font-style:italic;'>{$p_notes}</td>\n                </tr>";
            }
            $shirt_header = ( $show_shirt_col ? "<th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Shirt', 'shotgun-golf-pro' ) . "</th>" : "" );
            $diet_header = ( $show_diet_col ? "<th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Dietary', 'shotgun-golf-pro' ) . "</th>" : "" );
            $table_title = ( $show_diet_col && $show_shirt_col ? __( 'Team Roster & Dietary Preferences', 'shotgun-golf-pro' ) : __( 'Team Roster Details', 'shotgun-golf-pro' ) );
            $roster_html = "\n            <div style='margin:24px 0;'>\n                <h4 style='margin:0 0 10px; font-size:14px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>\n                    {$table_title}\n                </h4>\n                <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; overflow:hidden;'>\n                    <thead>\n                        <tr style='background:#f8fafc; border-bottom:1px solid #e2e8f0;'>\n                            <th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Golfer', 'shotgun-golf-pro' ) . "</th>\n                            {$shirt_header}\n                            {$diet_header}\n                            <th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Notes', 'shotgun-golf-pro' ) . "</th>\n                        </tr>\n                    </thead>\n                    <tbody>\n                        {$roster_rows}\n                    </tbody>\n                </table>\n            </div>";
        }
        // Centerpiece 501(c)(3) Quid Pro Quo Tax Substantiation Receipt Block
        $tax_html = '';
        if ( !empty( $tax ) ) {
            $company_name = get_post_meta( $reg_id, '_golf_purchaser_company', true );
            $pay_method_label = ( $payment_status === 'pending_check' ? __( 'Pending Check Remittance', 'shotgun-golf-pro' ) : (( $payment_method === 'check' ? __( 'Physical Check', 'shotgun-golf-pro' ) : __( 'Credit Card / Electronic', 'shotgun-golf-pro' ) )) );
            $tax_data = [
                'org_name'             => $tax['org_name'] ?? get_bloginfo( 'name' ),
                'ein'                  => $tax['ein'] ?? '',
                'receipt_number'       => $reg_id,
                'donor_name'           => $name,
                'donor_company'        => $company_name,
                'date'                 => date_i18n( get_option( 'date_format' ) ),
                'payment_method'       => $pay_method_label,
                'total_contributed'    => $amount,
                'total_fmv'            => $tax['total_fmv'] ?? 0.0,
                'deductible_amount'    => $tax['deductible_amount'] ?? 0.0,
                'fmv_breakdown'        => $tax['fmv_breakdown'] ?? [],
                'disclosure_statement' => $tax['disclosure'] ?? '',
                'status'               => $payment_status,
                'primary_color'        => $primary,
                'accent_color'         => $accent,
                'pdf_download_url'     => ( class_exists( 'WP_Charity_Golf_PDF_Receipt' ) && Shotgun_Pro_Gate::can_use_pdf_receipts() ? WP_Charity_Golf_PDF_Receipt::get_pdf_download_url( $reg_id ) : '' ),
            ];
            $tax_html = WP_Charity_Golf_Email::tax_receipt( $tax_data );
        }
        // Venue & Location Card
        $venue_card_html = "\n        <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; margin:24px 0;'>\n            <h4 style='margin:0 0 6px; font-size:13px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>" . __( 'Tournament Venue & Location', 'shotgun-golf-pro' ) . "</h4>\n            <p style='margin:0 0 4px; font-size:15px; color:#0f172a; font-weight:700;'>" . esc_html( $course ) . "</p>\n            " . (( $address ? "<p style='margin:0; font-size:13px; color:#64748b;'>" . esc_html( $address ) . "</p>" : "" )) . "\n        </div>";
        // Assemble Inner Content
        $content_html = "\n            {$ref_card_html}\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>\n                {$greeting_msg}\n            </p>\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 20px;'>\n                {$thank_you_msg}\n            </p>\n            {$line_items_html}\n            {$check_instructions_html}\n            {$magic_link_html}\n            {$roster_html}\n            {$tax_html}\n            {$venue_card_html}\n            {$calendar_html}\n            <p style='font-size:13px; color:#64748b; line-height:1.5; margin:24px 0 0;'>\n                " . __( 'If you have questions regarding your registration or require custom sponsorship coordination, simply reply directly to this email.', 'shotgun-golf-pro' ) . "\n            </p>";
        $preheader = ( $payment_status === 'pending_check' ? sprintf( 
            /* translators: 1: event title, 2: order ID */
            __( 'Registration reserved for %1$s (Order #%2$d) — check payment instructions enclosed', 'shotgun-golf-pro' ),
            $event_title,
            (int) $reg_id
         ) : sprintf( 
            /* translators: 1: event title, 2: order ID */
            __( 'Registration confirmed for %1$s (Order #%2$d) — official 501(c)(3) tax receipt enclosed', 'shotgun-golf-pro' ),
            $event_title,
            (int) $reg_id
         ) );
        $body = WP_Charity_Golf_Email::render( [
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ] );
        $attachments = [];
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $attach_pdf = !isset( $settings['attach_pdf_receipt'] ) || !empty( $settings['attach_pdf_receipt'] );
        if ( $attach_pdf && class_exists( 'WP_Charity_Golf_PDF_Receipt' ) && Shotgun_Pro_Gate::can_use_pdf_receipts() && $amount > 0 && !empty( $tax_data ) ) {
            $pdf_file = WP_Charity_Golf_PDF_Receipt::get_pdf_file_path( $reg_id, $tax_data );
            if ( !empty( $pdf_file ) && file_exists( $pdf_file ) ) {
                $attachments[] = $pdf_file;
            }
        }
        if ( class_exists( 'WP_Charity_Golf_Calendar' ) ) {
            $ics_file = WP_Charity_Golf_Calendar::get_ics_file_path( $event_id, $reg_id );
            if ( !empty( $ics_file ) && file_exists( $ics_file ) ) {
                $attachments[] = $ics_file;
            }
        }
        WP_Charity_Golf_Email::send(
            $email,
            $subject,
            $body,
            $attachments
        );
        // Dispatch branded committee & organizer notification alerts
        self::send_organizer_registration_alert(
            $reg_id,
            $event_id,
            $package,
            $name,
            $email,
            $amount,
            $players,
            $payment_method,
            $payment_status,
            $has_upsell,
            $magic_link
        );
    }

    /**
     * Dispatch 501(c)(3) Charitable Tax Receipt & Payment Cleared Confirmation Email
     *
     * Used when an offline check, invoice remittance, or tournament desk payment
     * is recorded and cleared in WP-Admin or the Operations Kiosk.
     *
     * @param int    $reg_id       Registration post ID.
     * @param string $check_number Check number or reference string.
     * @param string $admin_notes  Optional internal or donor notes.
     * @param bool   $force        Whether to force send even if already sent.
     * @return array Status and details.
     */
    public static function send_offline_payment_cleared_receipt(
        int $reg_id,
        string $check_number = '',
        string $admin_notes = '',
        bool $force = false
    ) : array {
        $reg = get_post( $reg_id );
        if ( !$reg || $reg->post_type !== 'golf_registration' ) {
            return [
                'success' => false,
                'message' => __( 'Invalid registration record.', 'shotgun-golf-pro' ),
            ];
        }
        $email = get_post_meta( $reg_id, '_golf_purchaser_email', true );
        if ( empty( $email ) || !is_email( $email ) ) {
            return [
                'success' => false,
                'message' => __( 'No valid purchaser email found on file.', 'shotgun-golf-pro' ),
            ];
        }
        $event_id = ( (int) get_post_meta( $reg_id, '_golf_event_id', true ) ?: WP_Charity_Golf_CPT::get_active_event_id() );
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $event_date = get_post_meta( $event_id, '_golf_event_date', true );
        $course = ( get_post_meta( $event_id, '_golf_course_name', true ) ?: __( 'Tournament Course', 'shotgun-golf-pro' ) );
        $address = get_post_meta( $event_id, '_golf_course_address', true );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $pkg_id = get_post_meta( $reg_id, '_golf_package_id', true );
        $packages = WP_Charity_Golf_CPT::get_event_packages( $event_id );
        $package = $packages[$pkg_id] ?? [
            'name'    => ucfirst( $pkg_id ),
            'price'   => 0,
            'players' => 4,
        ];
        $pkg_name = $package['name'] ?? __( 'Tournament Package', 'shotgun-golf-pro' );
        $name = ( get_post_meta( $reg_id, '_golf_purchaser_name', true ) ?: __( 'Tournament Supporter', 'shotgun-golf-pro' ) );
        $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
        $amount = ( (float) get_post_meta( $reg_id, '_golf_total_amount', true ) ?: (float) get_post_meta( $reg_id, '_golf_amount_paid', true ) );
        $fee_amount = (float) get_post_meta( $reg_id, '_golf_fee_amount', true );
        $has_upsell = (bool) get_post_meta( $reg_id, '_golf_has_upsell', true );
        $mulligans = WP_Charity_Golf_CPT::get_registration_mulligans( $reg_id );
        $raffles = WP_Charity_Golf_CPT::get_registration_raffles( $reg_id );
        $roster = get_post_meta( $reg_id, '_golf_roster_data', true );
        $players = ( !empty( $roster['players'] ) && is_array( $roster['players'] ) ? $roster['players'] : [] );
        $slot_count = ( !empty( $package['players'] ) ? (int) $package['players'] : (( count( $players ) ?: 4 )) );
        $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link( $reg_id );
        $tax = WP_Charity_Golf_CPT::get_tax_substantiation( $amount, $slot_count );
        if ( empty( $check_number ) ) {
            $check_number = get_post_meta( $reg_id, '_golf_check_number', true );
        }
        $check_display = ( !empty( $check_number ) ? esc_html( $check_number ) : __( 'Check on File', 'shotgun-golf-pro' ) );
        $received_date = current_time( 'mysql' );
        $formatted_received = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $received_date ) );
        // Subject line
        $subject = sprintf( 
            /* translators: 1: event title, 2: order ID */
            esc_html__( 'Payment Cleared & 501(c)(3) Tax Receipt: %1$s (Order #%2$d)', 'shotgun-golf-pro' ),
            $event_title,
            (int) $reg_id
         );
        $calendar_html = ( class_exists( 'WP_Charity_Golf_Calendar' ) ? WP_Charity_Golf_Calendar::render_email_calendar_block(
            $event_id,
            $reg_id,
            $primary,
            $accent
        ) : '' );
        $spots_label = ( !empty( $package['players'] ) ? sprintf( 
            /* translators: %d: number of golfer spots */
            esc_html__( '%d Golfer Spots Included', 'shotgun-golf-pro' ),
            (int) $package['players']
         ) : esc_html__( 'Non-Playing Sponsorship Tier', 'shotgun-golf-pro' ) );
        $items = [[
            'title'     => $pkg_name,
            'subtitle'  => $spots_label,
            'amount'    => max( 0.0, $amount - $fee_amount ),
            'highlight' => false,
        ]];
        if ( $fee_amount > 0 ) {
            $items[] = [
                'title'     => __( 'Donor Fee Offset Contribution', 'shotgun-golf-pro' ),
                'subtitle'  => '',
                'amount'    => $fee_amount,
                'highlight' => true,
            ];
        }
        $line_items_html = WP_Charity_Golf_Email::line_items(
            $items,
            $amount,
            __( 'Total Paid in Full', 'shotgun-golf-pro' ),
            $primary
        );
        // Header reference row
        $cleared_badge = WP_Charity_Golf_Email::badge( __( 'Payment Cleared • Paid in Full', 'shotgun-golf-pro' ), 'success' );
        $ref_card_html = "\n        <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>\n            <tr>\n                <td align='left' valign='middle'>\n                    <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __( 'Official Payment Receipt', 'shotgun-golf-pro' ) . "</div>\n                    <div style='font-size:18px; font-weight:800; color:#0f172a;'>Order #{$reg_id}</div>\n                </td>\n                <td align='right' valign='middle'>\n                    {$cleared_badge}\n                </td>\n            </tr>\n        </table>";
        // Greeting
        $greeting_msg = sprintf( 
            /* translators: %s: recipient name */
            esc_html__( 'Dear %s,', 'shotgun-golf-pro' ),
            esc_html( $name )
         );
        $cleared_msg = sprintf( 
            /* translators: %s: event title */
            esc_html__( 'We have successfully received and cleared your payment for the <strong>%s</strong>. Your registration is confirmed in full and your official 501(c)(3) tax receipt is enclosed below.', 'shotgun-golf-pro' ),
            esc_html( $event_title )
         );
        // Payment clearance summary table
        $clearance_html = "\n        <div style='background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 18px; margin:20px 0;'>\n            <div style='font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>\n                " . __( 'Payment Clearance Details', 'shotgun-golf-pro' ) . "\n            </div>\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='font-size:13px;'>\n                <tr>\n                    <td style='padding:4px 0; color:#64748b; width:40%;'><strong>" . __( 'Total Amount Received:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:4px 0; color:#0f172a; font-weight:700; font-size:15px;'>\$" . number_format( $amount, 2 ) . " USD</td>\n                </tr>\n                <tr>\n                    <td style='padding:4px 0; color:#64748b;'><strong>" . __( 'Payment Method:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:4px 0; color:#0f172a;'>" . __( 'Physical Check / Remittance', 'shotgun-golf-pro' ) . "</td>\n                </tr>\n                <tr>\n                    <td style='padding:4px 0; color:#64748b;'><strong>" . __( 'Check # / Reference:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:4px 0; color:#0f172a; font-weight:600;'><code>{$check_display}</code></td>\n                </tr>\n                <tr>\n                    <td style='padding:4px 0; color:#64748b;'><strong>" . __( 'Date Recorded:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:4px 0; color:#0f172a;'>{$formatted_received}</td>\n                </tr>\n            </table>\n        </div>";
        // Admin notes callout
        $notes_html = '';
        if ( !empty( $admin_notes ) ) {
            $notes_content = "<strong>" . __( 'Tournament Committee Note:', 'shotgun-golf-pro' ) . "</strong> " . esc_html( $admin_notes );
            $notes_html = WP_Charity_Golf_Email::callout( $notes_content, 'info' );
        }
        // Perks callout
        $perks_html = '';
        if ( $mulligans > 0 || $raffles > 0 ) {
            $mulligans_txt = ( $mulligans > 0 ? sprintf( 
                /* translators: %d: number of mulligans */
                esc_html__( '%d Mulligans', 'shotgun-golf-pro' ),
                (int) $mulligans
             ) . ' &bull; ' : '' );
            $raffles_txt = ( $raffles > 0 ? sprintf( 
                /* translators: %d: number of raffle tickets */
                esc_html__( '%d Raffle Tickets', 'shotgun-golf-pro' ),
                (int) $raffles
             ) : '' );
            $perks_content = "<strong>" . esc_html__( 'Included Player Perks on File:', 'shotgun-golf-pro' ) . "</strong> " . $mulligans_txt . $raffles_txt;
            $perks_html = WP_Charity_Golf_Email::callout( $perks_content, 'success' );
        }
        // Centerpiece 501(c)(3) Quid Pro Quo Tax Receipt
        $tax_data = [
            'org_name'             => $tax['org_name'] ?? get_bloginfo( 'name' ),
            'ein'                  => $tax['ein'] ?? '',
            'receipt_number'       => $reg_id,
            'donor_name'           => $name,
            'donor_company'        => $company,
            'date'                 => date_i18n( get_option( 'date_format' ) ),
            'payment_method'       => sprintf( 
                /* translators: %s: check number or reference */
                __( 'Physical Check (%s)', 'shotgun-golf-pro' ),
                $check_display
             ),
            'total_contributed'    => $amount,
            'total_fmv'            => $tax['total_fmv'] ?? 0.0,
            'deductible_amount'    => $tax['deductible_amount'] ?? 0.0,
            'fmv_breakdown'        => $tax['fmv_breakdown'] ?? [],
            'disclosure_statement' => $tax['disclosure'] ?? '',
            'status'               => 'paid',
            'primary_color'        => $primary,
            'accent_color'         => $accent,
            'pdf_download_url'     => ( class_exists( 'WP_Charity_Golf_PDF_Receipt' ) && Shotgun_Pro_Gate::can_use_pdf_receipts() ? WP_Charity_Golf_PDF_Receipt::get_pdf_download_url( $reg_id ) : '' ),
        ];
        $tax_html = WP_Charity_Golf_Email::tax_receipt( $tax_data );
        // Magic link CTA
        $magic_link_html = '';
        if ( !empty( $magic_link ) ) {
            $btn = WP_Charity_Golf_Email::button( __( 'Open Captain Portal & View FastPass →', 'shotgun-golf-pro' ), $magic_link, [
                'color'        => $primary,
                'border_color' => $accent,
                'text_color'   => '#ffffff',
                'align'        => 'center',
            ] );
            $magic_link_html = "\n            <div style='background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:20px; margin:24px 0; text-align:center;'>\n                <h3 style='margin:0 0 6px; color:{$primary}; font-size:16px; font-weight:700;'>\n                    " . __( 'Manage Your Foursome & Access Mobile FastPass', 'shotgun-golf-pro' ) . "\n                </h3>\n                <p style='margin:0 0 14px; font-size:13px; color:#374151; line-height:1.5;'>\n                    " . __( 'Finalizing player names, handicaps, or polo shirt sizes? Click below to open your private Captain Portal anytime without a password:', 'shotgun-golf-pro' ) . "\n                </p>\n                {$btn}\n            </div>";
        }
        // Roster preview table
        $roster_html = '';
        if ( !empty( $players ) && is_array( $players ) ) {
            $roster_rows = '';
            foreach ( $players as $idx => $p ) {
                $p_name = ( !empty( $p['name'] ) ? esc_html( $p['name'] ) : __( 'Golfer TBD', 'shotgun-golf-pro' ) );
                $p_shirt = ( !empty( $p['shirt'] ) ? esc_html( $p['shirt'] ) : "Men's L" );
                $p_notes = ( !empty( $p['notes'] ) ? esc_html( $p['notes'] ) : '&mdash;' );
                $roster_rows .= "\n                <tr>\n                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>#" . ($idx + 1) . " <strong>{$p_name}</strong></td>\n                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#334155;'>{$p_shirt}</td>\n                    <td style='padding:8px 10px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#64748b;'>{$p_notes}</td>\n                </tr>";
            }
            $roster_html = "\n            <div style='margin:20px 0;'>\n                <h4 style='margin:0 0 8px; font-size:14px; color:{$primary}; font-weight:700; text-transform:uppercase;'>\n                    " . __( 'Team Roster on File', 'shotgun-golf-pro' ) . "\n                </h4>\n                <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; overflow:hidden;'>\n                    <thead>\n                        <tr style='background:#f8fafc; border-bottom:1px solid #e2e8f0;'>\n                            <th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Golfer', 'shotgun-golf-pro' ) . "</th>\n                            <th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Polo Size', 'shotgun-golf-pro' ) . "</th>\n                            <th align='left' style='padding:8px 10px; font-size:11px; color:#64748b; text-transform:uppercase;'>" . __( 'Dietary / Notes', 'shotgun-golf-pro' ) . "</th>\n                        </tr>\n                    </thead>\n                    <tbody>\n                        {$roster_rows}\n                    </tbody>\n                </table>\n            </div>";
        }
        // Venue card
        $venue_card_html = "\n        <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:24px 0;'>\n            <h4 style='margin:0 0 6px; font-size:13px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>" . __( 'Tournament Venue & Location', 'shotgun-golf-pro' ) . "</h4>\n            <p style='margin:0 0 4px; font-size:15px; color:#0f172a; font-weight:700;'>" . esc_html( $course ) . "</p>\n            " . (( $address ? "<p style='margin:0; font-size:13px; color:#64748b;'>" . esc_html( $address ) . "</p>" : "" )) . "\n        </div>";
        $content_html = "\n            {$ref_card_html}\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 12px;'>\n                {$greeting_msg}\n            </p>\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 20px;'>\n                {$cleared_msg}\n            </p>\n            {$clearance_html}\n            {$notes_html}\n            {$line_items_html}\n            {$perks_html}\n            {$tax_html}\n            {$magic_link_html}\n            {$roster_html}\n            {$venue_card_html}\n            {$calendar_html}\n            <p style='font-size:13px; color:#64748b; line-height:1.5; margin:24px 0 0;'>\n                " . __( 'If you have any questions regarding this receipt, please contact the tournament committee directly by replying to this email.', 'shotgun-golf-pro' ) . "\n            </p>";
        $preheader = sprintf( 
            /* translators: 1: event title, 2: order ID */
            __( 'Payment cleared for %1$s (Order #%2$d) — official 501(c)(3) tax receipt enclosed', 'shotgun-golf-pro' ),
            $event_title,
            (int) $reg_id
         );
        $body = WP_Charity_Golf_Email::render( [
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ] );
        $attachments = [];
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $attach_pdf = !isset( $settings['attach_pdf_receipt'] ) || !empty( $settings['attach_pdf_receipt'] );
        if ( $attach_pdf && class_exists( 'WP_Charity_Golf_PDF_Receipt' ) && Shotgun_Pro_Gate::can_use_pdf_receipts() && $amount > 0 && !empty( $tax_data ) ) {
            $pdf_file = WP_Charity_Golf_PDF_Receipt::get_pdf_file_path( $reg_id, $tax_data );
            if ( !empty( $pdf_file ) && file_exists( $pdf_file ) ) {
                $attachments[] = $pdf_file;
            }
        }
        if ( class_exists( 'WP_Charity_Golf_Calendar' ) ) {
            $ics_file = WP_Charity_Golf_Calendar::get_ics_file_path( $event_id, $reg_id );
            if ( !empty( $ics_file ) && file_exists( $ics_file ) ) {
                $attachments[] = $ics_file;
            }
        }
        $sent = WP_Charity_Golf_Email::send(
            $email,
            $subject,
            $body,
            $attachments
        );
        if ( $sent ) {
            update_post_meta( $reg_id, '_golf_receipt_sent_at', current_time( 'mysql' ) );
            update_post_meta( $reg_id, '_golf_receipt_sent_to', $email );
        }
        return [
            'success'      => (bool) $sent,
            'recipient'    => $email,
            'amount_fmt'   => number_format( $amount, 2 ),
            'check_number' => $check_number,
            'sent_at'      => current_time( 'mysql' ),
            'message'      => ( $sent ? sprintf( 
                /* translators: %s: recipient email address */
                esc_html__( 'Official 501(c)(3) tax receipt dispatched to %s', 'shotgun-golf-pro' ),
                $email
             ) : esc_html__( 'Failed to send email via wp_mail.', 'shotgun-golf-pro' ) ),
        ];
    }

    /**
     * REST Handler: Process Public Waitlist Submission
     */
    public static function handle_waitlist_submission( WP_REST_Request $request ) : WP_REST_Response {
        $params = $request->get_json_params();
        if ( empty( $params ) ) {
            $params = $request->get_params();
        }
        if ( self::is_honeypot_triggered( $params ) ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Verification check failed.', 'shotgun-golf-pro' ),
            ], 400);
        }
        $rate_limit = self::check_rate_limit( 'waitlist_submission', 5, 600 );
        if ( $rate_limit !== null ) {
            return $rate_limit;
        }
        $event_id = absint( $params['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id() );
        $name = sanitize_text_field( $params['name'] ?? '' );
        $email = sanitize_email( $params['email'] ?? '' );
        $phone = sanitize_text_field( $params['phone'] ?? '' );
        $company = sanitize_text_field( $params['company'] ?? '' );
        $package_id = sanitize_text_field( $params['package_id'] ?? 'individual' );
        $player_count = max( 1, absint( $params['player_count'] ?? 1 ) );
        $notes = sanitize_textarea_field( $params['notes'] ?? '' );
        if ( empty( $name ) || empty( $email ) || !is_email( $email ) ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Please provide a valid full name and email address.', 'shotgun-golf-pro' ),
            ], 400);
        }
        $packages = WP_Charity_Golf_CPT::get_event_packages( $event_id );
        $pkg_name = ( isset( $packages[$package_id]['name'] ) ? $packages[$package_id]['name'] : ucfirst( $package_id ) );
        $token = bin2hex( random_bytes( 16 ) );
        $reg_id = wp_insert_post( [
            'post_type'   => 'golf_registration',
            'post_status' => 'publish',
            'post_title'  => sprintf(
                /* translators: 1: registrant name, 2: package name, 3: player count, 4: plural 's' or empty */
                esc_html__( 'Waitlist: %1$s - %2$s (%3$d Golfer%4$s)', 'shotgun-golf-pro' ),
                $name,
                $pkg_name,
                (int) $player_count,
                ( $player_count > 1 ? 's' : '' )
            ),
        ] );
        if ( is_wp_error( $reg_id ) || !$reg_id ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Could not record waitlist entry. Please try again.', 'shotgun-golf-pro' ),
            ], 500);
        }
        update_post_meta( $reg_id, '_golf_event_id', $event_id );
        update_post_meta( $reg_id, '_golf_package_id', $package_id );
        update_post_meta( $reg_id, '_golf_purchaser_name', $name );
        update_post_meta( $reg_id, '_golf_purchaser_email', $email );
        update_post_meta( $reg_id, '_golf_purchaser_phone', $phone );
        update_post_meta( $reg_id, '_golf_purchaser_company', $company );
        update_post_meta( $reg_id, '_golf_player_slots', $player_count );
        update_post_meta( $reg_id, '_golf_is_waitlist', 1 );
        update_post_meta( $reg_id, '_golf_payment_status', 'waitlist' );
        update_post_meta( $reg_id, '_golf_waitlist_status', 'standby' );
        update_post_meta( $reg_id, '_golf_waitlist_token', $token );
        update_post_meta( $reg_id, '_golf_waitlist_notes', $notes );
        update_post_meta( $reg_id, '_golf_waitlist_timestamp', current_time( 'timestamp' ) );
        WP_Charity_Golf_CPT::invalidate_event_stats_cache( $event_id );
        // Send confirmation email to applicant & admin
        self::send_waitlist_confirmation_email(
            $reg_id,
            $event_id,
            $name,
            $email,
            $pkg_name,
            $player_count,
            $phone,
            $company,
            $notes
        );
        return new WP_REST_Response([
            'success'     => true,
            'message'     => __( 'You have been placed on the official standby waitlist! We will notify you immediately if a spot opens up.', 'shotgun-golf-pro' ),
            'waitlist_id' => $reg_id,
        ], 200);
    }

    /**
     * Send waitlist confirmation email
     */
    private static function send_waitlist_confirmation_email(
        int $reg_id,
        int $event_id,
        string $name,
        string $email,
        string $pkg_name,
        int $player_count,
        string $phone = '',
        string $company = '',
        string $notes = ''
    ) : void {
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $subject = sprintf( 
            /* translators: %s: event title */
            esc_html__( 'Official Standby Waitlist Confirmation: %s', 'shotgun-golf-pro' ),
            $event_title
         );
        $notice_box = "\n        <h4 style='margin:0 0 6px; color:#166534; font-size:14px; font-weight:700;'>" . __( 'How Standby Spot Releases Work:', 'shotgun-golf-pro' ) . "</h4>\n        <p style='margin:0; font-size:13px; color:#374151; line-height:1.5;'>" . __( 'When a registered team cancels or additional course capacity is released, our tournament committee immediately emails you a private, time-locked link allowing you to complete checkout and claim your spot.', 'shotgun-golf-pro' ) . "</p>";
        $how_it_works_html = WP_Charity_Golf_Email::callout( $notice_box, 'success' );
        $status_badge = WP_Charity_Golf_Email::badge( __( 'Standby Registered', 'shotgun-golf-pro' ), 'warning' );
        $content_html = "\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>\n                <tr>\n                    <td align='left' valign='middle'>\n                        <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __( 'Waitlist Priority Reference', 'shotgun-golf-pro' ) . "</div>\n                        <div style='font-size:18px; font-weight:800; color:#0f172a;'>Waitlist Position #{$reg_id}</div>\n                    </td>\n                    <td align='right' valign='middle'>{$status_badge}</td>\n                </tr>\n            </table>\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>" . esc_html( $name ) . "</strong>,</p>\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>\n                " . sprintf( 
            /* translators: %s: event title */
            esc_html__( 'Thank you for requesting to join the %s! The tournament player field is currently at capacity, but we have placed your reservation on our Official Standby Priority Queue.', 'shotgun-golf-pro' ),
            '<strong>' . esc_html( $event_title ) . '</strong>'
         ) . "\n            </p>\n            <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:20px 0;'>\n                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:4px;'>" . __( 'Requested Package Tier:', 'shotgun-golf-pro' ) . "</div>\n                <div style='font-size:16px; color:#0f172a; font-weight:700;'>" . esc_html( $pkg_name ) . " (" . intval( $player_count ) . " Golfer" . (( $player_count > 1 ? 's' : '' )) . ")</div>\n            </div>\n            {$how_it_works_html}\n            <p style='font-size:13px; color:#64748b; line-height:1.5; margin:20px 0 0;'>\n                " . __( 'If you have any questions or wish to update your player count, simply reply directly to this email.', 'shotgun-golf-pro' ) . "\n            </p>";
        $preheader = sprintf( 
            /* translators: 1: event title, 2: waitlist position */
            __( 'Standby priority confirmation for %1$s — position #%2$d held', 'shotgun-golf-pro' ),
            $event_title,
            (int) $reg_id
         );
        $body = WP_Charity_Golf_Email::render( [
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ] );
        WP_Charity_Golf_Email::send( $email, $subject, $body );
        // Notify committee & organizers of waitlist standby entry
        self::send_organizer_waitlist_alert(
            $reg_id,
            $event_id,
            $name,
            $email,
            $phone,
            $company,
            $pkg_name,
            $player_count,
            $notes
        );
    }

    private static function send_organizer_registration_alert(
        int $reg_id,
        int $event_id,
        array $package,
        string $name,
        string $email,
        float $amount,
        array $players,
        string $payment_method = 'stripe',
        string $payment_status = 'paid',
        bool $has_upsell = false,
        string $magic_link = ''
    ) : void {
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $is_sponsor = !empty( $package['is_sponsor'] ) || get_post_meta( $reg_id, '_golf_is_sponsor', true );
        // Check granular trigger toggles
        if ( $is_sponsor ) {
            $notify_sponsor = !isset( $settings['notify_on_sponsorship'] ) || !empty( $settings['notify_on_sponsorship'] );
            if ( !$notify_sponsor ) {
                return;
            }
        } else {
            $notify_player = !isset( $settings['notify_on_player_registration'] ) || !empty( $settings['notify_on_player_registration'] );
            if ( !$notify_player ) {
                return;
            }
        }
        $recipients = WP_Charity_Golf_CPT::get_organizer_notification_emails( $event_id );
        if ( empty( $recipients ) ) {
            return;
        }
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $phone = get_post_meta( $reg_id, '_golf_purchaser_phone', true );
        $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
        $display_name = ( $company ? $company . ' (' . $name . ')' : $name );
        // Check if high-resolution vector/sponsor logo was uploaded
        $logo_id = absint( get_post_meta( $reg_id, '_golf_logo_attachment_id', true ) );
        if ( !$logo_id && $is_sponsor ) {
            // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            $sponsors = get_posts( [
                'post_type'      => 'golf_sponsor',
                'meta_key'       => '_golf_registration_id',
                'meta_value'     => $reg_id,
                'posts_per_page' => 1,
            ] );
            // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            if ( !empty( $sponsors ) ) {
                $logo_id = get_post_thumbnail_id( $sponsors[0]->ID );
            }
        }
        $logo_html = '';
        if ( $logo_id ) {
            $logo_url = wp_get_attachment_url( $logo_id );
            $logo_thumb = ( wp_get_attachment_image_url( $logo_id, 'medium' ) ?: $logo_url );
            $logo_html = "\n            <div style='background:#f8fafc; border:1.5px dashed #cbd5e1; border-radius:10px; padding:18px; margin:22px 0; text-align:center;'>\n                <div style='font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>\n                    " . __( 'Official Sponsor Logo Asset Attached', 'shotgun-golf-pro' ) . "\n                </div>\n                <div style='margin-bottom:12px;'>\n                    <img src='" . esc_url( $logo_thumb ) . "' alt='Sponsor Logo' style='max-height:85px; max-width:260px; object-fit:contain; border-radius:6px; background:#ffffff; padding:6px; box-shadow:0 1px 3px rgba(0,0,0,0.08);'>\n                </div>\n                <div>\n                    <a href='" . esc_url( $logo_url ) . "' target='_blank' style='display:inline-block; background:#0f172a; color:#ffffff; font-size:12px; font-weight:700; text-decoration:none; padding:9px 18px; border-radius:6px; box-shadow:0 2px 4px rgba(0,0,0,0.1);'>\n                        " . __( 'Download High-Res Logo Asset →', 'shotgun-golf-pro' ) . "\n                    </a>\n                </div>\n                <div style='font-size:11px; color:#64748b; margin-top:8px;'>\n                    " . __( 'Direct asset link ready for tournament signage printers, banners, and digital clubhouse leaderboards.', 'shotgun-golf-pro' ) . "\n                </div>\n            </div>";
        }
        // Status badge & payment guidance
        if ( $payment_status === 'pending_check' ) {
            $status_badge = WP_Charity_Golf_Email::badge( __( 'Action Required: Check Payment Due', 'shotgun-golf-pro' ), 'warning' );
            $status_notice = WP_Charity_Golf_Email::callout( '<strong>' . __( 'Offline Payment Pending:', 'shotgun-golf-pro' ) . '</strong> ' . __( 'This registrant reserved with Pay by Check. Verify physical check receipt or check-in morning collection before marking as Paid.', 'shotgun-golf-pro' ), 'warning' );
        } else {
            $status_badge = WP_Charity_Golf_Email::badge( sprintf( 
                /* translators: %s: payment method */
                __( 'Paid in Full • %s', 'shotgun-golf-pro' ),
                strtoupper( $payment_method )
             ), 'success' );
            $status_notice = '';
        }
        // Golfer list preview (if players exist)
        $roster_preview = '';
        if ( !empty( $players ) && is_array( $players ) ) {
            $player_items = '';
            foreach ( $players as $idx => $p ) {
                $p_name = ( !empty( $p['name'] ) ? esc_html( $p['name'] ) : __( 'Golfer TBD', 'shotgun-golf-pro' ) );
                $p_shirt = ( !empty( $p['shirt'] ) ? esc_html( $p['shirt'] ) : "Men's L" );
                $p_diet = ( !empty( $p['dietary'] ) && $p['dietary'] !== 'standard' ? ' &bull; ' . esc_html( ucfirst( str_replace( '_', ' ', $p['dietary'] ) ) ) : '' );
                $player_items .= "<li style='margin:4px 0; font-size:13px; color:#334155;'><strong>Player " . ($idx + 1) . ":</strong> {$p_name} <span style='color:#64748b;'>({$p_shirt}{$p_diet})</span></li>";
            }
            $roster_preview = "\n            <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:14px 16px; margin:18px 0;'>\n                <div style='font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px;'>\n                    " . __( 'Registered Golfer Roster', 'shotgun-golf-pro' ) . "\n                </div>\n                <ul style='margin:0; padding-left:18px;'>\n                    {$player_items}\n                </ul>\n            </div>";
        }
        $kiosk_url = admin_url( 'admin.php?page=golf-roster-checkin' );
        $reg_admin_url = admin_url( 'post.php?post=' . $reg_id . '&action=edit' );
        $type_badge = ( $is_sponsor ? __( 'Corporate Sponsor', 'shotgun-golf-pro' ) : __( 'Player / Team Foursome', 'shotgun-golf-pro' ) );
        $subject = ( $is_sponsor ? sprintf(
            '[New Sponsor] %s - %s ($%s)',
            ( $company ?: $name ),
            $package['name'],
            number_format( $amount, 2 )
        ) : sprintf(
            '[New Registration] %s - %s ($%s)',
            $name,
            $package['name'],
            number_format( $amount, 2 )
        ) );
        $preheader = sprintf(
            /* translators: 1: type, 2: registrant name, 3: package name */
            __( 'New %1$s recorded: %2$s registered for %3$s', 'shotgun-golf-pro' ),
            $type_badge,
            $display_name,
            $package['name']
        );
        $content_html = "\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:18px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>\n                <tr>\n                    <td align='left' valign='middle'>\n                        <div style='font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>Registration #{$reg_id} &bull; {$type_badge}</div>\n                    </td>\n                    <td align='right' valign='middle'>{$status_badge}</td>\n                </tr>\n            </table>\n\n            <h2 style='font-size:18px; color:#0f172a; margin:0 0 16px; font-weight:700;'>\n                " . sprintf( 
            /* translators: %s: registration or sponsorship type */
            esc_html__( 'New %s Recorded', 'shotgun-golf-pro' ),
            $type_badge
         ) . "\n            </h2>\n\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='border-collapse:collapse; margin-bottom:16px;'>\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; width:35%; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Contact Name:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html( $name ) . "</td>\n                </tr>\n                " . (( $company ? "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Company / Org:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html( $company ) . "</td>\n                </tr>" : "" )) . "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Email Address:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='mailto:" . esc_attr( $email ) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html( $email ) . "</a></td>\n                </tr>\n                " . (( $phone ? "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Phone Number:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='tel:" . esc_attr( $phone ) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html( $phone ) . "</a></td>\n                </tr>" : "" )) . "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Package / Tier:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>" . esc_html( $package['name'] ) . "</td>\n                </tr>\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Total Amount:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:16px; color:#15803d; font-weight:800; border-bottom:1px solid #f1f5f9;'>\$" . number_format( $amount, 2 ) . "</td>\n                </tr>\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Super Ticket Upsell:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:13px; color:#0f172a; border-bottom:1px solid #f1f5f9;'>" . (( $has_upsell ? '<span style="color:#15803d; font-weight:700;">' . __( 'Yes (Mulligans &amp; Raffles Added)', 'shotgun-golf-pro' ) . '</span>' : __( 'None', 'shotgun-golf-pro' ) )) . "</td>\n                </tr>\n            </table>\n\n            {$status_notice}\n            {$logo_html}\n            {$roster_preview}\n\n            <div style='margin-top:24px; padding-top:20px; border-top:1px solid #e2e8f0; text-align:center;'>\n                <a href='{$kiosk_url}' style='display:inline-block; background:{$primary}; color:#ffffff; font-size:13px; font-weight:700; text-decoration:none; padding:10px 20px; border-radius:6px; margin:4px; border:1px solid {$accent};'>\n                    " . __( 'Open Tournament Roster Desk →', 'shotgun-golf-pro' ) . "\n                </a>\n                " . (( !empty( $magic_link ) ? "\n                <a href='{$magic_link}' style='display:inline-block; background:#f1f5f9; color:#0f172a; font-size:13px; font-weight:700; text-decoration:none; padding:10px 20px; border-radius:6px; margin:4px; border:1px solid #cbd5e1;'>\n                    " . __( 'View Captain Roster Portal →', 'shotgun-golf-pro' ) . "\n                </a>" : "" )) . "\n                <a href='{$reg_admin_url}' style='display:inline-block; background:#ffffff; color:#64748b; font-size:12px; font-weight:600; text-decoration:none; padding:10px 16px; border-radius:6px; margin:4px; border:1px solid #e2e8f0;'>\n                    " . __( 'Edit in WP Admin', 'shotgun-golf-pro' ) . "\n                </a>\n            </div>";
        $footer_note = sprintf( 
            /* translators: %d: number of recipients */
            __( 'Dispatched to %d committee recipient(s) by Shotgun Golf Pro for WordPress.', 'shotgun-golf-pro' ),
            (int) count( $recipients )
         );
        $body = WP_Charity_Golf_Email::render( [
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'footer_note'   => $footer_note,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ] );
        WP_Charity_Golf_Email::send( $recipients, $subject, $body );
    }

    private static function send_organizer_waitlist_alert(
        int $reg_id,
        int $event_id,
        string $name,
        string $email,
        string $phone,
        string $company,
        string $pkg_name,
        int $player_count,
        string $notes = ''
    ) : void {
        $settings = get_option( 'shotgun_pro_golf_settings', [] );
        $notify_waitlist = !isset( $settings['notify_on_waitlist'] ) || !empty( $settings['notify_on_waitlist'] );
        if ( !$notify_waitlist ) {
            return;
        }
        $recipients = WP_Charity_Golf_CPT::get_organizer_notification_emails( $event_id );
        if ( empty( $recipients ) ) {
            return;
        }
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $waitlist_admin_url = admin_url( 'admin.php?page=golf-roster-checkin&tab=waitlist' );
        $subject = sprintf(
            /* translators: 1: applicant name, 2: package name, 3: player count */
            __( '[New Waitlist Request] %1$s - %2$s (%3$d Golfer%4$s)', 'shotgun-golf-pro' ),
            $name,
            $pkg_name,
            $player_count,
            ( $player_count > 1 ? 's' : '' )
        );
        $status_badge = WP_Charity_Golf_Email::badge( __( 'Standby Waiting', 'shotgun-golf-pro' ), 'warning' );
        $content_html = "\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:18px; border-bottom:1px solid #f1f5f9; padding-bottom:12px;'>\n                <tr>\n                    <td align='left' valign='middle'>\n                        <div style='font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>Waitlist Priority #{$reg_id}</div>\n                    </td>\n                    <td align='right' valign='middle'>{$status_badge}</td>\n                </tr>\n            </table>\n\n            <h2 style='font-size:18px; color:#0f172a; margin:0 0 16px; font-weight:700;'>\n                " . __( 'New Golfer / Team Standby Request', 'shotgun-golf-pro' ) . "\n            </h2>\n\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='border-collapse:collapse; margin-bottom:16px;'>\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; width:35%; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Applicant Name:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html( $name ) . "</td>\n                </tr>\n                " . (( $company ? "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Company / Org:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>" . esc_html( $company ) . "</td>\n                </tr>" : "" )) . "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Email Address:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='mailto:" . esc_attr( $email ) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html( $email ) . "</a></td>\n                </tr>\n                " . (( $phone ? "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Phone Number:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'><a href='tel:" . esc_attr( $phone ) . "' style='color:#0284c7; text-decoration:none;'>" . esc_html( $phone ) . "</a></td>\n                </tr>" : "" )) . "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Requested Tier:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>" . esc_html( $pkg_name ) . "</td>\n                </tr>\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Player Spots:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'>" . intval( $player_count ) . " " . __( 'Golfer(s)', 'shotgun-golf-pro' ) . "</td>\n                </tr>\n                " . (( $notes ? "\n                <tr>\n                    <td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __( 'Applicant Notes:', 'shotgun-golf-pro' ) . "</strong></td>\n                    <td style='padding:8px 0; font-size:13px; color:#334155; border-bottom:1px solid #f1f5f9;'><em>" . esc_html( $notes ) . "</em></td>\n                </tr>" : "" )) . "\n            </table>\n\n            <div style='margin-top:24px; padding-top:20px; border-top:1px solid #e2e8f0; text-align:center;'>\n                <a href='{$waitlist_admin_url}' style='display:inline-block; background:{$primary}; color:#ffffff; font-size:13px; font-weight:700; text-decoration:none; padding:10px 20px; border-radius:6px; border:1px solid {$accent};'>\n                    " . __( 'Open Standby Queue in WP Admin →', 'shotgun-golf-pro' ) . "\n                </a>\n            </div>";
        $preheader = sprintf( 
            /* translators: 1: applicant name, 2: player count */
            __( 'New standby waitlist entry: %1$s submitted request for %2$d golfer(s)', 'shotgun-golf-pro' ),
            $name,
            (int) $player_count
         );
        $footer_note = sprintf( 
            /* translators: %d: number of recipients */
            __( 'Dispatched to %d committee recipient(s) by Shotgun Golf Pro for WordPress.', 'shotgun-golf-pro' ),
            (int) count( $recipients )
         );
        $body = WP_Charity_Golf_Email::render( [
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'footer_note'   => $footer_note,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ] );
        WP_Charity_Golf_Email::send( $recipients, $subject, $body );
    }

    public static function send_captain_roster_reminder( int $reg_id ) : bool {
        $reg = get_post( $reg_id );
        if ( !$reg || $reg->post_type !== 'golf_registration' ) {
            return false;
        }
        $purchaser_email = get_post_meta( $reg_id, '_golf_purchaser_email', true );
        if ( empty( $purchaser_email ) || !is_email( $purchaser_email ) ) {
            return false;
        }
        $event_id = ( (int) get_post_meta( $reg_id, '_golf_event_id', true ) ?: WP_Charity_Golf_CPT::get_active_event_id() );
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $packages = WP_Charity_Golf_CPT::get_event_packages( $event_id );
        $pkg_id = get_post_meta( $reg_id, '_golf_package_id', true );
        $package = $packages[$pkg_id] ?? null;
        $max_players = ( !empty( $package['players'] ) ? (int) $package['players'] : (int) get_post_meta( $reg_id, '_golf_player_slots', true ) );
        if ( $max_players <= 0 ) {
            return false;
        }
        $purchaser_name = ( get_post_meta( $reg_id, '_golf_purchaser_name', true ) ?: __( 'Team Captain', 'shotgun-golf-pro' ) );
        $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
        $roster_data = ( get_post_meta( $reg_id, '_golf_roster_data', true ) ?: [] );
        $team_name = ( !empty( $roster_data['team_name'] ) ? $roster_data['team_name'] : (( $company ?: $purchaser_name . ' Team' )) );
        $players = $roster_data['players'] ?? [];
        // Determine filled vs missing
        $filled_players = [];
        if ( is_array( $players ) ) {
            foreach ( $players as $p ) {
                $p_name = trim( $p['name'] ?? '' );
                if ( !empty( $p_name ) && strcasecmp( $p_name, 'Golfer TBD' ) !== 0 && strcasecmp( $p_name, 'TBD' ) !== 0 && strcasecmp( $p_name, 'Player TBD' ) !== 0 ) {
                    $filled_players[] = $p;
                }
            }
        }
        $filled_count = count( $filled_players );
        $missing_count = max( 0, $max_players - $filled_count );
        $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link( $reg_id );
        $deadline = WP_Charity_Golf_CPT::get_roster_deadline( $event_id );
        $subject = sprintf( 
            /* translators: %s: event title */
            esc_html__( '[Action Required] Complete Your Foursome Roster for %s', 'shotgun-golf-pro' ),
            $event_title
         );
        $roster_list_html = '';
        for ($i = 1; $i <= $max_players; $i++) {
            $p = $filled_players[$i - 1] ?? null;
            if ( $p ) {
                $p_name = esc_html( $p['name'] );
                $p_shirt = esc_html( $p['shirt'] ?? "Men's L" );
                $roster_list_html .= "\n                <li style='margin:6px 0; font-size:14px; color:#1e293b;'>\n                    <span style='color:#15803d; font-weight:700;'>✓ Player {$i}:</span> <strong>{$p_name}</strong> <span style='color:#64748b; font-size:12px;'>({$p_shirt})</span>\n                </li>";
            } else {
                $roster_list_html .= "\n                <li style='margin:6px 0; font-size:14px; color:#b45309;'>\n                    <span style='color:#d97706; font-weight:700;'>⏳ Player {$i}:</span> <em>" . __( 'Open Spot (Name &amp; Polo Size Needed)', 'shotgun-golf-pro' ) . "</em>\n                </li>";
            }
        }
        $deadline_warning = "\n        <div style='font-size:13px; font-weight:800; color:#92400e; text-transform:uppercase; letter-spacing:0.5px;'>⏰ " . __( 'Roster Lock Deadline Notice', 'shotgun-golf-pro' ) . "</div>\n        <div style='font-size:15px; font-weight:700; color:#78350f; margin:4px 0 6px;'>" . sprintf( 
            /* translators: %s: roster cut-off deadline */
            esc_html__( 'Final Cut-Off: %s', 'shotgun-golf-pro' ),
            esc_html( $deadline['formatted'] )
         ) . "</div>\n        <div style='font-size:12px; color:#92400e; line-height:1.4;'>" . sprintf( 
            /* translators: %d: hours remaining until freeze */
            esc_html__( 'Rosters will freeze %d hours before tournament morning to finalize custom apparel orders, printed cart tags, and luncheon catering.', 'shotgun-golf-pro' ),
            (int) (( $deadline['hours_remaining'] > 0 ? $deadline['hours_remaining'] : 72 ))
         ) . "</div>";
        $urgency_banner = WP_Charity_Golf_Email::callout( $deadline_warning, 'warning' );
        $btn = WP_Charity_Golf_Email::button( __( 'Update Foursome Roster Online →', 'shotgun-golf-pro' ), $magic_link, [
            'color'        => $primary,
            'border_color' => $accent,
            'text_color'   => '#ffffff',
            'align'        => 'center',
        ] );
        $badge_label = sprintf( 
            /* translators: %d: incomplete slots */
            __( '%d Slot(s) Incomplete', 'shotgun-golf-pro' ),
            $missing_count
         );
        $status_badge = WP_Charity_Golf_Email::badge( $badge_label, 'warning' );
        $content_html = "\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>\n                <tr>\n                    <td align='left' valign='middle'>\n                        <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __( 'Captain Roster Coordination', 'shotgun-golf-pro' ) . "</div>\n                        <div style='font-size:18px; font-weight:800; color:#0f172a;'>" . esc_html( $team_name ) . "</div>\n                    </td>\n                    <td align='right' valign='middle'>{$status_badge}</td>\n                </tr>\n            </table>\n\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>" . esc_html( $purchaser_name ) . "</strong>,</p>\n            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>\n                " . sprintf( 
            /* translators: 1: event title, 2: missing count */
            esc_html__( 'Tournament morning for the %1$s is quickly approaching! Your foursome registration currently has %2$d open player spot(s) that need finalized names and polo shirt sizes:', 'shotgun-golf-pro' ),
            '<strong>' . esc_html( $event_title ) . '</strong>',
            $missing_count
         ) . "\n            </p>\n\n            {$urgency_banner}\n\n            <div style='background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; padding:18px; margin:20px 0;'>\n                <h4 style='margin:0 0 10px; font-size:13px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>\n                    " . sprintf(
            /* translators: 1: team name, 2: filled count, 3: max players */
            esc_html__( '%1$s Roster Status (%2$d of %3$d Complete)', 'shotgun-golf-pro' ),
            esc_html( $team_name ),
            $filled_count,
            $max_players
        ) . "\n                </h4>\n                <ul style='margin:0; padding-left:20px; font-size:14px; color:#334155; line-height:1.8;'>\n                    {$roster_list_html}\n                </ul>\n            </div>\n\n            {$btn}\n\n            <p style='margin:12px 0 0; font-size:12px; color:#6b7280; text-align:center;'>\n                " . __( 'No password needed. Simply click the button above to access your private Captain Portal.', 'shotgun-golf-pro' ) . "\n            </p>";
        $preheader = sprintf( 
            /* translators: 1: event title, 2: missing count */
            __( 'Action required for %1$s — %2$d open golfer spot(s) need player names and apparel sizes', 'shotgun-golf-pro' ),
            $event_title,
            $missing_count
         );
        $body = WP_Charity_Golf_Email::render( [
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ] );
        $sent = WP_Charity_Golf_Email::send( $purchaser_email, $subject, $body );
        if ( $sent ) {
            update_post_meta( $reg_id, '_golf_last_roster_reminder_sent', current_time( 'mysql' ) );
        }
        return (bool) $sent;
    }

    public static function send_golfer_fastpass_email( int $reg_id, int $player_idx = -1 ) : array {
        $reg = get_post( $reg_id );
        if ( !$reg || $reg->post_type !== 'golf_registration' ) {
            return [
                'success' => false,
                'sent'    => 0,
                'message' => __( 'Invalid registration record.', 'shotgun-golf-pro' ),
            ];
        }
        $event_id = ( (int) get_post_meta( $reg_id, '_golf_event_id', true ) ?: WP_Charity_Golf_CPT::get_active_event_id() );
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $starting_hole = ( get_post_meta( $reg_id, '_golf_starting_hole', true ) ?: __( 'Assigned at Check-In', 'shotgun-golf-pro' ) );
        $token = WP_Charity_Golf_Foursome_Portal::get_edit_token( $reg_id );
        $token_prefix = substr( $token, 0, 8 );
        $qr_payload = sprintf( 'SHOTGUN:REG:%d:%s', $reg_id, $token_prefix );
        $qr_image_url = 'https://quickchart.io/qr?text=' . urlencode( $qr_payload ) . '&size=200&ecLevel=M&margin=1';
        $purchaser_name = ( get_post_meta( $reg_id, '_golf_purchaser_name', true ) ?: __( 'Team Captain', 'shotgun-golf-pro' ) );
        $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
        $roster_data = ( get_post_meta( $reg_id, '_golf_roster_data', true ) ?: [] );
        $team_name = ( !empty( $roster_data['team_name'] ) ? $roster_data['team_name'] : (( $company ?: $purchaser_name . ' Team' )) );
        $players = $roster_data['players'] ?? [];
        if ( empty( $players ) ) {
            $players = [[
                'name'    => $purchaser_name,
                'email'   => get_post_meta( $reg_id, '_golf_purchaser_email', true ),
                'shirt'   => "Men's L",
                'dietary' => 'standard',
            ]];
        }
        $sent_count = 0;
        $failed_count = 0;
        $explicit_cart = trim( (string) get_post_meta( $reg_id, '_golf_cart_assignment', true ) );
        $calendar_html = ( class_exists( 'WP_Charity_Golf_Calendar' ) ? WP_Charity_Golf_Calendar::render_email_calendar_block(
            $event_id,
            $reg_id,
            $primary,
            $accent
        ) : '' );
        $itinerary_html = WP_Charity_Golf_Email::render_itinerary_block( $event_id, $primary, $accent );
        $scorecard_url = ( class_exists( 'WP_Charity_Golf_Live_Scoring' ) ? WP_Charity_Golf_Live_Scoring::get_scorecard_url( $reg_id ) : '' );
        $scorecard_btn = ( !empty( $scorecard_url ) ? WP_Charity_Golf_Email::button( __( 'Open Live Mobile Scorecard →', 'shotgun-golf-pro' ), $scorecard_url, [
            'color'        => $primary,
            'border_color' => $accent,
        ] ) : '' );
        foreach ( $players as $idx => $player ) {
            if ( $player_idx >= 0 && $idx !== $player_idx ) {
                continue;
            }
            $p_email = sanitize_email( $player['email'] ?? '' );
            if ( empty( $p_email ) || !is_email( $p_email ) ) {
                if ( $idx === 0 ) {
                    $p_email = sanitize_email( get_post_meta( $reg_id, '_golf_purchaser_email', true ) );
                }
            }
            if ( empty( $p_email ) || !is_email( $p_email ) ) {
                $failed_count++;
                continue;
            }
            $p_name = ( !empty( $player['name'] ) ? esc_html( $player['name'] ) : esc_html( $purchaser_name ) );
            $p_shirt = ( !empty( $player['shirt'] ) ? esc_html( $player['shirt'] ) : "Men's L" );
            $p_diet = ( !empty( $player['dietary'] ) && $player['dietary'] !== 'standard' ? esc_html( ucfirst( str_replace( '_', ' ', $player['dietary'] ) ) ) : __( 'Standard', 'shotgun-golf-pro' ) );
            $cart_group = ( (int) floor( $idx / 2 ) === 0 ? __( 'Cart A', 'shotgun-golf-pro' ) : __( 'Cart B', 'shotgun-golf-pro' ) );
            $cart_display = ( !empty( $explicit_cart ) ? $explicit_cart : $cart_group );
            $partner_idx = $idx ^ 1;
            $partner_name = ( !empty( $players[$partner_idx]['name'] ) ? trim( (string) $players[$partner_idx]['name'] ) : '' );
            if ( !empty( $partner_name ) ) {
                $cart_display .= ' — ' . sprintf( 
                    /* translators: %s: cart partner name */
                    __( 'Partner: %s', 'shotgun-golf-pro' ),
                    $partner_name
                 );
            }
            $subject = sprintf( 
                /* translators: %s: event title */
                esc_html__( 'Your Mobile FastPass Ticket & Tee Sheet: %s', 'shotgun-golf-pro' ),
                $event_title
             );
            $hole_box = "\n            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0'>\n                <tr>\n                    <td align='center' style='padding:12px;'>\n                        <div style='font-size:11px; font-weight:800; color:#15803d; text-transform:uppercase; letter-spacing:1px; margin-bottom:4px;'>" . __( 'Confirmed Starting Hole & Cart Assignment', 'shotgun-golf-pro' ) . "</div>\n                        <div style='font-size:36px; font-weight:900; color:#123e25; line-height:1;'>" . esc_html( $starting_hole ) . "</div>\n                        <div style='font-size:13px; color:#14532d; font-weight:700; margin-top:6px;'>&#128663; " . esc_html( $cart_display ) . "</div>\n                        <div style='font-size:12px; color:#166534; font-weight:600; margin-top:4px;'>" . esc_html__( 'Shotgun Tournament Start', 'shotgun-golf-pro' ) . "</div>\n                    </td>\n                </tr>\n            </table>";
            $hole_card_html = WP_Charity_Golf_Email::callout( $hole_box, 'success' );
            $status_badge = WP_Charity_Golf_Email::badge( __( 'Ready For Check-In', 'shotgun-golf-pro' ), 'success' );
            $content_html = "\n                <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>\n                    <tr>\n                        <td align='left' valign='middle'>\n                            <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __( 'Digital Boarding Pass', 'shotgun-golf-pro' ) . "</div>\n                            <div style='font-size:18px; font-weight:800; color:#0f172a;'>Golfer FastPass #{$reg_id}-" . chr( 65 + $idx ) . "</div>\n                        </td>\n                        <td align='right' valign='middle'>{$status_badge}</td>\n                    </tr>\n                </table>\n\n                <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 12px;'>Dear <strong>{$p_name}</strong>,</p>\n                <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>\n                    " . sprintf( 
                /* translators: %s: event title */
                esc_html__( 'We look forward to hosting you at the %s! Present this digital boarding pass at the volunteer check-in desk for express entry.', 'shotgun-golf-pro' ),
                '<strong>' . esc_html( $event_title ) . '</strong>'
             ) . "\n                </p>\n\n                {$hole_card_html}\n\n                " . (( $scorecard_btn ? "<div style='text-align:center; margin:16px 0 22px;'>{$scorecard_btn}</div>" : '' )) . "\n\n                <!-- QR Code Pass Card -->\n                <div style='background:#ffffff; border:2px dashed {$accent}; border-radius:12px; padding:22px; margin:22px 0; text-align:center;'>\n                    <div style='font-size:11px; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:12px;'>" . __( 'Volunteer Kiosk Express Scan', 'shotgun-golf-pro' ) . "</div>\n                    <img src='{$qr_image_url}' alt='FastPass QR' width='160' height='160' style='display:inline-block; border-radius:8px; border:1px solid #cbd5e1; padding:6px; background:#ffffff;' />\n                    <div style='font-size:14px; font-weight:700; color:#0f172a; margin-top:10px;'>{$p_name} &bull; " . esc_html( $team_name ) . "</div>\n                    <div style='font-size:12px; color:#64748b; margin-top:2px;'>Polo Size: {$p_shirt} &bull; Dietary: {$p_diet}</div>\n                </div>\n\n                {$itinerary_html}\n                {$calendar_html}";
            $preheader = sprintf( 
                /* translators: 1: event title, 2: starting hole */
                __( 'Your Mobile FastPass for %1$s is ready — Starting Hole %2$s', 'shotgun-golf-pro' ),
                $event_title,
                $starting_hole
             );
            $body = WP_Charity_Golf_Email::render( [
                'event_id'      => $event_id,
                'preheader'     => $preheader,
                'title'         => $event_title,
                'content_html'  => $content_html,
                'primary_color' => $primary,
                'accent_color'  => $accent,
            ] );
            $attachments = [];
            if ( class_exists( 'WP_Charity_Golf_Calendar' ) ) {
                $ics_file = WP_Charity_Golf_Calendar::get_ics_file_path( $event_id, $reg_id );
                if ( !empty( $ics_file ) && file_exists( $ics_file ) ) {
                    $attachments[] = $ics_file;
                }
            }
            $sent = WP_Charity_Golf_Email::send(
                $p_email,
                $subject,
                $body,
                $attachments
            );
            if ( $sent ) {
                $sent_count++;
            } else {
                $failed_count++;
            }
        }
        $sent_at_formatted = '';
        if ( $sent_count > 0 ) {
            $sent_at_mysql = current_time( 'mysql' );
            update_post_meta( $reg_id, '_golf_tee_sheet_sent_at', $sent_at_mysql );
            $sent_at_formatted = date_i18n( 'M j, g:ia', strtotime( $sent_at_mysql ) );
        }
        return [
            'success' => $sent_count > 0,
            'sent'    => $sent_count,
            'failed'  => $failed_count,
            'sent_at' => $sent_at_formatted,
            'message' => sprintf( 
                /* translators: 1: sent count, 2: failed count */
                esc_html__( 'FastPass & Tee Sheet dispatched: %1$d sent successfully, %2$d skipped/failed.', 'shotgun-golf-pro' ),
                $sent_count,
                $failed_count
             ),
        ];
    }

    /**
     * Dispatch Post-Tournament Thank You & Final Leaderboard Summary email (Issue #12)
     *
     * Sends stewardship email to all unique valid emails (purchasers, sponsors, and rostered golfers)
     * or to a single registration when $single_reg_id > 0.
     *
     * @param int $event_id      Tournament event post ID.
     * @param int $single_reg_id Optional single registration ID.
     * @return array Dispatch result metadata.
     */
    public static function send_post_event_summary_email( int $event_id = 0, int $single_reg_id = 0 ) : array {
        $event_id = ( $event_id ?: (( class_exists( 'WP_Charity_Golf_CPT' ) ? WP_Charity_Golf_CPT::get_active_event_id() : 0 )) );
        $event = ( $event_id ? get_post( $event_id ) : null );
        if ( !$event || $event->post_type !== 'golf_event' ) {
            return [
                'success' => false,
                'sent'    => 0,
                'failed'  => 0,
                'sent_at' => '',
                'message' => __( 'No active tournament event found.', 'shotgun-golf-pro' ),
            ];
        }
        $event_title = ( get_the_title( $event_id ) ?: __( 'Charity Golf Tournament', 'shotgun-golf-pro' ) );
        $colors = WP_Charity_Golf_CPT::get_event_colors( $event_id );
        $primary = esc_attr( $colors['primary'] ?? '#123e25' );
        $accent = esc_attr( $colors['accent'] ?? '#c99738' );
        $regs = [];
        if ( $single_reg_id > 0 ) {
            $single = get_post( $single_reg_id );
            if ( $single && $single->post_type === 'golf_registration' ) {
                $regs[] = $single;
            }
        } else {
            $regs = get_posts( [
                'post_type'   => 'golf_registration',
                'numberposts' => -1,
                'post_status' => 'publish',
                'meta_key'    => '_golf_event_id',
                'meta_value'  => $event_id,
            ] );
        }
        $recipients = [];
        // keyed by lowercase email => recipient name
        foreach ( $regs as $reg ) {
            $reg_id = (int) $reg->ID;
            $is_waitlist = (bool) get_post_meta( $reg_id, '_golf_is_waitlist', true );
            $pay_status = strtolower( (string) get_post_meta( $reg_id, '_golf_payment_status', true ) );
            if ( $is_waitlist || in_array( $pay_status, ['cancelled', 'refunded', 'waitlist'], true ) ) {
                continue;
            }
            $purchaser_name = ( trim( (string) get_post_meta( $reg_id, '_golf_purchaser_name', true ) ) ?: __( 'Tournament Supporter', 'shotgun-golf-pro' ) );
            $purchaser_email = sanitize_email( (string) get_post_meta( $reg_id, '_golf_purchaser_email', true ) );
            if ( !empty( $purchaser_email ) && is_email( $purchaser_email ) ) {
                $key = strtolower( $purchaser_email );
                if ( !isset( $recipients[$key] ) ) {
                    $recipients[$key] = $purchaser_name;
                }
            }
            $roster_data = get_post_meta( $reg_id, '_golf_roster_data', true );
            $players = ( is_array( $roster_data ) && !empty( $roster_data['players'] ) && is_array( $roster_data['players'] ) ? $roster_data['players'] : [] );
            foreach ( $players as $player ) {
                $p_email = sanitize_email( (string) ($player['email'] ?? '') );
                if ( !empty( $p_email ) && is_email( $p_email ) ) {
                    $key = strtolower( $p_email );
                    if ( !isset( $recipients[$key] ) ) {
                        $p_name = trim( (string) ($player['name'] ?? '') );
                        $recipients[$key] = ( $p_name ?: $purchaser_name );
                    }
                }
            }
        }
        if ( empty( $recipients ) ) {
            return [
                'success' => false,
                'sent'    => 0,
                'failed'  => 0,
                'sent_at' => '',
                'message' => __( 'No valid golfer or sponsor recipient emails found for this tournament.', 'shotgun-golf-pro' ),
            ];
        }
        $subject = sprintf( 
            /* translators: %s: event title */
            __( 'Thank You & Final Results: %s', 'shotgun-golf-pro' ),
            $event_title
         );
        $preheader = sprintf( 
            /* translators: %s: event title */
            __( 'Final tournament leaderboard, fundraising impact & photos for %s', 'shotgun-golf-pro' ),
            $event_title
         );
        $sent_count = 0;
        $failed_count = 0;
        foreach ( $recipients as $email => $recipient_name ) {
            $content_html = WP_Charity_Golf_Email::build_post_event_summary_content(
                $event_id,
                $recipient_name,
                $primary,
                $accent,
                false
            );
            $body = WP_Charity_Golf_Email::render( [
                'event_id'      => $event_id,
                'preheader'     => $preheader,
                'title'         => $event_title,
                'content_html'  => $content_html,
                'primary_color' => $primary,
                'accent_color'  => $accent,
            ] );
            if ( WP_Charity_Golf_Email::send( $email, $subject, $body ) ) {
                $sent_count++;
            } else {
                $failed_count++;
            }
        }
        $sent_at_formatted = '';
        if ( $sent_count > 0 && $single_reg_id <= 0 ) {
            $sent_at_mysql = current_time( 'mysql' );
            update_post_meta( $event_id, '_golf_post_event_summary_sent_at', $sent_at_mysql );
            $sent_at_formatted = date_i18n( 'M j, Y g:ia', strtotime( $sent_at_mysql ) );
        }
        return [
            'success' => $sent_count > 0,
            'sent'    => $sent_count,
            'failed'  => $failed_count,
            'sent_at' => $sent_at_formatted,
            'message' => sprintf( 
                /* translators: 1: sent count, 2: failed count */
                esc_html__( 'Post-tournament thank you & leaderboard summary dispatched: %1$d sent, %2$d failed.', 'shotgun-golf-pro' ),
                $sent_count,
                $failed_count
             ),
        ];
    }

}
